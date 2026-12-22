<?php

use Ahinest\LaravelPermissionManager\Contracts\AdministrativeIdentity;
use Ahinest\LaravelPermissionManager\Events\AuthorityAudit;
use Ahinest\LaravelPermissionManager\Models\DelegationPolicy;
use Ahinest\LaravelPermissionManager\Models\Role;
use Ahinest\LaravelPermissionManager\Services\DelegationPolicyService;
use Ahinest\LaravelPermissionManager\Services\PermissionDelegationService;
use Ahinest\LaravelPermissionManager\Services\RbacWriteTransaction;
use Ahinest\LaravelPermissionManager\Services\RoleHierarchy;
use Ahinest\LaravelPermissionManager\Services\RoleManagementService;
use Ahinest\LaravelPermissionManager\Support\UnrestrictedAdministrativeIdentity;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\NamedRoleMember;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    config([
        'permission-manager.policy_manager_roles' => ['manager'],
        'permission-manager.abilities' => ['roles.permissions' => ['entry'], 'roles.update' => ['entry']],
    ]);
    $this->actor = User::create(['name' => 'Operator']);
    $this->actor->permissions()->attach(Permission::create(['name' => 'entry', 'guard_name' => 'web']));
    $this->inside = Permission::create(['name' => 'inside', 'guard_name' => 'web']);
    $this->outside = Permission::create(['name' => 'outside', 'guard_name' => 'web']);
    $this->scope = DelegationPolicy::create(['name' => 'Scope', 'slug' => 'scope', 'active' => true]);
    $this->scope->permissions()->attach($this->inside);
    $this->policy = DelegationPolicy::create(['name' => 'Policy', 'slug' => 'policy', 'active' => true]);
    $this->manager = Role::create(['name' => 'manager', 'level' => 5, 'guard_name' => 'web', 'delegation_policy_id' => $this->scope->id]);
    $this->actor->roles()->attach($this->manager);
    $this->role = Role::create(['name' => 'first', 'level' => 20, 'guard_name' => 'web', 'delegation_policy_id' => $this->policy->id]);
    $this->other = Role::create(['name' => 'second', 'level' => 30, 'guard_name' => 'web', 'delegation_policy_id' => $this->policy->id]);
    $this->member = User::create(['name' => 'Shared']);
    $this->member->roles()->attach([$this->role->id, $this->other->id]);
});

it('matches individual checks under the lock including the first failure', function (string $case) {
    match ($case) {
        'direct' => $this->member->permissions()->attach($this->outside),
        'usage' => $this->other->permissions()->attach($this->outside),
        'delegation' => $this->policy->permissions()->attach($this->outside),
        'inactive' => $this->policy->update(['active' => false]),
        'higher' => $this->other->update(['level' => 2]),
        'equal' => $this->other->update(['level' => 5]),
        'sensitive' => $this->other->update(['name' => 'case-support']),
        'invalid' => $this->other->update(['level' => null]),
        'foreign' => $this->other->update(['guard_name' => 'WEB']),
        'permission guard' => $this->member->permissions()->attach(Permission::create(['name' => 'foreign', 'guard_name' => 'api'])),
        'ambiguous' => Role::create(['name' => 'second', 'guard_name' => 'api', 'level' => 50]),
        'own' => $this->actor->roles()->attach($this->other),
        'admin' => $this->actor->roles()->attach(Role::create(['name' => 'admin', 'guard_name' => 'web', 'level' => 1])),
        'allowed' => $this->member->permissions()->attach($this->inside),
    };

    $reference = new class(app(RoleHierarchy::class)) extends PermissionDelegationService {};
    $native = app(PermissionDelegationService::class);
    $ids = [$this->inside->id];
    foreach ([
        fn ($engine) => $engine->assertCanChangeRoleUsage($this->actor, $this->role, $ids),
        fn ($engine) => $engine->assertCanMutatePolicy($this->actor, $this->policy, $ids, true),
        fn ($engine) => $engine->assertCanChangeRoleLevel($this->actor, $this->role, 25),
        fn ($engine) => $engine->assertCanAssignPolicyToRole($this->actor, $this->role, $this->scope),
    ] as $check) {
        $outcome = function ($engine) use ($check) {
            try {
                app(RbacWriteTransaction::class)->run(fn () => $check($engine));

                return 'allowed';
            } catch (AuthorizationException|ValidationException $e) {
                return [$e::class, $e->getMessage(), $e instanceof ValidationException ? $e->errors() : []];
            }
        };
        expect($outcome($native))->toBe($outcome($reference));
    }
})->with(['allowed', 'admin', 'direct', 'usage', 'delegation', 'inactive', 'higher', 'equal', 'sensitive', 'invalid', 'foreign', 'permission guard', 'ambiguous', 'own']);

