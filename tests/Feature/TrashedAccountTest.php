<?php

use Ahinest\LaravelPermissionManager\Contracts\AdministrativeIdentity;
use Ahinest\LaravelPermissionManager\Contracts\TransactionalAuditStore;
use Ahinest\LaravelPermissionManager\Contracts\UserAccountWriter;
use Ahinest\LaravelPermissionManager\Data\UserOperation;
use Ahinest\LaravelPermissionManager\Events\AuthorityAudit;
use Ahinest\LaravelPermissionManager\Events\UserAuthorityChanged;
use Ahinest\LaravelPermissionManager\Services\AuthorityQueryService;
use Ahinest\LaravelPermissionManager\Services\AuthorizedUserMutation;
use Ahinest\LaravelPermissionManager\Support\AuditState;
use Ahinest\LaravelPermissionManager\Support\UnrestrictedAdministrativeIdentity;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\RevokingAccountWriter;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\SoftDeletingUser;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\TrashedAccounts;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    Schema::create('test_authority_audits', function (Blueprint $table) {
        $table->id();
        $table->text('payload');
    });
    $this->defaults = (require __DIR__.'/../../config/permission-manager.php')['accounts'];
    $this->accounts = new TrashedAccounts;
    $this->actor = $this->accounts->actor;
    $this->target = $this->accounts->target;
    $this->queries = app(AuthorityQueryService::class);
    $this->mutations = app(AuthorizedUserMutation::class);
});

dataset('trashed operations', [UserOperation::Restore, UserOperation::ForceDelete]);

it('keeps new abilities out of default capabilities and never calls a legacy writer', function (UserOperation $operation) {
    expect($this->defaults['detach_authority_on_delete'])->toBeFalse()
        ->and($this->defaults['manage_trashed'])->toBeFalse();
    config(['permission-manager.accounts' => $this->defaults]);
    $before = $this->queries->capabilities($this->actor);
    expect(array_intersect(['users.trashed.view', 'users.restore', 'users.force-delete'], array_keys($before)))->toBe([]);
    expect(fn () => $this->mutations->execute($this->actor, $operation, $this->target, []))->toThrow(AuthorizationException::class);
    config(['permission-manager.accounts' => ['detach_authority_on_delete' => true]]);
    expect($this->queries->capabilities($this->actor))->toBe($before);
    expect(fn () => $this->mutations->execute($this->actor, $operation, $this->target, []))->toThrow(AuthorizationException::class);
    expect(DB::table('test_sessions')->count())->toBe(1);
})->with('trashed operations');

it('requires both options and a SoftDeletes model', function (string $reason) {
    if ($reason === 'model') {
        config(['permission-manager.user_model' => User::class, 'auth.providers.users.model' => User::class]);
        $this->actor = User::create(['name' => 'Admin']);
        $this->actor->assignRole($this->accounts->admin);
        $this->target = User::create(['name' => 'Target']);
    } else {
        config(['permission-manager.accounts.detach_authority_on_delete' => false]);
    }
    expect($this->queries->capabilities($this->actor)['users.restore'])->toBeFalse();
    expect(fn () => $this->mutations->execute($this->actor, UserOperation::Restore, $this->target, []))->toThrow(AuthorizationException::class);
})->with(['model', 'policy']);

it('requires a current eligible administrator with the exact explicit permission', function (string $reason) {
    $this->actor->load('roles.permissions', 'permissions');
    match ($reason) {
        'ordinary' => $this->actor->givePermissionTo('trash.restore')->removeRole($this->accounts->admin),
        'suspended' => SoftDeletingUser::whereKey($this->actor->id)->update(['active' => false]),
        'deleted' => $this->actor->fresh()->delete(),
        'revoked' => $this->accounts->admin->revokePermissionTo('trash.restore'),
        'unconfigured' => config(['permission-manager.abilities' => []]),
        'wrong case' => config(['permission-manager.abilities' => ['users.restore' => ['Trash.restore']]]),
        'wrong guard' => $this->actor->permissions()->attach(Permission::create(['name' => 'foreign', 'guard_name' => 'api'])),
        'host' => app()->instance(AdministrativeIdentity::class, new class extends UnrestrictedAdministrativeIdentity
        {
            public function allowsGlobalAdministration(Model $actor): bool
            {
                return false;
            }
        }),
    };
    if ($reason === 'wrong guard') {
        config(['permission-manager.abilities' => ['users.restore' => ['foreign']]]);
    }
    expect(fn () => $this->mutations->execute($this->actor, UserOperation::Restore, $this->target, []))->toThrow(AuthorizationException::class);
    expect($this->target->fresh()->trashed())->toBeTrue()
        ->and(DB::table('test_sessions')->count())->toBe(1)
        ->and(DB::table('test_authority_audits')->count())->toBe(0);
})->with(['ordinary', 'suspended', 'deleted', 'revoked', 'unconfigured', 'wrong case', 'wrong guard', 'host']);

