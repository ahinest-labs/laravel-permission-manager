# Account, authority and audit integration

[Versión en español](integration.es.md)

## Shared transaction

`AuthorizedUserMutation::execute(actor, UserOperation, target|null, attributes, roles|null, permissions|null)` is the public entry for creating, updating, suspending, reactivating, deleting, restoring or purging accounts. Creation requires a null target and other operations require a persisted account. For creation, updates, suspension and reactivation, `roles` and `permissions` accept existing integer IDs from the configured guard. `null` preserves a relation and `[]` clears it. Creation without memberships produces an account without authority. Omit both lists for `Delete`, `Restore` and `ForceDelete`.

The service opens its own transaction, locks the shared row and reloads the actor and target. It checks eligibility and functional permission. For existing accounts outside the trash, it checks the hierarchy and the target's current authority. [Restoration and permanent deletion](#restoration-and-permanent-deletion) require a global administrator with explicit permission. The service protects the last eligible administrator and emits `UserAuthorityChanged`.

The package validates current and final assignments against the actor's pre-write D. For explicit assignments, the adapter persists the account before the package synchronizes memberships. When enabled, [removal on deletion](#account-deletion-and-softdeletes) happens before the adapter runs.

Exceptions before commit roll back writes to all participating transactional tables. A cache failure after commit cannot undo it. [Reconcile persisted state](security.md) before retrying.

Do not wrap this service in an external MariaDB/MySQL transaction. Each authorized entry owns its transaction. UserAuthorityRules shares read checks between queries and writes without exposing an authorization bypass context. Do not call replaceRoles from the adapter: pass the IDs to execute.

## Host contract

Bind `Contracts\UserAccountWriter` to `persist(Model $target, UserOperation $operation, array $attributes): void`. It receives the NEW model or a freshly loaded target and must validate its allowlist, save account attributes only and, where appropriate, revoke sessions/tokens on the same connection. Delete may use soft deletion. Preserve target identity; do not edit RBAC, open/commit the transaction or perform SMTP, HTTP or push effects. The service checks persisted identity and connection after the adapter.

This is trusted host code, not a client-selected callback. Arbitrary PHP, listeners, SQL, direct Spatie calls and external configuration changes are not intercepted. Declare additional tables in transaction_tables. Inspection rejects missing or non-InnoDB tables before MariaDB/MySQL writes.

UserAuthorityChanged accepts actorId, targetId and operation, plus optional audit, correlationId and accountChanged, without account attributes or passwords. It notifies accepted invocations; AuthorityAudit represents only effective changes. Separate account effects from membership effects to avoid duplicate RBAC history. External effects must wait for commit.

## Account deletion and SoftDeletes

When `accounts.detach_authority_on_delete` is absent or set to `false` (the default), the package preserves the host's behavior. In Spatie Permission 6 and 8, Eloquent events detach assignments on physical deletion. With `SoftDeletes`, calling `delete()` marks the row as deleted and Spatie retains roles and direct permissions.

To have the package remove both sets on account deletion, add this entry to `config/permission-manager.php`. Only the host sets the policy. Never read it from a request or account attributes.

```php
'accounts' => ['detach_authority_on_delete' => true],
```

With `UserAccountWriter` bound, an authorized actor and a current account, use the same call for both types of deletion.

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

1. Under the `RbacWriteTransaction` lock, the package checks `users.delete`, eligibility, hierarchy, administrative identity and the target's full prior authority. It validates the empty final sets, including `assertRoles`. Removal is part of `Delete` and requires neither `users.roles` nor `users.permissions`. Lists containing IDs raise `ValidationException`.
2. The package captures the assignments and removes them through Spatie. Then `UserAccountWriter::persist` must delete the account, for example by calling `$target->delete()`, and revoke any applicable sessions or tokens on the same connection. The adapter must leave RBAC and transaction control to the package.
3. The package checks the database for an absent row or a non-null `SoftDeletes` timestamp. If the account is still active or any assignments remain, it throws `LogicException`. It also protects the last eligible administrator.
4. When assignments were removed, a single `user.delete` event of type `AuthorityAudit` records actual changes in `roles` and `direct_permissions` while preserving previous history. The package emits `UserAuthorityChanged` inside the transaction with the same correlation ID and with `audit = null` if authority did not change. Durable history requires a `TransactionalAuditStore`.

If the adapter, a check, the audit store or a synchronous listener fails before commit, the deletion, memberships, revocations and audit writes roll back together on participating transactional tables. The package invalidates Spatie's cache after commit or rollback.

