<?php

use Ahinest\LaravelPermissionManager\Authorization\RbacMutationAuthorization;
use Ahinest\LaravelPermissionManager\Contracts\ActorEligibility;
use Ahinest\LaravelPermissionManager\Contracts\AdministrativeIdentity;
use Ahinest\LaravelPermissionManager\Contracts\SensitiveRoleResolver;
use Ahinest\LaravelPermissionManager\Models\DelegationPolicy;
use Ahinest\LaravelPermissionManager\Models\Role;
use Ahinest\LaravelPermissionManager\Services\AuthorityQueryService;
use Ahinest\LaravelPermissionManager\Services\PermissionDelegationService;
use Ahinest\LaravelPermissionManager\Services\RoleHierarchy;
use Ahinest\LaravelPermissionManager\Services\RoleManagementService;
use Ahinest\LaravelPermissionManager\Support\UnrestrictedAdministrativeIdentity;
use Ahinest\LaravelPermissionManager\Tests\Fixtures\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as SpatieRole;

beforeEach(function () {
    $this->queries = app(AuthorityQueryService::class);
    $this->actor = User::create(['name' => 'Verified']);
    $this->entry = Permission::create(['name' => 'directory', 'guard_name' => 'web']);
    $this->actor->permissions()->attach($this->entry);
    config(['permission-manager.abilities' => array_fill_keys(['roles.view', 'roles.update', 'roles.permissions'], ['directory'])]);
    $this->role = fn (string $name, ?int $level = 20, string $guard = 'web') => Role::create(['name' => $name, 'guard_name' => $guard, 'level' => $level]);
});

it('filters literal text inside the authorized scope and paginates with deterministic ties in SQL', function () {
    $first = ($this->role)('team_1');
    $second = ($this->role)('team_2');
    $second->update(['description' => '100%!']);
    ($this->role)('teamX3');
    ($this->role)('team_4', 10);
    ($this->role)('private', 20, 'WEB')->update(['description' => '100%!']);
    $hidden = ($this->role)('hidden', 99);
    $ambiguous = ($this->role)('duplicate');
    ($this->role)('duplicate', 40, 'api');
    ($this->role)('team_1', 99, 'api');
    $scopes = Role::getAllGlobalScopes();
    try {
        Role::addGlobalScope('host', fn ($query) => $query->where('roles.level', '<', 99));
        $visible = $this->queries->roles($this->actor)->pluck('id')->sort()->values()->all();
        $list = $this->queries->roleMetadata($this->actor, sortBy: 'id');
        expect(array_column($list['data'], 'id'))->toBe($visible)->toHaveCount(4);
        DB::enableQueryLog();
        $page = $this->queries->roleMetadata($this->actor, 'team_', 20, 'level', 'desc', 2, 1);
        $last = collect(DB::getQueryLog())->last();
        DB::disableQueryLog();
        expect(strtolower($last['query']))->toContain('limit 1 offset 1')
            ->and($page)->toBe(['data' => [$this->queries->roleMetadataById($this->actor, $first->id)], 'total' => 2, 'page' => 2, 'per_page' => 1])
            ->and(array_keys($page['data'][0]))->toBe(['id', 'name', 'description', 'level', 'delegation_policy_id'])
            ->and($this->queries->roleMetadata($this->actor, '%!')['data'])->toBe([$this->queries->roleMetadataById($this->actor, $second->id)])
            ->and($this->queries->roleMetadata($this->actor, page: 100)['data'])->toBe([]);
        foreach ([$hidden->id, $ambiguous->id, 999] as $id) {
            expect(fn () => $this->queries->roleMetadataById($this->actor, $id))->toThrow(ModelNotFoundException::class);
        }
    } finally {
        Role::setAllGlobalScopes($scopes);
    }
});

it('applies extra host role checks before counting or resolving metadata', function () {
    $hidden = ($this->role)('hidden');
    $visible = ($this->role)('visible');
    $auth = new class(app(PermissionDelegationService::class), app(RoleHierarchy::class)) extends RbacMutationAuthorization
    {
        public function role(SpatieRole $role): SpatieRole
        {
            $role = parent::role($role);
            $this->require($role->name !== 'hidden');

            return $role;
        }
    };
    $queries = app()->makeWith(AuthorityQueryService::class, ['auth' => $auth]);
    $page = $queries->roleMetadata($this->actor, perPage: 1);
    expect($page['total'])->toBe(1)
        ->and($page['data'][0]['id'])->toBe($visible->id)
        ->and($queries->roles($this->actor)->pluck('id')->all())->toBe([$visible->id])
        ->and(fn () => $queries->roleMetadataById($this->actor, $hidden->id))->toThrow(ModelNotFoundException::class);
});

