# Laravel Permission Manager

[![Laravel 12.x](https://img.shields.io/badge/Laravel-12.x-red.svg)](https://laravel.com/docs/12.x)
[![Laravel 13.x](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com/docs/13.x)
[![Spatie Permission 6.25+ (6.x)](https://img.shields.io/badge/Spatie%20Permission-6.25%2B%20%286.x%29-blue.svg)](https://spatie.be/docs/laravel-permission/v6/introduction)
[![Spatie Permission 8.x](https://img.shields.io/badge/Spatie%20Permission-8.x-blue.svg)](https://spatie.be/docs/laravel-permission/v8/introduction)

[![CI](https://github.com/ahinest-labs/laravel-permission-manager/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/ahinest-labs/laravel-permission-manager/actions/workflows/ci.yml)
[![Latest stable version](https://img.shields.io/packagist/v/ahinest/laravel-permission-manager)](https://packagist.org/packages/ahinest/laravel-permission-manager)
[![Total downloads](https://img.shields.io/packagist/dt/ahinest/laravel-permission-manager)](https://packagist.org/packages/ahinest/laravel-permission-manager)
[![MIT License](https://img.shields.io/github/license/ahinest-labs/laravel-permission-manager)](https://github.com/ahinest-labs/laravel-permission-manager/blob/main/LICENSE)

## User guide

[![English](https://img.shields.io/badge/lang-en-red.svg)](README.md)
[![Español](https://img.shields.io/badge/lang-es-yellow.svg)](README.es.md)

`ahinest/laravel-permission-manager` controls who can manage roles, delegate permissions and change user accounts in Laravel applications that use Spatie Permission. The application keeps its own user model, permission catalog and authentication.

## Features

- Define the permissions a role can use separately from the permissions its members can delegate.
- Search and page through role metadata or request the full catalog with permissions and capabilities.
- Check role hierarchy, reserved identities and the impact of changes on every member of a shared role or policy.
- Update accounts and assignments in one transaction, protect the last eligible administrator and record effective authority changes through an application audit adapter.
- Optionally remove roles and direct permissions on deletion, then restore or permanently delete soft-deleted accounts without restoring authority.
- Use PHP services directly or enable the authenticated HTTP API.

## Requirements and compatibility

PHP `^8.2`, PDO, filter, JSON and the appropriate database driver are required. The package uses Illuminate Support, Database and Validation `^12.0 || ^13.0` and Spatie Permission `^6.25 || ^8.0`.

| Laravel | Spatie Permission | Minimum PHP | PHP in earlier GitHub Actions runs | PHP in earlier local runs |
| --- | --- | --- | --- | --- |
| 12.x | 6.25+ (6.x) | 8.2 | 8.2, 8.3, 8.4 | 8.2, 8.3, 8.4, 8.5 |
| 12.x | 8.x | 8.3 | 8.3, 8.4 | 8.3, 8.4, 8.5 |
| 13.x | 6.25+ (6.x) | 8.3 | 8.3, 8.4 | 8.3, 8.4, 8.5 |
| 13.x | 8.x | 8.3 | 8.3, 8.4 | 8.3, 8.4, 8.5 |

Minimums reflect Composer requirements. The `lowest` resolution depends on transitive constraints and current security advisories. [Local validation for v1.4.0](docs/status.md) covered all four combinations on PHP 8.3.37 and two Laravel 13 applications. GitHub Actions verification for this candidate is pending.

Use one RBAC guard, integer role and permission keys and one default database connection. Teams, wildcards and Passport client-credential actors are unsupported. Check [verified compatibility](docs/compatibility.md) before changing dependencies, especially when upgrading from Spatie 6 to 8.

## Installation

Once v1.4.0 is available on Packagist, use `^1.4` to require policy metadata queries and timestamp sorting for roles. Existing `^1.1`, `^1.2` and `^1.3` constraints also allow [upgrading to v1.4.0](docs/integration.md#upgrading-to-v140). Laravel discovers `PermissionManagerServiceProvider` automatically.

```bash
composer require "ahinest/laravel-permission-manager:^1.4"
php artisan vendor:publish --tag=permission-manager-config
```

Apply Spatie's schema first. If it is already installed, keep its existing migrations. The [installation guide](docs/installation.md) covers fresh installations and the optional Composer `path` setup for local development.

## Configuration

1. Add Spatie's `HasRoles` trait to the application's user model. In `config/permission.php`, select `Ahinest\LaravelPermissionManager\Models\Role` or a Spatie role subclass with `HasDelegationPolicy`.
2. In `config/permission-manager.php`, set `user_model`, verify `guard` (default `web`) and map `abilities` to existing permission names. Empty mappings deny ordinary operators access. Set `admin_role` to the exact administrative role name if needed. Its default value, `null`, disables global administration.
3. After applying Spatie's schema, publish the extension migration once and run the infrastructure check.

```bash
php artisan config:clear
php artisan vendor:publish --tag=permission-manager-migrations
php artisan migrate
php artisan permission-manager:check
```

Installation creates no accounts, roles, permissions or implicit grants. Review [migration ownership and recovery](docs/migrations.md) before rolling back.

## Usage and examples

To add a role without replacing existing assignments, run this example in an authenticated `web` request using the package's role model. Assume user 42 and the `support` role already exist. The signed-in operator must be eligible, have access to `users.roles` and be allowed to manage both the target and the role.

```php
use Ahinest\LaravelPermissionManager\Models\Role;
use Ahinest\LaravelPermissionManager\Services\UserPermissionManagementService;
use App\Models\User;

$actor = auth('web')->user();
$target = User::query()->findOrFail(42);
$roleId = Role::findByName('support', 'web')->getKey();

$user = app(UserPermissionManagementService::class)
    ->assignRole($actor, $target, $roleId);

$assigned = $user->roles->contains($roleId);
```

On success, `$assigned` is `true`. The service returns the target with refreshed roles and direct permissions. It checks hierarchy, delegation scope and administrative identities under lock. Denied access raises `AuthorizationException`. Invalid IDs or a violation of the last-administrator rule raise `ValidationException`.

For a role selector, use [`AuthorityQueryService::roleMetadata()` and `roleMetadataById()`](docs/integration.md#lightweight-role-catalog). Both check `roles.view`. Use `roles()` when the screen also needs permissions and capabilities. Each write checks authorization again.

In v1.4.0, [`policyMetadata()` and `policyMetadataById()`](docs/integration.md#lightweight-policy-catalog) list policies and their explicit associations under `policies.view`. Use `policies()` or `policy()` for capabilities. The role directory also supports sorting by the model's creation and update timestamps before pagination.

## Customization

Use [the application's integration contracts](docs/integration.md) to define eligibility (`ActorEligibility`), identity restrictions (`AdministrativeIdentity`) and sensitive roles (`SensitiveRoleResolver`). Bind `UserAccountWriter` for account operations through `AuthorizedUserMutation::execute`. For creation, updates, suspension and reactivation, `null` preserves an assignment set and `[]` clears it. Omit both lists for deletion, restoration and permanent deletion.

Both account options default to `false`. Enable `accounts.detach_authority_on_delete` to remove assignments during `Delete`. To [manage soft-deleted accounts](docs/integration.md#restoration-and-permanent-deletion), also enable `accounts.manage_trashed`. Each write requires a global administrator with the corresponding explicit permission, a writer that supports the operation and a `TransactionalAuditStore` even when `audit.required=false`.

For durable [auditing](docs/auditing.md), bind `TransactionalAuditStore` on the same connection and install its tables before enabling `audit.required` (default `false`). The store records effective differences inside the transaction. A storage failure rolls back the operation.

## HTTP API and Artisan commands

The [HTTP API](docs/api.md) is optional. With `http.enabled=false` (the default), the provider registers no routes. Configure authentication before enabling the default prefix `/api/v1/permission-manager`. For example, `GET /api/v1/permission-manager/capabilities` returns the actor's capabilities under `data`. Missing authentication returns 401 and denied access returns 403. The application handles account lifecycle operations.

- `php artisan permission-manager:check` reports infrastructure errors without repairing them.
- `php artisan permission-manager:provision --dry-run` previews empty policies for existing roles listed in `provisioning`.
- `php artisan permission-manager:provision` recomputes the plan under lock. Conflicts prevent changes. Provisioning never copies functional permissions into a delegation policy.

## Architecture

The [authorization model](docs/authorization-model.md) separates three sets.

- **P(role)** contains the functional permissions Spatie grants to the role.
- **Q(role)** contains the permissions in the role's active [delegation policy](docs/delegation.md). It is empty when the policy is absent or inactive.
- **D(user)** combines Q across the user's persisted roles in the configured guard. Functional permissions, direct grants and policy-manager status do not implicitly expand D.

Lower role levels confer greater hierarchical authority. A global administrator approved by the application can delegate the guard's entire catalog. The package installs no functional `Gate::before` bypass. Every administrative write rechecks persisted authority under the shared transaction lock. See the [public API](docs/public-api.md) for services, contracts and events.

## Testing

From a source checkout with SQLite enabled, install the development dependencies and run Pest with Testbench and static analysis with PHPStan and Larastan.

```bash
composer install
composer check-platform-reqs
composer audit --locked
composer test
composer analyse
```

For concurrency tests, configure a [disposable MariaDB server](docs/security.md#disposable-mariadb-tests) before running `composer test:mariadb`. Install Pint separately with PHP 8.3 or later. PHP 8.2 tests and analysis do not require Pint.

```bash
composer --working-dir=tools/pint install --no-interaction --prefer-dist
composer --working-dir=tools/pint check-platform-reqs
composer --working-dir=tools/pint audit --locked
composer format:test
```

Run `composer format` to apply formatting. See [verification results](docs/status.md), [static analysis](docs/static-analysis.md) and the [release process](docs/releasing.md).

## Security

The package ships without a `composer.lock`. Run `composer audit --locked` in the application and review its own dependency resolution before deploying.

Direct SQL, Spatie and Eloquent writes outside the authorized services bypass package checks. Defer external effects until commit. The package invalidates Spatie's permission cache after commit or rollback. If invalidation fails after commit, reconcile persisted state and audit history before retrying.

Review the [security boundary](docs/security.md). To contact the maintainers privately, use the address in the `email` field of the [Ahinest Labs public GitHub record](https://api.github.com/orgs/ahinest-labs). Keep sensitive details out of public issues.

## Changelog

[Release history](CHANGELOG.md)

## License

[MIT](LICENSE)