## Restoration and permanent deletion

### Upgrading from v1.1.1

Both `accounts` options default to `false`. Omitting them preserves the five existing operations and the shape of `capabilities()`. The model must use `SoftDeletes` to enable this module. Bind `TransactionalAuditStore`, prepare its tables and first update `UserAccountWriter` and any identity checks that handle individual `UserOperation` cases. No package migration is required.

Add these keys to `config/permission-manager.php` while keeping the host's other settings.

```php
'accounts' => [
    'detach_authority_on_delete' => true,
    'manage_trashed' => true,
],
```

In the existing `abilities` map, associate each entry with actual permission names from the host catalog. The names below are examples. The package creates no permissions and requests cannot enable the module.

```php
'users.trashed.view' => ['trash.view'],
'users.restore' => ['trash.restore'],
'users.force-delete' => ['trash.purge'],
```

### Authorization and capabilities

Every entry requires a persisted, eligible global administrator as determined by `PermissionDelegationService` and `AdministrativeIdentity`. The actor must also hold at least one permission configured for that entry, directly or through a role, with an exact name and guard match. An empty or missing list denies access even to administrators. Viewing, restoring and purging are independent permissions.

With `manage_trashed=true`, `AuthorityQueryService::capabilities($actor)` adds the three keys above. All three are `false` if automatic removal is disabled or the model lacks `SoftDeletes`. Both writes appear unavailable without an audit store. For a specific target, `trashedUserCapabilities` requires `users.trashed.view` and projects `can_restore` and `can_force_delete` with empty attributes. Ordinary queries still exclude deleted accounts. No HTTP routes are added.

The host obtains the target within its own access boundaries. The package resolves it again among soft-deleted rows, preserves the other global scopes and respects custom deletion columns. It checks `assertAccountControl` and, for each mutation, `assertAccountMutation`. The host must protect reserved identities even after roles are removed. If an older account retains roles or direct permissions, the package rejects the contextual query and both operations. The host must review these assignments through an authorized, audited procedure before proceeding.

```php
use Ahinest\LaravelPermissionManager\Data\UserOperation;
use Ahinest\LaravelPermissionManager\Services\AuthorityQueryService;
use Ahinest\LaravelPermissionManager\Services\AuthorizedUserMutation;

$capabilities = app(AuthorityQueryService::class)->trashedUserCapabilities($actor, $target);
$restored = app(AuthorizedUserMutation::class)->execute($actor, UserOperation::Restore, $target, []);
```

To permanently delete another previously soft-deleted account, pass `UserOperation::ForceDelete` to `execute`. Omit `roles` and `permissions` for both operations. Even `[]` is rejected. Each write repeats authorization under the shared lock and requires zero assignments before and after the adapter runs.

- `Restore` (`restore`) requires the row to become visible again with a null deletion timestamp. It never restores prior authority. The host decides whether reactivation is necessary and must prevent reuse of old credentials, sessions and tokens.
- `ForceDelete` (`force-delete`) requires physical removal of the original row. The package leaves business relations to the host. Review database cascades before enabling this operation. Integrity errors propagate to the application.

The package protects the last eligible administrator. It records `user.restore` or `user.force-delete` with an `account_state` transition from `trashed` to `present` or `absent`, respectively. `present` only indicates that the row was restored. Both operations require [durable auditing](auditing.md) even with `audit.required=false`. `UserAuthorityChanged` shares the correlation ID and carries `accountChanged=true`. Failures before commit roll back the account change, revocations and audit writes.

### Example host writer

This decorator accepts the existing writer. Register it in the host provider with `$this->app->extend(UserAccountWriter::class, fn ($writer) => new LifecycleWriter($writer));`. The example assumes unique email addresses even among deleted accounts, database sessions and password resets on the same connection, and authentication that checks `active`. Declare `sessions` and `password_reset_tokens` in `transaction_tables`. Adapt revocations to every credential type in the application and require a new password before reactivation.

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

## Configurable mandatory auditing

Bind Contracts\TransactionalAuditStore and install its tables before enabling audit.required=true. The adapter declares its connection and every written table. The package requires the exact RBAC connection instance and includes the tables in InnoDB inspection. record(AuthorityAudit, Connection) runs synchronously inside the transaction. Failures propagate and roll back changes. For ordinary operations without an adapter and with required=false, events alone do not promise automatic persistence.

