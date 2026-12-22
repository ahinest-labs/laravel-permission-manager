<?php

use Ahinest\LaravelPermissionManager\Authorization\RbacMutationAuthorization;
use Ahinest\LaravelPermissionManager\Contracts\AdministrativeIdentity;
use Ahinest\LaravelPermissionManager\Models\DelegationPolicy;
use Ahinest\LaravelPermissionManager\Models\Role;
use Ahinest\LaravelPermissionManager\Services\AuthorityQueryService;
use Ahinest\LaravelPermissionManager\Services\DelegationPolicyService;
use Ahinest\LaravelPermissionManager\Services\PermissionDelegationService;
use Ahinest\LaravelPermissionManager\Services\RoleHierarchy;
use Ahinest\LaravelPermissionManager\Support\UnrestrictedAdministrativeIdentity;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->queries = app(AuthorityQueryService::class);
    $this->actor = User::create(['name' => 'Reader']);
    $this->entry = Permission::create(['name' => 'entry', 'guard_name' => 'web']);
    $this->outside = Permission::create(['name' => 'outside', 'guard_name' => 'web']);
    $this->actor->givePermissionTo($this->entry);
    config([
        'permission-manager.policy_manager_roles' => ['manager'],
        'permission-manager.abilities' => array_fill_keys(['policies.view', 'users.view', 'users.create', 'users.roles', 'users.permissions', 'users.update'], ['entry']),
    ]);
    $this->policy = fn ($name, $active = true) => DelegationPolicy::create(['name' => $name, 'slug' => $name, 'active' => $active]);
    $this->role = fn ($name, $policy = null, $level = 20, $guard = 'web') => Role::create([
        'name' => $name, 'guard_name' => $guard, 'level' => $level, 'delegation_policy_id' => $policy?->id,
    ]);
    $auth = new class(app(PermissionDelegationService::class), app(RoleHierarchy::class)) extends RbacMutationAuthorization {};
    $this->reference = app()->makeWith(AuthorityQueryService::class, ['auth' => $auth]);
});

it('returns the same scoped policy associations without capabilities or internal attributes', function () {
    $inactive = ($this->policy)('inactive', false);
    $hidden = ($this->policy)('hidden');
    ($this->policy)('empty');
    $inactive->permissions()->attach([$this->entry->id, Permission::create(['name' => 'foreign', 'guard_name' => 'api'])->id]);
    $included = ($this->role)('included', $inactive);
    ($this->role)('foreign', $inactive, 10, 'WEB');
    ($this->role)('excluded', $inactive, 50);
    $scopes = Role::getAllGlobalScopes();
    try {
        DelegationPolicy::addGlobalScope('visible', fn ($q) => $q->whereKeyNot($hidden->id)->orderByDesc('id'));
        Role::addGlobalScope('visible', fn ($q) => $q->where('level', '<', 40));
        $expected = $this->reference->policies($this->actor)->map(fn ($row) => collect($row)->except('capabilities')->all());
        $list = $this->queries->policyMetadata(actor: $this->actor);
        $detail = $this->queries->policyMetadataById(actor: $this->actor, id: $inactive->id);
        expect($list->toJson())->toBe($expected->toJson())
            ->and($list->pluck('name')->all())->toBe(['empty', 'inactive'])
            ->and(array_keys($detail))->toBe(['id', 'name', 'slug', 'active', 'permissions', 'roles'])
            ->and($detail['active'])->toBeFalse()
            ->and($detail['permissions']->all())->toBe([['id' => $this->entry->id, 'name' => 'entry']])
            ->and($detail['roles']->all())->toBe([['id' => $included->id, 'name' => 'included', 'level' => 20]]);
        foreach (['policyMetadataById', 'policy'] as $method) {
            expect(fn () => $this->queries->$method($this->actor, $hidden->id))->toThrow(ModelNotFoundException::class);
        }
    } finally {
        Role::setAllGlobalScopes($scopes);
    }

    $this->actor->load('permissions');
    $this->actor->permissions()->detach();
    expect(fn () => $this->queries->policyMetadata($this->actor))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->queries->policyMetadataById($this->actor, 999))->toThrow(AuthorizationException::class);
});

