<?php

namespace Ahinest\LaravelPermissionManager\Services;

use Ahinest\LaravelPermissionManager\Authorization\RbacMutationAuthorization;
use Ahinest\LaravelPermissionManager\Authorization\UserAuthorityRules;
use Ahinest\LaravelPermissionManager\Contracts\AdministrativeIdentity;
use Ahinest\LaravelPermissionManager\Contracts\TransactionalAuditStore;
use Ahinest\LaravelPermissionManager\Contracts\UserAccountWriter;
use Ahinest\LaravelPermissionManager\Data\UserOperation;
use Ahinest\LaravelPermissionManager\Events\UserAuthorityChanged;
use Ahinest\LaravelPermissionManager\Support\AuditContext;
use Ahinest\LaravelPermissionManager\Support\AuditState;
use Ahinest\LaravelPermissionManager\Support\Models;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Frontera autorizada del ciclo de cuentas y sus asignaciones en una transacción RBAC.
 */
class AuthorizedUserMutation
{
    /**
     * Coordina el ciclo de cuenta y sus asignaciones bajo autorización y una sola transacción RBAC.
     *
     * Recarga la autoridad tras el lock, comprueba jerarquía y estado actual antes de invocar
     * UserAccountWriter, valida roles/permisos explícitos y protege al último administrador.
     * Con accounts.detach_authority_on_delete, Delete retira la autoridad antes del
     * adaptador y exige una eliminación lógica o física persistida sin asignaciones.
     * Restore y ForceDelete requieren manage_trashed y un almacén de auditoría.
     * Emite diferencias efectivas y UserAuthorityChanged e invalida caché al terminar.
     * No llamar dentro de una transacción externa MariaDB/MySQL. Los fallos anteriores
     * al commit revierten las tablas participantes; un error de caché posterior no deshace el commit.
     *
     * @param  Model  $actor  Operador persistido con la entrada users correspondiente.
     * @param  UserOperation  $operation  Operación del ciclo de cuenta autorizada por el anfitrión.
     * @param  Model|null  $target  Null solo para Create; cuenta persistida en las demás operaciones.
     * @param  array  $attributes  Datos cuya validación y persistencia corresponden al anfitrión.
     * @param  array|null  $roles  IDs finales. Omitir al eliminar, restaurar o purgar.
     * @param  array|null  $permissions  IDs directos finales. Omitir al eliminar, restaurar o purgar.
     * @return Model Cuenta recargada con relaciones, o el modelo eliminado para Delete o ForceDelete.
     *
     * @throws AuthorizationException Si falta autoridad sobre la operación o cuenta.
     * @throws ValidationException Si la operación, asignaciones o protección administrativa son inválidas.
     * @throws LogicException Si el adaptador cambia identidad o no persiste el objetivo requerido.
     */
    public function execute(Model $actor, UserOperation $operation, ?Model $target, array $attributes, ?array $roles = null, ?array $permissions = null): Model
    {
        return app(RbacWriteTransaction::class)->run(function () use ($actor, $operation, $target, $attributes, $roles, $permissions) {
            $authorization = app(RbacMutationAuthorization::class);
            if (in_array($operation, [UserOperation::Restore, UserOperation::ForceDelete], true)) {
                if (! $target || $roles !== null || $permissions !== null) {
                    throw ValidationException::withMessages(['user' => 'A deleted target and omitted assignment lists are required.']);
                }

                return $this->mutateTrashed($authorization, $actor, $operation, $target, $attributes);
            }
            $actor = $authorization->actor($actor, 'users.'.$operation->value);
            if (($operation === UserOperation::Create) !== ($target === null)) {
                throw ValidationException::withMessages(['user' => 'Create requires no target; other operations require a persisted target.']);
            }
            $target = $target ? $authorization->target($actor, $target) : null;
            app(AdministrativeIdentity::class)->assertAccountMutation($actor, $target, $operation, $attributes);
            $admins = app(EligibleAdministrator::class);
            $wasAdmin = $target && $admins->qualifies($target);
            $detach = $operation === UserOperation::Delete
                && config('permission-manager.accounts.detach_authority_on_delete', false) === true;
            if ($detach) {
                if ($roles || $permissions) {
                    throw ValidationException::withMessages(['user' => 'Delete cannot grant roles or direct permissions.']);
                }
                // La retirada es parte de users.delete y sigue sujeta a las reglas de autoridad.
                $rules = app(UserAuthorityRules::class);
                $rules->roles($actor, $target, []);
                $rules->permissions($actor, $target, []);
            } else {
                if ($roles !== null) {
                    $authorization->actor($actor, 'users.roles');
                    app(UserAuthorityRules::class)->roles($actor, $target, $roles);
                }
                if ($permissions !== null) {
                    $authorization->actor($actor, 'users.permissions');
                    app(UserAuthorityRules::class)->permissions($actor, $target, $permissions);
                }
            }
            $target ??= Models::user()->newModelInstance();
            $before = $target->exists ? AuditState::memberships($target) : ['roles' => [], 'direct_permissions' => []];
            // Compara atributos de cuenta localmente sin incluir sus valores en los eventos.
            $accountBefore = $target->getAttributes();
            $originalId = $target->getKey();
            if ($detach) {
                $target->syncRoles([]);
                $target->syncPermissions([]);
            }
            app(UserAccountWriter::class)->persist($target, $operation, $attributes);
            Models::connection($target);
            if (($originalId !== null && $target->getKey() !== $originalId) || ($operation !== UserOperation::Delete && ! $target->exists)) {
                throw new LogicException('Account adapter must persist the same target identity.');
            }
            if ($detach) {
                $this->assertDeletionPersisted($target);
            } elseif ($operation !== UserOperation::Delete) {
                if ($roles !== null) {
                    $target->syncRoles(Models::role()->whereKey($roles)->get());
                }
                if ($permissions !== null) {
                    $target->syncPermissions($permissions);
                }
            }
            $admins->protect($wasAdmin);
            $after = AuditState::memberships($target);
            $audit = app(AuthorityAuditTrail::class)->record($actor->getKey(), 'user', $target->getKey(), 'user.'.$operation->value, $before, $after);
            $accountAfter = $operation === UserOperation::Delete ? [] : $target->fresh()->getAttributes();
            foreach ([$target->getCreatedAtColumn(), $target->getUpdatedAtColumn()] as $timestamp) {
                unset($accountBefore[$timestamp], $accountAfter[$timestamp]);
            }
            event(new UserAuthorityChanged($actor->getKey(), $target->getKey(), $operation->value, $audit, app(AuditContext::class)->correlationId(), $accountBefore !== $accountAfter));

            return $operation === UserOperation::Delete ? $target : $target->fresh(['roles', 'permissions']);
        });
    }