AuthorityAudit uses allowlisted fresh state and normalized differences, without models or secrets. The correlation UUID belongs to the transactional operation and works for HTTP, CLI and internal calls. Account creation with assignments produces one compound difference; structural changes emit no per-member events. See [auditing](auditing.md) for format, operations, independent adapter example, atomicity limits and after-commit listeners.

## Eligible administrator

The optional Contracts\AdministrativeIdentity contract adds host identity invariants. The provider uses bindIf with UnrestrictedAdministrativeIdentity for generic behavior. Bind your implementation before resolving services; no business email, fields or tables are required by the package.

- assertActor validates persisted actor identity; allowsGlobalAdministration conditions global privilege in isAdmin, snapshot, isPolicyManager and RoleHierarchy.
- assertAccountControl checks targets and members indirectly affected by roles/policies.
- assertAccountMutation validates lifecycle operations and attributes before UserAccountWriter.
- assertRoles validates final sets for replacement, incremental operations, compound creation/update and contextual candidates.
- assertRoleMutation protects role identity/level on creation or update.

Write hooks run under the same lock after model reload. Candidate queries are informative and do not acquire durable authorization. Hooks must read persisted state, throw AuthorizationException/ValidationException where appropriate, and neither mutate nor call the engine recursively. Invariants supplement P/Q/D. False from allowsGlobalAdministration does not make a user a policy manager when its only role is the configured admin.

For example, a host may reserve a persistent identity and exclude unapproved accounts through ActorEligibility. Email, provisioning and recovery remain host code. The adapter exposes no HTTP bypass context.

EligibleAdministrator first limits SQL to holders of the configured admin role, then evaluates ActorEligibility in chunks of 100. It does not approximate eligibility with an active SQL condition, preserving custom contracts. Cost is proportional to examined administrator candidates and contract queries, without loading the entire users table.

The final check runs after persistence, under the lock, to detect any attribute affecting eligibility. Losing the last previously eligible administrator causes ValidationException and rollback of attributes, memberships, history and revocations. It does not arbitrarily block an installation without an administrator. Bootstrap/recovery are privileged, audited host procedures without an HTTP bypass.

## PHP services

When changing role permissions or levels, policy permissions, activation or assignment, call the same write services even if the requested state appears unchanged. Each operation reloads the actor after acquiring the coordination lock. The default checks can group consumers and members within that operation. No authority from a catalog, a previous request or a caller-supplied snapshot authorizes a write.