it('sorts by the model timestamps before paging with a stable ID tie break', function () {
    $first = ($this->role)('first');
    $second = ($this->role)('second');
    $third = ($this->role)('third');
    $early = '2026-01-01 00:00:00';
    $late = '2026-02-01 00:00:00';
    DB::table('roles')->whereIn('id', [$first->id, $third->id])->update(['created_at' => $late, 'updated_at' => $early]);
    DB::table('roles')->where('id', $second->id)->update(['created_at' => $early, 'updated_at' => $late]);
    $page = $this->queries->roleMetadata($this->actor, sortBy: 'created_at', direction: 'desc', perPage: 1);
    expect($page['data'])->toBe([$this->queries->roleMetadataById($this->actor, $third->id)])
        ->and($this->queries->roleMetadata($this->actor, sortBy: 'created_at', page: 2, perPage: 1)['data'][0]['id'])->toBe($first->id)
        ->and($this->queries->roleMetadata($this->actor, sortBy: 'updated_at', direction: 'desc', perPage: 1)['data'][0]['id'])->toBe($second->id);
    DB::connection()->getSchemaBuilder()->table('roles', fn ($table) => $table->dropColumn('updated_at'));
    expect(fn () => $this->queries->roleMetadata($this->actor, sortBy: 'updated_at'))->toThrow(ValidationException::class)
        ->and($this->queries->roleMetadata($this->actor, sortBy: 'created_at')['total'])->toBe(3);
});

it('validates sorting and limits only after checking the persisted actor', function () {
    foreach ([['sortBy' => 'name desc'], ['direction' => 'desc;'], ['level' => 0], ['page' => 0], ['page' => PHP_INT_MAX], ['perPage' => 0], ['perPage' => 101], ['search' => str_repeat('x', 256)]] as $options) {
        expect(fn () => $this->queries->roleMetadata($this->actor, ...$options))->toThrow(ValidationException::class);
    }
    $this->actor->load(['roles', 'permissions']);
    $this->actor->permissions()->detach();
    expect(fn () => $this->queries->roleMetadata($this->actor, page: 0))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->queries->roleMetadataById($this->actor, 999))->toThrow(AuthorizationException::class)
        ->and(fn () => $this->queries->roles($this->actor))->toThrow(AuthorizationException::class);
});

it('retains the individual projection for extended role authorization and matches its decisions', function (bool $admin) {
    $policy = DelegationPolicy::create(['name' => 'Active', 'slug' => 'active', 'active' => true]);
    $policy->permissions()->attach($this->entry);
    $other = Permission::create(['name' => 'outside', 'guard_name' => 'web']);
    $inactive = DelegationPolicy::create(['name' => 'Inactive', 'slug' => 'inactive', 'active' => false]);
    $inactive->permissions()->attach($other);
    $owner = ($this->role)($admin ? 'admin' : 'operator', 5);
    $owner->update(['delegation_policy_id' => $policy->id]);
    $this->actor->assignRole($owner, ($this->role)('second', 8));
    $lower = ($this->role)('lower');
    $lower->permissions()->attach($this->entry);
    $lower->update(['delegation_policy_id' => $inactive->id]);
    ($this->role)('strong', 2);
    ($this->role)('peer', 5);
    ($this->role)('legacy', null);
    ($this->role)('reserved');
    ($this->role)('outside')->permissions()->attach($other);
    ($this->role)('invalid')->permissions()->attach(Permission::create(['name' => 'foreign', 'guard_name' => 'api']));
    ($this->role)('duplicate');
    ($this->role)('duplicate', 2, 'api');
    $member = User::create(['name' => 'Member']);
    $member->assignRole($lower, ($this->role)('shared'));
    $member->permissions()->attach($other);
    config(['permission-manager.reserved_role_names' => ['reserved'], 'permission-manager.levels.allow_same_owned_role' => true]);
    $this->actor->setRelation('roles', Role::where('name', 'strong')->get());
    $this->actor->setRelation('permissions', Permission::whereKey($other->id)->get());

    // La subclase conserva el recorrido individual por las primitivas de v1.2.1.
    $auth = new class(app(PermissionDelegationService::class), app(RoleHierarchy::class)) extends RbacMutationAuthorization {};
    $reference = app()->makeWith(AuthorityQueryService::class, ['auth' => $auth]);
    foreach (['roles', 'manageableRoles'] as $method) {
        expect($this->queries->$method($this->actor)->toJson())->toBe($reference->$method($this->actor)->toJson());
    }
    $data = $this->queries->roles($this->actor)->keyBy('name');
    expect($data['lower']['delegable_permissions'])->toBeEmpty()
        ->and($data['shared']['capabilities']['can_sync_permissions'])->toBe($admin)
        ->and($data['reserved']['capabilities']['can_sync_permissions'])->toBe($admin)
        ->and($data['invalid']['capabilities']['can_sync_permissions'])->toBeFalse();
})->with([true, false]);