it('separates view, restore and purge from ordinary authority and from each other', function () {
    expect(fn () => $this->queries->userAuthority($this->actor, $this->target))->toThrow(AuthorizationException::class);
    $this->actor->revokePermissionTo('trash.purge');
    $abilities = $this->queries->capabilities($this->actor);
    expect($abilities['users.trashed.view'])->toBeTrue()
        ->and($abilities['users.restore'])->toBeTrue()
        ->and($abilities['users.force-delete'])->toBeFalse()
        ->and($abilities['users.delete'])->toBeTrue()
        ->and($this->queries->trashedUserCapabilities($this->actor, $this->target))
        ->toBe(['can_restore' => true, 'can_force_delete' => false]);
    expect(fn () => $this->mutations->execute($this->actor, UserOperation::ForceDelete, $this->target, []))->toThrow(AuthorizationException::class);
    $this->accounts->admin->revokePermissionTo('trash.view');
    expect(fn () => $this->queries->trashedUserCapabilities($this->actor, $this->target))->toThrow(AuthorizationException::class);
    expect($this->mutations->execute($this->actor, UserOperation::Restore, $this->target, [])->trashed())->toBeFalse();
});

it('resolves only existing in-scope deleted accounts without residual assignments', function (string $reason, UserOperation $operation) {
    $this->target->load('roles', 'permissions');
    match ($reason) {
        'active' => $this->target->fresh()->restore(),
        'missing' => $this->target->fresh()->forceDelete(),
        'scope' => SoftDeletingUser::addGlobalScope('visible', fn ($query) => $query->where('name', 'Admin')),
        'role' => $this->target->fresh()->assignRole($this->accounts->admin),
        'direct' => $this->target->fresh()->givePermissionTo('trash.view'),
        'model' => $this->target = User::findOrFail($this->target->id),
    };
    expect(fn () => $this->queries->trashedUserCapabilities($this->actor, $this->target))->toThrow(AuthorizationException::class);
    expect(fn () => $this->mutations->execute($this->actor, $operation, $this->target, []))->toThrow(AuthorizationException::class);
    expect(DB::table('test_sessions')->count())->toBe(1);
})->with(['active', 'missing', 'scope', 'role', 'direct', 'model'])->with('trashed operations');

it('honours host account reservations even for administrators', function (string $hook) {
    app()->instance(AdministrativeIdentity::class, new class($hook) extends UnrestrictedAdministrativeIdentity
    {
        public function __construct(private string $hook) {}

        public function assertAccountControl(Model $actor, Model $target): void
        {
            if ($this->hook === 'control') {
                throw new AuthorizationException('Reserved.');
            }
        }

        public function assertAccountMutation(Model $actor, ?Model $target, UserOperation $operation, array $attributes): void
        {
            if ($operation === UserOperation::ForceDelete && $target->trashed()) {
                throw new AuthorizationException('Reserved.');
            }
        }
    });
    if ($hook === 'mutation') {
        expect($this->queries->trashedUserCapabilities($this->actor, $this->target))->toBe(['can_restore' => true, 'can_force_delete' => false]);
    }
    expect(fn () => $this->mutations->execute($this->actor, UserOperation::ForceDelete, $this->target, []))
        ->toThrow(AuthorizationException::class, 'Reserved.');
    expect($this->target->fresh()->trashed())->toBeTrue();
})->with(['control', 'mutation']);

it('rejects explicit assignment arguments including empty lists', function (string $key, array $ids, UserOperation $operation) {
    expect(fn () => $this->mutations->execute($this->actor, $operation, $this->target, [], ...[$key => $ids]))
        ->toThrow(ValidationException::class);
    expect($this->target->fresh()->trashed())->toBeTrue();
})->with([['roles', []], ['permissions', []], ['roles', [1]], ['permissions', [1]]])->with('trashed operations');

it('requires durable auditing even when ordinary auditing is optional', function (UserOperation $operation) {
    app()->forgetInstance(TransactionalAuditStore::class);
    expect($this->queries->trashedUserCapabilities($this->actor, $this->target))->toBe(['can_restore' => false, 'can_force_delete' => false]);
    expect(fn () => $this->mutations->execute($this->actor, $operation, $this->target, []))->toThrow(LogicException::class, 'TransactionalAuditStore');
    expect(DB::table('test_sessions')->count())->toBe(1);
})->with('trashed operations');

it('rejects an incomplete writer even if it fakes the in-memory state', function (UserOperation $operation) {
    app()->instance(UserAccountWriter::class, new class implements UserAccountWriter
    {
        public function persist(Model $target, UserOperation $operation, array $attributes): void
        {
            $target->removed_at = null;
            $target->exists = $operation === UserOperation::Restore;
        }
    });
    expect(fn () => $this->mutations->execute($this->actor, $operation, $this->target, []))
        ->toThrow(LogicException::class, 'persist the requested lifecycle transition');
    expect($this->target->fresh()->trashed())->toBeTrue();
})->with('trashed operations');

