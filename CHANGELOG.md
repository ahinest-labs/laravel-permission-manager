# Laravel Permission Manager — Changelog

[English](CHANGELOG.md) | [Español](CHANGELOG.es.md)

## 1.4.0 - 2026-12-22

### Added

- `AuthorityQueryService::policyMetadata()` and `policyMetadataById()` return visible policies with their explicit permissions and consumer roles, without computing capabilities.
- `roleMetadata()` can sort by `created_at` or `updated_at` before pagination when the role model supports the requested timestamp. See the [public API](docs/public-api.md).

### Changed

- Policy catalogs, account capabilities and assignment candidates reuse persisted authority within one read. Custom rules retain individual evaluation. Writes still reauthorize under lock. See [measurements and limits](docs/status.md).
- Role and policy permission changes now check affected accounts in batches under the write lock. The same checks apply to role levels, policy activation and policy assignments. Custom identity rules retain individual checks. No migration or host API change is required. See [write measurements](docs/query-performance.md#transactional-writes).

### Security

- Development and CI use `league/commonmark` 2.11.1 or later for [GHSA-3jp3-hwvj-8g9p](https://github.com/thephpleague/commonmark/security/advisories/GHSA-3jp3-hwvj-8g9p). CI applies a temporary Composer constraint even when resolving the lowest versions. Public requirements are unchanged. Run `composer audit --locked` in each host application to check its own lock file.

## 1.3.0 - 2026-12-21

### Added

- `AuthorityQueryService::roleMetadata()` lists role metadata with literal search, level filtering, deterministic ordering and SQL pagination. `roleMetadataById()` returns details for one visible role. Both queries require `roles.view`. See the [public API](docs/public-api.md).

### Changed

- `roles()` and `manageableRoles()` batch permission, policy and member queries within each read. They preserve informational capabilities and independent write authorization. See the [measurements](docs/status.md).

## 1.2.1 - 2026-12-20

### Changed

- `InfrastructureInspector` batches table metadata queries on SQLite and MariaDB/MySQL. Each inspection checks the current schema and table prefix, excludes views and verifies the coordination row. InnoDB remains mandatory on MariaDB/MySQL. Authorization, locking and transactional auditing are unchanged.

## 1.2.0 - 2026-12-18

### Added

- The [account deletion policy](docs/integration.md#account-deletion-and-softdeletes) `accounts.detach_authority_on_delete` removes roles and direct permissions in the same transaction as a soft or physical deletion when enabled. `Delete` verifies persistence and audits actual removals. The option defaults to `false` and keeps the `UserAccountWriter` signature unchanged.
- `Restore` and `ForceDelete` support [managing soft-deleted accounts](docs/integration.md#restoration-and-permanent-deletion) without recovering assignments. `accounts.manage_trashed` defaults to disabled. Both operations require automatic removal, an administrator with explicit permission, writer support and transactional auditing of `account_state`.

## 1.1.1 - 2026-12-18

### Changed

- Extended the SQLite matrix to PHP 8.5 for both Laravel 12 and 13 with Spatie Permission `^6.25 || ^8.0`. Retained PHP 8.2 for Laravel 12 with Spatie 6 and all four MariaDB 10.6 jobs.
- CI uses `actions/checkout@v7.0.1` and reports installed versions. The [compatibility guide](docs/compatibility.md) distinguishes declared constraints from the results of `lowest` and `latest`.

### Security

- CI checks the platform and runs `composer audit --locked` in the SQLite, MariaDB and isolated Pint jobs.
- The [development environment update](docs/status.md) resolved 28 transitive dependency advisories without changing public requirements. Applications retain their own locks and must audit them separately.

## 1.1.0 - 2026-12-14

[GitHub release v1.1.0](https://github.com/ahinest-labs/laravel-permission-manager/releases/tag/v1.1.0)

### Added

- Support for Laravel 13 and Spatie Permission 8.x alongside Laravel 12 and Spatie Permission 6.x from 6.25. Laravel 13 or Spatie 8 requires PHP 8.3 or later. PHP 8.2 remains supported with Laravel 12 and Spatie 6. Spatie 7 is outside the supported range.
- Testbench 11 for Laravel 13, with Testbench 10 retained for Laravel 12.

### Changed

- CI covers the four Laravel and Spatie combinations on SQLite and MariaDB 10.6. SQLite jobs test lowest and latest dependencies. The workflow uses `actions/checkout@v7`.
- Pint `^1.32.2` runs separately in `tools/pint` on PHP 8.3 or later so Laravel 12 tests can resolve dependencies on PHP 8.2. Use `composer format:test` to check formatting.
- Installation tests isolate pre-migration data from Eloquent's column cache. The bilingual installation, compatibility and verification guides document the supported combinations.

The public API, authorization logic and migrations are unchanged. Before upgrading Spatie, review [compatibility](docs/compatibility.md) and [installation](docs/installation.md).

## 1.0.0 - 2026-10-16

The initial stable version was tagged and registered on Packagist on 2026-10-16. The [GitHub release for 1.0.0](https://github.com/ahinest-labs/laravel-permission-manager/releases/tag/1.0.0) was published on 2026-12-15. This version requires PHP `^8.2`, Laravel 12 and Spatie Permission `^6.25`.

### Added

- Explicit P/Q/D delegation and a configurable administrative hierarchy over Spatie Permission.
- Authorized services for roles, policies, user assignments and account lifecycle operations, with fresh checks under a shared transaction lock.
- Checks for shared role members and policy consumers, reserved administrative identities and protection of the last eligible administrator.
- Application contracts for account persistence, administrative identity, actor eligibility, sensitive roles and transactional audit storage.
- Optional authenticated HTTP API, contextual discovery, infrastructure diagnostics and explicit provisioning of empty policies.
- Immutable authority audit events with effective differences and transaction correlation. Unchanged operations produce no authority audit entry.
- Migrations and rollback that respect schema ownership, with explicit InnoDB for all package tables.
- Permission cache invalidation after commit or rollback, including failures in synchronous observers and audit storage.
- English and Spanish documentation, Spanish PHPDoc and automated documentation coverage checks.

See [historical verification](docs/status.md#version-100-history) for the tested environments and limitations, including the Laravel 12.0.0 discovery issue and advisories in historical minimum dependencies.