    /**
     * Comprueba la fila original sin scopes que puedan ocultar una cuenta aún activa.
     * Las relaciones de Spatie acotan los pivotes por tipo e identificador del objetivo.
     *
     * @throws LogicException Si el adaptador no eliminó la cuenta o persisten asignaciones.
     */
    private function assertDeletionPersisted(Model $target): void
    {
        $account = Models::user()->withoutGlobalScopes()->whereKey($target->getKey());
        $model = $account->getModel();
        if (in_array(SoftDeletes::class, class_uses_recursive($model), true)) {
            (new SoftDeletingScope)->apply($account, $model);
        }
        if ($account->exists()) {
            throw new LogicException('Account adapter must persist the deletion.');
        }
        if (Models::hasAssignments($target)) {
            throw new LogicException('Deleted account must have no roles or direct permissions.');
        }
    }

    /**
     * Restaura o purga una cuenta sin autoridad dentro de la transacción ya adquirida.
     * El operador es un administrador elegible antes del cambio. Debe quedar al menos uno.
     *
     * @throws LogicException Si falta auditoría durable o no se persiste la transición exigida.
     */
    private function mutateTrashed(
        RbacMutationAuthorization $authorization,
        Model $actor,
        UserOperation $operation,
        Model $target,
        array $attributes,
    ): Model {
        [$actor, $target] = $authorization->trashedAccount($actor, $target, $operation, $attributes);
        if (! app()->bound(TransactionalAuditStore::class)) {
            throw new LogicException('Restore and ForceDelete require a TransactionalAuditStore.');
        }
        $id = $target->getKey();
        $before = AuditState::accountLifecycle($target);
        app(UserAccountWriter::class)->persist($target, $operation, $attributes);
        Models::connection($target);
        if ($target->getKey() !== $id || Models::hasAssignments($target)) {
            throw new LogicException('The account must retain its identity and have no assignments.');
        }

        // Solo la comprobación de desaparición física debe ignorar los scopes anfitriones.
        $query = Models::user()->whereKey($id);
        if ($operation === UserOperation::ForceDelete) {
            $query->withoutGlobalScopes();
        }
        $persisted = $query->first();
        $after = AuditState::accountLifecycle($persisted);
        $expected = $operation === UserOperation::Restore ? 'present' : 'absent';
        if ($before['account_state'] !== 'trashed' || $after['account_state'] !== $expected) {
            throw new LogicException('Account adapter must persist the requested lifecycle transition.');
        }
        app(EligibleAdministrator::class)->protect(true);
        $audit = app(AuthorityAuditTrail::class)->record($actor->getKey(), 'user', $id, 'user.'.$operation->value, $before, $after);
        event(new UserAuthorityChanged($actor->getKey(), $id, $operation->value, $audit, app(AuditContext::class)->correlationId(), true));

        return $persisted ? $persisted->load(['roles', 'permissions']) : $target;
    }
}
