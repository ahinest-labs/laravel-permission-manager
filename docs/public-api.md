# Public API

[Versión en español](public-api.es.md)

Namespace: `Ahinest\LaravelPermissionManager`. Preserve class/method names, parameter names (named PHP arguments), native types, enum values and event constructor order across compatible releases. Source signatures are authoritative.

| Contract | Stable methods |
|---|---|
| ActorEligibility | allows(Model $actor): bool |
| SensitiveRoleResolver | names(): array of role names |
| AdministrativeIdentity | assertActor(Model $actor): void; allowsGlobalAdministration(Model $actor): bool; assertAccountControl(Model $actor, Model $target): void; assertAccountMutation(Model $actor, ?Model $target, UserOperation $operation, array $attributes): void; assertRoles(Model $actor, ?Model $target, array $final): void; assertRoleMutation(Model $actor, ?Spatie Role $role, array $attributes): void |
| UserAccountWriter | persist(Model $target, UserOperation $operation, array $attributes): void |
| TransactionalAuditStore | connection(): Connection; tables(): array of table names; record(AuthorityAudit $event, Connection $connection): void |

Contracts live in Contracts. Hosts keep their Eloquent User with HasRoles; no package User inheritance is required. Configured roles extend Spatie Role and use HasDelegationPolicy. All models/tables use the same default connection. Native signatures are part of the compatibility contract.

| Service | Entry points |
|---|---|
| RoleManagementService | create(actor, data); update(actor, role, data); syncPermissions(actor, role, ids) |
| DelegationPolicyService | create(actor, data); update(actor, policy, data); syncPermissions(actor, policy, ids); assignToRole(actor, role, policyId nullable) |
| UserPermissionManagementService | replaceRoles(actor, target, roleIds); replaceDirectPermissions(actor, target, permissionIds); assignRole/removeRole(actor, target, roleId); grantDirectPermission/revokeDirectPermission(actor, target, permissionId) |
| AuthorizedUserMutation | execute(actor, operation, target nullable, attributes, roles nullable = null, permissions nullable = null) |
| AuthorityQueryService | roles, roleMetadata, roleMetadataById, manageableRoles, permissions, capabilities, userAuthority, trashedUserCapabilities, assignableRoles, delegablePermissions, policies, policy, policyMetadata, policyMetadataById, manageablePolicies, assignablePolicyRoles |
| InfrastructureInspector | inspect(): array; assertReady(): void |
| DelegationPolicyProvisioningService | run(bool $dryRun = false): array; infrastructure only |

See [integration](integration.md), [delegation](delegation.md), [HTTP](api.md) and [auditing](auditing.md) for parameters, payloads and boundaries. Relationships Role::delegationPolicy and DelegationPolicy::permissions/roles, configuration keys and CLI signatures permission-manager:check and permission-manager:provision {--dry-run} are also integration surfaces.

The `UserOperation` cases are `Create`, `Update`, `Suspend`, `Reactivate`, `Delete`, `Restore` and `ForceDelete`. Their values are lowercase names except for `ForceDelete`, whose value is `force-delete`. AuthorityAudit's readonly fields in constructor order: eventId, actorId, actorType, resourceType, resourceId, operation, before, after, changes, occurredAt, guard, correlationId. UserAuthorityChanged retains actorId, targetId, operation, followed by optional audit, correlationId and accountChanged. User IDs may be integer/string where the host schema supports them; Spatie role/permission keys remain integers. Preserve operation strings and audit field allowlists.

AuthorizationException denotes denial; ValidationException denotes invalid input/invariants; ModelNotFoundException denotes absent targets; LogicException denotes unsupported configuration/infrastructure. Persistence failures before commit propagate and roll back the transaction. A later cache error cannot undo a confirmed commit. HTTP maps exceptions through Laravel/RequireActor. Events precede commit; they are not durable success notifications.

PermissionDelegationService and RoleHierarchy expose trusted read/check primitives, not replacements for authorized services. Snapshots, AuditContext/AuditState, Models and direct RbacWriteTransaction callbacks are internal composition mechanisms, never client-controlled bypass APIs. Record intentional API changes in CHANGELOG before tagging.

## Role metadata queries

Since v1.3.0, `AuthorityQueryService` provides two [PHP queries for role metadata](integration.md#lightweight-role-catalog). Both require `roles.view` with the same identity, eligibility, guard, connection, model and scope rules as `roles()`. They omit permissions and capabilities. A visible role may still be ineligible for modification. The HTTP API stays unchanged.

```php
public function roleMetadata(Model $actor, ?string $search = null, ?int $level = null, string $sortBy = 'name', string $direction = 'asc', int $page = 1, int $perPage = 25): array;
public function roleMetadataById(Model $actor, int $id): array;
```

- The list returns `data` (a list of rows), `total` (before paging), `page` and `per_page`. A page past the end retains the total and returns empty `data`. Detail returns one row or throws `ModelNotFoundException` for missing, hidden or ambiguous roles.
- Each row contains only `id`, `name`, `description`, `level` and `delegation_policy_id`. A policy ID indicates an association but does not establish activation. Neither operation returns models or query builders.
- `search` accepts up to 255 characters. It matches a substring in the name or description with `LIKE`, treating `%`, `_` and `!` literally. Case sensitivity depends on the database. Both `null` and the empty string omit the search. `level` matches an exact level within the configured range or skips filtering when `null`.
- `sortBy` accepts `id`, `name`, `description` and `level`. `direction` accepts `asc` or `desc`. Ties use ID in the same direction. `page` starts at 1 and `perPage` accepts 1 to 100. Invalid options or pagination overflow raise `ValidationException` after read authorization.
- In v1.4.0, `created_at` and `updated_at` are additional sort keys. They resolve to the model's creation and update columns. Sorting and ID tie breaking run in SQL before pagination. If timestamps are disabled or the requested column is unavailable, that sort raises `ValidationException`. Existing sort keys and returned fields are unchanged.

## Policy metadata queries (v1.4.0)

`AuthorityQueryService` exposes two PHP reads. Each authorizes `policies.view` against the persisted actor before resolving the data. They share the policy model, scopes, order and exact guard filtering of `policies()` and `policy()`. The optional HTTP API stays unchanged.

```php
public function policyMetadata(Model $actor): Collection;
public function policyMetadataById(Model $actor, int $id): array;
```

The list returns an unpaginated `Illuminate\Support\Collection` of rows. Detail returns one row or throws `ModelNotFoundException` for a missing or scoped-out ID. Each row includes `id`, `name`, `slug`, boolean `active` and two collections of arrays. Each `permissions` item has `id` and `name`. Each `roles` item has `id`, `name` and `level`, which can be null. Empty associations serialize as `[]`. The response omits capabilities, pivots, models and query builders.

The associations describe stored content even for inactive policies. Only an active policy contributes to delegation. See [integration](integration.md#lightweight-policy-catalog).
