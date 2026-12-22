# Integración de cuentas, autoridad y auditoría

[English version](integration.md)

## Transacción compartida

`AuthorizedUserMutation::execute(actor, UserOperation, target|null, attributes, roles|null, permissions|null)` es la entrada pública para crear, actualizar, suspender, reactivar, eliminar, restaurar o purgar cuentas. La creación exige un objetivo nulo y las demás operaciones exigen una cuenta persistida. Para crear, actualizar, suspender o reactivar, `roles` y `permissions` aceptan IDs enteros existentes del guard configurado. `null` conserva la relación y `[]` la vacía. Crear sin relaciones produce una cuenta sin autoridad. Omitir ambas listas en `Delete`, `Restore` y `ForceDelete`.

El servicio abre su propia transacción, bloquea la fila común y recarga al operador y al objetivo. Comprueba la elegibilidad y el permiso funcional. Para cuentas existentes sin marca de borrado, comprueba la jerarquía y toda la autoridad actual del objetivo. La [restauración y la eliminación definitiva](#restauración-y-eliminación-definitiva) exigen un administrador global con permiso explícito. El servicio protege al último administrador elegible y emite `UserAuthorityChanged`.

El paquete valida las asignaciones actuales y finales frente al D previo del operador. Para las asignaciones explícitas, el adaptador persiste la cuenta antes de que el paquete sincronice las relaciones. Cuando está habilitada, la [retirada por eliminación](#eliminación-de-cuentas-y-softdeletes) sucede antes de invocar al adaptador.

Cualquier excepción antes del commit revierte las escrituras en las tablas transaccionales participantes. Un fallo posterior de caché no deshace el commit. [Reconciliar el estado persistido](security.es.md) antes de reintentar.

No envolver este servicio en una transacción MariaDB/MySQL externa. Cada entrada autorizada es propietaria de su transacción. `UserAuthorityRules` comparte comprobaciones de lectura entre consultas y escrituras, sin exponer un contexto capaz de saltarse autorización. No llamar a replaceRoles desde el adaptador: pasar los IDs a execute.

## Contrato del anfitrión

Vincular `Contracts\UserAccountWriter` a una implementación de `persist(Model $target, UserOperation $operation, array $attributes): void`. Recibe el modelo NUEVO o actualizado desde persistencia y debe validar su allowlist, guardar exclusivamente atributos propios de cuenta y, si corresponde, revocar sesiones/tokens en la misma conexión. Para Delete puede usar soft delete. Debe mantener la identidad del objetivo, no editar RBAC, no abrir/confirmar la transacción ni ejecutar SMTP, HTTP o push. El servicio verifica identidad persistida y conexión tras el adaptador.

Es código confiable del anfitrión, no un callback elegido por el cliente. PHP arbitrario, listeners, SQL, Spatie directo o modificaciones de configuración externas no están interceptados por el paquete. Las tablas adicionales deben declararse en `transaction_tables`. La inspección rechaza tablas ausentes o no InnoDB antes de escribir en MariaDB/MySQL.

`UserAuthorityChanged` acepta actorId, targetId y operation, además de audit, correlationId y accountChanged opcionales, sin atributos ni contraseñas. Sigue notificando invocaciones aceptadas; AuthorityAudit representa únicamente cambios efectivos. El anfitrión debe separar efectos de cuenta y asignaciones, evitando registrar dos veces la misma modificación RBAC. Los efectos externos deben esperar al commit.

## Eliminación de cuentas y SoftDeletes

Con `accounts.detach_authority_on_delete` ausente o en `false` (valor predeterminado), el paquete conserva el comportamiento del anfitrión. En Spatie Permission 6 y 8, los eventos de Eloquent retiran las asignaciones al eliminar físicamente una cuenta. Con `SoftDeletes`, una llamada a `delete()` marca la fila como eliminada y Spatie conserva los roles y permisos directos.

Para que el paquete retire ambos conjuntos al eliminar una cuenta, añadir esta entrada a `config/permission-manager.php`. Solo el anfitrión decide la política. No leerla de la solicitud ni de los atributos de cuenta.

```php
'accounts' => ['detach_authority_on_delete' => true],
```

Con `UserAccountWriter` vinculado, un operador autorizado y una cuenta vigente, la llamada es la misma para ambos tipos de eliminación.

```php
use Ahinest\LaravelPermissionManager\Data\UserOperation;
use Ahinest\LaravelPermissionManager\Services\AuthorizedUserMutation;

$deleted = app(AuthorizedUserMutation::class)->execute(
    actor: $actor,
    operation: UserOperation::Delete,
    target: $target,
    attributes: [],
);
```

1. Bajo el bloqueo de `RbacWriteTransaction`, el paquete comprueba `users.delete`, elegibilidad, jerarquía, identidad administrativa y toda la autoridad previa del objetivo. Valida los conjuntos finales vacíos, incluido `assertRoles`. La retirada forma parte de `Delete` y no exige `users.roles` ni `users.permissions`. Las listas con IDs producen `ValidationException`.
2. El paquete captura las asignaciones y las retira mediante Spatie. Después, `UserAccountWriter::persist` debe eliminar la cuenta, por ejemplo con `$target->delete()`, y revocar las sesiones o tokens que correspondan en la misma conexión. El adaptador no toca RBAC ni administra la transacción.
3. El paquete comprueba en la base de datos que la fila ya no existe o que la columna de `SoftDeletes` tiene valor. Si la cuenta sigue activa o quedan asignaciones, lanza `LogicException`. También protege al último administrador elegible.
4. Si hubo retiradas, un único `AuthorityAudit` de tipo `user.delete` registra los cambios reales en `roles` y `direct_permissions` sin borrar el historial anterior. `UserAuthorityChanged` se emite dentro de la transacción con la misma correlación y con `audit = null` si la autoridad no cambió. Para conservar el historial se requiere `TransactionalAuditStore`.

Un fallo del adaptador, de una comprobación, del almacén de auditoría o de un listener síncrono antes del commit revierte la eliminación, las asignaciones, las revocaciones y las escrituras de auditoría en las tablas transaccionales participantes. La caché de Spatie se invalida después del commit o rollback.

## Restauración y eliminación definitiva

### Actualización desde v1.1.1

Ambas opciones de `accounts` valen `false` por defecto. Si se omiten, las cinco operaciones anteriores y la forma de `capabilities()` se conservan. Para activar el módulo, el modelo debe usar `SoftDeletes`. Vincular `TransactionalAuditStore`, preparar sus tablas y adaptar primero `UserAccountWriter` y los controles de identidad que distingan los casos de `UserOperation`. No se requieren migraciones del paquete.

Incorporar estas claves en `config/permission-manager.php` sin sobrescribir las demás opciones del anfitrión.

```php
'accounts' => [
    'detach_authority_on_delete' => true,
    'manage_trashed' => true,
],
```

Dentro del mapa `abilities` existente, asociar cada entrada a nombres de permisos reales del catálogo del anfitrión. Estos nombres son ejemplos. El paquete no crea permisos ni acepta que una solicitud active el módulo.

```php
'users.trashed.view' => ['trash.view'],
'users.restore' => ['trash.restore'],
'users.force-delete' => ['trash.purge'],
```

### Autorización y capacidades

Cada entrada exige un operador persistido, elegible y administrador global según `PermissionDelegationService` y `AdministrativeIdentity`. Además debe tener al menos uno de los permisos configurados para esa entrada, directo o heredado, con nombre y guard exactos. Una lista vacía o ausente deniega el acceso incluso al administrador. La consulta y las dos escrituras son independientes.

Con `manage_trashed=true`, `AuthorityQueryService::capabilities($actor)` añade las tres claves anteriores. Si falta la retirada automática de autoridad o el modelo no usa `SoftDeletes`, valen `false`. Sin almacén de auditoría, ambas escrituras figuran como no disponibles. Para un objetivo concreto, `trashedUserCapabilities` exige `users.trashed.view` y proyecta `can_restore` y `can_force_delete` con atributos vacíos. Las consultas ordinarias siguen excluyendo cuentas eliminadas. No se añaden rutas HTTP.

El anfitrión obtiene el objetivo en su propio ámbito de acceso. El paquete vuelve a resolverlo entre las filas eliminadas lógicamente, conserva los demás filtros globales y respeta la columna de borrado personalizada. Comprueba `assertAccountControl` y, para cada mutación, `assertAccountMutation`. El anfitrión debe proteger las identidades reservadas incluso después de retirar los roles. Si una cuenta antigua conserva roles o permisos directos, el paquete rechaza la consulta contextual y las dos operaciones. El anfitrión debe revisar esas asignaciones por un procedimiento autorizado y auditado antes de continuar.

```php
use Ahinest\LaravelPermissionManager\Data\UserOperation;
use Ahinest\LaravelPermissionManager\Services\AuthorityQueryService;
use Ahinest\LaravelPermissionManager\Services\AuthorizedUserMutation;

$capabilities = app(AuthorityQueryService::class)->trashedUserCapabilities($actor, $target);
$restored = app(AuthorizedUserMutation::class)->execute($actor, UserOperation::Restore, $target, []);
```

Para eliminar definitivamente otra cuenta ya eliminada lógicamente, usar `UserOperation::ForceDelete` en la llamada a `execute`. Omitir `roles` y `permissions` en ambas operaciones. Incluso `[]` se rechaza. La escritura repite la autorización bajo el bloqueo común y exige que no existan asignaciones antes ni después del adaptador.

- `Restore` (`restore`) exige que la fila vuelva a ser visible sin marca de borrado. No recupera la autoridad anterior. El anfitrión decide si se requiere reactivación y debe impedir el uso de credenciales, sesiones y tokens antiguos.
- `ForceDelete` (`force-delete`) exige la desaparición física de la fila original. El paquete no elimina relaciones comerciales. El anfitrión debe revisar las cascadas de su esquema. Los errores de integridad se propagan para que la aplicación pueda tratarlos.

El paquete comprueba la continuidad del último administrador elegible. Registra `user.restore` o `user.force-delete` con el cambio de `account_state` desde `trashed` hasta `present` o `absent`, respectivamente. `present` solo indica que la fila está restaurada. La [auditoría](auditing.es.md) exige persistencia para ambas operaciones incluso con `audit.required=false`. `UserAuthorityChanged` comparte la correlación y lleva `accountChanged=true`. Los fallos previos al commit revierten cuenta, revocaciones y auditoría.

### Ejemplo de escritor anfitrión

Este decorador recibe el escritor anterior. Registrarlo en el proveedor del anfitrión mediante `$this->app->extend(UserAccountWriter::class, fn ($writer) => new LifecycleWriter($writer));`. El ejemplo supone correo único incluso entre cuentas eliminadas, sesiones y restablecimientos en la misma base de datos, y autenticación que exige `active`. Declarar `sessions` y `password_reset_tokens` en `transaction_tables`. Adaptar las revocaciones a todas las credenciales de la aplicación y exigir una contraseña nueva antes de reactivar.

```php
use Ahinest\LaravelPermissionManager\Contracts\UserAccountWriter;
use Ahinest\LaravelPermissionManager\Data\UserOperation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class LifecycleWriter implements UserAccountWriter
{
    public function __construct(private UserAccountWriter $existing) {}

    public function persist(Model $target, UserOperation $operation, array $attributes): void
    {
        if (! in_array($operation, [UserOperation::Restore, UserOperation::ForceDelete], true)) {
            $this->existing->persist($target, $operation, $attributes);

            return;
        }

        if ($attributes !== []) {
            throw new InvalidArgumentException('Unexpected account attributes.');
        }

        DB::table('sessions')->where('user_id', $target->getKey())->delete();
        DB::table('password_reset_tokens')->where('email', $target->email)->delete();

        if ($operation === UserOperation::ForceDelete) {
            $target->forceDelete();

            return;
        }

        $target->active = false;
        $target->password = Hash::make(Str::random(64));
        $target->remember_token = null;
        $target->restore();
    }
}
```

## Auditoría obligatoria configurable

Vincular `Contracts\TransactionalAuditStore` e instalar sus tablas antes de activar `audit.required=true`. El adaptador declara su conexión y todas las tablas que escribe; el paquete exige la misma instancia de conexión RBAC y las incluye en la inspección InnoDB. `record(AuthorityAudit, Connection)` se ejecuta síncronamente dentro de la transacción. Si falla, se propaga la excepción y se revierten los cambios. Para las operaciones ordinarias, sin adaptador y con required=false sólo se ofrecen eventos, sin promesa de persistencia automática.

AuthorityAudit se construye con allowlists, estados frescos y diferencias normalizadas; no contiene modelos ni secretos. El UUID de correlación pertenece a la operación transaccional y funciona igual desde HTTP, CLI o servicios internos. La creación de cuenta con asignaciones produce una sola diferencia compuesta; las modificaciones estructurales no generan eventos por miembro. Consultar [auditing.es.md](auditing.es.md) para formato, operaciones, ejemplo independiente, compatibilidad, límites de atomicidad y listeners posteriores al commit.

## Administrador elegible

El contrato opcional `Contracts\AdministrativeIdentity` permite al anfitrión imponer invariantes de identidad adicionales. El proveedor usa bindIf con `UnrestrictedAdministrativeIdentity`, que proporciona comportamiento genérico. Vincular una implementación propia antes de resolver servicios. No necesita correo, campos ni tablas de negocio en el paquete.

- `assertActor` valida coherencia persistida del operador; `allowsGlobalAdministration` condiciona el privilegio global en isAdmin, snapshot, isPolicyManager y RoleHierarchy.
- `assertAccountControl` interviene sobre objetivos y miembros afectados indirectamente por roles y políticas.
- `assertAccountMutation` valida operaciones de ciclo de vida y atributos antes de invocar UserAccountWriter.
- `assertRoles` valida el conjunto final para reemplazos, incrementos, creación/edición compuesta y candidatos contextuales.
- `assertRoleMutation` protege identidad/nivel del rol al crear o actualizar.

Los hooks de escritura se ejecutan bajo el mismo bloqueo después de recargar modelos. Las consultas de candidatos son informativas y no adquieren una autorización duradera. Los hooks deben consultar estado persistido, lanzar AuthorizationException/ValidationException cuando corresponda y no mutar datos ni llamar recursivamente al motor. Las invariantes se suman a P/Q/D, no los sustituyen. Un resultado false de allowsGlobalAdministration no añade automáticamente a un usuario a gestores si su único rol es el admin configurado.

Por ejemplo, un anfitrión puede reservar una identidad persistente y excluir cuentas pendientes mediante ActorEligibility. Su correo, aprovisionamiento y recuperación permanecen en el código anfitrión. El adaptador no habilita ningún contexto de bypass para HTTP.

`EligibleAdministrator` restringe primero la consulta a poseedores del rol admin configurado y evalúa `ActorEligibility` en bloques de 100. No aproxima elegibilidad con active en SQL: conserva contratos personalizados. El costo es proporcional a los candidatos administrativos examinados y a las consultas del contrato, sin cargar toda la tabla users.

Se comprueba después de persistir, todavía bajo el lock, para detectar cambios en cualquier atributo que afecte la elegibilidad. La pérdida del último administrador antes elegible produce ValidationException y rollback de atributos, membresías, auditoría y revocaciones. No bloquea arbitrariamente una instalación aún sin administrador. Bootstrap/recuperación son procedimientos privilegiados del anfitrión; el anfitrión debe implementar su procedimiento auditado sin ofrecer bypass HTTP.

## Servicios PHP

Para cambiar permisos o niveles de roles, permisos de políticas, su activación o su asociación, utilizar los mismos servicios de escritura incluso si el estado solicitado parece idéntico. Cada operación recarga al operador tras adquirir el bloqueo de coordinación. Los controles predeterminados pueden agrupar consumidores y miembros dentro de esa operación. Ningún catálogo, solicitud anterior o instantánea proporcionada por el llamador autoriza una escritura.

Mantener los enlaces de autorización personalizados durante toda la llamada al servicio. El paquete sigue ejecutando los controles de entrada configurados. Si el anfitrión personaliza la identidad administrativa, la jerarquía, el motor de delegación o la resolución de roles sensibles, se conservan las comprobaciones individuales. Prever su coste y el de la auditoría síncrona y la revocación de credenciales dentro de la transacción. Consultar las [mediciones y limitaciones de las escrituras](query-performance.es.md#escrituras-transaccionales).

| Servicio | Entradas |
|---|---|
| RoleManagementService | create, update, syncPermissions |
| DelegationPolicyService | create, update, syncPermissions, assignToRole |
| UserPermissionManagementService | assignRole, removeRole, replaceRoles, grantDirectPermission, revokeDirectPermission, replaceDirectPermissions |
| AuthorizedUserMutation | execute |
| AuthorityQueryService | roles, roleMetadata, roleMetadataById, manageableRoles, permissions, userAuthority, trashedUserCapabilities, assignableRoles, delegablePermissions, policies, policy, policyMetadata, policyMetadataById, manageablePolicies, assignablePolicyRoles, capabilities |
| DelegationPolicyProvisioningService | run(dryRun=false), sólo infraestructura |
| InfrastructureInspector | inspect, assertReady |

Los incrementos leen el conjunto actual dentro del lock, incluyendo al eliminar un ID no asignado. No admiten IDs inexistentes o de otro guard. No se convierten permisos heredados en permisos directos.

## Entrada funcional y descubrimiento

El anfitrión configura `abilities` con nombres de permisos de SU catálogo. Claves: roles.view/create/update/permissions, permissions.view, policies.view, users.view/create/update/suspend/reactivate/delete/roles/permissions y accounts.control. Arrays vacíos no conceden entrada a operadores ordinarios. Fuera de la gestión de eliminados, el admin exacto conserva su entrada global explícita, sin instalar Gate::before.

Para gestionar políticas sigue siendo obligatoria la identidad de admin o rol configurado en policy_manager_roles. `policy_management_ability` permite añadir una entrada funcional extra sin convertir un permiso funcional en identidad de gestor; null no añade un requisito adicional. Por ejemplo, policies.manage puede mapearse al permiso anfitrión delegation-policies.manage. Ser gestor no concede D global: las transferencias siguen limitadas por Q activo.

Las consultas roles y policies necesitan sus permisos de catálogo; manageableRoles y manageablePolicies verifican la entrada de gestión. Los candidatos de usuario comprueban entrada de asignación, footprint y jerarquía sobre ese objetivo; `new` exige además users.create. assignableRoles proyecta AGREGAR un rol conservando los actuales. Las capacidades son proyecciones informativas; no son autorizaciones duraderas ni garantías para cualquier payload. La escritura siempre relee y valida. No hay endpoint para crear, renombrar o eliminar permisos.

### Catálogo ligero de políticas

En v1.4.0, usa `policyMetadata()` para un directorio. Pasa el operador autenticado y elegible `$actor` con acceso a `policies.view`. El paquete carga ambas asociaciones en bloque. Comprueba por separado la vigencia de la credencial y cualquier requisito adicional del anfitrión.

```php
use Ahinest\LaravelPermissionManager\Services\AuthorityQueryService;

$queries = app(AuthorityQueryService::class);
$policies = $queries->policyMetadata(actor: $actor);
if ($policies->isNotEmpty()) {
    $detail = $queries->policyMetadataById(actor: $actor, id: $policies->first()['id']);
    $consumerIds = $detail['roles']->pluck('id')->all();
}
```

El detalle puede desaparecer entre llamadas. Gestiona `ModelNotFoundException` según el criterio de la aplicación. Para obtener capacidades, conserva `policies()` o `policy()`. Usa `manageablePolicies()` para la entrada de gestión, independiente del acceso al catálogo. Editar metadatos y modificar autoridad tienen requisitos distintos. Una política inactiva puede conservar permisos fuera del alcance del gestor.

Los consumidores actuales no necesitan migraciones, cambios de configuración ni adaptadores nuevos. Las comprobaciones nativas reutilizan los datos del operador, los permisos y los miembros dentro de cada lectura. Las implementaciones personalizadas de autorización, delegación y jerarquía conservan la evaluación individual. Las restricciones de identidad siguen vigentes para administradores y cada escritor revalida la autoridad en su propia transacción.

### Actualización a v1.4.0

Tras la publicación, actualiza el paquete con `composer update ahinest/laravel-permission-manager` si tu restricción permite v1.4.0. Confirma la versión instalada con `composer show ahinest/laravel-permission-manager` y ejecuta `php artisan permission-manager:check`. No se requieren nuevas migraciones ni cambios de configuración o adaptadores. El uso de metadatos de políticas y del orden por fechas es opcional.

Ejecuta `composer audit --locked` en tu aplicación. La restricción de `league/commonmark` en CI solo se aplica a la verificación del paquete. Revisa la resolución del anfitrión y actualiza por separado las dependencias afectadas.

### Actualización desde v1.2.1

Las aplicaciones con `^1.1` o `^1.2` pueden actualizar su archivo de bloqueo con `composer update ahinest/laravel-permission-manager`. Comprueba la versión instalada con `composer show ahinest/laravel-permission-manager` y ejecuta `php artisan permission-manager:check`. Las llamadas existentes a `roles()` y `manageableRoles()` aprovechan las lecturas agrupadas sin nuevas migraciones ni cambios de configuración o de adaptadores. El uso del catálogo ligero es opcional.

### Catálogo ligero de roles

En v1.4.0, si el modelo tiene las fechas automáticas habilitadas, pasa `sortBy: 'updated_at'` o `sortBy: 'created_at'` para ordenar antes de paginar. Usa las claves públicas aun cuando el modelo las asigne a columnas personalizadas. En modelos sin fechas conserva el orden predeterminado. Consulta el [contrato público](public-api.es.md).

Para un selector o directorio, usa `roleMetadata` y `roleMetadataById` con el operador autenticado `$actor`. Configura el modelo de rol compartido y la entrada `roles.view` como para `roles()`. La página incluye el total filtrado y hasta 25 filas en este ejemplo.

```php
use Ahinest\LaravelPermissionManager\Services\AuthorityQueryService;

$queries = app(AuthorityQueryService::class);
$page = $queries->roleMetadata(
    actor: $actor,
    search: 'support',
    level: 20,
    sortBy: 'level',
    direction: 'desc',
    page: 1,
    perPage: 25,
);

if ($page['data'] !== []) {
    $role = $queries->roleMetadataById($actor, $page['data'][0]['id']);
}
```

Ambas operaciones vuelven a autorizar al operador persistido. El catálogo incluye los roles visibles del guard exacto, también los que el operador no puede editar. Cada nombre debe identificar una sola fila entre todos los guards según la intercalación de la base y los scopes del modelo. Se aplican esos límites antes de contar, ordenar, paginar o resolver el detalle. El resultado solo contiene metadatos. El anfitrión conserva la autenticación, la vigencia de las credenciales y cualquier permiso adicional que exija, incluso a un administrador.

Si el anfitrión sustituye `RbacMutationAuthorization` por una subclase, el catálogo ligero también comprueba cada rol candidato con `role()` antes de paginar. Este coste depende del tamaño del catálogo y de la implementación de la subclase.

Para obtener P, Q activa y capacidades usa `roles()`. Para restringir por jerarquía con la entrada `roles.update` usa `manageableRoles()`. Ambas consultas conservan las colecciones completas y agrupan la lectura de miembros y asignaciones. Las comprobaciones de identidad del anfitrión se aplican incluso a los administradores. Cada lectura utiliza sus propios datos y las escrituras vuelven a autorizar bajo bloqueo. Los cambios concurrentes pueden hacer que un detalle deje de estar disponible después de listar. Consulta la [API](public-api.es.md) y las [mediciones](status.es.md).

## HTTP y CLI

Ver [API del paquete](api.es.md). HTTP permanece desactivado por defecto en el paquete. El anfitrión puede habilitarlo con su middleware de API, autenticación y elegibilidad. Autenticación y reglas de dominio también se comprueban aunque el anfitrión omita por error su middleware de autenticación: RequireActor rechaza un usuario ausente.

`permission-manager:check` verifica esquema, lock y todas las tablas Spatie/anfitrionas participantes. No repara motores.

`permission-manager:provision --dry-run` muestra el plan sin escrituras. `permission-manager:provision` recomputa el plan bajo el lock y sólo lo aplica si no hay conflictos. `provisioning` es una lista explícita de nombres de roles existentes; cada uno recibe una política vacía `role-{nombre}`. No crea usuarios, roles, permisos ni contraseñas; nunca copia P a Q. Preserva nombre/contenido/active administrados de una política ya vinculada. No enlaza una política preexistente poblada a un rol desvinculado, pues concedería Q implícitamente; exige la operación autorizada de asociación. Admin se excluye del plan. Guard/slug ambiguos, asociaciones incompatibles o consumidores ajenos producen conflicto sin cambios.
