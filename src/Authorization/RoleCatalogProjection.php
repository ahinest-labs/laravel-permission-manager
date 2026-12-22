<?php

namespace Ahinest\LaravelPermissionManager\Authorization;

use Ahinest\LaravelPermissionManager\Contracts\AdministrativeIdentity;
use Ahinest\LaravelPermissionManager\Models\DelegationPolicy;
use Ahinest\LaravelPermissionManager\Services\PermissionDelegationService;
use Ahinest\LaravelPermissionManager\Services\RoleHierarchy;
use Ahinest\LaravelPermissionManager\Support\Models;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection as ModelsCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Proyecta P, Q y las capacidades informativas de una sola lectura del catálogo.
 * Los datos proceden de consultas de esa operación, nunca del modelo del llamador.
 * Ningún escritor consume esta proyección.
 *
 * @internal
 */
final class RoleCatalogProjection
{
    private ?int $level = null;

    private array $sensitive = [];

    private array $validPermissions = [];

    private array $policyPermissions = [];

    /** Recibe el operador que acaba de autorizar la entrada funcional del catálogo. */
    public function __construct(
        private readonly Model $actor,
        private readonly PermissionDelegationService $engine,
        private readonly RoleHierarchy $hierarchy,
        private readonly DelegationAuthoritySnapshot $before,
        Collection $owned,
        private readonly bool $update,
        private readonly bool $sync,
    ) {
        if ($owned->isNotEmpty() && $owned->every(fn ($r) => $this->hierarchy->validLevel($r->level))) {
            $this->level = (int) $owned->min('level');
        }
    }

    /**
     * Evalúa jerarquía y sincronización una vez por rol. La edición de metadatos
     * no exige poder sincronizar P ni controlar a los miembros del rol.
     */
    public function project(Collection $roles, bool $manageable): Collection
    {
        $editable = $roles->filter(fn ($role) => $this->canEdit($role))->keyBy('id');
        $synchronizable = $this->sync && $editable->isNotEmpty() ? $this->synchronizable($editable) : [];
        if ($manageable) {
            $roles = $editable->values();
        }

        return $roles->map(function (Role $role) use ($editable, $synchronizable) {
            return $this->roleFields($role) + [
                'capabilities' => [
                    'can_update' => $this->update && $editable->has($role->id),
                    'can_sync_permissions' => isset($synchronizable[$role->id]),
                ],
            ];
        });
    }

    /** Presenta P y solo la Q activa de un rol recargado con sus asociaciones. */
    private function roleFields(Role $role): array
    {
        $policy = $role->getRelation('delegationPolicy');

        return $role->only(['id', 'name', 'description', 'level', 'delegation_policy_id']) + [
            'permissions' => $this->permissions($role->permissions),
            'delegable_permissions' => $this->permissions($policy?->active ? $policy->permissions : new ModelsCollection),
        ];
    }

    /** Conserva el orden de la relación y filtra por coincidencia exacta al presentar P o Q. */
    private function permissions(Collection $permissions): Collection
    {
        return $permissions->filter(fn ($p) => $p->guard_name === Models::guard())->map->only(['id', 'name'])->values();
    }

    /** Aplica la jerarquía a roles persistidos del catálogo y de los miembros afectados. */
    private function canEdit(Role $role): bool
    {
        if ($role->guard_name !== Models::guard()) {
            return false;
        }
        if ($this->before->admin) {
            return true;
        }

        return $this->level !== null && $this->hierarchy->validLevel($role->level)
            && ($this->level < (int) $role->level || ($this->level === (int) $role->level
                && config('permission-manager.levels.allow_same_owned_role', false)
                && in_array($role->getKey(), $this->before->roleIds, true)));
    }

    /** Valida el conjunto D persistido en el modelo de permisos configurado. */
    private function loadAuthority(): void
    {
        $this->sensitive = $this->engine->sensitiveRoleNames();
        $class = config('permission.models.permission');
        Models::connection(new $class);
        $permissions = $class::query()->whereKey($this->before->permissionIds)->get()
            ->filter(fn ($p) => $p->guard_name === Models::guard());
        $this->validPermissions = array_fill_keys($permissions->modelKeys(), true);
    }

