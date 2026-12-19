<?php

use Ahinest\LaravelPermissionManager\Contracts\AdministrativeIdentity;
use Ahinest\LaravelPermissionManager\Contracts\TransactionalAuditStore;
use Ahinest\LaravelPermissionManager\Contracts\UserAccountWriter;
use Ahinest\LaravelPermissionManager\Data\UserOperation;
use Ahinest\LaravelPermissionManager\Events\AuthorityAudit;
use Ahinest\LaravelPermissionManager\Events\UserAuthorityChanged;
use Ahinest\LaravelPermissionManager\Models\DelegationPolicy;
use Ahinest\LaravelPermissionManager\Models\Role;
use Ahinest\LaravelPermissionManager\Services\AuthorizedUserMutation;
use Ahinest\LaravelPermissionManager\Support\AuditState;
use Ahinest\LaravelPermissionManager\Support\UnrestrictedAdministrativeIdentity;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\AccountWriter;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\RecordingAuditStore;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\RevokingAccountWriter;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\SoftDeletingUser;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    Schema::table('users', fn (Blueprint $table) => $table->softDeletes(SoftDeletingUser::DELETED_AT));
    Schema::create('test_authority_audits', function (Blueprint $table) {
        $table->id();
        $table->text('payload');
    });
    app()->instance(TransactionalAuditStore::class, new RecordingAuditStore);
    app()->bind(UserAccountWriter::class, AccountWriter::class);
    config(['permission-manager.audit.required' => true]);
    $this->mutations = app(AuthorizedUserMutation::class);
    $this->role = Role::create(['name' => 'member', 'guard_name' => 'web', 'level' => 5]);
    $this->permission = Permission::create(['name' => 'read', 'guard_name' => 'web']);
    $this->before = ['roles' => [$this->role->id], 'direct_permissions' => [$this->permission->id]];
    $this->empty = ['roles' => [], 'direct_permissions' => []];
});

/** Prepara un operador con entrada exclusiva de eliminación y alcance sobre la cuenta. */
function deletionAccounts(string $model = SoftDeletingUser::class): array
{
    config([
        'permission-manager.user_model' => $model,
        'auth.providers.users.model' => $model,
        'permission-manager.abilities' => ['users.delete' => ['delete']],
    ]);
    $policy = DelegationPolicy::create(['name' => 'Scope', 'slug' => 'scope', 'active' => true]);
    $policy->permissions()->attach(Permission::findByName('read'));
    $actor = $model::create(['name' => 'Operator']);
    $actor->assignRole(Role::create(['name' => 'operator', 'guard_name' => 'web', 'level' => 2, 'delegation_policy_id' => $policy->id]));
    $actor->givePermissionTo(Permission::create(['name' => 'delete', 'guard_name' => 'web']));
    $target = $model::create(['name' => 'Target']);
    $target->assignRole('member')->givePermissionTo('read');

    return [$actor, $target];
}

it('preserves the default Spatie deletion behavior even with a client flag', function (string $model) {
    [$actor, $target] = deletionAccounts($model);
    expect(config('permission-manager.accounts.detach_authority_on_delete'))->toBeFalse();
    $this->mutations->execute($actor, UserOperation::Delete, $target, ['detach_authority_on_delete' => true]);
    $soft = $model === SoftDeletingUser::class;
    expect($model::find($target->id))->toBeNull()
        ->and(AuditState::memberships($target))->toBe($soft ? $this->before : $this->empty)
        ->and(DB::table('test_authority_audits')->count())->toBe($soft ? 0 : 1);
})->with(['soft' => [SoftDeletingUser::class], 'physical' => [User::class]]);

it('denies deletion before touching memberships when authority is insufficient', function (string $reason) {
    [$actor, $target] = deletionAccounts();
    config(['permission-manager.accounts.detach_authority_on_delete' => true]);
    match ($reason) {
        'entry' => config(['permission-manager.abilities' => []]),
        'hierarchy' => $this->role->update(['level' => 2]),
        'scope' => DelegationPolicy::query()->update(['active' => false]),
        'sensitive' => config(['permission-manager.sensitive_role_names' => ['member']]),
        'identity' => app()->instance(AdministrativeIdentity::class, new class extends UnrestrictedAdministrativeIdentity
        {
            public function assertRoles(Model $actor, ?Model $target, array $final): void
            {
                if ($final === []) {
                    throw new AuthorizationException;
                }
            }
        }),
    };
    SoftDeletingUser::deleting(fn () => throw new LogicException('Unexpected deletion.'));
    expect(fn () => $this->mutations->execute($actor, UserOperation::Delete, $target, []))
        ->toThrow(AuthorizationException::class);
    expect(AuditState::memberships($target->fresh()))->toBe($this->before)
        ->and(DB::table('test_authority_audits')->count())->toBe(0);
})->with(['entry', 'hierarchy', 'scope', 'sensitive', 'identity']);

