<?php

namespace Ahinest\LaravelPermissionManager\Authorization;

use Ahinest\LaravelPermissionManager\Contracts\AdministrativeIdentity;
use Ahinest\LaravelPermissionManager\Contracts\SensitiveRoleResolver;
use Ahinest\LaravelPermissionManager\Models\DelegationPolicy;
use Ahinest\LaravelPermissionManager\Models\Role as PackageRole;
use Ahinest\LaravelPermissionManager\Services\RoleHierarchy;
use Ahinest\LaravelPermissionManager\Support\ConfiguredSensitiveRoles;
use Ahinest\LaravelPermissionManager\Support\Models;
use Ahinest\LaravelPermissionManager\Support\UnrestrictedAdministrativeIdentity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasPermissions;
use Spatie\Permission\Traits\HasRoles;

/**
 * Control previo de miembros bajo el bloqueo de escritura. Solo vive durante
 * una comprobación. Ante cualquier duda el servicio repite el recorrido
 * individual para conservar la primera denegación y su excepción original.
 *
 * @internal
 */
final readonly class LockedRoleChecks
{
    private const BATCH = 250;

    private ?int $level;

    /** Recibe exclusivamente datos persistidos tras adquirir la fila de coordinación. */
    public function __construct(
        private Model $actor,
        private DelegationAuthoritySnapshot $before,
        private RoleHierarchy $hierarchy,
        private array $sensitive,
        Collection $roles,
    ) {
        $this->level = $roles->isEmpty() || $roles->contains(fn ($role) => ! $hierarchy->validLevel($role->level))
            ? null : (int) $roles->min('level');
    }

    /** Las relaciones personalizadas pueden depender de la instancia o de su ámbito. */
    public static function supportsModelsAndContracts(): bool
    {
        if (app(AdministrativeIdentity::class)::class !== UnrestrictedAdministrativeIdentity::class
            || app(SensitiveRoleResolver::class)::class !== ConfiguredSensitiveRoles::class
            || config('permission.models.role') !== PackageRole::class || config('permission.models.permission') !== Permission::class) {
            return false;
        }

        $user = Models::user()->getModel();
        // La comparación de claves de texto en SQL puede diferir de la de Eloquent al enlazar un lote.
        if ($user->getKeyType() !== 'int') {
            return false;
        }
        foreach ([$user, new PackageRole, new Permission, new DelegationPolicy] as $model) {
            if ($model->getGlobalScopes() !== []) {
                return false;
            }
        }

        return (new ReflectionMethod($user, 'roles'))->getFileName() === (new ReflectionMethod(HasRoles::class, 'roles'))->getFileName()
            && (new ReflectionMethod($user, 'permissions'))->getFileName() === (new ReflectionMethod(HasPermissions::class, 'permissions'))->getFileName();
    }

    /**
     * Comprueba todos los consumidores, incluso vacíos. Devuelve los roles propios
     * afectados para recalcular D, o null si se requieren controles individuales.
     */
    public function consumers(DelegationPolicy $policy): ?array
    {
        $owned = [];
        $ok = $policy->roles()->chunkById(self::BATCH, function ($roles) use (&$owned) {
            if (! $this->before->admin && $this->ambiguous($roles)) {
                return false;
            }
            foreach ($roles as $role) {
                if (! $this->canEdit($role)) {
                    return false;
                }
                if (in_array($role->id, $this->before->roleIds, true)) {
                    if (! $this->before->admin) {
                        return false;
                    }
                    $owned[] = $role->id;
                }
            }

            return $this->members($roles->modelKeys());
        });

        return $ok ? $owned : null;
    }

    /** Compara nombres con la intercalación de la base y guards byte a byte. */
    private function ambiguous(Collection $roles): bool
    {
        $foreign = Models::role()->whereRaw('HEX(guard_name) <> ?', [strtoupper(bin2hex(Models::guard()))])
            ->toBase()->select('name');

        return Models::role()->whereKey([...$this->before->roleIds, ...$roles->pluck('id')->all()])
            ->whereIn('name', $foreign)->exists();
    }

    /** Conserva el control de roles sensibles aun cuando no tengan titulares. */
    public function roleMembers(Role $role): bool
    {
        return ($this->before->admin || ! in_array($role->name, $this->sensitive, true))
            && $this->members([$role->id]);
    }

    /** Cada cuenta se comprueba una vez por bloque con todos sus roles, incluidos los ajenos al cambio. */
    private function members(array $ids): bool
    {
        return Models::user()->whereHas('roles', fn ($query) => $query->whereKey($ids))
            ->with(['permissions', 'roles.permissions', 'roles.delegationPolicy'])
            ->chunkById(self::BATCH, function ($members) use ($ids) {
                $policies = $this->activePermissions($members);
                $permissions = [];
                foreach ($members as $member) {
                    app(AdministrativeIdentity::class)->assertAccountControl($this->actor, $member->withoutRelations());
                    $roles = $member->getRelation('roles');
                    if (! array_intersect($ids, $roles->modelKeys())) {
                        return false;
                    }
                    $sets = [$member->getRelation('permissions')->modelKeys()];
                    foreach ($roles as $role) {
                        if (! $this->canEdit($role)) {
                            return false;
                        }
                        $sets[] = $role->getRelation('permissions')->modelKeys();
                        $sets[] = $policies[$role->delegation_policy_id] ?? [];
                    }
                    foreach (array_merge(...$sets) as $id) {
                        if (! is_int($id) || $id < 1) {
                            return false;
                        }
                        $permissions[$id] = true;
                    }
                }

                return $this->within(array_keys($permissions));
            });
    }

    /** Consulta el pivote real de Q activa, incluso si falta el permiso asociado. */
    private function activePermissions(Collection $members): array
    {
        $ids = $members->flatMap(fn ($member) => $member->getRelation('roles'))
            ->filter(fn ($role) => $role->getRelation('delegationPolicy')?->active)
            ->pluck('delegation_policy_id')->unique();
        $permissions = [];
        foreach ($ids->chunk(self::BATCH) as $chunk) {
            foreach (DB::table('lpm_policy_permission')->whereIn('delegation_policy_id', $chunk)->get() as $pivot) {
                $permissions[$pivot->delegation_policy_id][] = (int) $pivot->permission_id;
            }
        }

        return $permissions;
    }

    /** La unión está cubierta solo si cada huella está cubierta. También se valida el catálogo del administrador. */
    private function within(array $ids): bool
    {
        if (! $this->before->admin && array_diff($ids, $this->before->permissionIds)) {
            return false;
        }
        foreach (array_chunk($ids, self::BATCH) as $chunk) {
            $found = Permission::query()->whereKey($chunk)->get()->filter(fn ($p) => $p->guard_name === Models::guard());
            if ($found->count() !== count($chunk)) {
                return false;
            }
        }

        return true;
    }

    /** Aplica el guard exacto, sensibilidad y la excepción de igualdad solo al mismo rol propio. */
    private function canEdit(Role $role): bool
    {
        if ($role->guard_name !== Models::guard()) {
            return false;
        }

        return $this->before->admin || (! in_array($role->name, $this->sensitive, true)
            && $this->level !== null && $this->hierarchy->validLevel($role->level)
            && ($this->level < (int) $role->level || ($this->level === (int) $role->level
                && config('permission-manager.levels.allow_same_owned_role', false)
                && in_array($role->id, $this->before->roleIds, true))));
    }
}
