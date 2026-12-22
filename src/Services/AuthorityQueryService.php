<?php

namespace Ahinest\LaravelPermissionManager\Services;

use Ahinest\LaravelPermissionManager\Authorization\RbacMutationAuthorization;
use Ahinest\LaravelPermissionManager\Authorization\RoleCatalogProjection;
use Ahinest\LaravelPermissionManager\Authorization\UserAuthorityRules;
use Ahinest\LaravelPermissionManager\Contracts\ActorEligibility;
use Ahinest\LaravelPermissionManager\Contracts\TransactionalAuditStore;
use Ahinest\LaravelPermissionManager\Data\UserOperation;
use Ahinest\LaravelPermissionManager\Models\DelegationPolicy;
use Ahinest\LaravelPermissionManager\Support\Models;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Consultas autorizadas y proyecciones contextuales de autoridad para la aplicación.
 * Los resultados son informativos y no reservan autoridad para escrituras posteriores.
 */
class AuthorityQueryService
{
    private const ROLE_FIELDS = ['id', 'name', 'description', 'level', 'delegation_policy_id'];

    /**
     * Combina autorización funcional, delegación y reglas de usuario para consultas informativas.
     */
    public function __construct(private RbacMutationAuthorization $auth, private PermissionDelegationService $engine, private UserAuthorityRules $rules) {}

    /**
     * Devuelve el catálogo del guard con P, Q activa y capacidades, previa autorización roles.view.
     */
    public function roles(Model $actor): Collection
    {
        return $this->projectRoles($actor, false);
    }