    /**
     * Proyecta la sustitución de P por sí mismo. Se valida todo P, incluido lo conservado,
     * y el D sin cambios. Una identidad sensible requiere administración global.
     */
    private function synchronizable(Collection $roles): array
    {
        $this->loadAuthority();
        if (! $this->within($this->before->permissionIds)) {
            return [];
        }

        $candidates = $roles->filter(fn ($role) => ($this->before->admin || ! in_array($role->name, $this->sensitive, true))
            && $this->within($role->permissions->modelKeys()));

        return $this->controlled($candidates);
    }

    /**
     * Las tres propuestas conservan el contenido almacenado. Un gestor ordinario nunca
     * puede tocar un consumidor propio, por lo que activar o desactivar no aumenta su D.
     * Un administrador sigue sujeto al guard, las identidades y la validez de los IDs.
     *
     * @return array<int, true> Políticas cuyos consumidores y miembros están bajo control.
     */
    public function mutablePolicies(Collection $policies): array
    {
        if (! $this->before->policyManager) {
            return [];
        }
        $this->loadAuthority();
        $pivots = $this->policyPermissions($policies->pluck('id'));
        $allowed = [];
        $roles = [];
        $consumers = $policies->flatMap(fn ($policy) => $policy->roles);
        $ambiguous = $this->ambiguousConsumers($consumers);
        foreach ($policies as $policy) {
            if (! $this->within($pivots[$policy->id] ?? []) || ! $this->within($policy->permissions->modelKeys())
                || ! $policy->roles->every(fn ($role) => ! isset($ambiguous[$role->id]) && $this->canChangePolicy($role))) {
                continue;
            }
            $allowed[$policy->id] = true;
            foreach ($policy->roles as $role) {
                $roles[$role->id] = $role;
            }
        }
        $controlled = $this->controlled(collect($roles));
        foreach (array_diff_key($roles, $controlled) as $role) {
            unset($allowed[$role->delegation_policy_id]);
        }

        return $allowed;
    }

    /** Respeta la intercalación de nombres y el guard exacto al comprobar la jerarquía. */
    private function ambiguousConsumers(Collection $roles): array
    {
        if ($this->before->admin || $roles->isEmpty()) {
            return [];
        }
        $foreign = Models::role()->whereRaw('HEX(guard_name) <> ?', [strtoupper(bin2hex(Models::guard()))])
            ->toBase()->reorder()->select('name');

        return array_fill_keys(Models::role()->whereKey($roles->pluck('id')->all())->whereIn('name', $foreign)->pluck('id')->all(), true);
    }

    /** La política de un rol propio o sensible solo puede cambiarla el administrador. */
    private function canChangePolicy(Role $role): bool
    {
        return $this->canEdit($role) && ($this->before->admin
            || (! in_array($role->id, $this->before->roleIds, true) && ! in_array($role->name, $this->sensitive, true)));
    }

    /** Comprueba el contenido entrante y saliente incluso si la política anterior está inactiva. */
    public function assignablePolicyRoles(Collection $roles, DelegationPolicy $policy): Collection
    {
        $this->loadAuthority();
        $ids = $roles->pluck('delegationPolicy.id')->filter()->push($policy->id)->unique();
        $pivots = $this->policyPermissions($ids);
        if (! $this->before->policyManager || ! $this->within($pivots[$policy->id] ?? [])) {
            return $roles->take(0);
        }
        $candidates = $roles->filter(fn ($role) => $this->canChangePolicy($role)
            && $this->within($pivots[$role->getRelation('delegationPolicy')?->id] ?? []))->keyBy('id');
        $allowed = $this->controlled($candidates);

        return $candidates->filter(fn ($role) => isset($allowed[$role->id]))->values()->map(fn ($role) => $this->roleFields($role));
    }