it('matches individual policy and candidate checks for shared members and equivalent delegations', function (bool $admin) {
    $own = ($this->policy)('owned');
    $same = ($this->policy)('same');
    $active = ($this->policy)('active');
    foreach ([$own, $same, $active] as $policy) {
        $policy->permissions()->attach($this->entry);
    }
    $this->actor->assignRole(($this->role)($admin ? 'admin' : 'manager', $own, 5), ($this->role)('second', $same, 8));
    $inactive = ($this->policy)('inactive', false);
    $inactive->permissions()->attach($this->outside);
    ($this->role)('previous', $inactive);
    $member = User::create(['name' => 'Member']);
    $member->assignRole(($this->role)('child', $active), ($this->role)('shared', $active));
    $member->givePermissionTo($this->entry);
    ($this->role)('stronger', ($this->policy)('higher'), 2);
    ($this->role)('case-supervisor', ($this->policy)('sensitive'));
    ($this->role)('duplicate', ($this->policy)('ambiguous'));
    ($this->role)('duplicate', null, 10, 'api');
    ($this->role)('wrong', ($this->policy)('foreign'), 20, 'api');
    $this->actor->setRelation('roles', Role::where('name', 'child')->get());
    foreach ([
        'policies' => [], 'policy' => [$active->id], 'manageablePolicies' => [],
        'assignablePolicyRoles' => [$active->id], 'capabilities' => [], 'userAuthority' => [$member],
        'assignableRoles' => [$member], 'delegablePermissions' => [$member],
    ] as $method => $args) {
        $expected = $this->reference->$method($this->actor, ...$args);
        $actual = $this->queries->$method($this->actor, ...$args);
        expect(json_encode($actual, JSON_THROW_ON_ERROR))->toBe(json_encode($expected, JSON_THROW_ON_ERROR));
    }
    $caps = $this->queries->policies($this->actor)->pluck('capabilities', 'slug');
    expect($caps['owned']['can_activate'])->toBe($admin)
        ->and($caps['inactive']['can_sync_permissions'])->toBe($admin)
        ->and($caps['foreign']['can_deactivate'])->toBeFalse()
        ->and($caps['ambiguous']['can_activate'])->toBe($admin)
        ->and($caps['active']['can_activate'])->toBeTrue();

    $member->givePermissionTo($this->outside);
    expect($this->queries->policy($this->actor, $active->id)['capabilities']['can_activate'])->toBe($admin);
    $member->revokePermissionTo($this->outside);
    $active->update(['active' => false]);
    expect($this->queries->policy($this->actor, $active->id)['capabilities']['can_activate'])->toBeTrue()
        ->and(fn () => $this->queries->assignablePolicyRoles($this->actor, $active->id))->toThrow(ValidationException::class);
})->with([true, false]);

it('validates hidden stored pivots and distinguishes view from management without trusting stale roles', function () {
    $this->actor->assignRole(($this->role)('manager', null, 5));
    $hidden = ($this->policy)('hidden-content', false);
    $hidden->permissions()->attach($this->outside);
    $candidate = ($this->policy)('candidate');
    $consumer = ($this->role)('consumer', $hidden);
    $scopes = Permission::getAllGlobalScopes();
    try {
        Permission::addGlobalScope('hidden', fn ($q) => $q->whereKeyNot($this->outside->id));
        $detail = $this->queries->policy($this->actor, $hidden->id);
        expect($detail['permissions'])->toBeEmpty()
            ->and($detail['capabilities']['can_activate'])->toBeFalse()
            ->and($this->queries->assignablePolicyRoles($this->actor, $candidate->id)->pluck('id'))->not->toContain($consumer->id);
    } finally {
        Permission::setAllGlobalScopes($scopes);
    }
    config(['permission-manager.policy_management_ability' => 'policies.manage']);
    expect($this->queries->policy($this->actor, $candidate->id)['capabilities']['can_update'])->toBeFalse()
        ->and(fn () => $this->queries->manageablePolicies($this->actor))->toThrow(AuthorizationException::class);
    config(['permission-manager.abilities' => ['policies.manage' => ['entry'], 'policies.view' => []]]);
    expect($this->queries->manageablePolicies($this->actor))->toHaveCount(2)
        ->and(fn () => $this->queries->policyMetadata($this->actor))->toThrow(AuthorizationException::class);
});

