# Installation

[Versión en español](installation.es.md)

Laravel 12 and 13 support Spatie Permission `^6.25 || ^8.0`. Laravel 13 or Spatie 8 requires PHP ^8.3. On PHP 8.2 use Laravel 12 with Spatie 6.x starting at 6.25. See [compatibility](compatibility.md) for verified dependency combinations. Role/permission primary keys must be integers. Use one RBAC guard and one default database connection. Teams, wildcard permissions and Passport client-credential actors are unsupported.

## Composer and Spatie

Laravel 13 and Spatie 8 are supported starting with v1.1.0. From the Laravel application, install the published package from Packagist. Composer resolves a compatible version of Spatie. If the application requires the [lightweight role catalog](integration.md#lightweight-role-catalog), replace `^1.1` with `^1.3`. For the [lightweight policy catalog](integration.md#lightweight-policy-catalog) or role timestamp sorting, use `^1.4` once v1.4.0 is published.

```bash
composer require "ahinest/laravel-permission-manager:^1.1"
```

To select a specific Spatie major, append `"spatie/laravel-permission:^6.25"` or `"spatie/laravel-permission:^8.0"` to the command. Before upgrading an existing Spatie 6 installation, review the [Spatie upgrade guide](https://spatie.be/docs/laravel-permission/v8/upgrading). Compare published configuration and migrations with the new version and retain your configured `Role` model.

### Local development with a path repository

For local development only, use these commands instead of the published package. Check out `main` in the local package, adjust the path relative to the application and run both commands from the application. This example selects Spatie 8. To stay on Spatie 6, replace `^8.0` with `^6.25`.

```bash
composer config repositories.lpm path ../../mis-paquetes/laravel-permission-manager
composer require ahinest/laravel-permission-manager:dev-main "spatie/laravel-permission:^8.0"
```

### Configuration and Spatie schema

After either installation method, publish the configuration.

```bash
php artisan vendor:publish --tag=permission-manager-config
```

Configure the application database before migrating. If Spatie configuration and migrations have not been published, publish them and apply that schema first:

```bash
php artisan vendor:publish --tag=permission-config
php artisan vendor:publish --tag=permission-migrations
php artisan migrate
```

Skip those publication steps when Spatie is already installed. Do not duplicate existing migrations. Apply Spatie before publishing the extension: files published in the same second must not depend on filename ordering.

## Models and configuration

Keep the application's User model and add Spatie's `HasRoles` trait. In `config/permission.php`, select `Ahinest\LaravelPermissionManager\Models\Role::class`, or a Spatie Role subclass using `Ahinest\LaravelPermissionManager\Concerns\HasDelegationPolicy`. The provider does not overwrite the configured model.

In `config/permission-manager.php`, configure:

```php
'user_model' => App\Models\User::class,
'admin_role' => 'admin',
'guard' => 'web',
'role_model' => null,
```

`admin` is an example exact role identity, not a role created by installation. A null admin_role denies global administration. Null role_model resolves Spatie's configured model; an explicit value must be the same class. Configure `abilities` with permission names from your own catalog. Empty mappings deny ordinary operators.

## Extension migration

Review the schema and backup before migrating. Publish the extension once:

```bash
php artisan config:clear
php artisan vendor:publish --tag=permission-manager-migrations
php artisan migrate
php artisan permission-manager:check
```

Migrations are not loaded or executed automatically at boot. Repeated publication can create duplicate timestamped files; do not republish an installed migration.

The extension adds nullable role level/description and permission description where absent, policies, policy-permission memberships, a role-policy foreign key and coordination row. Existing Spatie data is preserved; levels and Q are not inferred or backfilled. Existing description/level columns remain host-owned. A preexisting delegation_policy_id or package table requires explicit schema adaptation.

Rollback removes package data and only package-owned extension columns, preserving original Spatie tables. MariaDB DDL can be partially committed on failure: consult [migration recovery](migrations.md), not an automatic rollback shortcut.

## Application integration

Bind UserAccountWriter for account lifecycle operations and declare additional transactional tables. Configure authentication before enabling optional HTTP; it is disabled by default. Bind TransactionalAuditStore before requiring durable audit persistence.

Provisioning is explicit and applies only to existing role names in `provisioning`:

```bash
php artisan permission-manager:provision --dry-run
php artisan permission-manager:provision
```

It creates empty policy structures, never users, roles, passwords, permissions or implicit P→Q grants. See [integration](integration.md), [HTTP API](api.md), [auditing](auditing.md) and [release process](releasing.md) for the path-to-tag transition.
