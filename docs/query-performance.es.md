# Rendimiento de las consultas de autoridad

[English version](query-performance.md)

## v1.4.0 · Resultados locales

P1 agrupa las lecturas de autoridad. P2 agrupa la comprobación de los titulares durante una escritura. La tabla resume consultas SQL con los mismos datos antes y después de cada cambio. Las [pruebas diferenciales y de concurrencia](status.es.md) se ejecutaron por separado. La preparación de CI mantuvo las versiones y referencias de la resolución corregida de P2 y se conservaron las mediciones locales.

| Caso | Comparación | Consultas antes → después |
| --- | --- | ---: |
| Lectura de 100 políticas vacías, administrador reservado | v1.3.0 → P1, ambos motores | 46553 → 153 |
| Permisos de rol, gestor y 100 titulares compartidos | P1 → P2, MariaDB | 4571 → 64 |
| Permisos de política, gestor y 30 roles con titulares compartidos | P1 → P2, MariaDB | 2438 → 67 |
| Aplicación A, permisos de rol y de política | P1 → P2, SQLite | 349 → 349 y 400 → 400 |
| Aplicación B, permisos de rol y de política | P1 → P2, SQLite | 270 → 270 y 309 → 309 |

**Las dos aplicaciones conservaron su coste en consultas transaccionales.** Sus identidades personalizadas requieren comprobaciones individuales. Las reducciones medidas con los controles predeterminados no se pueden extrapolar a esas integraciones. Consulta los [costes de los anfitriones](#costes-de-los-anfitriones).

## P1 · Lecturas frente a v1.3.0

El catálogo completo recalculaba la condición de gestor cuatro veces por política. Tres de esas evaluaciones recorrían además el contenido, los roles consumidores y sus miembros. Con el administrador de referencia, cada política vacía adicional costaba 465 consultas. La nueva proyección agrupa las comprobaciones dentro de una sola lectura. Para mostrar únicamente las asociaciones se puede usar el [catálogo ligero](integration.es.md#catálogo-ligero-de-políticas).

### Método

Cada celda de las tablas de lectura indica **consultas SQL / mediana en milisegundos**. Se midieron llamadas PHP directas con `hrtime` y un contador de consultas, una ejecución de calentamiento y tres cronometradas. La preparación de datos se excluyó. Se compararon la etiqueta v1.3.0 y P1 con PHP 8.3.37, Xdebug desactivado, Laravel 13.46.0, Spatie 8.6.1 y Testbench 11.4.0. Se utilizaron Windows, SQLite 3.54.1 en memoria y MariaDB 10.6.28 en un contenedor local con almacenamiento temporal en memoria. Otras comprobaciones se ejecutaron simultáneamente. Los tiempos incluyen el transporte a MariaDB y varían con la carga local. Los recuentos SQL son la referencia más estable.

### Políticas inactivas vacías

El administrador reservado de nivel 1 hereda 19 permisos. El anfitrión verifica la identidad y la elegibilidad persistidas y configura una entrada funcional para la gestión. El detalle consulta la primera política de cada conjunto. Las dos operaciones de metadatos son nuevas.

| Motor | Políticas | `policies` 1.3.0 | `policies` P1 | `policyMetadata` | `policy` 1.3.0 | `policy` P1 | `policyMetadataById` |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| SQLite | 1 | 518 / 299,06 | 153 / 118,70 | 53 / 42,68 | 518 / 302,88 | 153 / 143,00 | 53 / 34,36 |
| SQLite | 5 | 2378 / 1959,86 | 153 / 140,34 | 53 / 43,29 | 518 / 459,38 | 153 / 124,71 | 53 / 39,86 |
| SQLite | 10 | 4703 / 4102,59 | 153 / 138,22 | 53 / 43,28 | 518 / 504,16 | 153 / 123,67 | 53 / 41,72 |
| SQLite | 100 | 46553 / 36275,96 | 153 / 151,48 | 53 / 44,55 | 518 / 414,52 | 153 / 113,49 | 53 / 41,43 |
| MariaDB | 1 | 518 / 1906,56 | 153 / 476,80 | 53 / 309,91 | 518 / 1724,07 | 153 / 468,38 | 53 / 230,66 |
| MariaDB | 5 | 2378 / 10441,10 | 153 / 720,35 | 53 / 189,26 | 518 / 1756,43 | 153 / 668,78 | 53 / 207,28 |
| MariaDB | 10 | 4703 / 17309,82 | 153 / 718,46 | 53 / 218,65 | 518 / 1875,53 | 153 / 1391,02 | 53 / 286,53 |
| MariaDB | 100 | 46553 / 214295,86 | 153 / 710,74 | 53 / 226,81 | 518 / 2282,16 | 153 / 738,42 | 53 / 401,40 |

Un lector sin rol con acceso directo al catálogo pasó de 66, 242, 462 y 4422 consultas de listado a 33 en los cuatro tamaños. El detalle pasó de 66 a 33. Los metadatos usaron 22 para listado y detalle. Los dos motores dieron los mismos recuentos.

### Políticas activas con asociaciones

Cada una de las primeras cinco políticas disponibles tiene tres permisos y un rol de nivel 25 con un permiso funcional. Cuatro cuentas se reparten los roles en rotación, por lo que la primera comparte dos roles al llegar a cinco. Las demás políticas están activas y vacías. El administrador es el mismo del caso anterior.

| Motor | Políticas | Con roles | `policies` 1.3.0 | `policies` P1 | `policyMetadata` |
| --- | ---: | ---: | ---: | ---: | ---: |
| SQLite | 1 | 1 | 776 / 542,83 | 164 / 122,32 | 53 / 37,04 |
| SQLite | 5 | 5 | 3710 / 2745,84 | 179 / 139,66 | 53 / 48,50 |
| SQLite | 10 | 5 | 6035 / 4900,05 | 179 / 152,93 | 53 / 51,60 |
| SQLite | 100 | 5 | 47885 / 39926,05 | 179 / 131,15 | 53 / 53,32 |
| MariaDB | 1 | 1 | 776 / 8638,97 | 164 / 574,40 | 53 / 176,68 |
| MariaDB | 5 | 5 | 3710 / 11343,77 | 179 / 607,31 | 53 / 179,15 |
| MariaDB | 10 | 5 | 6035 / 18794,94 | 179 / 604,09 | 53 / 182,42 |
| MariaDB | 100 | 5 | 47885 / 133944,66 | 179 / 625,59 | 53 / 239,09 |

La suite comprueba además 1, 5, 10 y 100 políticas con un rol por política y un mismo titular compartido por todos los roles. La cantidad de consultas se mantiene con ese perfil. El tamaño de las colecciones y el trabajo de hidratación sí crecen con los datos.

### Capacidades y candidatos

Se usaron tres roles, dos políticas activas y 19 permisos. El gestor de nivel 5 tiene entrada funcional y puede delegar dos permisos. El objetivo tiene un rol de nivel 20, un permiso heredado y el mismo permiso directo. La política del objetivo contiene ese permiso. La consulta de detalle y la de roles candidatos usan esa política.

| Perfil | Lectura | SQLite 1.3.0 | SQLite P1 | MariaDB 1.3.0 | MariaDB P1 |
| --- | --- | ---: | ---: | ---: | ---: |
| Admin | `policies` | 1499 / 1218,23 | 169 / 145,21 | 1499 / 5740,42 | 169 / 559,81 |
| Admin | `policy` | 776 / 570,92 | 164 / 119,79 | 776 / 2590,70 | 164 / 540,13 |
| Admin | `manageablePolicies` | 1521 / 1142,48 | 119 / 91,67 | 1521 / 5818,38 | 119 / 359,51 |
| Admin | `assignablePolicyRoles` | 534 / 409,96 | 131 / 90,31 | 534 / 1645,82 | 131 / 451,28 |
| Admin | `capabilities` | 802 / 686,89 | 122 / 91,25 | 802 / 2583,66 | 122 / 723,34 |
| Admin | `userAuthority` | 932 / 706,06 | 172 / 123,85 | 932 / 2822,08 | 172 / 777,35 |
| Admin | `assignableRoles` | 460 / 361,06 | 220 / 153,77 | 460 / 1417,38 | 220 / 830,15 |
| Admin | `delegablePermissions` | 717 / 618,76 | 157 / 114,46 | 717 / 2344,68 | 157 / 534,85 |
| Admin | `manageableRoles` | 81 / 88,17 | 81 / 65,69 | 81 / 273,87 | 81 / 255,86 |
| Gestor | `policies` | 785 / 606,32 | 98 / 70,09 | 785 / 8262,59 | 98 / 402,89 |
| Gestor | `policy` | 514 / 366,29 | 98 / 71,17 | 514 / 4297,50 | 98 / 354,66 |
| Gestor | `manageablePolicies` | 798 / 633,84 | 71 / 49,40 | 798 / 12463,85 | 71 / 287,34 |
| Gestor | `assignablePolicyRoles` | 222 / 191,46 | 73 / 71,50 | 222 / 2672,00 | 73 / 244,53 |
| Gestor | `capabilities` | 436 / 349,89 | 67 / 48,77 | 436 / 1624,14 | 67 / 209,32 |
| Gestor | `userAuthority` | 624 / 397,88 | 117 / 82,48 | 624 / 4021,90 | 117 / 443,75 |
| Gestor | `assignableRoles` | 261 / 214,54 | 137 / 102,36 | 261 / 3646,27 | 137 / 680,39 |
| Gestor | `delegablePermissions` | 149 / 133,13 | 101 / 73,03 | 149 / 2191,61 | 101 / 321,55 |
| Gestor | `manageableRoles` | 44 / 46,42 | 44 / 49,44 | 44 / 668,26 | 44 / 231,58 |

- `capabilities()` reúne los permisos efectivos una vez para las entradas ordinarias. La papelera y la gestión de políticas mantienen sus comprobaciones específicas. `userAuthority()` aprovecha el control ya efectuado sobre el objetivo y conserva la protección del último administrador elegible.
- `assignableRoles()` comprueba P y Q activa frente a D y presenta a la identidad administrativa cada conjunto final. `delegablePermissions()` parte de los permisos del guard incluidos en D una vez validadas las concesiones del objetivo. `assignablePolicyRoles()` comprueba el contenido saliente, incluso inactivo, y el entrante.
- `manageableRoles()` ya agrupaba estas lecturas en v1.3.0. El coste residual depende de los roles propios, las comprobaciones del objetivo, los bloques de 250 miembros y las consultas de identidad por cuenta o conjunto final. Las extensiones que modifican las reglas mantienen el recorrido individual. Se aplaza reducir las recargas internas de la huella del objetivo y las llamadas a contratos personalizados hasta poder demostrar su equivalencia.

### Diagnóstico inicial de escrituras en v1.3.0

Estas mediciones históricas corresponden a v1.3.0, antes del cambio transaccional. Cada muestra reemplazó un conjunto vacío por un permiso. Para roles, la cantidad indica titulares del mismo rol. Para políticas activas, indica roles consumidores con un titular distinto por rol.

Las columnas de control miden por separado `PermissionDelegationService::assertCanChangeRoleUsage()` o `assertCanMutatePolicy()`. El servicio completo mide `RoleManagementService::syncPermissions()` o `DelegationPolicyService::syncPermissions()`, incluido su control. Las mediciones independientes no se suman. La última columna recoge solo recuentos históricos de peticiones HTTP con Bearer, caché preparada, SQLite y los efectos del anfitrión. Esas peticiones no se cronometraron aquí.

| Cambio | Cantidad | Control SQLite | Servicio SQLite | Control MariaDB | Servicio MariaDB | HTTP histórico (SQL) |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| Rol | 1 | 134 / 108,63 | 214 / 184,11 | 134 / 633,48 | 215 / 767,92 | 291 |
| Rol | 2 | 192 / 152,15 | 272 / 233,14 | 192 / 638,32 | 273 / 901,42 | 349 |
| Rol | 10 | 656 / 519,84 | 736 / 567,04 | 656 / 2347,46 | 737 / 2284,14 | 813 |
| Política | 1 | 145 / 163,15 | 226 / 173,31 | 145 / 475,01 | 227 / 697,40 | 301 |
| Política | 2 | 231 / 174,70 | 312 / 226,96 | 231 / 723,86 | 313 / 939,48 | 400 |
| Política | 5 | 489 / 360,51 | 570 / 377,42 | 489 / 1466,20 | 571 / 1700,26 | 697 |

En PHP se añadieron 58 consultas por titular de rol y 86 por rol consumidor con su titular. Las comprobaciones aisladas explican ambos incrementos. En HTTP se registraron 58 y 99 respectivamente. Los costes adicionales del anfitrión requieren medición propia.

## Escrituras transaccionales

En P2, con el gestor ordinario y 100 titulares exclusivos, `RoleManagementService::syncPermissions()` pasó de 3271 a 61 consultas en MariaDB. Con 30 roles y titulares compartidos, `DelegationPolicyService::syncPermissions()` pasó de 2438 a 67. Estos resultados corresponden a los controles predeterminados del paquete. Las dos aplicaciones con identidad reservada mantuvieron sus recuentos anteriores.

### Alcance de los controles

- El servicio toma el bloqueo, recarga al operador y ejecuta las comprobaciones de entrada y elegibilidad. La verificación agrupada usa la autoridad previa de esa operación y descarta sus datos antes de persistir. La autorización de entrada se mantiene separada para respetar las extensiones temporales del anfitrión. No se acepta una proyección de lectura como autoridad de escritura.
- Se comprueban hasta 250 roles consumidores por bloque y 250 cuentas por lote. Para cada cuenta se consideran los permisos directos, P y Q activa de todos sus roles. La unión está dentro de D solo si lo están todas las huellas individuales. La identidad de rol, el guard, los niveles, los roles sensibles y la autoridad propia se comprueban por separado. Se validan los permisos actuales y finales incluso sin diferencias y el contenido almacenado de la política aunque esté inactiva.
- Una cuenta compartida puede reaparecer en otro bloque. El volumen de relaciones y permisos sigue influyendo en memoria y tiempo. El recorrido individual se conserva para motores, jerarquías, identidades administrativas o resolutores de roles sensibles personalizados, modelos de rol o permiso alternativos, ámbitos globales, relaciones de usuario redefinidas y claves de usuario de texto. Las comparaciones de texto de SQL y de la carga agrupada pueden diferir. Cuando un lote no acredita el control se repite la evaluación individual para conservar la primera excepción. Las denegaciones tardías pueden costar más.
- La persistencia, el control posterior, los eventos síncronos y la invalidación de caché conservan su orden. Los listeners que comparan la autoridad efectiva tras un cambio necesitan lecturas nuevas. La revocación y la auditoría del anfitrión siguen ocupando tiempo bajo bloqueo.

### Método de escritura

Cada celda muestra **consultas SQL / tiempo total en ms / intervalo protegido en ms**. Son medianas de tres cambios efectivos después de un calentamiento. Se alternó el orden de P1 y P2 entre escenarios con procesos PHP y bases independientes. Se restableció el estado fuera del cronómetro y se exigió un evento de auditoría por cambio del paquete. El intervalo va desde la respuesta de la lectura de la fila de coordinación hasta el evento de commit. Excluye la espera del bloqueo y, en SQLite, la reserva previa del escritor. Es una aproximación a la duración bajo bloqueo.

Se usaron PHP 8.3.38 en un contenedor Linux, Laravel 13.46.0, Spatie 8.6.1, Testbench 11.4.0, SQLite 3.46.1 en memoria y MariaDB 10.6.28 descartable. Hubo otras verificaciones en paralelo. Los tiempos dependen de la carga local. El diagnóstico histórico anterior incluye otra identidad administrativa y otro entorno.

El administrador tiene nivel 1. El gestor de nivel 5 tiene entrada funcional explícita y una política activa que cubre los permisos probados. Se añadió un permiso a un conjunto vacío. Para roles se cuentan los titulares de un rol de nivel 60. Para políticas activas se cuentan los roles consumidores. Cada titular exclusivo tiene un solo rol. Los compartidos tienen además otro rol de nivel 70 con P y Q y un permiso directo. En las políticas compartidas se asignaron los consumidores por parejas al mismo titular, con un último grupo de uno si la cantidad era impar. Los cambios adicionales pasaron el nivel de 60 a 55, asociaron una política activa o activaron una política inactiva.

### Titulares exclusivos

| Cambio | Cantidad | Perfil | SQLite P1 | SQLite P2 | MariaDB P1 | MariaDB P2 |
| --- | ---: | --- | ---: | ---: | ---: | ---: |
| Rol | 1 | Admin | 96 / 95,68 / 95,42 | 60 / 66,58 / 66,30 | 97 / 201,86 / 199,51 | 61 / 134,49 / 128,66 |
| Rol | 1 | Gestor | 102 / 99,34 / 98,90 | 60 / 64,77 / 64,50 | 103 / 192,04 / 182,70 | 61 / 147,55 / 145,34 |
| Rol | 2 | Admin | 121 / 132,02 / 131,74 | 60 / 65,35 / 65,04 | 122 / 267,22 / 264,95 | 61 / 130,39 / 128,19 |
| Rol | 2 | Gestor | 134 / 141,68 / 141,33 | 60 / 79,09 / 78,78 | 135 / 297,19 / 278,60 | 61 / 142,13 / 131,22 |
| Rol | 10 | Admin | 321 / 320,05 / 319,73 | 60 / 66,27 / 65,94 | 322 / 647,29 / 644,69 | 61 / 132,09 / 126,94 |
| Rol | 10 | Gestor | 390 / 413,25 / 412,99 | 60 / 80,25 / 79,98 | 391 / 775,32 / 773,23 | 61 / 138,35 / 136,38 |
| Rol | 30 | Admin | 821 / 807,26 / 806,63 | 60 / 77,53 / 77,26 | 822 / 1668,10 / 1665,39 | 61 / 165,66 / 162,93 |
| Rol | 30 | Gestor | 1030 / 1028,74 / 1028,42 | 60 / 79,09 / 78,83 | 1031 / 1963,26 / 1960,69 | 61 / 151,29 / 147,01 |
| Rol | 100 | Admin | 2571 / 2492,17 / 2491,83 | 60 / 112,54 / 112,22 | 2572 / 4771,91 / 4769,65 | 61 / 162,02 / 159,82 |
| Rol | 100 | Gestor | 3270 / 3327,20 / 3326,89 | 60 / 125,59 / 125,32 | 3271 / 6426,42 / 6417,80 | 61 / 160,56 / 157,67 |
| Política | 1 | Admin | 107 / 97,36 / 97,09 | 64 / 64,32 / 64,05 | 108 / 190,94 / 185,77 | 65 / 152,82 / 143,64 |
| Política | 1 | Gestor | 120 / 113,18 / 112,91 | 65 / 67,45 / 65,06 | 121 / 261,71 / 259,20 | 66 / 139,54 / 136,02 |
| Política | 2 | Admin | 146 / 144,09 / 143,81 | 64 / 60,22 / 59,95 | 147 / 318,33 / 315,58 | 65 / 123,23 / 117,70 |
| Política | 2 | Gestor | 173 / 161,54 / 161,25 | 65 / 63,16 / 62,89 | 174 / 345,91 / 343,36 | 66 / 152,41 / 134,77 |
| Política | 5 | Admin | 263 / 254,33 / 254,05 | 64 / 78,31 / 78,00 | 264 / 561,51 / 559,01 | 65 / 124,39 / 121,74 |
| Política | 5 | Gestor | 332 / 328,66 / 328,38 | 65 / 79,59 / 79,26 | 333 / 654,15 / 651,84 | 66 / 119,56 / 113,44 |
| Política | 30 | Admin | 1238 / 1244,13 / 1233,48 | 64 / 96,73 / 96,37 | 1239 / 1934,64 / 1931,61 | 65 / 111,03 / 109,01 |
| Política | 30 | Gestor | 1657 / 1705,86 / 1705,59 | 65 / 92,58 / 92,32 | 1658 / 3003,04 / 2999,72 | 66 / 147,43 / 144,95 |

### Titulares compartidos

| Cambio | Cantidad | Perfil | SQLite P1 | SQLite P2 | MariaDB P1 | MariaDB P2 |
| --- | ---: | --- | ---: | ---: | ---: | ---: |
| Rol | 1 | Admin | 103 / 108,08 / 107,83 | 63 / 65,45 / 64,23 | 104 / 114,20 / 111,76 | 64 / 112,62 / 109,81 |
| Rol | 1 | Gestor | 115 / 128,35 / 128,07 | 63 / 78,09 / 77,82 | 116 / 221,96 / 219,49 | 64 / 73,24 / 70,95 |
| Rol | 2 | Admin | 135 / 154,98 / 144,40 | 63 / 80,93 / 80,64 | 136 / 291,33 / 289,21 | 64 / 146,60 / 133,56 |
| Rol | 2 | Gestor | 160 / 175,93 / 175,66 | 63 / 79,77 / 79,50 | 161 / 305,64 / 301,04 | 64 / 110,07 / 106,76 |
| Rol | 10 | Admin | 391 / 397,29 / 397,02 | 63 / 83,15 / 82,75 | 392 / 616,72 / 603,95 | 64 / 131,47 / 127,36 |
| Rol | 10 | Gestor | 520 / 528,34 / 528,02 | 63 / 96,01 / 95,68 | 521 / 972,07 / 969,63 | 64 / 133,77 / 130,82 |
| Rol | 30 | Admin | 1031 / 990,22 / 987,39 | 63 / 98,68 / 96,59 | 1032 / 1876,48 / 1873,86 | 64 / 167,60 / 165,01 |
| Rol | 30 | Gestor | 1420 / 1499,00 / 1498,72 | 63 / 97,04 / 96,77 | 1421 / 2703,64 / 2701,36 | 64 / 159,29 / 157,17 |
| Rol | 100 | Admin | 3271 / 3173,89 / 3173,48 | 63 / 157,07 / 156,79 | 3272 / 4464,16 / 4462,22 | 64 / 225,10 / 219,89 |
| Rol | 100 | Gestor | 4570 / 4663,94 / 4663,62 | 63 / 176,53 / 176,18 | 4571 / 4352,26 / 4350,06 | 64 / 203,90 / 201,65 |
| Política | 1 | Admin | 114 / 108,61 / 97,96 | 65 / 64,65 / 64,39 | 115 / 88,81 / 86,80 | 66 / 53,88 / 51,71 |
| Política | 1 | Gestor | 133 / 139,34 / 139,07 | 66 / 66,83 / 66,55 | 134 / 125,32 / 123,00 | 67 / 60,06 / 57,59 |
| Política | 2 | Admin | 174 / 145,44 / 145,17 | 65 / 65,10 / 64,83 | 175 / 135,69 / 133,77 | 66 / 51,12 / 49,20 |
| Política | 2 | Gestor | 225 / 240,59 / 240,30 | 66 / 77,83 / 77,54 | 226 / 189,80 / 187,70 | 67 / 53,94 / 52,09 |
| Política | 5 | Admin | 326 / 288,99 / 288,72 | 65 / 78,91 / 78,64 | 327 / 282,23 / 279,17 | 66 / 68,22 / 66,01 |
| Política | 5 | Gestor | 449 / 448,42 / 448,15 | 66 / 68,67 / 68,39 | 450 / 363,87 / 361,63 | 67 / 59,73 / 57,48 |
| Política | 30 | Admin | 1658 / 1457,10 / 1456,82 | 65 / 95,77 / 95,49 | 1659 / 3203,40 / 3201,05 | 66 / 139,12 / 136,86 |
| Política | 30 | Gestor | 2437 / 2430,08 / 2429,74 | 66 / 99,53 / 99,23 | 2438 / 5078,04 / 5075,60 | 67 / 169,95 / 167,61 |

### Otros cambios con titulares compartidos

| Cambio | Cantidad | Perfil | SQLite P1 | SQLite P2 | MariaDB P1 | MariaDB P2 |
| --- | ---: | --- | ---: | ---: | ---: | ---: |
| Nivel | 10 | Admin | 374 / 382,44 / 382,18 | 57 / 77,15 / 76,83 | 375 / 641,96 / 638,67 | 58 / 80,77 / 77,30 |
| Nivel | 10 | Gestor | 506 / 530,54 / 530,19 | 59 / 81,53 / 81,14 | 507 / 922,84 / 916,81 | 60 / 122,52 / 117,10 |
| Asociación | 10 | Admin | 396 / 384,04 / 383,73 | 80 / 94,50 / 94,22 | 397 / 616,11 / 613,47 | 81 / 125,54 / 120,48 |
| Asociación | 10 | Gestor | 532 / 574,17 / 573,72 | 86 / 108,76 / 108,44 | 533 / 681,09 / 677,93 | 87 / 115,16 / 112,33 |
| Activación | 5 | Admin | 298 / 306,47 / 306,08 | 64 / 75,53 / 75,24 | 299 / 344,67 / 342,04 | 65 / 109,34 / 106,83 |
| Activación | 5 | Gestor | 421 / 461,39 / 461,10 | 65 / 67,57 / 67,26 | 422 / 710,21 / 707,39 | 66 / 127,64 / 117,65 |

### Costes de los anfitriones

Con SQLite en memoria se midieron aparte dos titulares de un rol o dos consumidores de una política con un titular distinto por rol. En A se usaron peticiones HTTP autenticadas con Bearer, autorización temporal, auditoría y revocación. En B se invocaron los servicios PHP con sus adaptadores de identidad y auditoría. Se usó un administrador reservado. Las celdas siguen el mismo orden de consultas y tiempos. Los totales incluyen el trabajo del anfitrión y no son directamente comparables con el entorno del paquete.

| Aplicación | Cambio | P1 | P2 | Evidencias por cambio |
| --- | --- | ---: | ---: | ---: |
| A | Rol | 349 / 260,48 / 239,09 | 349 / 278,17 / 261,92 | 2 |
| A | Política | 400 / 305,61 / 258,43 | 400 / 278,39 / 246,74 | 2 |
| B | Rol | 270 / 332,04 / 331,59 | 270 / 333,23 / 332,81 | 1 |
| B | Política | 309 / 277,52 / 277,02 | 309 / 292,00 / 291,54 | 1 |

En A se comprobó la retirada de los tokens de los dos titulares en cada cambio. Los recuentos variaron en una consulta entre algunas muestras HTTP. La mediana de consultas se mantuvo en ambos anfitriones. No se atribuye una mejora de latencia a estas aplicaciones.
