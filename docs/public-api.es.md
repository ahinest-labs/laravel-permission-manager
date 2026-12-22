# API pública

[English version](public-api.md)

Namespace: `Ahinest\LaravelPermissionManager`. Conservar nombres de clases/métodos, nombres de parámetros (argumentos PHP nombrados), tipos nativos, valores de enums y orden de constructores de eventos entre versiones compatibles. Las firmas del código fuente son la referencia.

| Contrato | Métodos estables |
|---|---|
| ActorEligibility | allows(Model $actor): bool |
| SensitiveRoleResolver | names(): array de nombres de roles |
| AdministrativeIdentity | assertActor(Model $actor): void; allowsGlobalAdministration(Model $actor): bool; assertAccountControl(Model $actor, Model $target): void; assertAccountMutation(Model $actor, ?Model $target, UserOperation $operation, array $attributes): void; assertRoles(Model $actor, ?Model $target, array $final): void; assertRoleMutation(Model $actor, ?Spatie Role $role, array $attributes): void |
| UserAccountWriter | persist(Model $target, UserOperation $operation, array $attributes): void |
| TransactionalAuditStore | connection(): Connection; tables(): array de nombres de tablas; record(AuthorityAudit $event, Connection $connection): void |

Los contratos están en Contracts. El anfitrión conserva su User Eloquent con HasRoles, sin heredar de un User del paquete. Los roles configurados extienden Role de Spatie e incorporan HasDelegationPolicy. Todos los modelos/tablas utilizan la misma conexión predeterminada. Las firmas nativas forman parte del contrato de compatibilidad.

| Servicio | Entradas |
|---|---|
| RoleManagementService | create(actor, data); update(actor, role, data); syncPermissions(actor, role, ids) |
| DelegationPolicyService | create(actor, data); update(actor, policy, data); syncPermissions(actor, policy, ids); assignToRole(actor, role, policyId nullable) |
| UserPermissionManagementService | replaceRoles(actor, target, roleIds); replaceDirectPermissions(actor, target, permissionIds); assignRole/removeRole(actor, target, roleId); grantDirectPermission/revokeDirectPermission(actor, target, permissionId) |
| AuthorizedUserMutation | execute(actor, operation, target nullable, attributes, roles nullable = null, permissions nullable = null) |
| AuthorityQueryService | roles, roleMetadata, roleMetadataById, manageableRoles, permissions, capabilities, userAuthority, trashedUserCapabilities, assignableRoles, delegablePermissions, policies, policy, policyMetadata, policyMetadataById, manageablePolicies, assignablePolicyRoles |
| InfrastructureInspector | inspect(): array; assertReady(): void |
| DelegationPolicyProvisioningService | run(bool $dryRun = false): array; solo infraestructura |

Consultar [integración](integration.es.md), [delegación](delegation.es.md), [HTTP](api.es.md) y [auditoría](auditing.es.md) para parámetros, payloads y fronteras. Las relaciones Role::delegationPolicy y DelegationPolicy::permissions/roles, las claves de configuración y las firmas CLI permission-manager:check y permission-manager:provision {--dry-run} también son superficies de integración.

Los casos de `UserOperation` son `Create`, `Update`, `Suspend`, `Reactivate`, `Delete`, `Restore` y `ForceDelete`. Sus valores son los nombres en minúsculas salvo `ForceDelete`, cuyo valor es `force-delete`. Campos readonly de AuthorityAudit en orden de constructor: eventId, actorId, actorType, resourceType, resourceId, operation, before, after, changes, occurredAt, guard y correlationId. UserAuthorityChanged conserva actorId, targetId y operation, seguidos de audit, correlationId y accountChanged opcionales. Los IDs de usuario pueden ser enteros/cadenas si lo admite el esquema anfitrión; los de roles/permisos Spatie son enteros. Conservar nombres de operación y listas de campos permitidos en auditoría.

AuthorizationException indica denegación; ValidationException, entrada o invariantes inválidas; ModelNotFoundException, objetivos ausentes; LogicException, configuración/infraestructura no soportada. Los fallos de persistencia anteriores al commit se propagan y revierten la transacción. Un error posterior de caché no deshace un commit confirmado. HTTP traduce excepciones mediante Laravel/RequireActor. Los eventos preceden al commit; no son notificaciones de éxito durable.

