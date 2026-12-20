<?php

use Ahinest\LaravelPermissionManager\Contracts\TransactionalAuditStore;
use Ahinest\LaravelPermissionManager\Services\InfrastructureInspector;
use Ahinest\LaravelPermissionManager\Services\RbacWriteTransaction;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\RecordingAuditStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('reads the SQLite catalog and coordination row once per inspection including host and audit tables', function () {
    Schema::create('test_sessions', fn ($table) => $table->id());
    Schema::create('test_authority_audits', fn ($table) => $table->id());
    app()->instance(TransactionalAuditStore::class, new RecordingAuditStore);
    config(['permission-manager.transaction_tables' => ['test_sessions', 'users']]);
    $inspector = app(InfrastructureInspector::class);

    DB::enableQueryLog();
    for ($attempt = 0; $attempt < 2; $attempt++) {
        DB::flushQueryLog();
        expect($inspector->inspect())->toBe([]);
        $queries = DB::getQueryLog();
        expect($queries)->toHaveCount(2)
            ->and($queries[0]['query'])->toContain('sqlite_master')
            ->and($queries[0]['bindings'])->toHaveCount(12)->toContain('test_sessions', 'test_authority_audits')
            ->and($queries[1]['query'])->toContain('lpm_write_locks');
    }
});

it('keeps the Laravel schema connection when read and write PDOs differ', function () {
    $reader = new PDO('sqlite::memory:');
    $reader->exec('CREATE TABLE lpm_write_locks (id INTEGER)');
    DB::connection()->setReadPdo($reader);
    $rolesExist = Schema::hasTable('roles');
    $errors = app(InfrastructureInspector::class)->inspect();
    expect(in_array('Missing table: roles', $errors, true))->toBe(! $rolesExist)
        ->and($errors)->toContain('Missing coordination row.');
});

it('rechecks Spatie names, views and the coordination row in diagnostic order', function () {
    $inspector = app(InfrastructureInspector::class);
    $inspector->assertReady();
    config(['permission.table_names.roles' => 'custom_roles', 'permission-manager.transaction_tables' => ['sessions', 'sessions']]);
    DB::statement('CREATE VIEW custom_roles AS SELECT * FROM roles');
    DB::table('lpm_write_locks')->delete();
    $errors = ['Missing table: custom_roles', 'Missing table: sessions', 'Missing coordination row.'];
    expect($inspector->inspect())->toBe($errors);
    try {
        $inspector->assertReady();
        $this->fail('Expected invalid infrastructure.');
    } catch (LogicException $exception) {
        expect($exception->getMessage())->toBe(implode(' ', $errors))->and($exception->getCode())->toBe(0);
    }
    $this->artisan('permission-manager:check')->assertExitCode(1);
    Schema::drop('lpm_write_locks');
    DB::statement('CREATE VIEW lpm_write_locks AS SELECT 1 AS id');
    expect($inspector->inspect())->toBe(['Missing table: custom_roles', 'Missing table: lpm_write_locks', 'Missing table: sessions']);
});

it('resolves each active connection, prefix and qualified SQLite schema independently', function () {
    $inspector = app(InfrastructureInspector::class);
    $inspector->assertReady();
    config(['database.connections.other' => config('database.connections.testing')]);
    DB::setDefaultConnection('other');
    expect($inspector->inspect())->toContain('Missing table: users', 'Missing table: lpm_write_locks');
    DB::setDefaultConnection('testing');
    DB::connection()->setTablePrefix('tenant_');
    Schema::create('users', fn ($table) => $table->id());
    expect($inspector->inspect())->toContain('Missing table: roles')->not->toContain('Missing table: users');
    DB::connection()->setTablePrefix('');
    DB::statement("ATTACH DATABASE ':memory:' AS aux");
    DB::statement('CREATE TABLE aux.sessions (id INTEGER)');
    config(['permission-manager.transaction_tables' => ['aux.sessions', 'main.sessions']]);
    expect($inspector->inspect())->toBe(['Missing table: main.sessions']);
    config(['permission-manager.transaction_tables' => ['aux.main.sessions']]);
    expect(fn () => $inspector->inspect())->toThrow(InvalidArgumentException::class);
});

it('binds physical names and requires exact SQLite catalog matches', function () {
    $name = "missing' OR 1=1 --";
    config(['permission-manager.transaction_tables' => [$name, 'USERS']]);
    DB::enableQueryLog();
    expect(app(InfrastructureInspector::class)->inspect())->toBe(['Missing table: '.$name, 'Missing table: USERS']);
    $query = DB::getQueryLog()[0];
    expect($query['bindings'])->toContain($name)->and($query['query'])->not->toContain($name);
});

it('checks mandatory auditing before Spatie configuration and metadata', function () {
    config(['permission-manager.audit.required' => true, 'permission.teams' => true]);
    $inspector = app(InfrastructureInspector::class);
    DB::enableQueryLog();
    expect(fn () => $inspector->assertReady())->toThrow(LogicException::class, 'Mandatory authority auditing requires a TransactionalAuditStore binding.');
    config(['permission-manager.audit.required' => false]);
    expect(fn () => $inspector->assertReady())->toThrow(LogicException::class, 'An explicit single RBAC guard without teams, wildcard or Passport client credentials is required.')
        ->and(DB::getQueryLog())->toBe([]);
});

it('rolls back a failing inspection under the SQLite writer lock and checks again', function () {
    $inspector = app(InfrastructureInspector::class);
    $writes = app(RbacWriteTransaction::class);
    expect(fn () => $writes->run(function () use ($inspector) {
        DB::table('lpm_write_locks')->delete();
        $inspector->assertReady();
    }))->toThrow(LogicException::class, 'Missing coordination row.');
    expect($writes->run(fn () => $inspector->inspect()))->toBe([]);
});
