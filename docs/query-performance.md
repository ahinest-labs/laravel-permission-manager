# Authority query performance

[Versión en español](query-performance.es.md)

## v1.4.0 · Local results

P1 batches authority reads. P2 batches checks on affected holders during a write. The table summarizes SQL counts with equivalent data before and after each change. [Differential and concurrency tests](status.md) ran separately. CI preparation preserved the package versions and references of the corrected P2 resolution, so the original local measurements were retained.

| Case | Comparison | Queries before → after |
| --- | --- | ---: |
| Listing 100 empty policies as the reserved administrator | v1.3.0 → P1, both engines | 46553 → 153 |
| Role permission change, manager and 100 shared holders | P1 → P2, MariaDB | 4571 → 64 |
| Policy permission change, manager and 30 roles with shared holders | P1 → P2, MariaDB | 2438 → 67 |
| Application A, role and policy permissions | P1 → P2, SQLite | 349 → 349 and 400 → 400 |
| Application B, role and policy permissions | P1 → P2, SQLite | 270 → 270 and 309 → 309 |

**Transactional query counts were unchanged in both applications.** Their custom identities require individual checks. The reductions measured with the package defaults cannot be extrapolated to those integrations. See [host costs](#host-costs).

## P1 · Reads compared with v1.3.0

The full catalog checked manager status four times per policy. Three of those evaluations also traversed stored content, consumer roles and members. For the reference administrator, each additional empty policy cost 465 queries. The new projection batches checks within a single read. Use the [lightweight catalog](integration.md#lightweight-policy-catalog) for screens that only need associations.

### Method

Each cell in the read tables shows **SQL queries / median milliseconds**. Direct PHP calls used `hrtime` and a query counter, with one warm-up and three timed runs. Data preparation was excluded. Both the v1.3.0 tag and P1 ran on PHP 8.3.37 with Xdebug disabled, Laravel 13.46.0, Spatie 8.6.1 and Testbench 11.4.0. The Windows environment used in-memory SQLite 3.54.1 and MariaDB 10.6.28 in a local container with temporary memory-backed storage. Other checks ran concurrently. Timings include the MariaDB transport and vary with local load. SQL counts are the more stable measure.

### Empty inactive policies

The reserved level 1 administrator inherits 19 permissions. The host verifies persisted identity and eligibility and configures a functional management ability. Detail reads select the first policy in each set. Both metadata operations are new.

| Engine | Policies | `policies` 1.3.0 | P1 `policies` | `policyMetadata` | `policy` 1.3.0 | P1 `policy` | `policyMetadataById` |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| SQLite | 1 | 518 / 299.06 | 153 / 118.70 | 53 / 42.68 | 518 / 302.88 | 153 / 143.00 | 53 / 34.36 |
| SQLite | 5 | 2378 / 1959.86 | 153 / 140.34 | 53 / 43.29 | 518 / 459.38 | 153 / 124.71 | 53 / 39.86 |
| SQLite | 10 | 4703 / 4102.59 | 153 / 138.22 | 53 / 43.28 | 518 / 504.16 | 153 / 123.67 | 53 / 41.72 |
| SQLite | 100 | 46553 / 36275.96 | 153 / 151.48 | 53 / 44.55 | 518 / 414.52 | 153 / 113.49 | 53 / 41.43 |
| MariaDB | 1 | 518 / 1906.56 | 153 / 476.80 | 53 / 309.91 | 518 / 1724.07 | 153 / 468.38 | 53 / 230.66 |
| MariaDB | 5 | 2378 / 10441.10 | 153 / 720.35 | 53 / 189.26 | 518 / 1756.43 | 153 / 668.78 | 53 / 207.28 |
| MariaDB | 10 | 4703 / 17309.82 | 153 / 718.46 | 53 / 218.65 | 518 / 1875.53 | 153 / 1391.02 | 53 / 286.53 |
| MariaDB | 100 | 46553 / 214295.86 | 153 / 710.74 | 53 / 226.81 | 518 / 2282.16 | 153 / 738.42 | 53 / 401.40 |

For a reader with direct catalog access and no roles, listing dropped from 66, 242, 462 and 4422 queries to 33 at each size. Detail dropped from 66 to 33. Metadata used 22 for either operation. Both engines produced the same counts.

### Active policies with associations

Each of the first five available policies has three permissions and one level 25 role with one functional permission. Four accounts take turns holding the roles, so the first holds two roles at size five. The remaining policies are active and empty. The administrator is the same as above.

| Engine | Policies | With roles | `policies` 1.3.0 | P1 `policies` | `policyMetadata` |
| --- | ---: | ---: | ---: | ---: | ---: |
| SQLite | 1 | 1 | 776 / 542.83 | 164 / 122.32 | 53 / 37.04 |
| SQLite | 5 | 5 | 3710 / 2745.84 | 179 / 139.66 | 53 / 48.50 |
| SQLite | 10 | 5 | 6035 / 4900.05 | 179 / 152.93 | 53 / 51.60 |
| SQLite | 100 | 5 | 47885 / 39926.05 | 179 / 131.15 | 53 / 53.32 |
| MariaDB | 1 | 1 | 776 / 8638.97 | 164 / 574.40 | 53 / 176.68 |
| MariaDB | 5 | 5 | 3710 / 11343.77 | 179 / 607.31 | 53 / 179.15 |
| MariaDB | 10 | 5 | 6035 / 18794.94 | 179 / 604.09 | 53 / 182.42 |
| MariaDB | 100 | 5 | 47885 / 133944.66 | 179 / 625.59 | 53 / 239.09 |

The suite also checks 1, 5, 10 and 100 policies with one role per policy and a single shared member holding all roles. Query counts stay constant for this profile. Collection size and hydration work still grow with the data.

### Capabilities and candidates

The fixture used three roles, two active policies and 19 permissions. The level 5 manager has functional access and may delegate two permissions. The target holds one level 20 role, one inherited permission and the same direct permission. The target role's policy contains that permission. Policy detail and role candidates use that policy.

| Actor | Read | SQLite 1.3.0 | P1 SQLite | MariaDB 1.3.0 | P1 MariaDB |
| --- | --- | ---: | ---: | ---: | ---: |
| Admin | `policies` | 1499 / 1218.23 | 169 / 145.21 | 1499 / 5740.42 | 169 / 559.81 |
| Admin | `policy` | 776 / 570.92 | 164 / 119.79 | 776 / 2590.70 | 164 / 540.13 |
| Admin | `manageablePolicies` | 1521 / 1142.48 | 119 / 91.67 | 1521 / 5818.38 | 119 / 359.51 |
| Admin | `assignablePolicyRoles` | 534 / 409.96 | 131 / 90.31 | 534 / 1645.82 | 131 / 451.28 |
| Admin | `capabilities` | 802 / 686.89 | 122 / 91.25 | 802 / 2583.66 | 122 / 723.34 |
| Admin | `userAuthority` | 932 / 706.06 | 172 / 123.85 | 932 / 2822.08 | 172 / 777.35 |
| Admin | `assignableRoles` | 460 / 361.06 | 220 / 153.77 | 460 / 1417.38 | 220 / 830.15 |
| Admin | `delegablePermissions` | 717 / 618.76 | 157 / 114.46 | 717 / 2344.68 | 157 / 534.85 |
| Admin | `manageableRoles` | 81 / 88.17 | 81 / 65.69 | 81 / 273.87 | 81 / 255.86 |
| Manager | `policies` | 785 / 606.32 | 98 / 70.09 | 785 / 8262.59 | 98 / 402.89 |
| Manager | `policy` | 514 / 366.29 | 98 / 71.17 | 514 / 4297.50 | 98 / 354.66 |
| Manager | `manageablePolicies` | 798 / 633.84 | 71 / 49.40 | 798 / 12463.85 | 71 / 287.34 |
| Manager | `assignablePolicyRoles` | 222 / 191.46 | 73 / 71.50 | 222 / 2672.00 | 73 / 244.53 |
| Manager | `capabilities` | 436 / 349.89 | 67 / 48.77 | 436 / 1624.14 | 67 / 209.32 |
| Manager | `userAuthority` | 624 / 397.88 | 117 / 82.48 | 624 / 4021.90 | 117 / 443.75 |
| Manager | `assignableRoles` | 261 / 214.54 | 137 / 102.36 | 261 / 3646.27 | 137 / 680.39 |
| Manager | `delegablePermissions` | 149 / 133.13 | 101 / 73.03 | 149 / 2191.61 | 101 / 321.55 |
| Manager | `manageableRoles` | 44 / 46.42 | 44 / 49.44 | 44 / 668.26 | 44 / 231.58 |

- `capabilities()` collects effective permissions once for ordinary abilities. Trashed accounts and policy management keep their specific checks. `userAuthority()` reuses the target control check and retains the last eligible administrator check.
- `assignableRoles()` checks P and active Q against D and submits each final set to the administrative identity contract. `delegablePermissions()` starts with guard permissions in D after validating the target's grants. `assignablePolicyRoles()` checks both outgoing content, including inactive policies, and incoming content.
- `manageableRoles()` already batched these reads in v1.3.0. Remaining costs depend on owned roles, target checks, batches of 250 members and identity queries per account or final set. Extensions overriding the rules retain individual evaluation. Further reductions in target footprint reloads and calls to custom contracts are deferred until equivalent behavior can be demonstrated.

### Initial write diagnostics for v1.3.0

These historical measurements used v1.3.0 before the transactional optimization. Each sample replaced an empty set with one permission. For roles, count means holders of the same role. For active policies, it means consumer roles with one distinct member each.

Check columns measure `PermissionDelegationService::assertCanChangeRoleUsage()` or `assertCanMutatePolicy()` separately. Full service columns measure `RoleManagementService::syncPermissions()` or `DelegationPolicyService::syncPermissions()`, including the check. The independent measurements are not additive. The last column reports only historical SQL counts from HTTP requests with Bearer authentication, warm cache, SQLite and host effects. Those requests were not timed here.

| Change | Count | SQLite check | SQLite service | MariaDB check | MariaDB service | Earlier HTTP (SQL) |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Role | 1 | 134 / 108.63 | 214 / 184.11 | 134 / 633.48 | 215 / 767.92 | 291 |
| Role | 2 | 192 / 152.15 | 272 / 233.14 | 192 / 638.32 | 273 / 901.42 | 349 |
| Role | 10 | 656 / 519.84 | 736 / 567.04 | 656 / 2347.46 | 737 / 2284.14 | 813 |
| Policy | 1 | 145 / 163.15 | 226 / 173.31 | 145 / 475.01 | 227 / 697.40 | 301 |
| Policy | 2 | 231 / 174.70 | 312 / 226.96 | 231 / 723.86 | 313 / 939.48 | 400 |
| Policy | 5 | 489 / 360.51 | 570 / 377.42 | 489 / 1466.20 | 571 / 1700.26 | 697 |

PHP added 58 queries per role holder and 86 per consumer role with its member. The isolated checks account for both increases. HTTP added 58 and 99 respectively. Additional host costs require separate measurement.

## Transactional writes

In P2, for an ordinary manager with 100 exclusive holders, `RoleManagementService::syncPermissions()` went from 3271 to 61 MariaDB queries. With 30 consumer roles and shared holders, `DelegationPolicyService::syncPermissions()` went from 2438 to 67. These results cover the package defaults. Both applications with reserved identities retained their previous query counts.

### Scope of the checks

- The service acquires the lock, reloads the actor and checks eligibility and entry permissions. The batch check uses authority from that operation and discards its data before persistence. Entry authorization remains separate to honor temporary host bindings. A read projection cannot authorize a write.
- Each batch covers up to 250 consumer roles and each member query processes up to 250 accounts at a time. Each account contributes direct permissions, P and active Q from every role. The union is within D only if every individual footprint is within D. Role identity, guard, levels, sensitive roles and the actor's own authority are checked separately. Validation covers current and final permissions even for unchanged requests and stored policy content even when inactive.
- A shared account may occur in another batch. Memory and time still depend on the number of relations and grants. Individual checks remain in place for custom delegation engines, hierarchy, administrative identity or sensitive role resolvers, alternate role or permission models, global scopes, overridden user relations and text user keys. SQL and eager loading can compare text keys differently. When a batch cannot establish control, individual evaluation preserves the first exception. Late denials can cost more.
- Persistence, post-write checks, synchronous events and cache invalidation retain their order. Listeners comparing effective authority after a change need fresh reads. Host revocation and auditing still take time under the lock.

### Write measurement method

Each cell reports **SQL queries / total ms / protected interval in ms**. Values are medians of three effective changes after a warm-up. P1 and P2 alternated order across scenarios in separate PHP processes with independent databases. Fixture resets were outside the timer and each package change had to emit one audit event. The interval starts when the coordination row read returns and ends at the commit event. It excludes lock wait time and SQLite's earlier writer reservation. It approximates time under the lock.

The runs used PHP 8.3.38 in a Linux container, Laravel 13.46.0, Spatie 8.6.1, Testbench 11.4.0, in-memory SQLite 3.46.1 and disposable MariaDB 10.6.28. Other checks ran concurrently. Timings vary with machine load. The historical diagnostic above used a different administrative identity and environment.

The administrator has level 1. The level 5 manager has explicit entry permission and an active policy covering the tested grants. Each sync added one permission to an empty set. Role counts refer to holders of one level 60 role. Policy counts refer to consumer roles of an active policy. Exclusive holders each have one role. Shared holders also have a level 70 role with P and Q and a direct grant. For shared policies each pair of consumers had one holder in common, with a final single consumer for odd counts. Additional changes moved level 60 to 55, assigned an active policy or activated an inactive one.

### Exclusive holders

| Change | Count | Actor | SQLite P1 | SQLite P2 | MariaDB P1 | MariaDB P2 |
| --- | ---: | --- | ---: | ---: | ---: | ---: |
| Role | 1 | Admin | 96 / 95.68 / 95.42 | 60 / 66.58 / 66.30 | 97 / 201.86 / 199.51 | 61 / 134.49 / 128.66 |
| Role | 1 | Manager | 102 / 99.34 / 98.90 | 60 / 64.77 / 64.50 | 103 / 192.04 / 182.70 | 61 / 147.55 / 145.34 |
| Role | 2 | Admin | 121 / 132.02 / 131.74 | 60 / 65.35 / 65.04 | 122 / 267.22 / 264.95 | 61 / 130.39 / 128.19 |
| Role | 2 | Manager | 134 / 141.68 / 141.33 | 60 / 79.09 / 78.78 | 135 / 297.19 / 278.60 | 61 / 142.13 / 131.22 |
| Role | 10 | Admin | 321 / 320.05 / 319.73 | 60 / 66.27 / 65.94 | 322 / 647.29 / 644.69 | 61 / 132.09 / 126.94 |
| Role | 10 | Manager | 390 / 413.25 / 412.99 | 60 / 80.25 / 79.98 | 391 / 775.32 / 773.23 | 61 / 138.35 / 136.38 |
| Role | 30 | Admin | 821 / 807.26 / 806.63 | 60 / 77.53 / 77.26 | 822 / 1668.10 / 1665.39 | 61 / 165.66 / 162.93 |
| Role | 30 | Manager | 1030 / 1028.74 / 1028.42 | 60 / 79.09 / 78.83 | 1031 / 1963.26 / 1960.69 | 61 / 151.29 / 147.01 |
| Role | 100 | Admin | 2571 / 2492.17 / 2491.83 | 60 / 112.54 / 112.22 | 2572 / 4771.91 / 4769.65 | 61 / 162.02 / 159.82 |
| Role | 100 | Manager | 3270 / 3327.20 / 3326.89 | 60 / 125.59 / 125.32 | 3271 / 6426.42 / 6417.80 | 61 / 160.56 / 157.67 |
| Policy | 1 | Admin | 107 / 97.36 / 97.09 | 64 / 64.32 / 64.05 | 108 / 190.94 / 185.77 | 65 / 152.82 / 143.64 |
| Policy | 1 | Manager | 120 / 113.18 / 112.91 | 65 / 67.45 / 65.06 | 121 / 261.71 / 259.20 | 66 / 139.54 / 136.02 |
| Policy | 2 | Admin | 146 / 144.09 / 143.81 | 64 / 60.22 / 59.95 | 147 / 318.33 / 315.58 | 65 / 123.23 / 117.70 |
| Policy | 2 | Manager | 173 / 161.54 / 161.25 | 65 / 63.16 / 62.89 | 174 / 345.91 / 343.36 | 66 / 152.41 / 134.77 |
| Policy | 5 | Admin | 263 / 254.33 / 254.05 | 64 / 78.31 / 78.00 | 264 / 561.51 / 559.01 | 65 / 124.39 / 121.74 |
| Policy | 5 | Manager | 332 / 328.66 / 328.38 | 65 / 79.59 / 79.26 | 333 / 654.15 / 651.84 | 66 / 119.56 / 113.44 |
| Policy | 30 | Admin | 1238 / 1244.13 / 1233.48 | 64 / 96.73 / 96.37 | 1239 / 1934.64 / 1931.61 | 65 / 111.03 / 109.01 |
| Policy | 30 | Manager | 1657 / 1705.86 / 1705.59 | 65 / 92.58 / 92.32 | 1658 / 3003.04 / 2999.72 | 66 / 147.43 / 144.95 |

### Shared holders

| Change | Count | Actor | SQLite P1 | SQLite P2 | MariaDB P1 | MariaDB P2 |
| --- | ---: | --- | ---: | ---: | ---: | ---: |
| Role | 1 | Admin | 103 / 108.08 / 107.83 | 63 / 65.45 / 64.23 | 104 / 114.20 / 111.76 | 64 / 112.62 / 109.81 |
| Role | 1 | Manager | 115 / 128.35 / 128.07 | 63 / 78.09 / 77.82 | 116 / 221.96 / 219.49 | 64 / 73.24 / 70.95 |
| Role | 2 | Admin | 135 / 154.98 / 144.40 | 63 / 80.93 / 80.64 | 136 / 291.33 / 289.21 | 64 / 146.60 / 133.56 |
| Role | 2 | Manager | 160 / 175.93 / 175.66 | 63 / 79.77 / 79.50 | 161 / 305.64 / 301.04 | 64 / 110.07 / 106.76 |
| Role | 10 | Admin | 391 / 397.29 / 397.02 | 63 / 83.15 / 82.75 | 392 / 616.72 / 603.95 | 64 / 131.47 / 127.36 |
| Role | 10 | Manager | 520 / 528.34 / 528.02 | 63 / 96.01 / 95.68 | 521 / 972.07 / 969.63 | 64 / 133.77 / 130.82 |
| Role | 30 | Admin | 1031 / 990.22 / 987.39 | 63 / 98.68 / 96.59 | 1032 / 1876.48 / 1873.86 | 64 / 167.60 / 165.01 |
| Role | 30 | Manager | 1420 / 1499.00 / 1498.72 | 63 / 97.04 / 96.77 | 1421 / 2703.64 / 2701.36 | 64 / 159.29 / 157.17 |
| Role | 100 | Admin | 3271 / 3173.89 / 3173.48 | 63 / 157.07 / 156.79 | 3272 / 4464.16 / 4462.22 | 64 / 225.10 / 219.89 |
| Role | 100 | Manager | 4570 / 4663.94 / 4663.62 | 63 / 176.53 / 176.18 | 4571 / 4352.26 / 4350.06 | 64 / 203.90 / 201.65 |
| Policy | 1 | Admin | 114 / 108.61 / 97.96 | 65 / 64.65 / 64.39 | 115 / 88.81 / 86.80 | 66 / 53.88 / 51.71 |
| Policy | 1 | Manager | 133 / 139.34 / 139.07 | 66 / 66.83 / 66.55 | 134 / 125.32 / 123.00 | 67 / 60.06 / 57.59 |
| Policy | 2 | Admin | 174 / 145.44 / 145.17 | 65 / 65.10 / 64.83 | 175 / 135.69 / 133.77 | 66 / 51.12 / 49.20 |
| Policy | 2 | Manager | 225 / 240.59 / 240.30 | 66 / 77.83 / 77.54 | 226 / 189.80 / 187.70 | 67 / 53.94 / 52.09 |
| Policy | 5 | Admin | 326 / 288.99 / 288.72 | 65 / 78.91 / 78.64 | 327 / 282.23 / 279.17 | 66 / 68.22 / 66.01 |
| Policy | 5 | Manager | 449 / 448.42 / 448.15 | 66 / 68.67 / 68.39 | 450 / 363.87 / 361.63 | 67 / 59.73 / 57.48 |
| Policy | 30 | Admin | 1658 / 1457.10 / 1456.82 | 65 / 95.77 / 95.49 | 1659 / 3203.40 / 3201.05 | 66 / 139.12 / 136.86 |
| Policy | 30 | Manager | 2437 / 2430.08 / 2429.74 | 66 / 99.53 / 99.23 | 2438 / 5078.04 / 5075.60 | 67 / 169.95 / 167.61 |

### Other changes with shared holders

| Change | Count | Actor | SQLite P1 | SQLite P2 | MariaDB P1 | MariaDB P2 |
| --- | ---: | --- | ---: | ---: | ---: | ---: |
| Level | 10 | Admin | 374 / 382.44 / 382.18 | 57 / 77.15 / 76.83 | 375 / 641.96 / 638.67 | 58 / 80.77 / 77.30 |
| Level | 10 | Manager | 506 / 530.54 / 530.19 | 59 / 81.53 / 81.14 | 507 / 922.84 / 916.81 | 60 / 122.52 / 117.10 |
| Assignment | 10 | Admin | 396 / 384.04 / 383.73 | 80 / 94.50 / 94.22 | 397 / 616.11 / 613.47 | 81 / 125.54 / 120.48 |
| Assignment | 10 | Manager | 532 / 574.17 / 573.72 | 86 / 108.76 / 108.44 | 533 / 681.09 / 677.93 | 87 / 115.16 / 112.33 |
| Activation | 5 | Admin | 298 / 306.47 / 306.08 | 64 / 75.53 / 75.24 | 299 / 344.67 / 342.04 | 65 / 109.34 / 106.83 |
| Activation | 5 | Manager | 421 / 461.39 / 461.10 | 65 / 67.57 / 67.26 | 422 / 710.21 / 707.39 | 66 / 127.64 / 117.65 |

### Host costs

Separate in-memory SQLite runs used two holders of one role or two policy consumers with one distinct holder each. A used Bearer-authenticated HTTP requests with temporary authorization, auditing and revocation. B invoked the PHP services with its identity and audit adapters. Both used a reserved administrator. Cells use the same query and timing order. Totals include host work and are not directly comparable with the package environment.

| Application | Change | P1 | P2 | Audit rows per change |
| --- | --- | ---: | ---: | ---: |
| A | Role | 349 / 260.48 / 239.09 | 349 / 278.17 / 261.92 | 2 |
| A | Policy | 400 / 305.61 / 258.43 | 400 / 278.39 / 246.74 | 2 |
| B | Role | 270 / 332.04 / 331.59 | 270 / 333.23 / 332.81 | 1 |
| B | Policy | 309 / 277.52 / 277.02 | 309 / 292.00 / 291.54 | 1 |

A verified token revocation for both holders on each change. Some HTTP samples varied by one query. Median query counts held steady in both applications. These measurements do not establish a latency improvement for either host.
