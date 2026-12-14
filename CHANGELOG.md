# Changelog

## Unreleased / Sin publicar

- Run Pint ^1.32.2 separately on PHP 8.3+ so Laravel 12 tests can resolve dependencies on PHP 8.2.
- Pint ^1.32.2 se ejecuta por separado con PHP 8.3 o posterior para que las pruebas de Laravel 12 puedan resolver sus dependencias en PHP 8.2.
- Support Laravel 12 and 13 with Spatie Permission `^6.25 || ^8.0`. Spatie 8 requires PHP 8.3 or later. CI tests each Laravel and Spatie combination on SQLite and MariaDB. Installation tests isolate pre-migration data from Eloquent's column cache.
- Soporte para Laravel 12 y 13 con Spatie Permission `^6.25 || ^8.0`. Spatie 8 requiere PHP 8.3 o posterior. CI prueba cada combinación de Laravel y Spatie en SQLite y MariaDB. Las pruebas de instalación aíslan los datos previos a la migración de la caché de columnas de Eloquent.

## [1.0.0] - 2026-10-16

- Explicit P/Q/D delegation and configurable administrative hierarchy over Spatie Permission.
- Authorized role, policy, user assignment and account lifecycle services with fresh checks under a shared transaction lock.
- Shared-role and policy-consumer checks, reserved administrative identities and protection of the last eligible administrator.
- Host contracts for account persistence, administrative identity, actor eligibility, sensitive roles and transactional audit storage.
- Optional authenticated HTTP API, contextual discovery, infrastructure diagnostics and explicit empty-policy provisioning.
- Immutable authority audit events with effective differences, transaction correlation and suppression of unchanged operations.
- Ownership-aware migrations and rollback, with explicit InnoDB for all package tables.
- Permission cache invalidation after transaction commit or rollback, including synchronous observer and audit failures.
- English and Spanish documentation, Spanish source PHPDoc and automated documentation coverage checks.