    /**
     * Pagina los metadatos visibles con roles.view. Busca texto literal en nombre y descripción.
     * El filtro de nivel es exacto. Desempata por ID en el sentido elegido.
     *
     * @return array{data: list<array>, total: int, page: int, per_page: int}
     *
     * @throws ValidationException Si los filtros, el orden o la página no son válidos.
     */
    public function roleMetadata(
        Model $actor,
        ?string $search = null,
        ?int $level = null,
        string $sortBy = 'name',
        string $direction = 'asc',
        int $page = 1,
        int $perPage = 25,
    ): array {
        $this->auth->actor($actor, 'roles.view');
        if (! in_array($sortBy, ['id', 'name', 'description', 'level', 'created_at', 'updated_at'], true)
            || ! in_array($direction, ['asc', 'desc'], true)
            || $page < 1 || $perPage < 1 || $perPage > 100 || $page > intdiv(PHP_INT_MAX, $perPage)
            || ($search !== null && mb_strlen($search) > 255)
            || ($level !== null && ! app(RoleHierarchy::class)->validLevel($level))) {
            throw ValidationException::withMessages(['roles' => 'Invalid role search, level, sort or pagination.']);
        }

        $query = $this->visibleRoles()->select(self::ROLE_FIELDS);
        if (in_array($sortBy, ['created_at', 'updated_at'], true)) {
            $role = $query->getModel();
            $column = $sortBy === 'created_at' ? $role->getCreatedAtColumn() : $role->getUpdatedAtColumn();
            if (! $role->usesTimestamps() || ! is_string($column) || $column === ''
                || ! $role->getConnection()->getSchemaBuilder()->hasColumn($role->getTable(), $column)) {
                throw ValidationException::withMessages(['roles' => 'The requested role timestamp is unavailable.']);
            }
            $sortBy = $column;
        }
        if ($search !== null && $search !== '') {
            $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($text) => $text->whereRaw("name LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("description LIKE ? ESCAPE '!'", [$pattern]));
        }
        if ($level !== null) {
            $query->where('level', $level);
        }
        $total = $query->count();
        $query->orderBy($sortBy, $direction);
        if ($sortBy !== 'id') {
            $query->orderBy('id', $direction);
        }
        $data = $query->forPage($page, $perPage)->get()->map->only(self::ROLE_FIELDS)->all();

        return ['data' => $data, 'total' => $total, 'page' => $page, 'per_page' => $perPage];
    }

    /**
     * Resuelve un único rol en el mismo catálogo autorizado y sin calcular capacidades.
     *
     * @throws ModelNotFoundException Si falta el rol, es ambiguo o queda fuera del catálogo.
     */
    public function roleMetadataById(Model $actor, int $id): array
    {
        $this->auth->actor($actor, 'roles.view');

        return $this->visibleRoles()->findOrFail($id, self::ROLE_FIELDS)->only(self::ROLE_FIELDS);
    }

    /**
     * Devuelve IDs, nombres y descripciones del catálogo de permisos tras exigir permissions.view.
     */
    public function permissions(Model $actor): Collection
    {
        $this->auth->actor($actor, 'permissions.view');
        $class = config('permission.models.permission');

        return $class::query()->get()->filter(fn ($p) => $p->guard_name === Models::guard())->values()->map(fn ($p) => $p->only(['id', 'name', 'description']));
    }

    /**
     * Devuelve roles editables por jerarquía tras exigir roles.update, sin requerir roles.view.
     */
    public function manageableRoles(Model $actor): Collection
    {
        return $this->projectRoles($actor, true);
    }

    /**
     * Devuelve políticas y capacidades para un gestor configurado, sin exigir policies.view.
     */
    public function manageablePolicies(Model $actor): Collection
    {
        $actor = $this->engine->policyManagerActor($actor);

        return $this->projectPolicies($actor, DelegationPolicy::with(['permissions', 'roles'])->get(), true);
    }

    /**
     * Devuelve candidatos para agregar un rol conservando las membresías actuales.
     *
     * Exige users.roles y, si target es null, users.create; comprueba alcance del objetivo.
     * Los resultados son informativos y no autorizan una escritura posterior.
     */
    public function assignableRoles(Model $actor, ?Model $target = null): Collection
    {
        $actor = $this->auth->actor($actor, $target ? 'users.roles' : 'users.create');
        $this->auth->actor($actor, 'users.roles');
        if ($target) {
            $target = $this->auth->target($actor, $target);
        }
        // Los candidatos agregan un rol al conjunto actual sin reemplazar las demás membresías.
        $current = $target?->roles()->get()->modelKeys() ?? [];
        if ($this->rules::class === UserAuthorityRules::class && $this->nativeChecks()) {
            return $this->projection($actor)->assignableRoles($this->visibleRoleCatalog(), $target, $current);
        }

        return $this->roleCatalog()->filter(fn ($role) => $this->allows(fn () => $this->rules->roles($actor, $target, array_values(array_unique([...$current, $role->id])))))
            ->values()->map(fn ($role) => $this->roleData($role));
    }

    /**
     * Describe roles, permisos directos, heredados, efectivos y capacidades del objetivo.
     *
     * Exige users.view y control de la cuenta por jerarquía y autoridad; no expone atributos personales.
     */
    public function userAuthority(Model $actor, Model $target): array
    {
        $actor = $this->auth->actor($actor, 'users.view');
        $target = $this->auth->target($actor, $target);
        $roles = $target->roles()->with('permissions')->get();
        $direct = $target->permissions()->get()->filter(fn ($p) => $p->guard_name === Models::guard());
        $inherited = $roles->flatMap(fn ($r) => $r->permissions)->filter(fn ($p) => $p->guard_name === Models::guard())->unique('id')->values();

        return ['roles' => $roles->map(fn ($r) => $this->roleData($r)), 'direct_permissions' => $direct->map->only(['id', 'name'])->values(), 'inherited_permissions' => $inherited->map->only(['id', 'name']), 'effective_permissions' => $direct->merge($inherited)->unique('id')->map->only(['id', 'name'])->values(), 'capabilities' => $this->userCapabilities($actor, $target)];
    }

    /**
     * Calcula conjuntos grantable y revocable de permisos directos para el objetivo.
     *
     * Exige users.permissions y control del objetivo, o users.create cuando es null.
     * Cada candidato conserva las demás asignaciones; no garantiza autoridad futura.
     */
    public function delegablePermissions(Model $actor, ?Model $target = null): array
    {
        $actor = $this->auth->actor($actor, 'users.permissions');
        if (! $target) {
            $this->auth->actor($actor, 'users.create');
        }
        if ($target) {
            $target = $this->auth->target($actor, $target);
        }
        $current = $target?->permissions()->get()->modelKeys() ?? [];
        $permissions = $this->engine->delegablePermissions($actor);
        if ($this->rules::class === UserAuthorityRules::class && $this->nativeChecks()) {
            // target() ya validó las concesiones conservadas y retiradas contra D.
            // El único ID añadido proviene del propio D, nunca de la petición.
            $grant = $permissions->filter(fn ($p) => is_int($p->getKey()) && $p->getKey() > 0 && $p->guard_name === Models::guard());
            $revoke = $grant->whereIn('id', $current);
        } else {
            $grant = $permissions->filter(fn ($p) => $this->allows(fn () => $this->rules->permissions($actor, $target, array_values(array_unique([...$current, $p->id])))));
            $revoke = $permissions->whereIn('id', $current)->filter(fn ($p) => $this->allows(fn () => $this->rules->permissions($actor, $target, array_values(array_diff($current, [$p->id])))));
        }

        return ['grantable' => $grant->map->only(['id', 'name'])->values(), 'revocable' => $revoke->map->only(['id', 'name'])->values()];
    }

    /**
     * Devuelve el catálogo de políticas con relaciones y capacidades tras exigir policies.view.
     */
    public function policies(Model $actor): Collection
    {
        $actor = $this->auth->actor($actor, 'policies.view');

        return $this->projectPolicies($actor, DelegationPolicy::with(['permissions', 'roles'])->get());
    }

    /**
     * Devuelve el detalle y las capacidades de la política indicada, previa autorización policies.view.
     *
     * @throws ModelNotFoundException Si no existe la política.
     */
    public function policy(Model $actor, int $id): array
    {
        $actor = $this->auth->actor($actor, 'policies.view');

        $policy = DelegationPolicy::with(['permissions', 'roles'])->findOrFail($id);

        return $this->projectPolicies($actor, collect([$policy]))->first();
    }

    /**
     * Lista las políticas visibles con sus asociaciones explícitas sin calcular capacidades.
     * Exige policies.view y conserva tanto las activas como las inactivas.
     *
     * @return Collection<int, array>
     */
    public function policyMetadata(Model $actor): Collection
    {
        $this->auth->actor($actor, 'policies.view');

        return DelegationPolicy::with(['permissions', 'roles'])->get()->map(fn ($policy) => $this->policyFields($policy));
    }

    /**
     * Devuelve el detalle del mismo catálogo de metadatos, previa autorización policies.view.
     *
     * @throws ModelNotFoundException Si la política no existe o queda fuera de los scopes.
     */
    public function policyMetadataById(Model $actor, int $id): array
    {
        $this->auth->actor($actor, 'policies.view');

        return $this->policyFields(DelegationPolicy::with(['permissions', 'roles'])->findOrFail($id));
    }

    /**
     * Devuelve roles a los que el gestor puede asociar la política activa indicada.
     *
     * Evalúa contenido saliente/entrante y miembros; no persiste la asociación.
     *
     * @throws ValidationException Si la política está inactiva.
     */
    public function assignablePolicyRoles(Model $actor, int $id): Collection
    {
        $actor = $this->engine->policyManagerActor($actor);
        $policy = DelegationPolicy::findOrFail($id);
        if (! $policy->active) {
            throw ValidationException::withMessages(['policy' => 'An active policy is required.']);
        }
        if ($this->nativeChecks()) {
            return $this->projection($actor)->assignablePolicyRoles($this->visibleRoleCatalog(), $policy);
        }

        return $this->roleCatalog()->filter(fn ($role) => $this->allows(fn () => $this->engine->assertCanAssignPolicyToRole($actor, $role, $policy)))->values()->map(fn ($r) => $this->roleData($r));
    }

    /**
     * Proyecta entradas funcionales y gestión de políticas para un operador persistido elegible.
     *
     * No concede autoridad ni comprueba todos los posibles payloads de futuras operaciones.
     */
    public function capabilities(Model $actor): array
    {
        $this->engine->snapshot($actor);
        $actor = Models::user()->whereKey($actor->getKey())->firstOrFail();
        $this->auth->require(app(ActorEligibility::class)->allows($actor));
        foreach ($actor->roles()->get() as $role) {
            $this->auth->role($role);
        }

        $abilities = ['roles.view', 'roles.create', 'roles.update', 'roles.permissions', 'permissions.view', 'users.view', 'users.create', 'users.update', 'users.suspend', 'users.reactivate', 'users.delete', 'users.roles', 'users.permissions', 'policies.view'];
        $result = $this->nativeChecks()
            ? $this->auth->ordinaryEntries($actor, $abilities)
            : collect($abilities)->mapWithKeys(fn ($ability) => [$ability => $this->allows(fn () => $this->auth->actor($actor, $ability))])->all();
        $result['policies.manage'] = $this->allows(fn () => $this->engine->policyManagerActor($actor));
        if (config('permission-manager.accounts.manage_trashed') === true) {
            foreach (RbacMutationAuthorization::TRASHED_ABILITIES as $ability) {
                $result[$ability] = ($ability === 'users.trashed.view' || app()->bound(TransactionalAuditStore::class))
                    && $this->allows(fn () => $this->auth->actor($actor, $ability));
            }
        }

        return $result;
    }

    /**
     * Exige users.trashed.view y proyecta las operaciones sin atributos sobre la cuenta eliminada.
     * La escritura repetirá los controles con los atributos reales bajo el bloqueo.
     *
     * @return array{can_restore: bool, can_force_delete: bool}
     */
    public function trashedUserCapabilities(Model $actor, Model $target): array
    {
        [$actor, $target] = $this->auth->trashedAccount($actor, $target);
        $can = fn (UserOperation $operation) => app()->bound(TransactionalAuditStore::class)
            && $this->allows(fn () => $this->auth->trashedAccount($actor, $target, $operation));

        return ['can_restore' => $can(UserOperation::Restore), 'can_force_delete' => $can(UserOperation::ForceDelete)];
    }

    /**
     * Proyecta operaciones sobre una cuenta y descarta pérdida conocida del último administrador.
     *
     * Las comprobaciones no adquieren un lock; el escritor debe repetirlas sobre estado actualizado.
     */
    private function userCapabilities(Model $actor, Model $target): array
    {
        $result = [];
        $operations = ['update', 'suspend', 'reactivate', 'delete', 'roles', 'permissions'];
        $entries = $this->nativeChecks()
            ? $this->auth->ordinaryEntries($actor, array_map(fn ($operation) => 'users.'.$operation, $operations))
            : null;
        foreach ($operations as $operation) {
            $result['can_'.$operation] = $this->allows(function () use ($actor, $target, $operation, $entries) {
                if ($entries === null) {
                    $this->auth->actor($actor, 'users.'.$operation);
                    $this->auth->target($actor, $target);
                } else {
                    // userAuthority ya comprobó el control de este mismo objetivo.
                    $this->auth->require($entries['users.'.$operation]);
                }
                if (in_array($operation, ['suspend', 'delete'], true) && app(EligibleAdministrator::class)->qualifies($target) && ! app(EligibleAdministrator::class)->exists($target->getKey())) {
                    throw new AuthorizationException;
                }
            });
        }

        return $result;
    }

    /** Limita las asociaciones al guard exacto sin exponer modelos ni pivotes. */
    private function policyFields(DelegationPolicy $policy): array
    {
        return $policy->only(['id', 'name', 'slug', 'active']) + [
            'permissions' => $policy->permissions->filter(fn ($p) => $p->guard_name === Models::guard())->map->only(['id', 'name'])->values(),
            'roles' => $policy->roles->filter(fn ($r) => $r->guard_name === Models::guard())->map->only(['id', 'name', 'level'])->values(),
        ];
    }

    /** Agrupa solo las reglas nativas. Una extensión puede distinguir los tres estados propuestos. */
    private function projectPolicies(Model $actor, Collection $policies, bool $manager = false): Collection
    {
        if ($policies->isEmpty() || ! $this->nativeChecks()) {
            return $policies->map(fn ($policy) => $this->policyData($actor, $policy));
        }

        $manager = $manager || $this->allows(fn () => $this->engine->policyManagerActor($actor));
        try {
            $allowed = $manager ? $this->projection($actor)->mutablePolicies($policies) : [];
        } catch (AuthorizationException|ValidationException) {
            // Una denegación del anfitrión al reunir datos comunes puede afectar solo a una fila.
            return $policies->map(fn ($policy) => $this->policyData($actor, $policy));
        }

        return $policies->map(function ($policy) use ($manager, $allowed) {
            $change = isset($allowed[$policy->id]);

            return $this->policyFields($policy) + ['capabilities' => [
                'can_update' => $manager,
                'can_sync_permissions' => $change,
                'can_activate' => $change,
                'can_deactivate' => $change,
            ]];
        });
    }

    /** Conserva la evaluación individual de permisos, activación y desactivación para extensiones. */
    private function policyData(Model $actor, DelegationPolicy $policy): array
    {
        $can = fn (bool $active) => $this->allows(function () use ($actor, $policy, $active) {
            $this->engine->policyManagerActor($actor);
            $this->engine->assertCanMutatePolicy($actor, $policy, $policy->permissions->modelKeys(), $active);
        });

        return $this->policyFields($policy) + ['capabilities' => ['can_update' => $this->allows(fn () => $this->engine->policyManagerActor($actor)), 'can_sync_permissions' => $can($policy->active), 'can_activate' => $can(true), 'can_deactivate' => $can(false)]];
    }

    /** Mantiene las extensiones del contenedor y las inyectadas directamente en el servicio. */
    private function nativeChecks(): bool
    {
        return $this->auth->supportsCatalogProjection()
            && $this->engine->supportsCatalogProjection()
            && app(RbacMutationAuthorization::class)->supportsCatalogProjection()
            && app(PermissionDelegationService::class)->supportsCatalogProjection()
            && app(RoleHierarchy::class)::class === RoleHierarchy::class;
    }

    /** Construye un contexto efímero solo después de autorizar la entrada de la lectura. */
    private function projection(Model $actor): RoleCatalogProjection
    {
        return new RoleCatalogProjection(
            $actor, $this->engine, app(RoleHierarchy::class), $this->engine->snapshot($actor),
            $actor->roles()->get(), false, false,
        );
    }

    /**
     * Respeta los scopes en ambas consultas. El nombre se compara según la intercalación
     * de la base, entre todos los guards, mientras el guard debe coincidir byte a byte.
     *
     * @return Builder<Role>
     */
    private function visibleRoles(): Builder
    {
        $names = Models::role()->toBase()->reorder()->select('name')->groupBy('name')->havingRaw('COUNT(*) = 1');
        $query = Models::role()->whereRaw('HEX(guard_name) = ?', [strtoupper(bin2hex(Models::guard()))])
            ->whereIn('name', $names);
        if ($this->auth::class !== RbacMutationAuthorization::class) {
            // Una extensión puede imponer restricciones adicionales imposibles de inferir en SQL.
            $allowed = (clone $query)->get()->filter(fn ($role) => $this->allows(fn () => $this->auth->role($role)));
            $query->whereKey($allowed->modelKeys());
        }

        return $query;
    }

    /**
     * Evalúa cada entrada una vez. Las extensiones de las primitivas conservan su recorrido
     * individual para no sustituir comprobaciones que el anfitrión haya sobrescrito.
     */
    private function projectRoles(Model $actor, bool $manageable): Collection
    {
        $hierarchy = app(RoleHierarchy::class);
        if ($this->auth::class !== RbacMutationAuthorization::class || $this->engine::class !== PermissionDelegationService::class
            || $hierarchy::class !== RoleHierarchy::class) {
            $actor = $this->auth->actor($actor, $manageable ? 'roles.update' : 'roles.view');
            $roles = $this->roleCatalog();
            if ($manageable) {
                $roles = $roles->filter(fn ($role) => $hierarchy->canEditRole($actor, $role))->values();
            }

            return $roles->map(fn ($role) => $this->roleData($role, $actor));
        }

        $projection = $this->auth->roleProjection($actor, $manageable);

        return $projection->project($this->visibleRoleCatalog(), $manageable);
    }

    /** Reúne los roles inequívocos y sus relaciones una vez para cada catálogo nativo. */
    private function visibleRoleCatalog(): Collection
    {
        // SQLite puede recorrer el índice por nombre al filtrar en SQL. Conservamos
        // el orden de la consulta original del anfitrión, incluidos sus scopes.
        $visible = array_fill_keys($this->visibleRoles()->pluck('id')->all(), true);

        return Models::role()->with(['permissions', 'delegationPolicy.permissions'])->get()
            ->filter(fn ($role) => $role->guard_name === Models::guard() && isset($visible[$role->getKey()]))->values();
    }

    /**
     * Carga roles del guard con relaciones y descarta identidades ambiguas según autorización.
     */
    private function roleCatalog(): Collection
    {
        return Models::role()->with(['permissions', 'delegationPolicy.permissions'])->get()->filter(fn ($r) => $r->guard_name === Models::guard() && $this->allows(fn () => $this->auth->role($r)))->values();
    }

    /**
     * Proyecta metadatos, P y Q activa del rol; añade capacidades cuando se recibe actor.
     */
    private function roleData(Role $role, ?Model $actor = null): array
    {
        $data = $role->only(self::ROLE_FIELDS) + ['permissions' => $this->engine->roleUsagePermissions($role)->map->only(['id', 'name'])->values(), 'delegable_permissions' => $this->engine->roleDelegablePermissions($role)->map->only(['id', 'name'])->values()];
        if ($actor) {
            $data['capabilities'] = ['can_update' => $this->allows(function () use ($actor, $role) {
                $this->auth->actor($actor, 'roles.update');
                $this->auth->require(app(RoleHierarchy::class)->canEditRole($actor, $role));
            }), 'can_sync_permissions' => $this->allows(function () use ($actor, $role) {
                $this->auth->actor($actor, 'roles.permissions');
                $this->auth->require(app(RoleHierarchy::class)->canEditRole($actor, $role));
                $this->engine->assertCanChangeRoleUsage($actor, $role, $role->permissions->modelKeys());
            })];
        }

        return $data;
    }

    /**
     * Convierte únicamente rechazos de autorización o validación en false.
     *
     * Los errores de infraestructura y persistencia se propagan para no ocultar fallos operativos.
     */
    private function allows(callable $check): bool
    {
        try {
            $check();

            return true;
        } catch (AuthorizationException|ValidationException) {
            return false;
        }
    }
}