it('rejects authority added by a model observer during the transition', function (UserOperation $operation) {
    $listener = fn ($user) => $user->permissions()->attach(Permission::findByName('trash.view'));
    if ($operation === UserOperation::Restore) {
        SoftDeletingUser::restored($listener);
    } else {
        SoftDeletingUser::forceDeleted($listener);
    }
    expect(fn () => $this->mutations->execute($this->actor, $operation, $this->target, []))
        ->toThrow(LogicException::class, 'have no assignments');
    expect($this->target->fresh()->trashed())->toBeTrue()->and($this->target->permissions()->exists())->toBeFalse();
})->with('trashed operations');

it('preserves the last eligible administrator if host state changes', function () {
    SoftDeletingUser::restored(fn () => SoftDeletingUser::whereKey($this->actor->id)->update(['active' => false]));
    expect(fn () => $this->mutations->execute($this->actor, UserOperation::Restore, $this->target, []))->toThrow(ValidationException::class);
    expect($this->actor->fresh()->active)->toBe(1)->and($this->target->fresh()->trashed())->toBeTrue();
});

it('propagates foreign key violations without deleting host records', function () {
    $this->accounts->restrictDeletion();
    expect(fn () => $this->mutations->execute($this->actor, UserOperation::ForceDelete, $this->target, []))->toThrow(QueryException::class);
    expect(DB::table('test_orders')->value('user_id'))->toBe($this->target->id)
        ->and(DB::table('test_sessions')->count())->toBe(1)
        ->and($this->target->fresh()->trashed())->toBeTrue();
});

it('persists and correlates only the actual lifecycle transition', function (UserOperation $operation) {
    $other = SoftDeletingUser::create(['name' => 'Other']);
    $other->givePermissionTo('trash.view');
    $before = AuditState::memberships($other);
    $events = [];
    Event::listen([AuthorityAudit::class, UserAuthorityChanged::class], function ($event) use (&$events) {
        expect(DB::transactionLevel())->toBe(1);
        $events[] = $event;
    });
    $result = $this->mutations->execute($this->actor, $operation, $this->target, ['password' => 'not-in-audit']);
    $restore = $operation === UserOperation::Restore;
    expect(SoftDeletingUser::withTrashed()->whereKey($this->target->id)->exists())->toBe($restore)
        ->and($result->exists)->toBe($restore)
        ->and(AuditState::memberships($result))->toBe(['roles' => [], 'direct_permissions' => []])
        ->and(AuditState::memberships($other))->toBe($before)
        ->and(DB::table('test_sessions')->count())->toBe(0)
        ->and($events)->toHaveCount(2);
    if ($restore) {
        expect($result->trashed())->toBeFalse()->and($result->active)->toBe(0);
    }
    [$audit, $notification] = $events;
    $payload = DB::table('test_authority_audits')->sole()->payload;
    $state = $restore ? 'present' : 'absent';
    expect($payload)->toBe(json_encode($audit, JSON_THROW_ON_ERROR))->not->toContain('Private target', 'not-in-audit')
        ->and($audit->operation)->toBe('user.'.$operation->value)
        ->and($audit->resourceId)->toBe($this->target->id)
        ->and($audit->before)->toBe(['account_state' => 'trashed'])
        ->and($audit->after)->toBe(['account_state' => $state])
        ->and($audit->changes)->toBe(['account_state' => ['before' => 'trashed', 'after' => $state]])
        ->and($notification->operation)->toBe($operation->value)
        ->and($notification->accountChanged)->toBeTrue()
        ->and($notification->correlationId)->toBe($audit->correlationId)
        ->and($notification->audit)->toBe($audit);
})->with('trashed operations');

it('rolls back the transition, session revocation and evidence together', function (string $failure, UserOperation $operation) {
    app()->instance(UserAccountWriter::class, new RevokingAccountWriter($failure === 'writer'));
    $this->accounts->store->fail = $failure === 'audit';
    if ($failure === 'listener') {
        Event::listen(UserAuthorityChanged::class, fn () => throw new RuntimeException('listener failure'));
    }
    expect(fn () => $this->mutations->execute($this->actor, $operation, $this->target, []))
        ->toThrow(RuntimeException::class, $failure === 'audit' ? 'audit fixture failure' : $failure.' failure');
    expect($this->target->fresh()->trashed())->toBeTrue()
        ->and($this->target->fresh()->active)->toBe(1)
        ->and(DB::table('test_sessions')->value('user_id'))->toBe($this->target->id)
        ->and(DB::table('test_authority_audits')->count())->toBe(0);
})->with(['writer', 'audit', 'listener'])->with('trashed operations');
