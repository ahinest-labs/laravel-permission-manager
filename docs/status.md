# Verification status

[Versión en español](status.es.md)

## v1.2.0 · 2026-12-18

### Final local validation

The package passed both suites on PHP 8.3.37 with in-memory SQLite and disposable MariaDB 10.11.19 databases. Each row shows the installed versions and the results of one full run per database engine.

| Laravel | Spatie Permission | SQLite tests | SQLite assertions | MariaDB tests | MariaDB assertions |
| --- | --- | ---: | ---: | ---: | ---: |
| 12.77.0 | 6.25.0 | 293 | 1,050 | 40 | 305 |
| 12.77.0 | 8.6.5 | 293 | 1,050 | 40 | 305 |
| 13.48.0 | 6.25.0 | 293 | 1,050 | 40 | 305 |
| 13.46.0 | 8.6.1 | 293 | 1,050 | 40 | 305 |

The four combinations total **1,332 test executions and 5,420 assertions**. The totals exclude focused runs and retries. All final runs passed without skips. Compared with v1.1.1, the suites gained **92 tests** for deletion, restoration and permanent deletion. SQLite grew from 220 to 293 tests (+73) and MariaDB from 21 to 40 (+19).

PHPStan with Larastan at level 5 and standalone Pint passed locally. Both the package and `tools/pint` passed `composer validate --strict`, `composer check-platform-reqs` and `composer audit --locked`. Neither lock had known security advisories.

### GitHub Actions pending

The [CI workflow](https://github.com/ahinest-labs/laravel-permission-manager/actions/workflows/ci.yml) still needs to verify the v1.2.0 commit. It defines 26 SQLite jobs across PHP 8.2–8.5 with `lowest` and `latest`, four MariaDB 10.6 jobs and one standalone Pint job. The results below cover earlier revisions.

## Security and compatibility maintenance · 2026-12-18

### Local test matrix

The package suites ran in isolated Linux containers with Composer 2.11.4. Each SQLite combination ran twice, once with `lowest` and once with `latest`. The [resolved versions](compatibility.md) show where both modes selected the same framework or Spatie release.

| PHP | Laravel | Spatie | SQLite runs | Passing test executions | Assertions |
| --- | --- | --- | --- | --- | --- |
| 8.2.37 | 12 | 6 | 2 | 440 | 1,400 |
| 8.3.38 | 12, 13 | 6, 8 | 8 | 1,760 | 5,600 |
| 8.4.29 | 12, 13 | 6, 8 | 8 | 1,760 | 5,600 |
| 8.5.14 | 12, 13 | 6, 8 | 8 | 1,760 | 5,600 |

Each of the 26 runs passed the same 220 tests with 700 assertions and level 5 static analysis. The totals of 5,720 test executions and 18,200 assertions include repeated cases. Syntax checks passed on all four PHP runtimes.

| Resolution | Testbench (Laravel 12 / 13) | Pest | PHPStan | Larastan |
| --- | --- | --- | --- | --- |
| `lowest` | 10.0.0 / 11.0.0 | 3.8.5 | 2.2.16 | 3.12.2 |
| `latest` | 10.14.1 / 11.4.1 | 3.8.7 | 2.4.0 | 3.16.0 |

MariaDB 10.6.28 ran the four `latest` combinations using disposable databases. PHP 8.2.37 covered Laravel 12 with Spatie 6. PHP 8.3.38 covered the other three combinations. Each passed 21 tests with 127 assertions, including separate-process concurrency, audit rollback and interrupted DDL (84 test executions, 508 assertions).

All 30 dependency resolutions passed platform checks and locked audits. On PHP 8.4 and 8.5, `lowest` loaded `symfony/translation` 6.4.0 and emitted a deprecation for the implicitly nullable `$domain` parameter of `t()`. The tests passed with the notice visible.

The [previous GitHub Actions run](https://github.com/ahinest-labs/laravel-permission-manager/actions/runs/50328755138) passed 23 jobs on `b4093c7`. The expanded workflow was validated locally with actionlint 1.7.12. Its 26 SQLite jobs, four MariaDB jobs and isolated Pint job await a remote run.

### Local dependency audit

With PHP 8.3.37 and Composer 2.11.4, `composer audit --locked` initially reported 28 advisories across eight transitive dependencies (8 high, 14 medium and 6 low). Composer counts CVE-2026-149630 against two packages. A targeted update within the existing constraints reduced the count to **zero**.

| Dependency | Before | Installed after update | Advisories in the previous lock |
| --- | --- | --- | --- |
| `guzzlehttp/guzzle` | 7.18.0 | 8.8.1 | PKSA-m2sm-vwsc-j9wy |
| `symfony/error-handler` | 7.4.20 | 7.4.27 | CVE-2026-149630 |
| `symfony/http-foundation` | 7.4.26 | 7.4.27 | CVE-2026-149628, CVE-2026-151726, CVE-2026-151222, CVE-2026-150267, CVE-2026-149601, CVE-2026-149622, CVE-2026-149603, CVE-2026-149602 |
| `symfony/http-kernel` | 7.4.26 | 7.4.27 | CVE-2026-149636, CVE-2026-149646, CVE-2026-149617, CVE-2026-149623, CVE-2026-149618, CVE-2026-149630 |
| `symfony/mailer` | 7.4.26 | 7.4.27 | CVE-2026-151733, CVE-2026-149610 |
| `symfony/mime` | 7.4.26 | 7.4.27 | CVE-2026-149608, CVE-2026-149606, CVE-2026-149607, CVE-2026-149604, CVE-2026-149605 |
| `symfony/routing` | 7.4.26 | 7.4.27 | CVE-2026-149620, CVE-2026-149619, CVE-2026-149621 |
| `vlucas/phpdotenv` | 5.7.0 | 5.8.1 | PKSA-z26z-pvg7-6wn1, PKSA-w814-cy5q-nwjc |

Guzzle 7.19.1 also fixes the advisory on the 7.x line. Composer updated `guzzlehttp/promises` from 2.6.2 to 3.2.0 and `guzzlehttp/psr7` from 2.13.7 to 3.7.0, added `symfony/polyfill-php82` 1.43.0 and removed `ralouphie/getallheaders` 3.0.3.

The updated local installation retained Laravel 13.46.0, Spatie 8.6.1 and Testbench 11.4.0. Its separate SQLite run passed 220 tests with 700 assertions. PHPStan 2.2.16 with Larastan 3.12.2 and isolated Pint 1.32.3 passed. Both Composer projects passed strict validation, platform checks and locked audits. These local locks are excluded from distribution. Applications must audit their own dependencies.

### Minimum versions and application integration

On PHP 8.3.38, Composer dry runs for the package could not resolve Laravel 12.0.0 or 13.0.0 with either Spatie 6.25.0 or 8.0.0. Testbench 10 starts at Laravel 12.0.1. In six additional consumer dry runs without Testbench, security advisories blocked Laravel 12.0.0, 12.0.1 and 13.0.0 with both Spatie versions. These simulations ran no tests and used no security exceptions.

A separate Laravel 13.48.0 application with the published package v1.1.0 and Spatie 8.6.5 passed its SQLite integration test (1 test, 22 assertions) on PHP 8.3.38. Platform checks and the locked audit passed.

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
