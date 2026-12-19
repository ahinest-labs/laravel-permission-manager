# Estado de verificación

[English version](status.md)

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
