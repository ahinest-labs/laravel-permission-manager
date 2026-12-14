# Compatibilidad

[English version](compatibility.md)

## Requisitos

Se requieren Illuminate support/database/validation `^12.0 || ^13.0` y Spatie Permission `^6.25 || ^8.0`, con PDO, filter y JSON. Instalar pdo_sqlite o pdo_mysql según la base elegida; Laravel y sus dependencias imponen requisitos adicionales de extensiones. No están soportados teams, wildcards, actores Passport client credentials, guards múltiples simultáneos ni claves Spatie no enteras.

| Laravel | Spatie 6.x desde 6.25 | Spatie 8.x |
|---|---|---|
| 12 | PHP ^8.2 | PHP ^8.3 |
| 13 | PHP ^8.3 | PHP ^8.3 |

La tabla indica requisitos de Composer. Consulta las [versiones probadas](status.es.md) antes de elegir una combinación. Spatie 7 queda fuera del rango.

## Cambios de Spatie 6 a 8

La [guía de actualización](https://spatie.be/docs/laravel-permission/v8/upgrading) cubre ambos saltos. En la versión 7 cambiaron el proveedor, los nombres de eventos y comandos PHP y varias firmas de los traits y del registrador. En la versión 8 los contratos de Role y Permission aceptan `BackedEnum|string` en `findByName` y `findOrCreate`. El Role del paquete hereda esos métodos y el paquete mantiene sus eventos de auditoría propios. Revisa las firmas y los listeners que personalice tu aplicación.

## Verificación local del 14 de diciembre de 2026

Se ejecutaron las suites SQLite y MariaDB 10.11.19 con PHP 8.3.37 en las cuatro combinaciones de Laravel 12.77.0 y 13.46.0 con Spatie 6.25.0 y 8.6.1. El consumidor Laravel 13.46.0 se actualizó a Spatie 8.6.1. Ver los [resultados completos](status.es.md).

## Verificación local del 13 de diciembre de 2026

Se usaron PHP 8.3.37, Composer 2.11.4 y Spatie Permission 6.25.0. La aplicación Laravel 13.46.0 instaló el paquete desde un repositorio Composer `path`. Se comprobaron el descubrimiento automático, las migraciones publicadas en SQLite, `permission-manager:check`, la delegación, las asignaciones autorizadas y la reversión conjunta de cuenta, permisos y auditoría.

Los [resultados de las pruebas](status.es.md) cubren Laravel 12.69.3, 12.77.0 y 13.46.0. Composer resolvió las dependencias mínimas de ambas ramas en PHP 8.3.37 mediante una simulación. Las pruebas siguientes son históricas.

## Verificación histórica de Laravel 12

| Entorno | Verificación |
|---|---|
| PHP 8.2.28 / Laravel 12.69.2 / Spatie 6.25.0 | Suite funcional y consumidor Laravel independiente |
| PHP 8.3.35 y 8.4.26 / mismo conjunto actual de dependencias | Suite funcional y análisis estático |
| PHP 8.2.28, 8.3.35 y 8.4.26 / Laravel 12.0.1 / Spatie 6.25.0 / dependencias mínimas de desarrollo | Suite funcional; resolver dependencias para cada runtime |
| Laravel 12.0.0 / Spatie 6.25.0 / dependencias mínimas / PHP 8.2.28 | Experimento histórico con consumidor limpio y existente |
| Laravel 12.0.0 / dependencias transitivas actuales | Composer resuelve, pero falla discovery de Artisan; no es una combinación funcional verificada |
| MariaDB 10.6.12 / InnoDB / PHP 8.2.28 | Concurrencia entre procesos, rollback de auditoría y DDL interrumpido |
| SQLite / PHP 8.2, 8.3 y 8.4 | Cobertura funcional; no sustituye concurrencia MariaDB |
| Otras versiones MariaDB, servidores MySQL reales o PHP fuera de estas filas | No verificados |

La matriz se ejecutó el 22 de septiembre de 2026. Spatie 6.25.0 fue el mínimo declarado y la versión 6.x permitida más reciente resuelta entonces; Laravel 12.69.2 fue la versión actual resuelta. Son versiones registradas, no afirmaciones sobre el registro de hoy. Los binarios Windows PHP 8.3/8.4 se verificaron con los SHA-256 oficiales. Consultar [estado de verificación](status.es.md) para suites y fechas.

## Herramientas de desarrollo

Las dependencias de desarrollo utilizan Testbench ^10.0 (Laravel 12) o ^11.0 (Laravel 13), Pest ^3.8,
PHPStan ^2.2.16 y Larastan ^3.12.2.

El formateador opcional tiene su propio entorno Composer en `tools/pint` con PHP ^8.3 y Pint ^1.32.2. Así, el requisito de PHP del formateador no afecta a las pruebas de Laravel 12 y Spatie 6 en PHP 8.2. Con PHP 8.3 o posterior, ejecuta `composer --working-dir=tools/pint install` y después `composer format:test`.

PHPStan y Larastan son herramientas de desarrollo y no se instalan como
dependencias de ejecución en las aplicaciones que utilizan este paquete.

La matriz `lowest` de CI continúa resolviendo las versiones mínimas soportadas
de las dependencias de ejecución, incluyendo PHP, Laravel y Spatie Permission.
Las herramientas de análisis estático conservan sus versiones mínimas
explícitamente soportadas para utilizar las mismas reglas de análisis en toda
la matriz de compatibilidad.

Las dependencias se resuelven independientemente en PHP 8.2, 8.3 y 8.4 porque
las restricciones transitivas de plataforma pueden variar entre runtimes.

## Seguridad de dependencias y CI

Los conjuntos mínimos históricos del consumidor y desarrollo reportaron respectivamente 38 avisos en 10 paquetes y 42 en 12. Son experimentos descartables de compatibilidad, no recomendaciones productivas. El conjunto actual no reportó avisos al instalarse en la fecha de verificación. El éxito funcional no certifica seguridad de dependencias; mantenerlas actualizadas y ejecutar composer audit en la aplicación consumidora.

CI resuelve dependencias mínimas y recientes para las cuatro combinaciones de Laravel y Spatie con PHP 8.3 y 8.4. PHP 8.2 se limita a Laravel 12 con Spatie 6. Cada combinación tiene una tarea MariaDB 10.6. Consulta el [estado de verificación](status.es.md).