it('bounds SQL by member and consumer batches and verifies the last member on no-op writes', function () {
    $counts = function () {
        $results = [];
        foreach ([
            fn () => app(RoleManagementService::class)->syncPermissions($this->actor, $this->role, []),
            fn () => app(DelegationPolicyService::class)->syncPermissions($this->actor, $this->policy, []),
        ] as $write) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $write();
                $results[] = count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
            }
        }

        return $results;
    };
    Event::fake([AuthorityAudit::class]);
    $this->member->permissions()->attach($this->inside);
    $counts();
    $base = $counts();
    foreach ([30, 251] as $size) {
        $start = User::count() + 1;
        $users = $roles = $links = [];
        foreach (range($start, $size + 1) as $id) {
            $users[] = ['id' => $id, 'name' => 'Member '.$id];
            $roles[] = ['id' => $id + 1, 'name' => 'r'.$id, 'level' => 25, 'guard_name' => 'web', 'delegation_policy_id' => $this->policy->id];
            foreach ([$id + 1, $this->role->id] as $roleId) {
                $links[] = ['role_id' => $roleId, 'model_id' => $id, 'model_type' => User::class];
            }
        }
        foreach (['users' => $users, 'roles' => $roles, 'model_has_roles' => $links] as $table => $rows) {
            foreach (array_chunk($rows, 100) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }
        foreach ($counts() as $index => $queries) {
            expect($queries)->toBeLessThanOrEqual($base[$index] + ($size === 30 ? 0 : 25));
        }
    }

    $last = User::orderByDesc('id')->firstOrFail();
    $last->permissions()->attach($this->outside);
    expect(fn () => app(RoleManagementService::class)->syncPermissions($this->actor, $this->role, []))
        ->toThrow(AuthorizationException::class);
    Event::assertNotDispatched(AuthorityAudit::class);
});

it('rechecks stored authority on each operation including unchanged inactive policies', function () {
    $service = app(DelegationPolicyService::class);
    $this->policy->update(['active' => false]);
    $this->actor->load('roles.delegationPolicy.permissions');
    $service->syncPermissions($this->actor, $this->policy, [$this->inside->id]);
    $this->scope->permissions()->detach();
    foreach ([[], [$this->inside->id]] as $ids) {
        expect(fn () => $service->syncPermissions($this->actor, $this->policy, $ids))
            ->toThrow(AuthorizationException::class);
    }
    expect($this->policy->permissions()->get()->modelKeys())->toBe([$this->inside->id]);
});

it('preserves SQL comparison of textual user keys when checking direct grants', function () {
    config([
        'permission-manager.user_model' => NamedRoleMember::class,
        'auth.providers.users.model' => NamedRoleMember::class,
        'permission.table_names.model_has_permissions' => 'text_grants',
    ]);
    DB::statement('CREATE TABLE text_grants (model_type TEXT, model_id TEXT COLLATE NOCASE, permission_id INTEGER)');
    $operator = NamedRoleMember::findOrFail('Operator');
    $member = NamedRoleMember::findOrFail('Shared');
    $operator->roles()->attach($this->manager);
    $operator->permissions()->attach(Permission::where('name', 'entry')->firstOrFail());
    $member->roles()->attach($this->role);
    $member->permissions()->attach($this->outside);
    DB::table('text_grants')->where('model_id', 'Shared')->update(['model_id' => 'shared']);
    expect($member->permissions()->get()->modelKeys())->toBe([$this->outside->id])
        ->and(fn () => app(RoleManagementService::class)->syncPermissions($operator, $this->role, []))
        ->toThrow(AuthorizationException::class, 'The operation exceeds the pre-write delegation authority.');
});

it('preserves custom account checks for each shared membership even for global administrators', function () {
    $this->actor->roles()->attach(Role::create(['name' => 'admin', 'guard_name' => 'web', 'level' => 1]));
    $identity = new class extends UnrestrictedAdministrativeIdentity
    {
        public int $calls = 0;

        public function assertAccountControl(Model $actor, Model $target): void
        {
            if (++$this->calls === 2) {
                throw new AuthorizationException('Reserved account');
            }
        }
    };
    app()->instance(AdministrativeIdentity::class, $identity);
    expect(fn () => app(DelegationPolicyService::class)->syncPermissions($this->actor, $this->policy, [$this->inside->id]))
        ->toThrow(AuthorizationException::class, 'Reserved account')
        ->and($identity->calls)->toBe(2)
        ->and($this->policy->permissions()->count())->toBe(0);
});

it('retains the configured hierarchy and rejects hidden active Q pivots', function () {
    $hierarchy = new class extends RoleHierarchy
    {
        public function canEditUser(Model $operator, Model $target): bool
        {
            return false;
        }
    };
    $engine = new PermissionDelegationService($hierarchy);
    expect(fn () => app(RbacWriteTransaction::class)->run(fn () => $engine->assertCanChangeRoleUsage($this->actor, $this->role, [])))
        ->toThrow(AuthorizationException::class, 'Every affected role member must be administratively manageable.');

    $this->policy->permissions()->attach($this->outside);
    $scopes = Permission::getAllGlobalScopes();
    try {
        Permission::addGlobalScope('host', fn ($query) => $query->where('permissions.id', '<>', $this->outside->id));
        expect(fn () => app(RoleManagementService::class)->syncPermissions($this->actor, $this->role, []))
            ->toThrow(ValidationException::class, 'Every permission must exist in guard web.');
    } finally {
        Permission::setAllGlobalScopes($scopes);
    }
});
