# Compatibility

[Versión en español](compatibility.es.md)

## Requirements

The package requires Illuminate support/database/validation `^12.0 || ^13.0` and Spatie Permission `^6.25 || ^8.0`, with PDO, filter and JSON. Install pdo_sqlite or pdo_mysql for the selected database; Laravel and dependencies impose additional extension requirements. Teams, wildcards, Passport client-credential actors, simultaneous multiple guards and noninteger Spatie keys are unsupported.

| Laravel | Spatie 6.x from 6.25 | Spatie 8.x |
|---|---|---|
| 12 | PHP ^8.2 | PHP ^8.3 |
| 13 | PHP ^8.3 | PHP ^8.3 |

The table shows Composer requirements. Check the [tested versions](status.md) before choosing a combination. Spatie 7 is outside the supported range.

## Moving from Spatie 6 to 8

The [upgrade guide](https://spatie.be/docs/laravel-permission/v8/upgrading) covers both major changes. Version 7 changed the provider, PHP event and command names, and several trait and registrar signatures. In version 8 the Role and Permission contracts accept `BackedEnum|string` in `findByName` and `findOrCreate`. The package Role inherits these methods and the package uses its own audit events. Review any custom overrides and listeners in your application.

## Local verification on 14 December 2026

SQLite and MariaDB 10.11.19 suites ran with PHP 8.3.37 on all four combinations of Laravel 12.77.0 and 13.46.0 with Spatie 6.25.0 and 8.6.1. The Laravel 13.46.0 consumer upgraded to Spatie 8.6.1. See the [full results](status.md).

## Local verification on 13 December 2026

Tests used PHP 8.3.37, Composer 2.11.4 and Spatie Permission 6.25.0. The Laravel 13.46.0 application installed the package from a Composer `path` repository. Checks covered automatic discovery, published SQLite migrations, `permission-manager:check`, delegation, authorized assignments and atomic rollback of account, permission and audit changes.

The [test results](status.md) cover Laravel 12.69.3, 12.77.0 and 13.46.0. Composer resolved the lowest dependencies for both majors on PHP 8.3.37 in a dry run. The suites below are historical.

## Historical Laravel 12 verification

| Environment | Verification |
|---|---|
| PHP 8.2.28 / Laravel 12.69.2 / Spatie 6.25.0 | Functional suite and independent Laravel consumer |
| PHP 8.3.35 and 8.4.26 / same current dependency set | Functional suite and static analysis |
| PHP 8.2.28, 8.3.35 and 8.4.26 / Laravel 12.0.1 / Spatie 6.25.0 / minimum development dependencies | Functional suite; resolve dependencies for each runtime |
| Laravel 12.0.0 / Spatie 6.25.0 / minimum dependencies / PHP 8.2.28 | Historical clean/existing consumer experiment |
| Laravel 12.0.0 / current transitive dependencies | Composer resolves, but Artisan discovery fails; not a verified working combination |
| MariaDB 10.6.12 / InnoDB / PHP 8.2.28 | Separate-process concurrency, audit rollback and interrupted DDL |
| SQLite / PHP 8.2, 8.3 and 8.4 | Functional coverage; no substitute for MariaDB concurrency |
| Other MariaDB versions, actual MySQL servers or PHP outside these rows | Not verified |

The version matrix was executed on 22 September 2026. Spatie 6.25.0 was both the declared minimum and newest permitted 6.x resolved then; Laravel 12.69.2 was the current resolved Laravel. These are recorded versions, not claims about today's registry. The PHP 8.3/8.4 Windows binaries were verified against official SHA-256 checksums. See [verification status](status.md) for suites and dates.

## Development tooling

Development dependencies use Testbench ^10.0 (Laravel 12) or ^11.0 (Laravel 13), Pest ^3.8,
PHPStan ^2.2.16 and Larastan ^3.12.2.

The optional formatter uses its own Composer project in `tools/pint` with PHP ^8.3 and Pint ^1.32.2. This keeps the formatter's PHP requirement out of the Laravel 12 and Spatie 6 test dependencies on PHP 8.2. With PHP 8.3 or later, run `composer --working-dir=tools/pint install` and then `composer format:test`.

PHPStan and Larastan are development tools and are not installed as runtime
dependencies of applications that require this package.

The CI `lowest` matrix continues to resolve the lowest supported runtime
dependencies for PHP, Laravel and Spatie Permission. The static-analysis tools
retain their explicitly supported minimum versions so the same analysis
semantics are used across the compatibility matrix.

Dependencies are resolved independently on PHP 8.2, 8.3 and 8.4 because
transitive platform constraints may differ between runtimes.

## Dependency security and CI

Historical minimum consumer/development graphs reported respectively 38 advisories in 10 packages and 42 in 12. They are disposable compatibility experiments, not production recommendations. The current graph reported none at installation on the verification date. Functional success does not certify dependency security; keep production dependencies patched and run composer audit in the consuming application.

CI resolves lowest and latest dependencies for all four Laravel and Spatie combinations on PHP 8.3 and 8.4. PHP 8.2 only runs with Laravel 12 and Spatie 6. Each combination has a MariaDB 10.6 job. See [verification status](status.md).
