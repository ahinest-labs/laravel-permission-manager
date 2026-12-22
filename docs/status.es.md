# Estado de verificación

[English version](status.md)

## v1.4.0 · 2026-12-22

**Candidata verificada localmente.** Las [mediciones de lecturas y escrituras](query-performance.es.md) distinguen los resultados del paquete de los obtenidos con las dos aplicaciones. Quedan pendientes las ejecuciones de GitHub Actions para esta revisión.

### Resolución de CI y seguridad

El bloqueo local de desarrollo solo cambió `league/commonmark` de 2.10.12 a 2.11.1 por [GHSA-3jp3-hwvj-8g9p](https://github.com/thephpleague/commonmark/security/advisories/GHSA-3jp3-hwvj-8g9p). Como Git excluye ese bloqueo, los tres comandos `composer update` de [CI](https://github.com/ahinest-labs/laravel-permission-manager/actions/workflows/ci.yml) aplican `--with "league/commonmark:>=2.11.1"`. La restricción dura una resolución. Se mantienen los requisitos públicos, los bloqueos de seguridad, la auditoría y la comprobación de plataforma.

Con PHP 8.3.37 y Composer 2.11.4 se ejecutó el comando de mínimos en cuatro instalaciones sin bloqueo previo. Para reproducirlo, sustituye las restricciones de Laravel y Spatie por las de cada fila.

```bash
composer update --with "laravel/framework:12.*" --with "spatie/laravel-permission:^6.25" --with "league/commonmark:>=2.11.1" --prefer-lowest --prefer-stable --no-interaction --prefer-dist
composer check-platform-reqs
composer show --no-ansi
composer audit --locked
```

| Laravel / Spatie | Laravel instalado | Spatie instalado | CommonMark | Paquetes | Avisos |
| --- | --- | --- | --- | ---: | ---: |
| `12.*` / `^6.25` | 12.77.0 | 6.25.0 | 2.11.1 | 136 | 0 |
| `12.*` / `^8.0` | 12.77.0 | 8.0.0 | 2.11.1 | 137 | 0 |
| `13.*` / `^6.25` | 13.46.0 | 6.25.0 | 2.11.1 | 137 | 0 |
| `13.*` / `^8.0` | 13.46.0 | 8.0.0 | 2.11.1 | 138 | 0 |

En las cuatro instalaciones pasaron la validación estricta, la plataforma y la auditoría del bloqueo. Para contrastar P2 se reconstruyeron sus bloqueos temporales sin instalar los paquetes. La resolución anterior elegía 2.10.9 en los cuatro cruces y la auditoría detectaba el aviso. Tras actualizar únicamente CommonMark a 2.11.1, las versiones y referencias `source` y `dist` de todos los paquetes coincidieron con las instaladas directamente por el comando final. Se conserva la evidencia funcional de P2 sin repetir esas suites.

También pasaron la validación estricta, la plataforma y la auditoría en la raíz y en `tools/pint`, además de Pint y la validación del workflow con actionlint 1.7.12. La matriz conserva 26 trabajos SQLite con `lowest` y `latest`, cuatro de MariaDB, uno de MySQL 8.0 y uno de formato. La validación local del YAML no acredita su ejecución en GitHub Actions.

**Aplicaciones consumidoras.** Ejecuta `composer audit --locked` en cada aplicación. Los bloqueos comprobados en P2 contenían CommonMark 2.10.12 y 2.10.14 y ambos presentaban el aviso. La restricción de CI del paquete no actualiza esos bloqueos.

### P2 · Escrituras transaccionales

Los controles predeterminados agrupan cuentas bajo el bloqueo. Las identidades administrativas personalizadas mantienen la evaluación individual. En las dos aplicaciones, las medianas de consultas por cambio de permisos de rol y de política se mantuvieron en 349 y 400 para A y 270 y 309 para B. No se observó una reducción de consultas transaccionales en ninguna de ellas.

#### Pruebas diferenciales y de integración

En SQLite en memoria y MariaDB 10.6.28 descartable, 73 casos sintéticos dieron los mismos resultados para v1.3.0, P1 y P2. Cada ejecución produjo 25 éxitos, 26 denegaciones de autorización, 18 errores de validación y cuatro fallos provocados del almacén o de los listeners. Se compararon mensajes y campos de las excepciones, estado final y asignaciones, registros de credenciales, contenido de auditoría y eventos síncronos. Se excluyeron de la comparación los identificadores variables y las marcas de tiempo. La unicidad de eventos y su correlación por escritura se verificaron por separado. El escenario registró 50 eventos y 46 filas de auditoría confirmadas. Dos fallos de listeners revirtieron dos registros cada uno tras emitir los eventos.

Se probaron gestores ordinarios y administradores, concesiones actuales y propuestas, autoescalada, roles propios, superiores y sensibles, titulares compartidos, políticas activas e inactivas, diferencias de guard, ámbitos de modelos, fallos del adaptador de identidad y solicitudes sin cambios. Una prueba de regresión de consultas SQL cruza el límite de 250 filas.

Dos aplicaciones aisladas descubrieron el paquete local instalado por Composer `path`. Los archivos fuente coincidieron byte a byte con los del paquete y se conservaron las demás dependencias bloqueadas. Las pruebas existentes pasaron en memoria sin cambios de contrato. La aplicación A (Laravel 13.47.0, Spatie 8.6.3) superó 88 pruebas con 3413 aserciones. La aplicación B (Laravel 13.48.0, Spatie 8.6.5) superó 73 con 341. Se cubrieron enlaces temporales de autorización, permisos explícitos, elegibilidad persistente, identidades reservadas, revocación de credenciales, auditoría y rollback. Ninguna aplicación usó datos ni servicios de producción.

#### Matriz local de P2

Con PHP 8.3.37 y el bloqueo local de desarrollo (Laravel 13.46.0, Spatie 8.6.1, Testbench 11.4.0) pasaron 338 pruebas SQLite con 1304 aserciones, 52 pruebas MariaDB con 401 aserciones, PHPStan con Larastan en nivel 5 y Pint 1.32.3.

| Resolución | Laravel | Spatie Permission | Testbench | Larastan |
| --- | --- | --- | --- | --- |
| Mínimos con CommonMark actualizado | 12.77.0 | 6.25.0 y 8.0.0 | 10.0.0 | 3.12.2 |
| Mínimos con CommonMark actualizado | 13.46.0 | 6.25.0 y 8.0.0 | 11.0.0 | 3.12.2 |
| Más reciente | 12.77.0 | 6.25.0 y 8.6.5 | 10.15.1 | 3.16.0 |
| Más reciente | 13.48.0 | 6.25.0 y 8.6.5 | 11.5.1 | 3.16.0 |

Cada versión de Spatie de la tabla se probó por separado. Las ocho instalaciones superaron las 52 pruebas de MariaDB y el análisis estático. En SQLite pasaron 337 pruebas con 1301 aserciones en siete instalaciones y 338 con 1304 en los mínimos de Laravel 13 con Spatie 6. Esta última ejecución incluyó el caso adicional de claves de texto. Las ocho superaron después las 19 pruebas focalizadas de escritura (80 aserciones), incluido ese caso. Los resultados son locales. Quedan pendientes GitHub Actions y las demás versiones de PHP.

Once casos de espera del bloqueo en MariaDB (70 aserciones) también pasaron por separado en v1.3.0, P1 y P2 con conexiones y procesos independientes. El segundo proceso precargó al operador antes de intentar adquirir el bloqueo. Ambos métodos de sincronización de permisos denegaron la escritura tras una revocación confirmada y la permitieron tras el rollback.

### P1 · Lecturas de delegación y capacidades

Las [mediciones de P1](query-performance.es.md) comparan las lecturas con v1.3.0. Para el administrador reservado y un catálogo de políticas vacías, `policies()` pasó de 518, 2378, 4703 y 46553 consultas a 153 en cada tamaño. El nuevo catálogo ligero utilizó 53. Son mediciones del servicio PHP.

#### Matriz local de P1

En PHP 8.3.37, **cada fila** superó 319 pruebas con SQLite en memoria (1224 aserciones), 48 con MariaDB 10.6.28 desechable (373 aserciones) y PHPStan con Larastan en nivel 5. No hubo fallos, errores ni omisiones. Pint 1.32.3 pasó.

| Laravel | Spatie Permission | Testbench | Larastan |
|---|---|---|---|
| 12.77.0 | 6.25.0 | 10.15.0 | 3.16.0 |
| 12.77.0 | 8.6.5 | 10.15.0 | 3.16.0 |
| 13.48.0 | 6.25.0 | 11.5.0 | 3.16.0 |
| 13.46.0 | 8.6.1 | 11.4.0 | 3.12.2 |

La validación estricta de Composer y las comprobaciones de plataforma pasaron en la raíz y en `tools/pint`. Durante P1, el bloqueo local de desarrollo, excluido de Git, contenía `league/commonmark` 2.10.12 a través de Laravel. Su auditoría informó de [GHSA-3jp3-hwvj-8g9p](https://github.com/thephpleague/commonmark/security/advisories/GHSA-3jp3-hwvj-8g9p). Una copia descartable que actualizó solo ese paquete a 2.11.1 pasó la auditoría y las 319 pruebas SQLite. Las otras tres resoluciones y Pint pasaron la auditoría. El bloqueo se actualizó posteriormente en P2.

#### Equivalencia

En cada motor, Testbench comparó 110 resultados por anfitrión con modelos de usuario, adaptadores de elegibilidad e identidad reservada de dos aplicaciones y cuentas sintéticas. Las respuestas serializadas completas, el orden y las excepciones coincidieron con v1.3.0, incluidas 36 excepciones para la primera aplicación y 33 para la segunda. Se cubrieron roles y miembros compartidos, delegación equivalente, autoridad fuera de alcance, políticas inactivas, otros guards, nombres ambiguos, suspensión e identidad administrativa inconsistente. Repetir un caso en ambos motores cuenta como dos ejecuciones del mismo escenario.

Además, dos copias aisladas de aplicaciones Laravel instalaron el paquete local mediante Composer `path` con una versión exclusiva de prueba. Los archivos PHP de `src` coincidieron byte a byte y se conservaron las demás versiones bloqueadas. Las pruebas focalizadas existentes cubrieron administración de roles y políticas, asignaciones, elegibilidad, revocación de credenciales, auditoría transaccional y rollback. La primera aplicación (Laravel 13.47.0, Spatie 8.6.3) superó 88 pruebas con 3413 aserciones y la segunda (Laravel 13.48.0, Spatie 8.6.5) superó 73 con 341. Se usaron datos sintéticos y SQLite en memoria. No hubo fallos, errores ni omisiones en las ejecuciones finales. Se conservaron los repositorios de los consumidores y las implementaciones transaccionales.

## v1.3.0 · 2026-12-21

### Comprobación local en dos aplicaciones

Se instaló la candidata mediante Composer `path` en dos copias aisladas con PHP 8.3.37. Solo cambió la versión del paquete respecto al bloqueo de cada aplicación. Laravel descubrió el proveedor y `permission-manager:check` confirmó el esquema tras las migraciones. Las pruebas usaron cuentas sintéticas, SQLite en memoria, caché y sesiones en memoria y correo con el controlador `array`. Se comprobó por separado la lectura y escritura en una instancia Redis desechable por aplicación.

| Aplicación | Restricción | Laravel | Spatie Permission | Pest | Pruebas superadas | Aserciones | Coincidencias con v1.2.1 |
|---|---|---|---|---|---:|---:|---:|
| A | `^1.2` | 13.47.0 | 8.6.3 | 3.8.7 | 171 | 2847 | 26/26 |
| B | `^1.1` | 13.48.0 | 8.6.5 | 4.7.8 | 90 | 414 | 26/26 |

Las pruebas seleccionadas cubrieron consultas administrativas, permisos, capacidades, jerarquía, delegación, identidad reservada, elegibilidad persistida, revocación de credenciales, auditoría y reversión de transacciones. No hubo fallos, errores ni omisiones. Los cuatro adaptadores de elegibilidad, identidad, escritura de cuentas y auditoría funcionaron sin cambios. Las aplicaciones conservaron sus consultas actuales.

En cada aplicación se compararon `roles()` y `manageableRoles()` en 13 escenarios. Coincidieron las colecciones completas, su orden, las capacidades y las excepciones (12 en A y 10 en B). Se modificaron políticas, permisos directos, acceso de lectura y actualización y estado de las cuentas entre llamadas. Cada aplicación conservó su criterio sobre la verificación del correo. También se comprobaron miembros compartidos, niveles, guards y nombres ambiguos.

### Pruebas locales del paquete

La revisión final repitió las pruebas de catálogo y esquema personalizado (10 pruebas, 64 aserciones). La suite conserva la comparación con la evaluación individual y el control de consultas con 1, 30 y 100 roles. Pasaron la validación estricta de Composer, la comprobación de plataforma y la auditoría del archivo de bloqueo en la raíz y en `tools/pint`. Las ejecuciones anteriores de la optimización se detallan a continuación. No se repitió la matriz completa en esta revisión documental. **GitHub Actions sigue pendiente para la candidata.**

En PHP 8.3.37, cada combinación superó 309 pruebas con SQLite en memoria (1149 aserciones), 47 con MariaDB 10.6.28 aislada (366 aserciones) y PHPStan con Larastan en nivel 5. Sin fallos, errores ni omisiones en esas suites. Se comprobó Pint por separado. Son ejecuciones locales con las versiones indicadas. La matriz completa de PHP y las resoluciones `lowest` y `latest` quedan fuera de esta medición.

En la comprobación adicional con MariaDB 10.11.19 en disco, Composer interrumpió la suite completa a los 300 segundos. En ese motor se completaron las mediciones de rendimiento y pasó la prueba de intercalación de nombres y guard exacto en las cuatro combinaciones.

| Laravel | Spatie Permission | Testbench |
|---|---|---|
| 12.77.0 | 6.25.0 | 10.15.0 |
| 12.77.0 | 8.0.0 | 10.15.0 |
| 13.48.0 | 6.25.0 | 11.5.0 |
| 13.46.0 | 8.6.1 | 11.4.0 |

Por separado, en 116 comparaciones con v1.2.1 en SQLite coincidieron las respuestas o las excepciones. Se ejecutaron dos pares de adaptadores anfitriones de elegibilidad e identidad administrativa en Testbench con cuentas sintéticas. Se comprobaron roles propios y compartidos, permisos directos, políticas, jerarquía, identidades sensibles, guards, ambigüedad, suspensión y eliminación lógica. La comparación incluyó `manageableRoles`, `assignableRoles`, `userAuthority`, `delegablePermissions` y `capabilities`.

### Coste de las consultas

Cada celda indica **consultas SQL / mediana en ms**. Se midieron llamadas PHP con Laravel 13.46.0 y Spatie 8.6.1 en Windows, con Xdebug desactivado, una ejecución de calentamiento y tres cronometradas con `hrtime` y un contador de consultas. Se excluyeron preparación de datos y HTTP. La carga local simultánea varió entre ejecuciones. Los tiempos son orientativos.

- El administrador reservado de nivel 1 tiene 19 permisos heredados. El operador de nivel 5 entra por permisos directos. Ambos tienen un rol propio incluido en el total. En el escenario base se añaden roles de nivel 20 sin permisos ni miembros.
- **+ 4** añade cuatro cuentas con un permiso directo cada una y dos roles compartidos. Cada rol añadido tiene ocho permisos y una política activa con los mismos ocho. El operador recibe esa política en su rol. Con un solo rol los cuatro miembros comparten el rol del operador. Se excluye este caso para el administrador por la reserva exclusiva.
- v1.2.1 carecía de listado ligero. La referencia es un directorio PHP del anfitrión con autorización adicional, página de 100 y detalle del rol propio. En SQLite se reprodujeron las 333, 6684 y 22014 consultas del servicio completo. El directorio PHP del administrador empleó 56 y 55 para lista y detalle. Las cifras históricas de 70 y 69 incluían autenticación HTTP Bearer. Se compararon las respuestas completas de `roles()` y los identificadores del listado y detalle.

Con tres roles, 19 permisos y un miembro adicional, `manageableRoles` pasó de 883 a 72 consultas para el administrador y de 346 a 42 para el operador en SQLite. Las otras cuatro operaciones conservaron resultados y recuentos. Para administrador y operador respectivamente se midieron 440 y 303 en `assignableRoles`, 890 y 582 en `userAuthority`, 683 y 143 en `delegablePermissions` y 752 y 409 en `capabilities`.

#### SQLite 3.54.1 en memoria

| Perfil | Roles | `roles` 1.2.1 | `roles` actual | Lista de referencia | `roleMetadata` | Detalle de referencia | `roleMetadataById` |
|---|---:|---:|---:|---:|---:|---:|---:|
| Admin | 1 | 333 / 366,54 | 67 / 53,21 | 56 / 42,49 | 52 / 38,32 | 55 / 38,14 | 51 / 41,18 |
| Admin | 30 | 6684 / 3753,27 | 67 / 61,88 | 56 / 36,54 | 52 / 39,02 | 55 / 31,45 | 51 / 38,12 |
| Admin | 100 | 22014 / 15485,35 | 67 / 80,69 | 56 / 57,35 | 52 / 48,76 | 55 / 47,09 | 51 / 37,98 |
| Operador | 1 | 108 / 43,72 | 30 / 16,97 | 33 / 13,81 | 29 / 13,14 | 32 / 13,71 | 28 / 14,81 |
| Operador | 30 | 3588 / 1723,28 | 32 / 28,68 | 33 / 16,08 | 29 / 19,65 | 32 / 13,88 | 28 / 15,36 |
| Operador | 100 | 11988 / 5295,73 | 32 / 49,31 | 33 / 24,86 | 29 / 24,31 | 32 / 17,07 | 28 / 12,50 |
| Admin + 4 | 30 | 7230 / 4266,97 | 91 / 117,17 | 56 / 33,85 | 52 / 39,05 | 55 / 32,70 | 51 / 33,70 |
| Admin + 4 | 100 | 22560 / 14971,13 | 91 / 264,70 | 56 / 44,00 | 52 / 39,70 | 55 / 35,15 | 51 / 35,12 |
| Operador + 4 | 1 | 110 / 52,50 | 32 / 21,24 | 33 / 15,59 | 29 / 18,34 | 32 / 14,97 | 28 / 16,09 |
| Operador + 4 | 30 | 4110 / 2031,94 | 59 / 89,59 | 33 / 21,92 | 29 / 18,23 | 32 / 16,97 | 28 / 13,50 |
| Operador + 4 | 100 | 12510 / 6588,47 | 59 / 210,42 | 33 / 22,91 | 29 / 25,22 | 32 / 16,52 | 28 / 12,86 |

#### MariaDB 10.11.19 · utf8mb4_unicode_ci

| Perfil | Roles | `roles` 1.2.1 | `roles` actual | Lista de referencia | `roleMetadata` | Detalle de referencia | `roleMetadataById` |
|---|---:|---:|---:|---:|---:|---:|---:|
| Admin | 1 | 333 / 451,80 | 67 / 75,46 | 56 / 65,98 | 52 / 72,20 | 55 / 84,64 | 51 / 62,58 |
| Admin | 30 | 6684 / 9425,24 | 67 / 98,53 | 56 / 75,30 | 52 / 58,91 | 55 / 54,81 | 51 / 74,82 |
| Admin | 100 | 22014 / 23730,01 | 67 / 110,30 | 56 / 73,69 | 52 / 64,83 | 55 / 56,90 | 51 / 75,69 |
| Operador | 1 | 108 / 83,34 | 30 / 38,89 | 33 / 27,31 | 29 / 28,90 | 32 / 27,85 | 28 / 25,15 |
| Operador | 30 | 3588 / 3104,36 | 32 / 38,53 | 33 / 32,60 | 29 / 27,93 | 32 / 30,29 | 28 / 23,26 |
| Operador | 100 | 11988 / 17224,36 | 32 / 58,16 | 33 / 37,53 | 29 / 37,62 | 32 / 29,27 | 28 / 24,18 |
| Admin + 4 | 30 | 7230 / 7276,64 | 91 / 156,36 | 56 / 81,82 | 52 / 69,13 | 55 / 65,30 | 51 / 66,37 |
| Admin + 4 | 100 | 22560 / 23516,50 | 91 / 312,40 | 56 / 69,35 | 52 / 64,74 | 55 / 60,25 | 51 / 54,36 |
| Operador + 4 | 1 | 110 / 93,20 | 32 / 36,95 | 33 / 29,00 | 29 / 25,47 | 32 / 28,10 | 28 / 25,98 |
| Operador + 4 | 30 | 4110 / 5405,19 | 59 / 114,41 | 33 / 34,77 | 29 / 30,23 | 32 / 32,71 | 28 / 25,94 |
| Operador + 4 | 100 | 12510 / 20855,99 | 59 / 230,06 | 33 / 56,75 | 29 / 38,23 | 32 / 58,46 | 28 / 26,27 |

El catálogo completo conserva el orden del anfitrión. Los roles adicionales sin miembros no provocan una nueva autorización por fila. El coste depende de los roles propios que se revalidan en la entrada, de las relaciones no vacías, de los bloques de 250 miembros y de los controles del anfitrión por cuenta. Las subclases que personalizan las primitivas de autorización, delegación o jerarquía conservan la evaluación individual. La proyección completa sigue hidratando las relaciones. Para mostrar metadatos paginados usa el [catálogo ligero](integration.es.md).

## v1.2.0 · 2026-12-18

### Validación local final

El paquete superó ambas suites con PHP 8.3.37, SQLite en memoria y bases descartables de MariaDB 10.11.19. Cada fila muestra las versiones instaladas y el resultado de una ejecución completa por motor.

| Laravel | Spatie Permission | Pruebas SQLite | Aserciones SQLite | Pruebas MariaDB | Aserciones MariaDB |
| --- | --- | ---: | ---: | ---: | ---: |
| 12.77.0 | 6.25.0 | 293 | 1.050 | 40 | 305 |
| 12.77.0 | 8.6.5 | 293 | 1.050 | 40 | 305 |
| 13.48.0 | 6.25.0 | 293 | 1.050 | 40 | 305 |
| 13.46.0 | 8.6.1 | 293 | 1.050 | 40 | 305 |

Las cuatro combinaciones suman **1.332 ejecuciones de pruebas y 5.420 aserciones**. Los totales excluyen las pruebas focalizadas y los reintentos. Todas las ejecuciones finales pasaron sin omisiones. Respecto a v1.1.1, se añadieron **92 pruebas** de eliminación, restauración y eliminación definitiva. SQLite pasó de 220 a 293 pruebas (+73) y MariaDB de 21 a 40 (+19).

Pasaron localmente PHPStan con Larastan en nivel 5 y Pint aislado. Tanto el paquete como `tools/pint` superaron `composer validate --strict`, `composer check-platform-reqs` y `composer audit --locked`. Ninguno de los dos locks presentó avisos de seguridad conocidos.

### GitHub Actions pendiente

El [flujo de CI](https://github.com/ahinest-labs/laravel-permission-manager/actions/workflows/ci.yml) aún debe verificar el commit de v1.2.0. Define 26 trabajos de SQLite con PHP 8.2 a 8.5 y resoluciones `lowest` y `latest`, cuatro trabajos de MariaDB 10.6 y uno de Pint aislado. Los resultados siguientes corresponden a revisiones anteriores.

## Mantenimiento de seguridad y compatibilidad · 2026-12-18

### Matriz local de pruebas

Las suites del paquete se ejecutaron en contenedores Linux aislados con Composer 2.11.4. Cada combinación de SQLite se ejecutó dos veces, una con `lowest` y otra con `latest`. Las [versiones resueltas](compatibility.es.md) indican dónde coincidieron las versiones del framework o de Spatie.

| PHP | Laravel | Spatie | Ejecuciones de SQLite | Ejecuciones de pruebas aprobadas | Aserciones |
| --- | --- | --- | --- | --- | --- |
| 8.2.37 | 12 | 6 | 2 | 440 | 1.400 |
| 8.3.38 | 12, 13 | 6, 8 | 8 | 1.760 | 5.600 |
| 8.4.29 | 12, 13 | 6, 8 | 8 | 1.760 | 5.600 |
| 8.5.14 | 12, 13 | 6, 8 | 8 | 1.760 | 5.600 |

Cada una de las 26 ejecuciones superó las mismas 220 pruebas con 700 aserciones y el análisis estático de nivel 5. Los totales de 5.720 ejecuciones de pruebas y 18.200 aserciones incluyen casos repetidos. La comprobación de sintaxis pasó en los cuatro intérpretes PHP.

| Resolución | Testbench (Laravel 12 / 13) | Pest | PHPStan | Larastan |
| --- | --- | --- | --- | --- |
| `lowest` | 10.0.0 / 11.0.0 | 3.8.5 | 2.2.16 | 3.12.2 |
| `latest` | 10.14.1 / 11.4.1 | 3.8.7 | 2.4.0 | 3.16.0 |

MariaDB 10.6.28 ejecutó las cuatro combinaciones `latest` en bases descartables. PHP 8.2.37 cubrió Laravel 12 con Spatie 6. PHP 8.3.38 cubrió las otras tres combinaciones. Cada una superó 21 pruebas con 127 aserciones, incluidas concurrencia entre procesos, reversión de auditoría y DDL interrumpido (84 ejecuciones de pruebas, 508 aserciones).

Las 30 resoluciones superaron los controles de plataforma y las auditorías de sus locks. En PHP 8.4 y 8.5, `lowest` cargó `symfony/translation` 6.4.0 y emitió un aviso de obsolescencia por el parámetro `$domain` implícitamente nullable de `t()`. Las pruebas pasaron con el aviso visible.

La [ejecución anterior de GitHub Actions](https://github.com/ahinest-labs/laravel-permission-manager/actions/runs/50328755138) superó 23 trabajos en `b4093c7`. El workflow ampliado se validó localmente con actionlint 1.7.12. Queda pendiente la ejecución remota de sus 26 trabajos de SQLite, cuatro de MariaDB y uno de Pint aislado.

### Auditoría de dependencias locales

Con PHP 8.3.37 y Composer 2.11.4, `composer audit --locked` detectó inicialmente 28 avisos en ocho dependencias transitivas (8 de gravedad alta, 14 media y 6 baja). Composer contabiliza CVE-2026-149630 en dos paquetes. Una actualización selectiva dentro de las restricciones existentes redujo el total a **cero**.

| Dependencia | Antes | Versión instalada tras actualizar | Avisos del lock anterior |
| --- | --- | --- | --- |
| `guzzlehttp/guzzle` | 7.18.0 | 8.8.1 | PKSA-m2sm-vwsc-j9wy |
| `symfony/error-handler` | 7.4.20 | 7.4.27 | CVE-2026-149630 |
| `symfony/http-foundation` | 7.4.26 | 7.4.27 | CVE-2026-149628, CVE-2026-151726, CVE-2026-151222, CVE-2026-150267, CVE-2026-149601, CVE-2026-149622, CVE-2026-149603, CVE-2026-149602 |
| `symfony/http-kernel` | 7.4.26 | 7.4.27 | CVE-2026-149636, CVE-2026-149646, CVE-2026-149617, CVE-2026-149623, CVE-2026-149618, CVE-2026-149630 |
| `symfony/mailer` | 7.4.26 | 7.4.27 | CVE-2026-151733, CVE-2026-149610 |
| `symfony/mime` | 7.4.26 | 7.4.27 | CVE-2026-149608, CVE-2026-149606, CVE-2026-149607, CVE-2026-149604, CVE-2026-149605 |
| `symfony/routing` | 7.4.26 | 7.4.27 | CVE-2026-149620, CVE-2026-149619, CVE-2026-149621 |
| `vlucas/phpdotenv` | 5.7.0 | 5.8.1 | PKSA-z26z-pvg7-6wn1, PKSA-w814-cy5q-nwjc |

Guzzle 7.19.1 también corrige el aviso en la rama 7.x. Composer actualizó `guzzlehttp/promises` de 2.6.2 a 3.2.0 y `guzzlehttp/psr7` de 2.13.7 a 3.7.0, añadió `symfony/polyfill-php82` 1.43.0 y retiró `ralouphie/getallheaders` 3.0.3.

La instalación local actualizada conservó Laravel 13.46.0, Spatie 8.6.1 y Testbench 11.4.0. Su ejecución independiente en SQLite superó 220 pruebas con 700 aserciones. Pasaron PHPStan 2.2.16 con Larastan 3.12.2 y Pint 1.32.3 aislado. Ambos proyectos Composer superaron la validación estricta, la comprobación de plataforma y la auditoría del lock. Estos locks locales se excluyen de la distribución. Cada aplicación debe auditar sus propias dependencias.

### Versiones mínimas e integración con la aplicación

Con PHP 8.3.38, las simulaciones de Composer para el paquete no pudieron resolver Laravel 12.0.0 ni 13.0.0 con Spatie 6.25.0 u 8.0.0. Testbench 10 requiere como mínimo Laravel 12.0.1. En seis simulaciones adicionales de consumidores sin Testbench, los avisos de seguridad bloquearon Laravel 12.0.0, 12.0.1 y 13.0.0 con ambas versiones de Spatie. Estas simulaciones no ejecutaron pruebas ni utilizaron excepciones de seguridad.

Una aplicación independiente con Laravel 13.48.0, el paquete publicado v1.1.0 y Spatie 8.6.5 superó su prueba de integración en SQLite (1 prueba, 22 aserciones) con PHP 8.3.38. Pasaron la comprobación de plataforma y la auditoría del lock.

## GitHub Actions · 14 de diciembre de 2026

La [ejecución 49292738158](https://github.com/ahinest-labs/laravel-permission-manager/actions/runs/49292738158) de `ahinest-labs/laravel-permission-manager` en la rama `feature/laravel-13-compat` aprobó **23 de 23 trabajos** para el [commit `23bb199fd790824ec4905d6a766cc7dd8fdf22c9`](https://github.com/ahinest-labs/laravel-permission-manager/commit/23bb199fd790824ec4905d6a766cc7dd8fdf22c9).

- 18 trabajos de pruebas SQLite y análisis con dependencias mínimas y recientes.
- 4 trabajos de MariaDB 10.6, uno por combinación de Laravel y Spatie.
- 1 trabajo independiente de Laravel Pint con PHP 8.3.

La [matriz de compatibilidad](compatibility.es.md) verificó Laravel 12 y 13 con Spatie 6 y 8 en PHP 8.3 y 8.4. PHP 8.2 cubrió Laravel 12 con Spatie 6. Esta ejecución usó `actions/checkout@v4` y fue anterior al cambio a `actions/checkout@v7`.

## CI y Pint · 2026-12-14

Al simular PHP 8.2.30 en Composer, la dependencia anterior de Pint ^1.24 en la raíz impidió resolver las dependencias. Las versiones candidatas, 1.32.2 y 1.32.3, requerían PHP ^8.3. Al mover Pint a `tools/pint`, pasaron las 18 simulaciones de dependencias con los controles de seguridad activos. PHP 8.2 solo cubrió Laravel 12 con Spatie 6.

En PHP 8.3.37 pasaron Pint 1.32.3 aislado, PHPStan/Larastan y las 220 pruebas de SQLite con Laravel 13.46.0 y Spatie 8.6.1.

## Laravel 12 y 13 con Spatie 6 y 8 · 2026-12-14

PHP 8.3.37, Composer 2.11.4 y Pest 3.8.7. Cada celda de base de datos indica pruebas aprobadas / aserciones. No hubo fallos.

| Laravel | Spatie | Testbench | SQLite | MariaDB 10.11.19 |
|---|---|---|---|---|
| 12.77.0 | 6.25.0 | 10.14.0 | 220 / 700 | 21 / 127 |
| 12.77.0 | 8.6.1 | 10.14.0 | 220 / 700 | 21 / 127 |
| 13.46.0 | 6.25.0 | 11.4.0 | 220 / 700 | 21 / 127 |
| 13.46.0 | 8.6.1 | 11.4.0 | 220 / 700 | 21 / 127 |

Las 53 pruebas focalizadas pasaron antes de cada suite completa. MariaDB cubrió concurrencia entre procesos, auditoría, rollback y DDL interrumpido. PHPStan con Larastan pasó en nivel 5 en las cuatro combinaciones.

El consumidor Laravel 13.46.0 pasó de Spatie 6.25.0 a 8.6.1 conservando las migraciones publicadas. Pasaron el descubrimiento, `permission-manager:check` y 3 pruebas con 24 aserciones, incluidas 22 de integración. En SQLite en memoria también se verificó el esquema nuevo de Spatie 8 con la instalación, reversión y reinstalación de la extensión.

Composer resolvió los mínimos de las cuatro combinaciones en simulación. Las pruebas locales con Spatie 8 usaron 8.6.1.

## Verificación previa a v1.1.0 · 2026-12-13

Verificación local con PHP 8.3.37, Composer 2.11.4, Spatie Permission 6.25.0 y Pest 3.8.7.

| Entorno | Resultado |
|---|---|
| Laravel 12.69.3 y 12.77.0 · Testbench 10.12.0 | 220 pruebas y 700 aserciones en SQLite por versión |
| Laravel 13.46.0 · Testbench 11.4.0 | 220 pruebas y 700 aserciones en SQLite |
| Aplicación Laravel 13.46.0 · Composer `path` | Descubrimiento, publicación, migraciones y `permission-manager:check` correctos. La prueba de integración pasó 22 aserciones |
| MariaDB 10.11.19 · Laravel 12.69.3 y 13.46.0 | 21 pruebas y 127 aserciones por versión |

PHPStan/Larastan de nivel 5 pasó en Laravel 12.69.3 y 13.46.0. Pint pasó en Laravel 12.77.0 y 13.46.0.

El bloqueo local inicial de desarrollo con Laravel 12.69.3 tenía 55 avisos de Composer en 12 paquetes. Tras la actualización dirigida, `composer audit --locked` no encontró avisos en las resoluciones de Laravel 12.77.0 y 13.46.0 ni en la aplicación consumidora.

## Historial de la versión 1.0.0

Versión: **1.0.0**. Fecha de revisión documental: **2026-10-16**. La verificación se limita a los entornos y suites siguientes; no constituye una certificación de seguridad.

### Entornos

| Componente | Entorno verificado |
|---|---|
| PHP | 8.2.28, 8.3.35 y 8.4.26 |
| Laravel / Spatie | Laravel 12.69.2 y resolución mínima de desarrollo 12.0.1; Spatie 6.25.0 |
| SQLite | Suites funcionales, instalación y documentación |
| MariaDB | 10.6.12 con InnoDB, concurrencia entre procesos |
| Composer | 2.8.11 |
| Análisis | PHPStan/Larastan nivel 5 |

La matriz completa PHP/dependencias actuales-mínimas se ejecutó el 2026-09-22 con 216 pruebas y 692 aserciones por combinación. Las comprobaciones documentales de 1.0.0 complementan esas pruebas funcionales. Consultar [compatibilidad](compatibility.es.md) para el experimento Laravel 12.0.0, avisos de dependencias, resolución por runtime y plataformas no verificadas.

### Suites disponibles

Verificación del 2026-10-02: **220 pruebas / 700 aserciones** en la suite del paquete y **21 pruebas / 127 aserciones** en MariaDB. Pasaron validación Composer, análisis nivel 5, Pint y sintaxis.

| Suite | Alcance |
|---|---|
| composer test | P/Q/D, jerarquía, identidad, servicios, HTTP, migraciones, caché, auditoría y documentación |
| composer analyse | PHP productivo, configuración, migraciones y rutas |
| composer format:test | Formato con PHP 8.3 o posterior y Pint instalado en `tools/pint` |
| tests/Support/run-mariadb.php | 21 pruebas / 127 aserciones: concurrencia, rollback, auditoría y DDL parcial |
| DocumentationTest | PHPDoc de métodos nombrados, parejas bilingües y fixtures de los detectores |
| Consumidor Laravel independiente | 26 comprobaciones por escenario limpio/Spatie existente |

El inventario cubre **182 métodos productivos nombrados**, todos con PHPDoc individual descriptivo. La documentación pública contiene **13 parejas inglés/español**, además de ambos README. Incluye interfaces, traits, constructores, métodos privados/protegidos y up/down de migraciones; excluye closures.

La instalación independiente utiliza Composer con VCS/archivos aislados, sin el repositorio path anfitrión. Comprueba autodiscovery, publicación, migraciones/rollback Artisan, datos Spatie conservados, User propio, servicios, HTTP opcional y rollback de auditoría obligatoria. La revisión de distribución inspecciona índice/archivo reales y compara los archivos instalados.

### CI y límites

La matriz de 1.0.0 incluía PHP 8.2/8.3/8.4 × lowest/latest y una tarea MariaDB 10.6 separada. GitHub Actions fue verificado remotamente en PHP 8.2, 8.3 y 8.4 con resoluciones lowest/latest, además de MariaDB 10.6. La instalación desde un tag publicado no forma parte de esta verificación. Seguir el [proceso de publicación](releasing.es.md) al publicar.

No están verificados servidores MySQL reales, otras versiones MariaDB, PHP fuera de la matriz, clientes SMTP/móviles externos ni rendimiento bajo carga. Los mínimos históricos tienen avisos de seguridad; el éxito funcional no recomienda su uso productivo. SQL no cooperante, transacciones entre conexiones y adaptadores arbitrarios quedan fuera de las garantías. Los errores de caché posteriores al commit y el DDL parcialmente confirmado requieren reconciliación o recuperación revisada; consultar [seguridad](security.es.md) y [migraciones](migrations.es.md).
