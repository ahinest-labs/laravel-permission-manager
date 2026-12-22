<?php

namespace Ahinest\LaravelPermissionManager\Authorization;

use Ahinest\LaravelPermissionManager\Contracts\ActorEligibility;
use Ahinest\LaravelPermissionManager\Contracts\AdministrativeIdentity;
use Ahinest\LaravelPermissionManager\Data\UserOperation;
use Ahinest\LaravelPermissionManager\Services\PermissionDelegationService;
use Ahinest\LaravelPermissionManager\Services\RoleHierarchy;
use Ahinest\LaravelPermissionManager\Support\Models;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Guard;
use Spatie\Permission\Models\Role;

/**
 * Compone identidad persistida, entrada funcional, jerarquía y control del objetivo.
 * Los servicios escritores la invocan después de adquirir el bloqueo RBAC.
 */
class RbacMutationAuthorization
{
    public const TRASHED_ABILITIES = ['users.trashed.view', 'users.restore', 'users.force-delete'];

    /**
     * Compone las comprobaciones de delegación y jerarquía para autorizar mutaciones.
     */
    public function __construct(private readonly PermissionDelegationService $delegation, private readonly RoleHierarchy $hierarchy) {}

    /**
     * Detecta también las extensiones inyectadas sin registrar un enlace en el contenedor.
     *
     * @internal
     */
    public function supportsCatalogProjection(): bool
    {
        return $this::class === self::class && $this->hierarchy::class === RoleHierarchy::class
            && $this->delegation->supportsCatalogProjection();
    }

    /**
     * Recarga al operador y exige elegibilidad y la entrada funcional indicada por ability.
     *
     * Valida todos sus roles y calcula permisos desde relaciones persistidas; el administrador
     * exacto conserva su entrada global salvo en la gestión de cuentas eliminadas.
     * No adquiere el lock. El servicio escritor debe hacerlo.
     *
     * @throws AuthorizationException Si falta elegibilidad o autoridad funcional.
     * @throws ValidationException Si un rol es ambiguo o pertenece a otro guard.
     */
    public function actor(Model $actor, string $ability): Model
    {
        return $this->evaluateActor($actor, $ability)[0];
    }

    /**
     * Reúne los datos de la entrada funcional para una única proyección informativa.
     * La consulta de roles gestionables requiere roles.update incluso sin roles.view.
     *
     * @internal
     */
    public function roleProjection(Model $actor, bool $manageable): RoleCatalogProjection
    {
        [$actor, $before, $roles, $admin, $effective] = $this->evaluateActor($actor, $manageable ? 'roles.update' : 'roles.view');
        $abilities = config('permission-manager.abilities', []);

        return new RoleCatalogProjection(
            $actor, $this->delegation, $this->hierarchy, $before, $roles,
            $this->hasEntry($admin, $effective, $abilities['roles.update'] ?? []),
            $this->hasEntry($admin, $effective, $abilities['roles.permissions'] ?? []),
        );
    }

    /**
     * Recarga y valida al operador en cada invocación. Los escritores solo reciben
     * el modelo y siempre repiten esta evaluación dentro de su propia transacción.
     *
     * @return array{Model, DelegationAuthoritySnapshot, Collection, bool, array}
     */
    private function evaluateActor(Model $actor, string $ability): array
    {
        $before = $this->delegation->snapshot($actor);
        $actor = Models::user()->whereKey($actor->getKey())->firstOrFail();
        $this->require(app(ActorEligibility::class)->allows($actor));
        $roles = $actor->roles()->get();
        foreach ($roles as $role) {
            $this->role($role);
        }
        $names = config('permission-manager.abilities', [])[$ability] ?? [];
        $effective = $this->effectiveNames($actor);
        $admin = $this->delegation->isAdmin($actor);
        if (in_array($ability, self::TRASHED_ABILITIES, true)) {
            $this->require($admin
                && config('permission-manager.accounts.manage_trashed') === true
                && config('permission-manager.accounts.detach_authority_on_delete') === true
                && in_array(SoftDeletes::class, class_uses_recursive($actor), true)
                && method_exists($actor, 'trashed') && ! $actor->trashed()
                && Guard::getNames($actor)->containsStrict(Models::guard())
                && is_array($names)
                && collect($names)->contains(fn ($name) => is_string($name) && trim($name) !== '' && in_array($name, $effective, true)));
        } else {
            $this->require($this->hasEntry($admin, $effective, $names));
        }

        return [$actor, $before, $roles, $admin, $effective];
    }

    /** Lee los nombres efectivos directamente de las relaciones persistidas del guard. */
    private function effectiveNames(Model $actor): array
    {
        return $actor->permissions()->get()->merge($actor->roles()->with('permissions')->get()->flatMap(fn ($role) => $role->permissions))
            ->filter(fn ($permission) => $permission->guard_name === Models::guard())->pluck('name')->all();
    }

