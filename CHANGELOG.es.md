# Laravel Permission Manager — Historial de cambios

[English](CHANGELOG.md) | [Español](CHANGELOG.es.md)

## 1.4.0 - 2026-12-22

### Añadido

- `AuthorityQueryService::policyMetadata()` y `policyMetadataById()` devuelven las políticas visibles con sus permisos explícitos y roles consumidores, sin calcular capacidades.
- `roleMetadata()` permite ordenar por `created_at` o `updated_at` antes de paginar si el modelo de rol admite la fecha solicitada. Consulta la [API pública](docs/public-api.es.md).

### Cambios

- Los catálogos de políticas, las capacidades de cuentas y los candidatos de asignación reutilizan la autoridad persistida dentro de una lectura. Las reglas personalizadas conservan la evaluación individual. Las escrituras vuelven a autorizar bajo bloqueo. Consulta las [mediciones y limitaciones](docs/status.es.md).
- Los cambios de permisos de roles y políticas comprueban las cuentas afectadas por lotes bajo el bloqueo de escritura. Los mismos controles se aplican a niveles, activación y asociación de políticas. Las reglas de identidad personalizadas mantienen las comprobaciones individuales. No se requieren migraciones ni cambios de API en el anfitrión. Consulta las [mediciones de escritura](docs/query-performance.es.md#escrituras-transaccionales).

### Seguridad

- Desarrollo y CI usan `league/commonmark` 2.11.1 o superior por [GHSA-3jp3-hwvj-8g9p](https://github.com/thephpleague/commonmark/security/advisories/GHSA-3jp3-hwvj-8g9p). CI aplica una restricción temporal de Composer incluso al resolver los mínimos. Se mantienen los requisitos públicos. Ejecuta `composer audit --locked` en cada aplicación para revisar su propio archivo de bloqueo.

## 1.3.0 - 2026-12-21

### Añadido

- `AuthorityQueryService::roleMetadata()` lista metadatos con búsqueda literal, filtro de nivel, orden determinista y paginación SQL. `roleMetadataById()` devuelve el detalle de un rol visible. Ambas consultas exigen `roles.view`. Consulta la [API pública](docs/public-api.es.md).

### Cambios

- `roles()` y `manageableRoles()` agrupan las consultas de permisos, políticas y miembros durante cada lectura. Conservan las capacidades informativas y la autorización independiente de las escrituras. Consulta las [mediciones](docs/status.es.md).

## 1.2.1 - 2026-12-20

### Cambios

- `InfrastructureInspector` agrupa las consultas de metadatos de tablas en SQLite y MariaDB/MySQL. Cada inspección comprueba el esquema activo y el prefijo de tablas, excluye las vistas y verifica la fila de coordinación. InnoDB sigue siendo obligatorio en MariaDB/MySQL. Se mantienen las reglas de autorización, bloqueo y auditoría transaccional.

## 1.2.0 - 2026-12-18

### Novedades

- La [política de eliminación de cuentas](docs/integration.es.md#eliminación-de-cuentas-y-softdeletes) `accounts.detach_authority_on_delete` permite retirar los roles y permisos directos en la misma transacción que la eliminación lógica o física. `Delete` comprueba la persistencia y audita las retiradas efectivas. La opción vale `false` por defecto y conserva la firma de `UserAccountWriter`.
- `Restore` y `ForceDelete` permiten [gestionar las cuentas eliminadas lógicamente](docs/integration.es.md#restauración-y-eliminación-definitiva) sin recuperar asignaciones. `accounts.manage_trashed` está desactivado por defecto. Ambas operaciones requieren retirada automática, administrador con permiso explícito, soporte del escritor y auditoría transaccional de `account_state`.

## 1.1.1 - 2026-12-18

### Cambios

- Se amplía la matriz SQLite a PHP 8.5 para Laravel 12 y 13 con Spatie Permission `^6.25 || ^8.0`. Se mantienen PHP 8.2 para Laravel 12 con Spatie 6 y los cuatro trabajos de MariaDB 10.6.
- CI utiliza `actions/checkout@v7.0.1` y muestra las versiones instaladas. La [guía de compatibilidad](docs/compatibility.es.md) distingue las restricciones declaradas de los resultados de `lowest` y `latest`.

### Seguridad

- CI comprueba la plataforma y ejecuta `composer audit --locked` en los trabajos de SQLite, MariaDB y Pint aislado.
- La [actualización del entorno de desarrollo](docs/status.es.md) resolvió 28 avisos de dependencias transitivas sin cambiar los requisitos públicos. Las aplicaciones conservan sus propios locks y deben auditarlos por separado.

## 1.1.0 - 2026-12-14

[Publicación de v1.1.0 en GitHub](https://github.com/ahinest-labs/laravel-permission-manager/releases/tag/v1.1.0)

### Novedades

- Compatibilidad con Laravel 13 y Spatie Permission 8.x junto con Laravel 12 y Spatie Permission 6.x desde 6.25. Laravel 13 o Spatie 8 requieren PHP 8.3 o posterior. PHP 8.2 sigue siendo compatible con Laravel 12 y Spatie 6. Spatie 7 queda fuera del rango admitido.
- Testbench 11 para Laravel 13. Se conserva Testbench 10 para Laravel 12.

### Cambios

- CI cubre las cuatro combinaciones de Laravel y Spatie en SQLite y MariaDB 10.6. Los trabajos de SQLite prueban dependencias mínimas y recientes. El workflow utiliza `actions/checkout@v7`.
- Pint `^1.32.2` se ejecuta por separado en `tools/pint` con PHP 8.3 o posterior para que las pruebas de Laravel 12 puedan resolver dependencias en PHP 8.2. El comando `composer format:test` comprueba el formato.
- Las pruebas de instalación aíslan los datos previos a la migración de la caché de columnas de Eloquent. Las guías bilingües de instalación, compatibilidad y verificación documentan las combinaciones admitidas.

La API pública, la lógica de autorización y las migraciones se mantienen sin cambios. Antes de actualizar Spatie, revisa la [compatibilidad](docs/compatibility.es.md) y la [instalación](docs/installation.es.md).

## 1.0.0 - 2026-10-16

La primera versión estable se etiquetó y registró en Packagist el 2026-10-16. La [publicación de 1.0.0 en GitHub](https://github.com/ahinest-labs/laravel-permission-manager/releases/tag/1.0.0) se realizó el 2026-12-15. Esta versión requiere PHP `^8.2`, Laravel 12 y Spatie Permission `^6.25`.

### Novedades

- Delegación explícita P/Q/D y jerarquía administrativa configurable sobre Spatie Permission.
- Servicios autorizados para roles, políticas, asignaciones y ciclo de vida de cuentas, con comprobaciones sobre datos recargados bajo un bloqueo transaccional común.
- Comprobaciones de miembros de roles compartidos y consumidores de políticas, identidades administrativas reservadas y protección del último administrador elegible.
- Contratos de la aplicación para persistencia de cuentas, identidad administrativa, elegibilidad del operador, roles sensibles y almacenamiento transaccional de auditoría.
- API HTTP autenticada opcional, consultas contextuales, diagnóstico de infraestructura y aprovisionamiento explícito de políticas vacías.
- Eventos inmutables de auditoría de autoridad con diferencias efectivas y correlación transaccional. Las operaciones sin cambios no generan registros de auditoría de autoridad.
- Migraciones y reversión que respetan la propiedad del esquema, con InnoDB explícito para todas las tablas del paquete.
- Invalidación de la caché de permisos tras confirmar o revertir la transacción, incluidos los fallos de observadores síncronos y de persistencia de auditoría.
- Documentación en inglés y español, PHPDoc en español y comprobaciones automatizadas de cobertura documental.

Consulta la [verificación histórica](docs/status.es.md#historial-de-la-versión-100) para conocer los entornos probados y sus limitaciones, incluido el fallo de descubrimiento de Laravel 12.0.0 y los avisos en las dependencias mínimas históricas.