Keep custom authorization bindings active throughout the service call. The package still invokes the configured entry checks. A custom administrative identity, hierarchy, delegation engine or sensitive role resolver retains individual member checks. Budget for these checks and for synchronous auditing and credential revocation inside the transaction. See [write measurements and limits](query-performance.md#transactional-writes).

| Service | Entry points |
|---|---|
| RoleManagementService | create, update, syncPermissions |
| DelegationPolicyService | create, update, syncPermissions, assignToRole |
| UserPermissionManagementService | assignRole, removeRole, replaceRoles, grantDirectPermission, revokeDirectPermission, replaceDirectPermissions |
| AuthorizedUserMutation | execute |
| AuthorityQueryService | roles, roleMetadata, roleMetadataById, manageableRoles, permissions, userAuthority, trashedUserCapabilities, assignableRoles, delegablePermissions, policies, policy, policyMetadata, policyMetadataById, manageablePolicies, assignablePolicyRoles, capabilities |
| DelegationPolicyProvisioningService | run(dryRun=false), infrastructure only |
| InfrastructureInspector | inspect, assertReady |

Incremental operations read the current set inside the lock, including removal of an unassigned ID. Missing or foreign-guard IDs are rejected. Inherited permissions are not converted to direct grants.

## Functional entry and discovery

Configure abilities with permission names from YOUR catalog. Keys: roles.view/create/update/permissions, permissions.view, policies.view, users.view/create/update/suspend/reactivate/delete/roles/permissions and accounts.control. Empty arrays grant no entry to ordinary operators. Outside soft-deleted account management, the exact admin retains explicit global entry without Gate::before.

Policy management requires admin identity or a role in policy_manager_roles. policy_management_ability can add functional entry without turning a functional permission into manager identity; null adds no extra requirement. For example, policies.manage may map to the host's delegation-policies.manage permission. Manager identity does not grant global D: transfers remain bounded by active Q.

roles and policies require catalog permissions; manageableRoles and manageablePolicies check management entry. User candidates check assignment entry, target footprint and hierarchy; new additionally requires users.create. assignableRoles projects ADDING one role while keeping existing ones. Capabilities are informative projections, not durable authorization or guarantees for arbitrary payloads. Writers always reload and validate. No endpoint creates, renames or deletes catalog permissions.

### Lightweight policy catalog

In v1.4.0, use `policyMetadata()` for a directory. Pass the authenticated, eligible `$actor` with access to `policies.view`. The package loads the two associations in batches. Check credential freshness and any additional host requirements separately.

```php
use Ahinest\LaravelPermissionManager\Services\AuthorityQueryService;

$queries = app(AuthorityQueryService::class);
$policies = $queries->policyMetadata(actor: $actor);
if ($policies->isNotEmpty()) {
    $detail = $queries->policyMetadataById(actor: $actor, id: $policies->first()['id']);
    $consumerIds = $detail['roles']->pluck('id')->all();
}
```

The detail can disappear between calls. Handle `ModelNotFoundException` using your application's usual policy. For capabilities, keep `policies()` or `policy()`. Use `manageablePolicies()` for management entry, which is independent of catalog access. Metadata editing and changing authority have different requirements. An inactive policy can still contain permissions outside a manager's scope.

Existing consumers need no migrations, configuration changes or new adapters. The native checks reuse the actor, permission sets and member data within each read. Custom authorization, delegation and hierarchy implementations retain individual checks. Host identity checks still apply to administrators and each writer reevaluates authority in its own transaction.

### Upgrading to v1.4.0

After publication, update the package with `composer update ahinest/laravel-permission-manager` if your constraint permits v1.4.0. Confirm the installed version with `composer show ahinest/laravel-permission-manager` and run `php artisan permission-manager:check`. No new migrations, configuration or adapter changes are required. Using policy metadata and timestamp sorting is optional.

Run `composer audit --locked` in your application. The CI constraint for `league/commonmark` applies only to package verification. Review the host's own resolution and update affected dependencies separately.

### Upgrading from v1.2.1

Applications with `^1.1` or `^1.2` can update their lock file with `composer update ahinest/laravel-permission-manager`. Check the installed version with `composer show ahinest/laravel-permission-manager` and run `php artisan permission-manager:check`. Existing calls to `roles()` and `manageableRoles()` benefit from batched reads without new migrations, configuration changes or changes to host adapters. Adopting the lightweight catalog is optional.

### Lightweight role catalog

When timestamps are enabled in v1.4.0, pass `sortBy: 'updated_at'` or `sortBy: 'created_at'` to sort before paging. Use the public keys even when the model maps them to custom columns. Keep the default sort on models without timestamps. See the [public contract](public-api.md).

For a selector or directory, call `roleMetadata` and `roleMetadataById` with the authenticated `$actor`. Configure the shared role model and the `roles.view` ability as for `roles()`. This example returns the filtered total and up to 25 rows.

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

Both operations reauthorize the persisted actor. The catalog includes visible roles in the exact guard, including roles the actor cannot edit. Each name must identify a single row across all guards under the database collation and the model's scopes. These limits apply before counting, sorting, paging or resolving details. The result contains metadata only. The host retains responsibility for authentication, credential freshness and any additional permissions it requires, including for administrators.

When the host replaces `RbacMutationAuthorization` with a subclass, the lightweight catalog also checks each candidate through `role()` before paging. This cost depends on the catalog size and the subclass implementation.

Use `roles()` for P, active Q and capabilities. Use `manageableRoles()` to restrict results by hierarchy with the `roles.update` ability. Both queries keep their full collections and batch member and assignment reads. Host identity checks apply even to administrators. Each read uses its own data and writers reauthorize under the lock. Concurrent changes may make a detail unavailable after listing. See the [API](public-api.md) and [measurements](status.md).

## HTTP and CLI

See the [HTTP API](api.md). HTTP is disabled by default. Hosts can enable it with API, authentication and eligibility middleware. RequireActor rejects absent users even if host authentication middleware was mistakenly omitted; domain services still authorize operations.

permission-manager:check verifies schema, lock and every participating Spatie/host table. It does not repair engines.

permission-manager:provision --dry-run displays a read-only plan. permission-manager:provision recomputes it under the lock and applies it only without conflicts. provisioning explicitly lists existing role names; each receives an empty policy role-{name}. It creates no users, roles, permissions or passwords and never copies P into Q. It preserves managed name/content/active on already linked policies. A populated existing policy cannot be linked implicitly to a detached role; use authorized association instead. Admin is excluded. Ambiguous guard/slug, incompatible associations or other consumers produce conflicts without changes.
