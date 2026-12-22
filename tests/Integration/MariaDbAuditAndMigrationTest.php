<?php

namespace Ahinest\LaravelPermissionManager\Tests\Integration;

use Ahinest\LaravelPermissionManager\Contracts\TransactionalAuditStore;
use Ahinest\LaravelPermissionManager\Contracts\UserAccountWriter;
use Ahinest\LaravelPermissionManager\Data\UserOperation;
use Ahinest\LaravelPermissionManager\Events\AuthorityAudit;
use Ahinest\LaravelPermissionManager\Events\UserAuthorityChanged;
use Ahinest\LaravelPermissionManager\Models\DelegationPolicy;
use Ahinest\LaravelPermissionManager\Models\Role;
use Ahinest\LaravelPermissionManager\Services\AuthorityQueryService;
use Ahinest\LaravelPermissionManager\Services\AuthorizedUserMutation;
use Ahinest\LaravelPermissionManager\Services\InfrastructureInspector;
use Ahinest\LaravelPermissionManager\Services\RbacWriteTransaction;
use Ahinest\LaravelPermissionManager\Services\RoleManagementService;
use Ahinest\LaravelPermissionManager\Support\AuditState;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\MariaDbHarness;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\RecordingAuditStore;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\RevokingAccountWriter;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\SoftDeletingUser;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\TrashedAccounts;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Symfony\Component\Process\Process;