it('honors every shared member reservation and propagates operational errors only on full reads', function () {
    $this->actor->assignRole(($this->role)('admin', null, 1));
    $first = ($this->policy)('first');
    $second = ($this->policy)('second');
    $member = User::create(['name' => 'Reserved']);
    $member->assignRole(($this->role)('a', $first), ($this->role)('b', $second));
    $identity = new class extends UnrestrictedAdministrativeIdentity
    {
        public int $count = 0;

        public bool $fail = false;

        public function assertAccountControl(Model $actor, Model $target): void
        {
            $this->count++;
            throw $this->fail ? new RuntimeException('Unavailable') : new AuthorizationException;
        }
    };
    app()->instance(AdministrativeIdentity::class, $identity);
    expect($this->queries->policyMetadata($this->actor))->toHaveCount(2)
        ->and($identity->count)->toBe(0)
        ->and($this->queries->policies($this->actor)->pluck('capabilities.can_activate')->all())->toBe([false, false])
        ->and($identity->count)->toBe(1);
    $identity->fail = true;
    expect(fn () => $this->queries->policy($this->actor, $second->id))->toThrow(RuntimeException::class, 'Unavailable');
});

it('keeps separate activation decisions for a custom delegation engine and rechecks writes', function () {
    $manager = ($this->role)('manager', null, 5);
    $this->actor->assignRole($manager);
    $policy = ($this->policy)('editable');
    $engine = new class(app(RoleHierarchy::class)) extends PermissionDelegationService
    {
        public function assertCanMutatePolicy(Model $actor, DelegationPolicy $policy, array $finalPermissions, bool $active): void
        {
            if (! $active) {
                throw new AuthorizationException;
            }
            parent::assertCanMutatePolicy($actor, $policy, $finalPermissions, $active);
        }
    };
    $queries = app()->makeWith(AuthorityQueryService::class, ['engine' => $engine]);
    $caps = $queries->policy($this->actor, $policy->id)['capabilities'];
    expect($caps['can_activate'])->toBeTrue()->and($caps['can_deactivate'])->toBeFalse()
        ->and($this->queries->policy($this->actor, $policy->id)['capabilities']['can_sync_permissions'])->toBeTrue();
    $this->actor->load('roles');
    $this->actor->roles()->detach($manager->id);
    expect(fn () => app(DelegationPolicyService::class)->syncPermissions($this->actor, $policy, []))->toThrow(AuthorizationException::class)
        ->and($this->queries->policy($this->actor, $policy->id)['capabilities']['can_sync_permissions'])->toBeFalse();
});

it('respects a custom hierarchy injected only into the delegation engine', function () {
    $this->actor->assignRole(($this->role)('manager', null, 5));
    $policy = ($this->policy)('editable');
    ($this->role)('consumer', $policy);
    $hierarchy = new class extends RoleHierarchy
    {
        public function canEditRole(Model $operator, Spatie\Permission\Models\Role $role): bool
        {
            return false;
        }
    };
    $queries = app()->makeWith(AuthorityQueryService::class, ['engine' => new PermissionDelegationService($hierarchy)]);
    expect($queries->policy($this->actor, $policy->id)['capabilities']['can_sync_permissions'])->toBeFalse()
        ->and($queries->assignablePolicyRoles($this->actor, $policy->id))->toBeEmpty();
});

it('keeps native SQL counts independent of policy count with the same shared member', function () {
    $this->actor->assignRole(($this->role)('admin', null, 1));
    $member = User::create(['name' => 'Member']);
    $measure = function ($method, ...$args) {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->queries->$method($this->actor, ...$args);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $counts = [];
    $n = 0;
    foreach ([1, 5, 10, 100] as $size) {
        while ($n < $size) {
            $policy = ($this->policy)('p'.++$n);
            $policy->permissions()->attach($this->entry);
            $member->assignRole(($this->role)('role'.$n, $policy));
        }
        $counts[] = [
            $measure('policies'), $measure('policyMetadata'), $measure('policy', 1),
            $measure('policyMetadataById', 1), $measure('manageablePolicies'), $measure('assignablePolicyRoles', 1),
            $measure('assignableRoles'), $measure('capabilities'), $measure('delegablePermissions'),
        ];
    }
    expect($counts[0])->toBe($counts[1])->toBe($counts[2])->toBe($counts[3])
        ->and($counts[0][1])->toBeLessThan($counts[0][0]);
});
