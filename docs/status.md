# Verification status

[Versión en español](status.es.md)

## v1.4.0 · 2026-12-22

**Locally verified candidate.** The [read and write measurements](query-performance.md) distinguish the package results from those observed in the two applications. GitHub Actions runs for this revision remain pending.

### CI dependency resolution and security

The local development lock updated only `league/commonmark` from 2.10.12 to 2.11.1 for [GHSA-3jp3-hwvj-8g9p](https://github.com/thephpleague/commonmark/security/advisories/GHSA-3jp3-hwvj-8g9p). Git excludes that lock, so all three `composer update` commands in [CI](https://github.com/ahinest-labs/laravel-permission-manager/actions/workflows/ci.yml) apply `--with "league/commonmark:>=2.11.1"`. The constraint lasts for one resolution. Public requirements, security blocking, audits and platform checks remain unchanged.

Four clean installations without lock files ran the lowest resolution command on PHP 8.3.37 and Composer 2.11.4. To reproduce each row, substitute the corresponding Laravel and Spatie constraints.

```bash
composer update --with "laravel/framework:12.*" --with "spatie/laravel-permission:^6.25" --with "league/commonmark:>=2.11.1" --prefer-lowest --prefer-stable --no-interaction --prefer-dist
composer check-platform-reqs
composer show --no-ansi
composer audit --locked
```

| Laravel / Spatie | Installed Laravel | Installed Spatie | CommonMark | Packages | Advisories |
| --- | --- | --- | --- | ---: | ---: |
| `12.*` / `^6.25` | 12.77.0 | 6.25.0 | 2.11.1 | 136 | 0 |
| `12.*` / `^8.0` | 12.77.0 | 8.0.0 | 2.11.1 | 137 | 0 |
| `13.*` / `^6.25` | 13.46.0 | 6.25.0 | 2.11.1 | 137 | 0 |
| `13.*` / `^8.0` | 13.46.0 | 8.0.0 | 2.11.1 | 138 | 0 |

All four installations passed strict validation, platform checks and locked audits. The temporary P2 locks were reconstructed without installing their packages. The earlier resolution selected 2.10.9 in all four cases and the audit reported the advisory. After updating only CommonMark to 2.11.1, all package versions and `source` and `dist` references matched those installed directly by the final command. The P2 functional results were retained without repeating those suites.

Strict validation, platform checks and audits passed at the root and in `tools/pint`. Pint and workflow validation with actionlint 1.7.12 also passed. The matrix retains 26 SQLite jobs covering `lowest` and `latest`, four MariaDB jobs, one MySQL 8.0 job and one formatting job. Local YAML validation does not establish a GitHub Actions result.

**Host applications.** Run `composer audit --locked` in each application. The two locks checked during P2 contained CommonMark 2.10.12 and 2.10.14 and both reported the advisory. The package's CI constraint does not update those locks.

### P2 · Transactional writes

The default checks batch accounts under the write lock. Custom administrative identities retain individual evaluation. Median query counts for role and policy permission changes held at 349 and 400 for A and 270 and 309 for B. Neither application saw a reduction in transactional queries.

#### Differential and integration checks

On both in-memory SQLite and disposable MariaDB 10.6.28, 73 synthetic cases returned the same results for v1.3.0, P1 and P2. Each run produced 25 successes, 26 authorization denials, 18 validation errors and four induced storage or listener failures. Comparisons covered exception messages and fields, final state and assignments, credential records, audit payloads and synchronous events. Variable IDs and timestamps were excluded from equality checks. Event uniqueness and correlation within each write were checked separately. The fixture observed 50 events and 46 committed audit rows. Two listener failures each rolled back two records after dispatch.

Scenarios included ordinary managers and administrators, current and proposed grants, self-escalation, owned, higher and sensitive roles, shared holders, active and inactive policies, guard mismatches, model scopes, identity adapter failures and unchanged requests. A separate SQL regression test crosses the 250-row boundary.

Two isolated host applications discovered the local Composer `path` package. Source files matched the package byte for byte and the remaining locked dependencies were unchanged. Existing tests passed in memory with no changes to their contracts. Host A (Laravel 13.47.0, Spatie 8.6.3) passed 88 tests with 3413 assertions. Host B (Laravel 13.48.0, Spatie 8.6.5) passed 73 with 341. Coverage included temporary authorization bindings, explicit permissions, persisted eligibility, reserved identities, credential revocation, auditing and rollback. Neither application used production data or services.

#### Local P2 test matrix

PHP 8.3.37 with the local development lock (Laravel 13.46.0, Spatie 8.6.1, Testbench 11.4.0) passed 338 SQLite tests with 1304 assertions, 52 MariaDB tests with 401 assertions, PHPStan with Larastan at level 5 and Pint 1.32.3.

| Resolution | Laravel | Spatie Permission | Testbench | Larastan |
| --- | --- | --- | --- | --- |
| Lowest with CommonMark updated | 12.77.0 | 6.25.0 and 8.0.0 | 10.0.0 | 3.12.2 |
| Lowest with CommonMark updated | 13.46.0 | 6.25.0 and 8.0.0 | 11.0.0 | 3.12.2 |
| Latest | 12.77.0 | 6.25.0 and 8.6.5 | 10.15.1 | 3.16.0 |
| Latest | 13.48.0 | 6.25.0 and 8.6.5 | 11.5.1 | 3.16.0 |

Each Spatie version in the table was tested separately. All eight installations passed 52 MariaDB tests and static analysis. The SQLite suite passed 337 tests with 1301 assertions on seven installations and 338 with 1304 on the Laravel 13 / Spatie 6 minimum resolution. That run included the additional text-key case. All eight passed the final 19 focused write tests (80 assertions), including that case. These are local results. GitHub Actions and the other PHP versions remain pending.

Eleven MariaDB waiting-writer cases (70 assertions) also passed separately on v1.3.0, P1 and P2 with independent connections and processes. The waiting writer preloaded the actor before attempting the coordination lock. Both permission sync methods denied the write after a committed revocation and allowed it after rollback.

### P1 · Delegation and capability reads

The [P1 measurements](query-performance.md) compare reads with v1.3.0. On an empty-policy catalog for the reserved administrator, `policies()` went from 518, 2378, 4703 and 46553 queries to 153 at each size. The new lightweight catalog used 53. These are PHP service measurements.

#### Local P1 test matrix

On PHP 8.3.37, **each row** passed 319 tests with in-memory SQLite (1224 assertions), 48 with disposable MariaDB 10.6.28 (373 assertions) and PHPStan with Larastan at level 5. No failures, errors or skips. Pint 1.32.3 passed.

| Laravel | Spatie Permission | Testbench | Larastan |
|---|---|---|---|
| 12.77.0 | 6.25.0 | 10.15.0 | 3.16.0 |
| 12.77.0 | 8.6.5 | 10.15.0 | 3.16.0 |
| 13.48.0 | 6.25.0 | 11.5.0 | 3.16.0 |
| 13.46.0 | 8.6.1 | 11.4.0 | 3.12.2 |

Strict Composer validation and platform checks passed at the root and in `tools/pint`. During P1 the local, ignored development lock contained `league/commonmark` 2.10.12 through Laravel. Its audit reported [GHSA-3jp3-hwvj-8g9p](https://github.com/thephpleague/commonmark/security/advisories/GHSA-3jp3-hwvj-8g9p). A disposable copy updating only that package to 2.11.1 passed the audit and the 319 SQLite tests. The other three resolutions and Pint passed their audits. P2 subsequently updated the local lock.

#### Equivalence checks

On each engine, Testbench compared 110 results per host using two applications' user models, eligibility and reserved identity adapters with synthetic accounts. Full serialized responses, ordering and exceptions matched v1.3.0, including 36 exceptions for the first host and 33 for the second. Cases included shared roles and members, equivalent delegation, authority outside the actor's scope, inactive policies, foreign guards, ambiguous names, suspension and inconsistent administrative identity. Repeating a case on both engines counts as two executions of the same scenario.

Isolated copies of both Laravel applications also installed a local Composer `path` mirror with a test-only version. The PHP source under `src` matched byte for byte and all other locked dependency versions were preserved. Existing focused tests covered role and policy administration, assignment, eligibility, credential revocation, transactional auditing and rollback. The first application (Laravel 13.47.0, Spatie 8.6.3) passed 88 tests with 3413 assertions and the second (Laravel 13.48.0, Spatie 8.6.5) passed 73 with 341. Both used synthetic data and in-memory SQLite. Final runs had no failures, errors or skips. The consumer repositories and transaction implementations were unchanged.

## v1.3.0 · 2026-12-21

### Local verification in two applications

Two isolated application copies installed the candidate through Composer `path` on PHP 8.3.37. Only the package version changed from each application's locked versions. Laravel discovered the provider and `permission-manager:check` confirmed the schema after migration. Tests used synthetic accounts, in-memory SQLite, in-memory cache and sessions, and the `array` mail driver. Separate read and write checks used a disposable Redis instance per application.

| Application | Constraint | Laravel | Spatie Permission | Pest | Tests passed | Assertions | Matches with v1.2.1 |
|---|---|---|---|---|---:|---:|---:|
| A | `^1.2` | 13.47.0 | 8.6.3 | 3.8.7 | 171 | 2847 | 26/26 |
| B | `^1.1` | 13.48.0 | 8.6.5 | 4.7.8 | 90 | 414 | 26/26 |

Selected tests covered administrative queries, permissions, capabilities, hierarchy, delegation, reserved identity, persisted eligibility, credential revocation, auditing and transaction rollback. There were no failures, errors or skips. All four adapters for eligibility, identity, account writes and auditing worked unchanged. Both applications kept their existing queries.

Each application compared `roles()` and `manageableRoles()` across 13 scenarios. Full collections, their order, capabilities and exceptions matched (12 exceptions in A and 10 in B). Policies, direct permissions, read and update access and account state changed between calls. Each application retained its own email verification rule. Checks also covered shared members, levels, guards and ambiguous names.

### Local package tests

The final review reran the catalog and custom schema tests (10 tests, 64 assertions). The suite retains the comparison against individual evaluation and the query count check with 1, 30 and 100 roles. Strict Composer validation, platform checks and locked dependency audits passed at the root and in `tools/pint`. The earlier optimization runs are listed below. The documentation review did not repeat the full matrix. **GitHub Actions verification is pending for this candidate.**

On PHP 8.3.37 each combination passed 309 tests on in-memory SQLite (1149 assertions), 47 on isolated MariaDB 10.6.28 (366 assertions) and PHPStan with Larastan at level 5. These suites had no failures, errors or skips. Pint passed separately. These local runs cover the listed versions. The full PHP matrix and `lowest` and `latest` resolutions are outside this measurement.

In the additional run on disk-backed MariaDB 10.11.19, Composer stopped the full suite after 300 seconds. Performance measurements completed on that engine and the name collation and exact guard test passed on all four combinations.

| Laravel | Spatie Permission | Testbench |
|---|---|---|
| 12.77.0 | 6.25.0 | 10.15.0 |
| 12.77.0 | 8.0.0 | 10.15.0 |
| 13.48.0 | 6.25.0 | 11.5.0 |
| 13.46.0 | 8.6.1 | 11.4.0 |

Separately, responses or exceptions matched v1.2.1 in 116 SQLite comparisons. Two pairs of host eligibility and administrative identity adapters ran in Testbench with synthetic accounts. Cases covered owned and shared roles, direct permissions, policies, hierarchy, sensitive identities, guards, ambiguity, suspension and soft deletion. The comparison included `manageableRoles`, `assignableRoles`, `userAuthority`, `delegablePermissions` and `capabilities`.

### Query costs

Each cell shows **SQL queries / median ms**. PHP calls ran on Windows with Laravel 13.46.0 and Spatie 8.6.1, Xdebug disabled, one warm-up and three timed runs using `hrtime` and a query counter. Data setup and HTTP were excluded. Concurrent local load varied between runs. Timings are indicative.

- The reserved level 1 administrator inherits 19 permissions. The level 5 operator enters through direct permissions. Both have one role included in the total. The base scenario adds level 20 roles without permissions or members.
- **+ 4** adds four accounts with one direct permission each and two shared roles. Each added role has eight permissions and an active policy with the same eight. The operator receives that policy on their own role. With only one role, the four members share the operator's role. Exclusive ownership rules exclude this case for the administrator.
- v1.2.1 had no lightweight list. The reference is a host PHP directory with additional authorization, a page size of 100 and detail for the actor's role. SQLite reproduced the full service's 333, 6684 and 22014 queries. The administrator's PHP directory used 56 and 55 for list and detail. The historical 70 and 69 included HTTP Bearer authentication. Comparisons covered full `roles()` responses and list and detail identifiers.

With three roles, 19 permissions and one additional member on SQLite, `manageableRoles` went from 883 to 72 queries for the administrator and from 346 to 42 for the operator. The other four operations retained results and counts. For administrator and operator respectively, `assignableRoles` used 440 and 303 queries, `userAuthority` 890 and 582, `delegablePermissions` 683 and 143, and `capabilities` 752 and 409.

#### In-memory SQLite 3.54.1

| Profile | Roles | 1.2.1 `roles` | Current `roles` | Reference list | `roleMetadata` | Reference detail | `roleMetadataById` |
|---|---:|---:|---:|---:|---:|---:|---:|
| Admin | 1 | 333 / 366.54 | 67 / 53.21 | 56 / 42.49 | 52 / 38.32 | 55 / 38.14 | 51 / 41.18 |
| Admin | 30 | 6684 / 3753.27 | 67 / 61.88 | 56 / 36.54 | 52 / 39.02 | 55 / 31.45 | 51 / 38.12 |
| Admin | 100 | 22014 / 15485.35 | 67 / 80.69 | 56 / 57.35 | 52 / 48.76 | 55 / 47.09 | 51 / 37.98 |
| Operator | 1 | 108 / 43.72 | 30 / 16.97 | 33 / 13.81 | 29 / 13.14 | 32 / 13.71 | 28 / 14.81 |
| Operator | 30 | 3588 / 1723.28 | 32 / 28.68 | 33 / 16.08 | 29 / 19.65 | 32 / 13.88 | 28 / 15.36 |
| Operator | 100 | 11988 / 5295.73 | 32 / 49.31 | 33 / 24.86 | 29 / 24.31 | 32 / 17.07 | 28 / 12.50 |
| Admin + 4 | 30 | 7230 / 4266.97 | 91 / 117.17 | 56 / 33.85 | 52 / 39.05 | 55 / 32.70 | 51 / 33.70 |
| Admin + 4 | 100 | 22560 / 14971.13 | 91 / 264.70 | 56 / 44.00 | 52 / 39.70 | 55 / 35.15 | 51 / 35.12 |
| Operator + 4 | 1 | 110 / 52.50 | 32 / 21.24 | 33 / 15.59 | 29 / 18.34 | 32 / 14.97 | 28 / 16.09 |
| Operator + 4 | 30 | 4110 / 2031.94 | 59 / 89.59 | 33 / 21.92 | 29 / 18.23 | 32 / 16.97 | 28 / 13.50 |
| Operator + 4 | 100 | 12510 / 6588.47 | 59 / 210.42 | 33 / 22.91 | 29 / 25.22 | 32 / 16.52 | 28 / 12.86 |

#### MariaDB 10.11.19 · utf8mb4_unicode_ci

| Profile | Roles | 1.2.1 `roles` | Current `roles` | Reference list | `roleMetadata` | Reference detail | `roleMetadataById` |
|---|---:|---:|---:|---:|---:|---:|---:|
| Admin | 1 | 333 / 451.80 | 67 / 75.46 | 56 / 65.98 | 52 / 72.20 | 55 / 84.64 | 51 / 62.58 |
| Admin | 30 | 6684 / 9425.24 | 67 / 98.53 | 56 / 75.30 | 52 / 58.91 | 55 / 54.81 | 51 / 74.82 |
| Admin | 100 | 22014 / 23730.01 | 67 / 110.30 | 56 / 73.69 | 52 / 64.83 | 55 / 56.90 | 51 / 75.69 |
| Operator | 1 | 108 / 83.34 | 30 / 38.89 | 33 / 27.31 | 29 / 28.90 | 32 / 27.85 | 28 / 25.15 |
| Operator | 30 | 3588 / 3104.36 | 32 / 38.53 | 33 / 32.60 | 29 / 27.93 | 32 / 30.29 | 28 / 23.26 |
| Operator | 100 | 11988 / 17224.36 | 32 / 58.16 | 33 / 37.53 | 29 / 37.62 | 32 / 29.27 | 28 / 24.18 |
| Admin + 4 | 30 | 7230 / 7276.64 | 91 / 156.36 | 56 / 81.82 | 52 / 69.13 | 55 / 65.30 | 51 / 66.37 |
| Admin + 4 | 100 | 22560 / 23516.50 | 91 / 312.40 | 56 / 69.35 | 52 / 64.74 | 55 / 60.25 | 51 / 54.36 |
| Operator + 4 | 1 | 110 / 93.20 | 32 / 36.95 | 33 / 29.00 | 29 / 25.47 | 32 / 28.10 | 28 / 25.98 |
| Operator + 4 | 30 | 4110 / 5405.19 | 59 / 114.41 | 33 / 34.77 | 29 / 30.23 | 32 / 32.71 | 28 / 25.94 |
| Operator + 4 | 100 | 12510 / 20855.99 | 59 / 230.06 | 33 / 56.75 | 29 / 38.23 | 32 / 58.46 | 28 / 26.27 |

The full catalog retains host ordering. Additional unoccupied roles do not trigger a new authorization per row. Cost depends on owned roles revalidated at entry, nonempty relationships, batches of 250 members and per-account host checks. Subclasses customizing authorization, delegation or hierarchy primitives retain individual evaluation. Full projections still hydrate relationships. Use the [lightweight catalog](integration.md) for paginated metadata.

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