it('rejects grants during deletion even for an administrator', function (string $relation) {
    [$actor, $target] = deletionAccounts();
    config(['permission-manager.accounts.detach_authority_on_delete' => true]);
    $admin = Role::create(['name' => 'admin', 'guard_name' => 'web', 'level' => 1]);
    $actor->assignRole($admin);
    $grant = $relation === 'roles' ? [$admin->id] : [Permission::findByName('delete')->id];
    expect(fn () => $this->mutations->execute($actor, UserOperation::Delete, $target, [], ...[$relation => $grant]))
        ->toThrow(ValidationException::class);
    expect($target->fresh()->trashed())->toBeFalse()
        ->and(AuditState::memberships($target))->toBe($this->before);
})->with(['roles', 'permissions']);

it('rolls back deletion and detach of the last eligible administrator', function () {
    [$actor] = deletionAccounts();
    config(['permission-manager.accounts.detach_authority_on_delete' => true]);
    $actor->assignRole(Role::create(['name' => 'admin', 'guard_name' => 'web', 'level' => 1]));
    $before = AuditState::memberships($actor);
    expect(fn () => $this->mutations->execute($actor, UserOperation::Delete, $actor, []))
        ->toThrow(ValidationException::class, 'Cannot remove the last eligible global administrator.');
    expect($actor->fresh()->trashed())->toBeFalse()
        ->and(AuditState::memberships($actor))->toBe($before);
});

it('requires a persisted deletion even if the writer changes the in-memory model', function (string $model) {
    [$actor, $target] = deletionAccounts($model);
    config(['permission-manager.accounts.detach_authority_on_delete' => true]);
    app()->instance(UserAccountWriter::class, new class implements UserAccountWriter
    {
        public function persist(Model $target, UserOperation $operation, array $attributes): void
        {
            $target->exists = false;
            $target->removed_at = now();
        }
    });
    expect(fn () => $this->mutations->execute($actor, UserOperation::Delete, $target, []))
        ->toThrow(LogicException::class, 'Account adapter must persist the deletion.');
    expect($model::find($target->id))->not->toBeNull()
        ->and(AuditState::memberships($target))->toBe($this->before)
        ->and(DB::table('test_authority_audits')->count())->toBe(0);
})->with(['soft' => [SoftDeletingUser::class], 'physical' => [User::class]]);

it('distinguishes a host scope hiding the target from an actual soft deletion', function () {
    [$actor, $target] = deletionAccounts();
    config(['permission-manager.accounts.detach_authority_on_delete' => true]);
    SoftDeletingUser::addGlobalScope('visible', fn ($query) => $query->where('name', '!=', 'Hidden'));
    app()->instance(UserAccountWriter::class, new class implements UserAccountWriter
    {
        public function persist(Model $target, UserOperation $operation, array $attributes): void
        {
            $target->update(['name' => 'Hidden']);
        }
    });
    expect(fn () => $this->mutations->execute($actor, UserOperation::Delete, $target, []))
        ->toThrow(LogicException::class, 'Account adapter must persist the deletion.');
    expect($target->fresh()->name)->toBe('Target')
        ->and(AuditState::memberships($target))->toBe($this->before);
});

it('keeps explicit assignments and preserves omitted relationships outside Delete', function () {
    [$actor] = deletionAccounts();
    Schema::table('users', fn (Blueprint $table) => $table->boolean('active')->default(true));
    config(['permission-manager.accounts.detach_authority_on_delete' => true]);
    $actor->assignRole(Role::create(['name' => 'admin', 'guard_name' => 'web', 'level' => 1]));
    $target = $this->mutations->execute($actor, UserOperation::Create, null, ['name' => 'Created'], [$this->role->id], [$this->permission->id]);
    expect(AuditState::memberships($target))->toBe($this->before);
    foreach ([UserOperation::Update, UserOperation::Suspend, UserOperation::Reactivate] as $operation) {
        $target = $this->mutations->execute($actor, $operation, $target, []);
        expect(AuditState::memberships($target))->toBe($this->before);
    }
});

it('rejects memberships left by a misbehaving model observer', function (string $relation) {
    [$actor, $target] = deletionAccounts();
    config(['permission-manager.accounts.detach_authority_on_delete' => true]);
    SoftDeletingUser::deleted(function ($user) use ($relation) {
        $relation === 'roles' ? $user->assignRole('operator') : $user->givePermissionTo('delete');
    });
    expect(fn () => $this->mutations->execute($actor, UserOperation::Delete, $target, []))
        ->toThrow(LogicException::class, 'Deleted account must have no roles or direct permissions.');
    expect($target->fresh()->trashed())->toBeFalse()
        ->and(AuditState::memberships($target))->toBe($this->before);
})->with(['roles', 'permissions']);

