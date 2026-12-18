# Estado de verificación

[English version](status.md)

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