PermissionDelegationService y RoleHierarchy ofrecen primitivas confiables de lectura/comprobación, no sustitutos de servicios autorizados. Las instantáneas, AuditContext/AuditState, Models y callbacks directos de RbacWriteTransaction son mecanismos internos de composición, nunca vías de bypass controladas por el cliente. Registrar cambios intencionales del API en CHANGELOG antes de etiquetar.

## Consultas de metadatos de roles

Desde v1.3.0, `AuthorityQueryService` ofrece dos [consultas PHP de metadatos de roles](integration.es.md#catálogo-ligero-de-roles). Ambas exigen `roles.view` con las mismas reglas de identidad, elegibilidad, guard, conexión, modelo y scopes que `roles()`. Omiten permisos y capacidades. La visibilidad de un rol no garantiza que el operador pueda modificarlo. Se mantiene la API HTTP existente.

```php
public function roleMetadata(Model $actor, ?string $search = null, ?int $level = null, string $sortBy = 'name', string $direction = 'asc', int $page = 1, int $perPage = 25): array;
public function roleMetadataById(Model $actor, int $id): array;
```

- El listado devuelve `data` (lista de filas), `total` (antes de paginar), `page` y `per_page`. Una página fuera del resultado conserva el total y devuelve `data` vacío. El detalle devuelve una fila o lanza `ModelNotFoundException` si el ID está ausente, oculto o es de un rol ambiguo.
- Cada fila contiene exclusivamente `id`, `name`, `description`, `level` y `delegation_policy_id`. El ID de política indica asociación, sin garantizar que esté activa. Ninguna operación entrega modelos ni constructores de consultas.
- `search` admite hasta 255 caracteres. Busca una subcadena en nombre o descripción con `LIKE` y trata `%`, `_` y `!` como texto literal. El motor determina la sensibilidad a mayúsculas. `null` y la cadena vacía omiten la búsqueda. `level` filtra por igualdad en el rango configurado o se omite con `null`.
- `sortBy` admite `id`, `name`, `description` y `level`. `direction` admite `asc` o `desc`. Los empates se resuelven por ID en el mismo sentido. `page` comienza en 1 y `perPage` admite de 1 a 100. Los valores inválidos o que desborden la paginación lanzan `ValidationException` después de autorizar la lectura.
- En v1.4.0 también se admite ordenar por `created_at` y `updated_at`. Estas claves se traducen a las columnas de creación y actualización del modelo. El orden y el desempate por ID se aplican en SQL antes de paginar. Si las fechas automáticas están deshabilitadas o falta la columna solicitada, ese orden lanza `ValidationException`. Se conservan los demás criterios y los campos devueltos.

## Consultas de metadatos de políticas (v1.4.0)

`AuthorityQueryService` ofrece dos lecturas PHP. Cada una autoriza `policies.view` sobre el operador persistido antes de resolver los datos. Comparten el modelo de política, los scopes, el orden y el filtro exacto de guard de `policies()` y `policy()`. La API HTTP opcional se mantiene sin cambios.

```php
public function policyMetadata(Model $actor): Collection;
public function policyMetadataById(Model $actor, int $id): array;
```

El listado devuelve una `Illuminate\Support\Collection` de filas sin paginar. El detalle devuelve una fila o lanza `ModelNotFoundException` si falta el ID o queda fuera de los scopes. Cada fila incluye `id`, `name`, `slug`, el booleano `active` y dos colecciones de arrays. Cada elemento de `permissions` incluye `id` y `name`. Cada elemento de `roles` contiene `id`, `name` y `level`, que admite null. Las asociaciones vacías se serializan como `[]`. Se omiten capacidades, pivotes, modelos y constructores de consultas.

Las asociaciones describen el contenido almacenado incluso en políticas inactivas. Solo una política activa contribuye a la delegación. Consulta la [integración](integration.es.md#catálogo-ligero-de-políticas).
