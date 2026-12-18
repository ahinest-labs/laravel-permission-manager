# Verification status

[Versión en español](status.es.md)

## GitHub Actions · 14 December 2026

[Run 49292738158](https://github.com/ahinest-labs/laravel-permission-manager/actions/runs/49292738158) for `ahinest-labs/laravel-permission-manager` on branch `feature/laravel-13-compat` passed **23 of 23 jobs** at [commit `23bb199fd790824ec4905d6a766cc7dd8fdf22c9`](https://github.com/ahinest-labs/laravel-permission-manager/commit/23bb199fd790824ec4905d6a766cc7dd8fdf22c9).

- 18 SQLite test and analysis jobs with lowest and latest dependencies.
- 4 MariaDB 10.6 jobs, one per Laravel and Spatie combination.
- 1 standalone Laravel Pint job on PHP 8.3.

The [compatibility matrix](compatibility.md) verified Laravel 12 and 13 with Spatie 6 and 8 on PHP 8.3 and 8.4. PHP 8.2 covered Laravel 12 with Spatie 6. This run used `actions/checkout@v4` and preceded the switch to `actions/checkout@v7`.

## CI and Pint · 2026-12-14

With PHP 8.2.30 simulated in Composer, the previous root requirement for Pint ^1.24 blocked dependency resolution. The available candidates, 1.32.2 and 1.32.3, required PHP ^8.3. After moving Pint to `tools/pint`, all 18 dependency simulations passed with security checks enabled. PHP 8.2 covered Laravel 12 with Spatie 6 only.

On PHP 8.3.37, isolated Pint 1.32.3, PHPStan/Larastan and the 220 SQLite tests passed with Laravel 13.46.0 and Spatie 8.6.1.

## Laravel 12 and 13 with Spatie 6 and 8 · 2026-12-14

PHP 8.3.37, Composer 2.11.4 and Pest 3.8.7. Database cells show passing tests / assertions. There were no failures.

| Laravel | Spatie | Testbench | SQLite | MariaDB 10.11.19 |
|---|---|---|---|---|
| 12.77.0 | 6.25.0 | 10.14.0 | 220 / 700 | 21 / 127 |
| 12.77.0 | 8.6.1 | 10.14.0 | 220 / 700 | 21 / 127 |
| 13.46.0 | 6.25.0 | 11.4.0 | 220 / 700 | 21 / 127 |
| 13.46.0 | 8.6.1 | 11.4.0 | 220 / 700 | 21 / 127 |

The 53 focused tests passed before each full suite. MariaDB covered separate-process concurrency, auditing, rollback and interrupted DDL. PHPStan with Larastan passed at level 5 in all four combinations.

The Laravel 13.46.0 consumer upgraded from Spatie 6.25.0 to 8.6.1 with its published migrations intact. Discovery, `permission-manager:check` and 3 tests with 24 assertions passed, including 22 integration assertions. A fresh Spatie 8 schema on in-memory SQLite also passed installation, rollback and reinstallation of the extension.

Composer resolved the lowest dependencies for all four combinations in dry runs. Local Spatie 8 tests used 8.6.1.

## Pre-release verification for v1.1.0 · 2026-12-13

Local verification used PHP 8.3.37, Composer 2.11.4, Spatie Permission 6.25.0 and Pest 3.8.7.

| Environment | Result |
|---|---|
| Laravel 12.69.3 and 12.77.0 · Testbench 10.12.0 | 220 SQLite tests and 700 assertions per version |
| Laravel 13.46.0 · Testbench 11.4.0 | 220 SQLite tests and 700 assertions |
| Laravel 13.46.0 application · Composer `path` | Discovery, publication, migrations and `permission-manager:check` passed. The integration test passed 22 assertions |
| MariaDB 10.11.19 · Laravel 12.69.3 and 13.46.0 | 21 tests and 127 assertions per version |

Level 5 PHPStan/Larastan passed on Laravel 12.69.3 and 13.46.0. Pint passed on Laravel 12.77.0 and 13.46.0.

The initial local development lock with Laravel 12.69.3 had 55 Composer advisories across 12 packages. After targeted updates, `composer audit --locked` found no advisories in the Laravel 12.77.0 and 13.46.0 resolutions or the consuming application.

## Version 1.0.0 history

Version: **1.0.0**. Documentation review date: **2026-10-16**. Verification is scoped to the environments and suites below; it is not a security certification.

### Environments

| Component | Verified environment |
|---|---|
| PHP | 8.2.28, 8.3.35 and 8.4.26 |
| Laravel / Spatie | Laravel 12.69.2 and minimum development resolution 12.0.1; Spatie 6.25.0 |
| SQLite | Functional, installation and documentation suites |
| MariaDB | 10.6.12 with InnoDB, separate-process concurrency |
| Composer | 2.8.11 |
| Analysis | PHPStan/Larastan level 5 |

The full PHP/current-minimum matrix was executed on 2026-09-22 with 216 tests and 692 assertions per combination. The 1.0.0 documentation checks supplement those functional tests. See [compatibility](compatibility.md) for the Laravel 12.0.0 experiment, dependency advisories, per-runtime resolution and unverified platforms.

### Available suites

Verification on 2026-10-02: **220 tests / 700 assertions** in the package suite and **21 tests / 127 assertions** on MariaDB. Composer validation, level-5 analysis, Pint and syntax checks passed.

| Suite | Scope |
|---|---|
| composer test | P/Q/D, hierarchy, identity, services, HTTP, migrations, cache, audit and documentation |
| composer analyse | Production PHP, configuration, migrations and routes |
| composer format:test | Source formatting with PHP 8.3+ and Pint installed in `tools/pint` |
| tests/Support/run-mariadb.php | 21 tests / 127 assertions: concurrency, rollback, audit and partial DDL |
| DocumentationTest | Named-method PHPDoc, bilingual pairs and detector fixtures |
| Independent Laravel consumer | 26 checks per clean/existing-Spatie scenario |

The source inventory covers **182 named production methods**, all with individual descriptive PHPDoc. Public docs contain **13 English/Spanish pairs**, plus both READMEs. Interfaces, traits, constructors, private/protected methods and migration up/down are included; closures are excluded.

Independent installation uses Composer with isolated VCS/archive sources rather than the host path repository. Checks include autodiscovery, publication, Artisan migrations/rollback, preserved Spatie data, host User, services, optional HTTP and mandatory audit rollback. Distribution review checks the real index/archive and compares installed files.

### CI and limits

The 1.0.0 matrix covered PHP 8.2/8.3/8.4 × lowest/latest and a separate MariaDB 10.6 job. GitHub Actions was remotely verified in PHP 8.2, 8.3 and 8.4 with lowest/latest resolutions, plus MariaDB 10.6. A published-tag installation is not part of this verification record. Follow the [release process](releasing.md) when publishing.

Actual MySQL servers, other MariaDB versions, PHP outside the matrix, external SMTP/mobile clients and load performance are unverified. Historical minimum dependencies have security advisories; functional success is not a production recommendation. Noncooperating SQL, cross-connection transactions and arbitrary host adapters are outside the guarantees. Cache errors after commit and partially committed DDL require reconciliation or reviewed recovery; see [security](security.md) and [migrations](migrations.md).