class MariaDbAuditAndMigrationTest extends MariaDbHarness
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(getenv('LPM_TEST_DATABASE'), DB::selectOne('SELECT DATABASE() AS name')->name);
        $mysqlServer = getenv('LPM_MYSQL8_SERVER_UUID');
        if ($mysqlServer === false) {
            $this->assertStringContainsString('MariaDB', DB::selectOne('SELECT VERSION() AS version')->version);
        } else {
            $this->assertSame('true', getenv('GITHUB_ACTIONS'));
            $this->assertSame($mysqlServer, DB::scalar('SELECT @@server_uuid'));
            $this->assertStringStartsWith('8.0.', DB::scalar('SELECT VERSION()'));
            $this->assertSame('0', (string) DB::scalar('SELECT @@lower_case_table_names'));
        }
        Schema::dropAllTables();
        Schema::create('users', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        (require __DIR__.'/../../vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub')->up();
        $this->migration()->up();
        Schema::create('test_authority_audits', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->text('payload');
        });
        app()->instance(TransactionalAuditStore::class, new RecordingAuditStore);
        config(['permission-manager.audit.required' => true]);
    }

    private function migration(): Migration
    {
        return require __DIR__.'/../../database/migrations/2026_09_20_180000_create_permission_manager_tables.php';
    }

    private function actor(): User
    {
        $actor = User::create(['name' => 'Admin']);
        $actor->assignRole(Role::create(['name' => 'admin', 'guard_name' => 'web', 'level' => 1]));

        return $actor;
    }

    public function test_role_catalog_uses_exact_guard_and_database_name_collation_before_pagination(): void
    {
        $actor = $this->actor();
        $visible = Role::create(['name' => 'ordinary', 'guard_name' => 'web', 'level' => 10]);
        Role::create(['name' => 'duplicate', 'guard_name' => 'web', 'level' => 10]);
        Role::create(['name' => 'DUPLICATE', 'guard_name' => 'other', 'level' => 10]);
        Role::create(['name' => 'foreign', 'guard_name' => 'WEB', 'level' => 10]);
        $queries = app(AuthorityQueryService::class);
        $page = $queries->roleMetadata($actor, level: 10, perPage: 1);
        $this->assertSame(1, $page['total']);
        $this->assertSame([$queries->roleMetadataById($actor, $visible->id)], $page['data']);
        $this->assertSame(['admin', 'ordinary'], $queries->roles($actor)->pluck('name')->sort()->values()->all());
    }

    public function test_policy_projection_checks_consumer_name_collation_and_timestamp_pagination(): void
    {
        $admin = $this->actor();
        $manager = User::create(['name' => 'Manager']);
        $manager->assignRole(Role::create(['name' => 'manager', 'guard_name' => 'web', 'level' => 5]));
        $policy = DelegationPolicy::create(['name' => 'Scope', 'slug' => 'scope', 'active' => true]);
        $consumer = Role::create(['name' => 'support', 'guard_name' => 'web', 'level' => 30, 'delegation_policy_id' => $policy->id]);
        $queries = app(AuthorityQueryService::class);
        $this->assertTrue($queries->manageablePolicies($manager)->first()['capabilities']['can_activate']);
        $this->assertSame($consumer->id, $queries->roleMetadata($admin, level: 30, sortBy: 'updated_at', perPage: 1)['data'][0]['id']);
        Role::create(['name' => 'SUPPORT', 'guard_name' => 'api', 'level' => 30]);
        $this->assertFalse($queries->manageablePolicies($manager)->first()['capabilities']['can_activate']);
        $this->assertTrue($queries->policy($admin, $policy->id)['capabilities']['can_activate']);
        $this->assertSame(0, $queries->roleMetadata($admin, level: 30, sortBy: 'created_at')['total']);
    }

    public static function failures(): array
    {
        return [['store'], ['observer']];
    }

    public static function deletions(): iterable
    {
        foreach ([SoftDeletingUser::class, User::class] as $model) {
            foreach ([null, 'writer', 'audit', 'listener'] as $failure) {
                yield [$model, $failure];
            }
        }
    }

    #[DataProvider('deletions')]
    public function test_account_deletion_is_atomic(string $model, ?string $failure): void
    {
        if ($model === SoftDeletingUser::class) {
            Schema::table('users', fn (Blueprint $table) => $table->softDeletes(SoftDeletingUser::DELETED_AT));
        }
        Schema::create('test_sessions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->unsignedBigInteger('user_id');
        });
        config([
            'permission-manager.user_model' => $model,
            'auth.providers.users.model' => $model,
            'permission-manager.accounts.detach_authority_on_delete' => true,
            'permission-manager.transaction_tables' => ['test_sessions'],
        ]);
        $actor = $model::create(['name' => 'Admin']);
        $actor->assignRole(Role::create(['name' => 'admin', 'guard_name' => 'web', 'level' => 1]));
        $target = $model::create(['name' => 'Target']);
        $target->assignRole(Role::create(['name' => 'member', 'guard_name' => 'web', 'level' => 20]));
        $target->givePermissionTo(Permission::create(['name' => 'read', 'guard_name' => 'web']));
        $before = AuditState::memberships($target);
        DB::table('test_sessions')->insert(['user_id' => $target->id]);
        app()->instance(UserAccountWriter::class, new RevokingAccountWriter($failure === 'writer'));
        app(TransactionalAuditStore::class)->fail = $failure === 'audit';
        Event::listen(UserAuthorityChanged::class, function (UserAuthorityChanged $event) use ($failure) {
            $this->assertSame(1, DB::transactionLevel());
            $this->assertSame($event->audit->correlationId, $event->correlationId);
            if ($failure === 'listener') {
                throw new \RuntimeException('listener failure');
            }
        });
        try {
            app(AuthorizedUserMutation::class)->execute($actor, UserOperation::Delete, $target, []);
            $this->assertNull($failure);
        } catch (\RuntimeException $e) {
            $this->assertSame($failure === 'audit' ? 'audit fixture failure' : $failure.' failure', $e->getMessage());
        }

        $this->assertSame($failure !== null, $model::whereKey($target->id)->exists());
        $this->assertSame($failure !== null, DB::table('test_sessions')->exists());
        if ($failure !== null) {
            $this->assertSame($before, AuditState::memberships($target));
            $this->assertSame(0, DB::table('test_authority_audits')->count());

            return;
        }
        $this->assertSame($model === SoftDeletingUser::class, DB::table('users')->where('id', $target->id)->exists());
        $this->assertSame(['roles' => [], 'direct_permissions' => []], AuditState::memberships($target));
        $audit = json_decode(DB::table('test_authority_audits')->sole()->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('user.delete', $audit['operation']);
        $this->assertSame($before, $audit['before']);
        $this->assertSame(AuditState::memberships($target), $audit['after']);
    }

    #[DataProvider('failures')]
    public function test_audit_and_authority_roll_back_together(string $failure): void
    {
        $actor = $this->actor();
        $role = Role::create(['name' => 'member', 'guard_name' => 'web', 'level' => 20]);
        if ($failure === 'store') {
            app(TransactionalAuditStore::class)->fail = true;
        } else {
            Event::listen(AuthorityAudit::class, fn () => throw new \RuntimeException('observer failure'));
        }
        try {
            app(RoleManagementService::class)->update($actor, $role, ['level' => 30]);
            $this->fail('Expected rollback');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('failure', $e->getMessage());
        }
        $this->assertSame(20, $role->fresh()->level);
        $this->assertSame(0, DB::table('test_authority_audits')->count());
    }

    public static function trashedOperations(): iterable
    {
        foreach ([UserOperation::Restore, UserOperation::ForceDelete] as $operation) {
            foreach ([null, 'writer', 'audit', 'listener', 'residual'] as $failure) {
                yield [$operation, $failure];
            }
        }
    }

    #[DataProvider('trashedOperations')]
    public function test_trashed_account_transitions_are_atomic(UserOperation $operation, ?string $failure): void
    {
        $accounts = new TrashedAccounts;
        $accounts->store->fail = $failure === 'audit';
        app()->instance(UserAccountWriter::class, new RevokingAccountWriter($failure === 'writer'));
        if ($failure === 'residual') {
            $accounts->target->givePermissionTo('trash.view');
        }
        Event::listen(UserAuthorityChanged::class, function (UserAuthorityChanged $event) use ($failure) {
            $this->assertSame(1, DB::transactionLevel());
            $this->assertSame($event->audit->correlationId, $event->correlationId);
            if ($failure === 'listener') {
                throw new \RuntimeException('listener failure');
            }
        });
        try {
            app(AuthorizedUserMutation::class)->execute($accounts->actor, $operation, $accounts->target, []);
            $this->assertNull($failure);
        } catch (AuthorizationException $e) {
            $this->assertSame('residual', $failure);
        } catch (\RuntimeException $e) {
            $this->assertSame($failure === 'audit' ? 'audit fixture failure' : $failure.' failure', $e->getMessage());
        }
        $this->assertTrue(SoftDeletingUser::whereKey($accounts->actor->id)->exists());
        $this->assertSame($failure !== null, DB::table('test_sessions')->exists());
        $row = DB::table('users')->find($accounts->target->id);
        if ($failure !== null) {
            $this->assertNotNull($row->removed_at);
            $this->assertSame(1, $row->active);
            $this->assertSame($failure === 'residual', $accounts->target->permissions()->exists());
            $this->assertFalse(DB::table('test_authority_audits')->exists());

            return;
        }
        $restore = $operation === UserOperation::Restore;
        if ($restore) {
            $this->assertNull($row->removed_at);
            $this->assertSame(0, $row->active);
        } else {
            $this->assertNull($row);
        }
        $this->assertSame(['roles' => [], 'direct_permissions' => []], AuditState::memberships($accounts->target));
        $audit = json_decode(DB::table('test_authority_audits')->sole()->payload, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('user.'.$operation->value, $audit['operation']);
        $this->assertSame(['account_state' => 'trashed'], $audit['before']);
        $this->assertSame(['account_state' => $restore ? 'present' : 'absent'], $audit['after']);
    }

    public function test_force_delete_propagates_foreign_key_restrictions(): void
    {
        $accounts = new TrashedAccounts;
        $accounts->restrictDeletion();
        try {
            app(AuthorizedUserMutation::class)->execute($accounts->actor, UserOperation::ForceDelete, $accounts->target, []);
            $this->fail('Expected an integrity constraint violation.');
        } catch (QueryException $e) {
            $this->assertSame('23000', (string) $e->getCode());
        }
        $this->assertSame($accounts->target->id, DB::table('test_orders')->value('user_id'));
        $this->assertTrue($accounts->target->fresh()->trashed());
        $this->assertTrue(DB::table('test_sessions')->exists());
        $this->assertFalse(DB::table('test_authority_audits')->exists());
    }

    public static function levels(): array
    {
        return [[40, 2], [30, 1]];
    }

    #[DataProvider('levels')]
    public function test_concurrent_audits_use_committed_previous_state(int $level, int $count): void
    {
        $actor = $this->actor();
        $role = Role::create(['name' => 'member', 'guard_name' => 'web', 'level' => 20]);
        $barrier = sys_get_temp_dir().'/lpm-audit-'.bin2hex(random_bytes(8));
        mkdir($barrier);
        $process = new Process([PHP_BINARY, __DIR__.'/../Fixtures/audit-worker.php', (string) $actor->id, (string) $role->id, (string) $level, $barrier], dirname(__DIR__, 2), timeout: 60);
        Event::listen(AuthorityAudit::class, function () use ($process, $barrier) {
            $process->start();
            $deadline = microtime(true) + 30;
            while (! is_file($barrier.'/ready')) {
                if (! $process->isRunning() || microtime(true) > $deadline) {
                    throw new \RuntimeException($process->getErrorOutput().$process->getOutput());
                }
                usleep(10000);
            }
            usleep(250000);
            $this->assertTrue($process->isRunning());
            $this->assertSame('', $process->getOutput());
        });
        try {
            app(RoleManagementService::class)->update($actor, $role, ['level' => 30]);
            $process->wait();
            $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
            $this->assertSame('committed', $process->getOutput());
            $events = DB::table('test_authority_audits')->orderBy('id')->pluck('payload')->map(fn ($value) => json_decode($value, true, flags: JSON_THROW_ON_ERROR));
            $this->assertCount($count, $events);
            $this->assertSame(20, $events[0]['before']['level']);
            $this->assertSame(30, $events[0]['after']['level']);
            if ($count === 2) {
                $this->assertSame(30, $events[1]['before']['level']);
                $this->assertSame(40, $events[1]['after']['level']);
                $this->assertNotSame($events[0]['correlationId'], $events[1]['correlationId']);
            }
            $this->assertSame($level, $role->fresh()->level);
        } finally {
            $process->stop();
            foreach (glob($barrier.'/*') as $file) {
                unlink($file);
            }
            rmdir($barrier);
        }
    }

    public function test_inspector_binds_the_database_and_keeps_one_catalog_read_for_twelve_tables(): void
    {
        DB::statement('CREATE TABLE test_sessions (id INT) ENGINE=InnoDB');
        config(['permission-manager.transaction_tables' => ['test_sessions']]);
        DB::enableQueryLog();
        $this->assertSame([], app(InfrastructureInspector::class)->inspect());
        $queries = DB::getQueryLog();
        $this->assertCount(2, $queries);
        $this->assertStringContainsString('information_schema.tables', strtolower($queries[0]['query']));
        $this->assertContains(DB::getDatabaseName(), $queries[0]['bindings']);
        $this->assertStringContainsString('lpm_write_locks', $queries[1]['query']);
    }

    public function test_inspector_distinguishes_the_active_schema_from_the_configured_database(): void
    {
        $inspector = app(InfrastructureInspector::class);
        $inspector->assertReady();
        $configured = DB::getDatabaseName();
        $this->assertMatchesRegularExpression('/^lpm_test_[a-f0-9]{16}$/D', $configured);
        $active = 'lpm_test_'.bin2hex(random_bytes(8));
        $exists = fn () => DB::scalar('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$active]);
        $this->assertSame(0, (int) $exists());
        DB::statement('CREATE DATABASE `'.$active.'`');
        try {
            DB::statement('CREATE TABLE test_sessions (id INT) ENGINE=MyISAM');
            config(['permission-manager.transaction_tables' => ['test_sessions']]);
            DB::statement('USE `'.$active.'`');
            $this->assertSame($active, DB::scalar('SELECT SCHEMA()'));
            $this->assertSame($configured, DB::getDatabaseName());
            $this->assertFalse(Schema::hasTable('users'));
            $this->assertContains('Missing table: users', $inspector->inspect());

            DB::statement('CREATE TABLE users (id INT) ENGINE=MyISAM');
            DB::statement('CREATE TABLE test_sessions (id INT) ENGINE=InnoDB');
            DB::statement('CREATE TABLE lpm_write_locks (id INT) ENGINE=InnoDB');
            DB::statement('CREATE VIEW roles AS SELECT 1 AS id');
            $this->assertTrue(Schema::hasTable('users'));
            $this->assertFalse(Schema::hasTable('roles'));
            DB::enableQueryLog();
            $errors = $inspector->inspect();
            $this->assertSame('InnoDB required: users', $errors[0]);
            $this->assertContains('Missing table: roles', $errors);
            $this->assertContains('InnoDB required: test_sessions', $errors);
            $this->assertSame('Missing coordination row.', end($errors));
            $queries = DB::getQueryLog();
            $this->assertSame($configured, $queries[0]['bindings'][0]);
            $this->assertSame($active, $queries[1]['bindings'][0]);
            $this->assertStringContainsString('lpm_write_locks', end($queries)['query']);
            if ((int) DB::scalar('SELECT @@lower_case_table_names') === 1) {
                $this->assertCount(3, $queries);
            }
        } finally {
            DB::statement('USE `'.$configured.'`');
            DB::statement('DROP DATABASE `'.$active.'`');
            $this->assertSame(0, (int) $exists());
        }
        $this->assertSame(['InnoDB required: test_sessions'], $inspector->inspect());
    }

    public function test_inspector_groups_metadata_before_the_lock_and_rechecks_engines_on_each_write(): void
    {
        DB::statement('CREATE TABLE test_sessions (id INT) ENGINE=InnoDB');
        config(['permission-manager.transaction_tables' => ['test_sessions', 'users']]);
        $writes = app(RbacWriteTransaction::class);
        DB::enableQueryLog();
        $this->assertSame(1, $writes->run(fn () => DB::transactionLevel()));
        $queries = DB::getQueryLog();
        $this->assertCount(3, $queries);
        $this->assertStringContainsString('information_schema.tables', strtolower($queries[0]['query']));
        $this->assertCount(13, $queries[0]['bindings']);
        $this->assertStringContainsString('lpm_write_locks', $queries[1]['query']);
        $this->assertStringContainsString('for update', strtolower($queries[2]['query']));

        DB::statement('ALTER TABLE test_sessions ENGINE=MyISAM');
        Schema::drop('test_authority_audits');
        DB::table('lpm_write_locks')->delete();
        try {
            $writes->run(fn () => $this->fail('Invalid infrastructure must prevent the callback.'));
            $this->fail('Expected invalid infrastructure.');
        } catch (\LogicException $exception) {
            $this->assertSame(0, $exception->getCode());
            $this->assertSame('InnoDB required: test_sessions Missing table: test_authority_audits Missing coordination row.', $exception->getMessage());
        }
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(0, DB::table('lpm_write_locks')->count());
    }

    public function test_inspector_matches_laravel_for_case_variants_of_tables_engines_and_views(): void
    {
        DB::statement('CREATE TABLE case_events (id INT) ENGINE=InnoDB');
        DB::statement('CREATE TABLE case_history (id INT) ENGINE=MyISAM');
        DB::statement('CREATE VIEW case_view AS SELECT 1 AS id');
        try {
            $names = ['case_events', 'Case_Events', 'case_history', 'CASE_HISTORY', 'Case_View'];
            config(['permission-manager.transaction_tables' => $names]);
            $expected = [];
            foreach ($names as $name) {
                if (! Schema::hasTable($name)) {
                    $expected[] = 'Missing table: '.$name;
                } elseif (DB::scalar('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [DB::getDatabaseName(), $name]) !== 'InnoDB') {
                    $expected[] = 'InnoDB required: '.$name;
                }
            }

            DB::enableQueryLog();
            $this->assertSame($expected, app(InfrastructureInspector::class)->inspect());
            $bindings = array_column(DB::getQueryLog(), 'bindings');
            $this->assertContains([DB::getDatabaseName(), 'Case_Events'], $bindings);
            $this->assertContains([DB::getDatabaseName(), 'CASE_HISTORY'], $bindings);

            if ((int) DB::scalar('SELECT @@lower_case_table_names') === 0) {
                $this->assertFalse(Schema::hasTable('Case_Events'));
                DB::statement('CREATE TABLE Case_Events (id INT) ENGINE=MyISAM');
                config(['permission-manager.transaction_tables' => ['case_events', 'Case_Events', 'CASE_EVENTS']]);
                $this->assertSame(
                    ['InnoDB required: Case_Events', 'Missing table: CASE_EVENTS'],
                    app(InfrastructureInspector::class)->inspect()
                );
            }
        } finally {
            DB::statement('DROP VIEW case_view');
        }
    }

    public function test_inspector_excludes_views_and_follows_server_identifier_comparisons(): void
    {
        $inspector = app(InfrastructureInspector::class);
        $inspector->assertReady();
        DB::statement('CREATE VIEW test_view AS SELECT 1 AS id');
        try {
            $name = "missing' OR 1=1 --";
            config(['permission-manager.transaction_tables' => ['test_view', 'USERS', $name]]);
            $errors = ['Missing table: test_view'];
            if (! Schema::hasTable('USERS')) {
                $errors[] = 'Missing table: USERS';
            }
            $errors[] = 'Missing table: '.$name;
            $this->assertSame($errors, $inspector->inspect());
        } finally {
            DB::statement('DROP VIEW test_view');
        }
    }

    public function test_inspector_uses_physical_names_on_a_prefixed_connection(): void
    {
        $inspector = app(InfrastructureInspector::class);
        $inspector->assertReady();
        config(['database.connections.prefixed' => array_replace(config('database.connections.lpm_mariadb'), [
            'driver' => DB::connection()->isMaria() ? 'mariadb' : 'mysql', 'prefix' => 'tenant_',
        ])]);
        DB::setDefaultConnection('prefixed');
        $this->assertSame(getenv('LPM_TEST_DATABASE'), DB::scalar('SELECT DATABASE()'));
        DB::statement('CREATE TABLE tenant_users (id INT) ENGINE=MyISAM');
        DB::statement('CREATE TABLE tenant_lpm_write_locks (id INT) ENGINE=InnoDB');
        $errors = $inspector->inspect();
        $this->assertSame('InnoDB required: users', $errors[0]);
        $this->assertContains('Missing table: roles', $errors);
        $this->assertContains('Missing table: test_authority_audits', $errors);
        $this->assertSame('Missing coordination row.', end($errors));
        DB::setDefaultConnection('lpm_mariadb');
        $this->assertSame([], $inspector->inspect());
    }

    public function test_ownership_journal_is_innodb_even_with_myisam_default(): void
    {
        $this->migration()->down();
        DB::statement('SET SESSION default_storage_engine=MyISAM');
        try {
            $this->migration()->up();
        } finally {
            DB::statement('SET SESSION default_storage_engine=InnoDB');
        }
        $this->assertSame([], app(InfrastructureInspector::class)->inspect());
    }

    public function test_partial_ddl_is_diagnosed_without_automatic_repair(): void
    {
        $this->migration()->down();
        $role = \Spatie\Permission\Models\Role::create(['name' => 'existing', 'guard_name' => 'web']);
        $interrupted = false;
        DB::listen(function (QueryExecuted $query) use (&$interrupted) {
            if (! $interrupted && str_contains($query->sql, 'alter table `permissions` add `description`')) {
                $interrupted = true;
                throw new \RuntimeException('simulated DDL interruption');
            }
        });
        try {
            $this->migration()->up();
            $this->fail('Expected interrupted migration');
        } catch (\RuntimeException $e) {
            $this->assertSame('simulated DDL interruption', $e->getMessage());
        }
        $this->assertTrue(Schema::hasColumn('permissions', 'description'));
        $this->assertFalse(DB::table('lpm_schema_columns')->where('table_name', 'permissions')->exists());
        $this->assertNotEmpty(app(InfrastructureInspector::class)->inspect());
        try {
            $this->migration()->up();
            $this->fail('Expected collision');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('collision', $e->getMessage());
        }
        $this->assertSame('existing', $role->fresh()->name);
        // Fixture-only manual recovery: all three columns were proven absent before this run.
        // Never infer ownership of an unjournaled column in a real application.
        Schema::table('roles', fn (Blueprint $t) => $t->dropColumn(['description', 'level']));
        Schema::table('permissions', fn (Blueprint $t) => $t->dropColumn('description'));
        Schema::drop('lpm_schema_columns');
        $this->migration()->up();
        $this->assertSame([], app(InfrastructureInspector::class)->inspect());
        $this->migration()->down();
        $this->assertSame('existing', $role->fresh()->name);
    }
}