it('rolls back the account, revocation, memberships and audit on synchronous failure', function (string $failure) {
    [$actor, $target] = deletionAccounts();
    config(['permission-manager.accounts.detach_authority_on_delete' => true, 'permission-manager.transaction_tables' => ['test_sessions']]);
    Schema::create('test_sessions', fn (Blueprint $table) => $table->unsignedBigInteger('user_id'));
    DB::table('test_sessions')->insert(['user_id' => $target->id]);
    app()->instance(UserAccountWriter::class, new RevokingAccountWriter($failure === 'writer'));
    if ($failure === 'audit') {
        app(TransactionalAuditStore::class)->fail = true;
    } elseif ($failure === 'listener') {
        Event::listen(UserAuthorityChanged::class, fn () => throw new RuntimeException('listener failure'));
    }
    expect(fn () => $this->mutations->execute($actor, UserOperation::Delete, $target, []))
        ->toThrow(RuntimeException::class, $failure === 'audit' ? 'audit fixture failure' : $failure.' failure');
    expect($target->fresh()->trashed())->toBeFalse()
        ->and(AuditState::memberships($target))->toBe($this->before)
        ->and(DB::table('test_sessions')->value('user_id'))->toBe($target->id)
        ->and(DB::table('test_authority_audits')->count())->toBe(0);
})->with(['writer', 'audit', 'listener']);

it('notifies deletion without inventing a change for an account with no authority', function () {
    [$actor] = deletionAccounts();
    config(['permission-manager.accounts.detach_authority_on_delete' => true]);
    $target = SoftDeletingUser::create(['name' => 'Unassigned']);
    Event::fake([AuthorityAudit::class, UserAuthorityChanged::class]);
    $this->mutations->execute($actor, UserOperation::Delete, $target, []);
    Event::assertNotDispatched(AuthorityAudit::class);
    Event::assertDispatched(UserAuthorityChanged::class, fn ($event) => $event->audit === null && $event->accountChanged && $event->correlationId !== null);
    expect($target->fresh()->trashed())->toBeTrue();
    expect(fn () => $this->mutations->execute($actor, UserOperation::Delete, $target, []))->toThrow(AuthorizationException::class);
});

it('withdraws only the deleted account authority before the writer with users.delete alone', function (string $model) {
    [$actor, $target] = deletionAccounts($model);
    config(['permission-manager.accounts.detach_authority_on_delete' => true]);
    $other = $model::create(['name' => 'Other']);
    $other->assignRole($this->role)->givePermissionTo($this->permission);
    $prior = json_encode(['operation' => 'user.create'], JSON_THROW_ON_ERROR);
    DB::table('test_authority_audits')->insert(['payload' => $prior]);
    $model::deleting(function (Model $user) {
        expect(DB::transactionLevel())->toBe(1)
            ->and(AuditState::memberships($user))->toBe($this->empty);
    });
    $events = [];
    Event::listen([AuthorityAudit::class, UserAuthorityChanged::class], function ($event) use (&$events) {
        expect(DB::transactionLevel())->toBe(1);
        $events[] = $event;
    });
    $result = $this->mutations->execute($actor, UserOperation::Delete, $target, []);
    expect($model::find($target->id))->toBeNull()
        ->and($model === SoftDeletingUser::class ? $result->fresh()->trashed() : ! $result->exists)->toBeTrue()
        ->and(AuditState::memberships($target))->toBe($this->empty)
        ->and(AuditState::memberships($other))->toBe($this->before)
        ->and($events)->toHaveCount(2);
    [$audit, $notification] = $events;
    expect($audit)->toBeInstanceOf(AuthorityAudit::class)
        ->and($audit->operation)->toBe('user.delete')
        ->and($audit->before)->toBe($this->before)
        ->and($audit->after)->toBe($this->empty)
        ->and($audit->changes['roles']['removed'])->toBe([$this->role->id])
        ->and($audit->changes['direct_permissions']['removed'])->toBe([$this->permission->id])
        ->and($notification)->toBeInstanceOf(UserAuthorityChanged::class)
        ->and($notification->actorId)->toBe($actor->id)
        ->and($notification->targetId)->toBe($target->id)
        ->and($notification->operation)->toBe('delete')
        ->and($notification->accountChanged)->toBeTrue()
        ->and($notification->audit)->toBe($audit)
        ->and($notification->correlationId)->toBe($audit->correlationId)
        ->and(DB::table('test_authority_audits')->orderBy('id')->pluck('payload')->all())
        ->toBe([$prior, json_encode($audit, JSON_THROW_ON_ERROR)]);
})->with(['soft' => [SoftDeletingUser::class], 'physical' => [User::class]]);