    /**
     * Proyecta entradas informativas ordinarias tras verificar al operador en la misma lectura.
     * La papelera conserva su autorización específica. No autoriza escrituras.
     *
     * @internal
     */
    public function ordinaryEntries(Model $actor, array $abilities): array
    {
        $names = config('permission-manager.abilities', []);
        try {
            $effective = $this->effectiveNames($actor);
            $admin = $this->delegation->isAdmin($actor);
        } catch (AuthorizationException|ValidationException) {
            return array_fill_keys($abilities, false);
        }

        $entries = [];
        foreach ($abilities as $ability) {
            $entries[$ability] = ! in_array($ability, self::TRASHED_ABILITIES, true)
                && $this->hasEntry($admin, $effective, $names[$ability] ?? []);
        }

        return $entries;
    }

    /** Aplica la entrada funcional ordinaria, excluidas las operaciones de papelera. */
    private function hasEntry(bool $admin, array $effective, mixed $names): bool
    {
        return $admin || (is_array($names) && array_intersect($names, $effective) !== []);
    }

    /**
     * Recarga al administrador y una cuenta eliminada sin levantar otros scopes del anfitrión.
     * Sin operación exige consulta. Para escrituras revalida la reserva y los atributos
     * bajo el bloqueo del llamador. Nunca trata la ausencia de roles como autorización.
     *
     * @return array{Model, Model} Operador y objetivo persistidos.
     *
     * @throws AuthorizationException Si falta autoridad, identidad o un objetivo admisible.
     */
    public function trashedAccount(Model $actor, Model $target, ?UserOperation $operation = null, array $attributes = []): array
    {
        $this->require(in_array($operation, [null, UserOperation::Restore, UserOperation::ForceDelete], true));
        $actor = $this->actor($actor, $operation ? 'users.'.$operation->value : 'users.trashed.view');
        Models::connection($target);
        $query = Models::user();
        $model = $query->getModel();
        $this->require($target->exists && $target->getKey() !== null && $target::class === $model::class
            && $target->getTable() === $model->getTable());
        if (! method_exists($model, 'getQualifiedDeletedAtColumn')) {
            throw new AuthorizationException('A SoftDeletes account model is required.');
        }
        // Equivalente a onlyTrashed para la clase de usuario configurada en tiempo de ejecución.
        $target = $query->withoutGlobalScope(SoftDeletingScope::class)
            ->whereNotNull($model->getQualifiedDeletedAtColumn())->whereKey($target->getKey())->first();
        if (! $target || ! Guard::getNames($target)->containsStrict(Models::guard()) || Models::hasAssignments($target)) {
            throw new AuthorizationException('A soft-deleted account without assignments is required.');
        }
        $identity = app(AdministrativeIdentity::class);
        $identity->assertAccountControl($actor, $target);
        if ($operation !== null) {
            $identity->assertAccountMutation($actor, $target, $operation, $attributes);
        }

        return [$actor, $target];
    }

    /**
     * Recarga un rol y exige una identidad inequívoca en el guard y conexión configurados.
     *
     * @throws ValidationException Si el rol no existe o su identidad es incompatible.
     */
    public function role(Role $role): Role
    {
        Models::connection($role);
        $role = $role->exists ? Models::role()->find($role->getKey()) : null;
        if (! $role || $role->guard_name !== Models::guard() || Models::role()->where('name', $role->name)->count() !== 1) {
            throw ValidationException::withMessages(['roles' => 'An unambiguous role in the configured guard is required.']);
        }

        return $role;
    }

    /**
     * Recarga la cuenta objetivo y comprueba su jerarquía y toda su autoridad actual.
     *
     * Incluye permisos directos, P, Q activa e identidades sensibles; no autoriza aún
     * una modificación concreta de atributos o asignaciones.
     *
     * @throws AuthorizationException Si el operador no puede controlar la cuenta.
     */
    public function target(Model $actor, Model $target): Model
    {
        $this->delegation->targetAuthorityFootprint($target);
        $target = Models::user()->whereKey($target->getKey())->firstOrFail();
        foreach ($target->roles()->get() as $role) {
            $this->role($role);
        }
        $this->require($this->hierarchy->canEditUser($actor, $target));
        $this->delegation->assertCanControlAccount($actor, $target);

        return $target;
    }

    /**
     * Exige accounts.control y comprueba el alcance sobre la cuenta persistida.
     *
     * Es una comprobación complementaria: el anfitrión debe autorizar también su operación
     * específica y coordinar la escritura; este método no inicia una transacción.
     */
    public function accountControl(Model $actor, Model $target): Model
    {
        return $this->target($this->actor($actor, 'accounts.control'), $target);
    }

    /**
     * Interrumpe la operación cuando una condición de autoridad no se cumple.
     *
     * @throws AuthorizationException Si allowed es false.
     */
    public function require(bool $allowed): void
    {
        if (! $allowed) {
            throw new AuthorizationException('Insufficient functional or hierarchical authority.');
        }
    }
}