    /**
     * El control previo del objetivo cubre todos los roles conservados. Agregar uno
     * exige validar su P y su Q activa completa contra D, incluso en la propia cuenta.
     * El contrato de identidad recibe el conjunto final de cada candidato por separado.
     */
    public function assignableRoles(Collection $roles, ?Model $target, array $current): Collection
    {
        $this->loadAuthority();
        $pivots = $this->policyPermissions($roles->filter(fn ($role) => $role->getRelation('delegationPolicy')?->active)
            ->pluck('delegation_policy_id')->unique());

        return $roles->filter(function ($role) use ($pivots, $target, $current) {
            if (! is_int($role->getKey()) || $role->getKey() < 1
                || (! $this->before->admin && in_array($role->name, $this->sensitive, true))
                || ! $this->within($role->permissions->modelKeys())
                || ! $this->within($pivots[$role->delegation_policy_id] ?? [])) {
                return false;
            }
            try {
                app(AdministrativeIdentity::class)->assertRoles($this->actor, $target, array_values(array_unique([...$current, $role->id])));
            } catch (AuthorizationException|ValidationException) {
                return false;
            }

            return $this->canEdit($role);
        })->values()->map(fn ($role) => $this->roleFields($role));
    }

    /** Evalúa una sola vez a cada miembro y descarta todos sus roles candidatos si falla. */
    private function controlled(Collection $candidates): array
    {
        if ($candidates->isEmpty()) {
            return [];
        }

        $allowed = array_fill_keys($candidates->keys()->all(), true);
        Models::user()->whereHas('roles', fn ($query) => $query->whereKey($candidates->keys()->all()))
            ->with(['permissions', 'roles.permissions', 'roles.delegationPolicy'])
            ->chunkById(250, function ($members) use (&$allowed) {
                $this->loadPolicies($members);
                foreach ($members as $member) {
                    $affected = array_intersect_key(array_flip($member->getRelation('roles')->modelKeys()), $allowed);
                    if ($affected && ! $this->controls($member)) {
                        $allowed = array_diff_key($allowed, $affected);
                    }
                }

                return $allowed !== [];
            });

        return $allowed;
    }

    /**
     * Lee los pivotes de Q activa como targetAuthorityFootprint. Un scope de Permission
     * no debe ocultar una concesión inválida al evaluar el alcance sobre un miembro.
     */
    private function loadPolicies(Collection $members): void
    {
        $ids = $members->flatMap(fn ($member) => $member->getRelation('roles'))
            ->filter(fn ($role) => $role->getRelation('delegationPolicy')?->active)->pluck('delegation_policy_id')->unique();
        $this->policyPermissions = $this->policyPermissions($ids);
    }

    /** Lee el contenido real de los pivotes, incluidos permisos ocultos por scopes. */
    private function policyPermissions(Collection $ids): array
    {
        $permissions = [];
        if ($ids->isNotEmpty()) {
            foreach (DB::table('lpm_policy_permission')->whereIn('delegation_policy_id', $ids)->get() as $pivot) {
                $permissions[$pivot->delegation_policy_id][] = (int) $pivot->permission_id;
            }
        }

        return $permissions;
    }

    /** Comprueba la identidad anfitriona incluso para administradores y todos los roles del miembro. */
    private function controls(Model $member): bool
    {
        try {
            app(AdministrativeIdentity::class)->assertAccountControl($this->actor, $member->withoutRelations());
        } catch (AuthorizationException|ValidationException) {
            return false;
        }

        if (! $this->within($member->getRelation('permissions')->modelKeys())) {
            return false;
        }
        foreach ($member->getRelation('roles') as $role) {
            if (! $this->canEdit($role)
                || (! $this->before->admin && in_array($role->name, $this->sensitive, true))
                || ! $this->within($role->permissions->modelKeys())
                || ! $this->within($this->policyPermissions[$role->delegation_policy_id] ?? [])) {
                return false;
            }
        }

        return true;
    }

    /** Exige IDs enteros positivos, existentes en el guard y cubiertos por D previo. */
    private function within(array $ids): bool
    {
        foreach ($ids as $id) {
            if (! is_int($id) || $id < 1 || ! isset($this->validPermissions[$id])) {
                return false;
            }
        }

        return $this->before->admin || array_diff($ids, $this->before->permissionIds) === [];
    }
}