it('reloads member control, active policy pivots and sensitive identities between calls and writes', function () {
    $this->actor->assignRole(($this->role)('manager', 2));
    $role = ($this->role)('editable');
    $shared = ($this->role)('shared');
    $member = User::create(['name' => 'Member']);
    $member->assignRole($role, $shared);
    $policy = DelegationPolicy::create(['name' => 'Other', 'slug' => 'other', 'active' => false]);
    $policy->permissions()->attach($this->entry);
    $shared->update(['delegation_policy_id' => $policy->id]);
    $resolver = new class implements SensitiveRoleResolver
    {
        public array $names = [];

        public function names(): array
        {
            return $this->names;
        }
    };
    app()->instance(SensitiveRoleResolver::class, $resolver);
    $sync = fn () => $this->queries->roles($this->actor)->keyBy('name')['editable']['capabilities']['can_sync_permissions'];
    expect($sync())->toBeTrue();
    $policy->update(['active' => true]);
    expect($sync())->toBeFalse();
    $policy->update(['active' => false]);
    $resolver->names = ['shared'];
    expect($sync())->toBeFalse();
    $resolver->names = [];
    expect($sync())->toBeTrue();
    $member->permissions()->attach($this->entry);
    expect(fn () => app(RoleManagementService::class)->syncPermissions($this->actor, $role, []))->toThrow(AuthorizationException::class)
        ->and($sync())->toBeFalse();
    $member->permissions()->detach();
    $shared->update(['level' => 1]);
    expect($sync())->toBeFalse();
});

it('honors host reservations on shared members once per account even for an administrator', function () {
    $this->actor->assignRole(($this->role)('admin', 1));
    $target = User::create(['name' => 'Reserved']);
    $target->assignRole(($this->role)('first'), ($this->role)('second'));
    $identity = new class extends UnrestrictedAdministrativeIdentity
    {
        public int $checks = 0;

        public function assertAccountControl(Model $actor, Model $target): void
        {
            if ($target->name === 'Reserved') {
                $this->checks++;
                throw new AuthorizationException;
            }
        }

        public function assertActor(Model $actor): void
        {
            if ($actor->name === 'Inconsistent') {
                throw new AuthorizationException;
            }
        }
    };
    app()->instance(AdministrativeIdentity::class, $identity);
    app()->instance(ActorEligibility::class, new class implements ActorEligibility
    {
        public function allows(Model $actor): bool
        {
            return $actor->name !== 'Suspended';
        }
    });
    $data = $this->queries->roles($this->actor)->keyBy('name');
    expect($identity->checks)->toBe(1)
        ->and($data['first']['capabilities']['can_sync_permissions'])->toBeFalse()
        ->and($data['second']['capabilities']['can_sync_permissions'])->toBeFalse();
    $this->queries->roleMetadata($this->actor);
    expect($identity->checks)->toBe(1);
    foreach (['Inconsistent', 'Suspended'] as $name) {
        User::whereKey($this->actor->id)->update(['name' => $name]);
        foreach (['roles', 'roleMetadata', 'roleMetadataById'] as $method) {
            $args = $method === 'roleMetadataById' ? [1] : [];
            expect(fn () => $this->queries->$method($this->actor, ...$args))->toThrow(AuthorizationException::class);
        }
    }
});

it('checks shared members beyond the first batch with the persisted user scope', function () {
    $this->actor->assignRole(($this->role)('operator', 5));
    $role = ($this->role)('batch');
    $shared = ($this->role)('shared');
    User::insert(array_fill(0, 250, ['name' => 'Member']));
    $last = User::create(['name' => 'Last']);
    $members = User::whereKeyNot($this->actor->id)->pluck('id')->map(fn ($id) => [
        'model_type' => $this->actor->getMorphClass(), 'model_id' => $id, 'role_id' => $role->id,
    ]);
    DB::table('model_has_roles')->insert($members->all());
    $last->assignRole($shared);
    $last->permissions()->attach($this->entry);
    $sync = fn () => $this->queries->roles($this->actor)->keyBy('name')['batch']['capabilities']['can_sync_permissions'];
    expect($sync())->toBeFalse();
    $scopes = User::getAllGlobalScopes();
    try {
        User::addGlobalScope('host', fn ($query) => $query->where('users.name', '!=', 'Last'));
        expect($sync())->toBeTrue();
    } finally {
        User::setAllGlobalScopes($scopes);
    }
});

it('does not scale query counts with the number of roles in a fixed authority graph', function () {
    $this->actor->assignRole(($this->role)('admin', 1));
    $measure = function (Closure $read): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $read();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $counts = [];
    foreach ([1, 30, 100] as $size) {
        for ($i = Role::count(); $i < $size; $i++) {
            ($this->role)('role-'.$i);
        }
        $counts[] = [
            $measure(fn () => $this->queries->roles($this->actor)),
            $measure(fn () => $this->queries->roleMetadata($this->actor, perPage: 100)),
            $measure(fn () => $this->queries->roleMetadataById($this->actor, 1)),
        ];
    }
    expect($counts[0])->toBe($counts[1])->toBe($counts[2])
        ->and($counts[0][1])->toBeLessThan($counts[0][0]);
});
