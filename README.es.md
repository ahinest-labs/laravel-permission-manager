# Laravel Permission Manager

[![Laravel 12.x](https://img.shields.io/badge/Laravel-12.x-red.svg)](https://laravel.com/docs/12.x)
[![Laravel 13.x](https://img.shields.io/badge/Laravel-13.x-red.svg)](https://laravel.com/docs/13.x)
[![Spatie Permission 6.25+ (6.x)](https://img.shields.io/badge/Spatie%20Permission-6.25%2B%20%286.x%29-blue.svg)](https://spatie.be/docs/laravel-permission/v6/introduction)
[![Spatie Permission 8.x](https://img.shields.io/badge/Spatie%20Permission-8.x-blue.svg)](https://spatie.be/docs/laravel-permission/v8/introduction)

[![CI](https://github.com/ahinest-labs/laravel-permission-manager/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/ahinest-labs/laravel-permission-manager/actions/workflows/ci.yml)
[![Última versión estable](https://img.shields.io/packagist/v/ahinest/laravel-permission-manager)](https://packagist.org/packages/ahinest/laravel-permission-manager)
[![Descargas totales](https://img.shields.io/packagist/dt/ahinest/laravel-permission-manager)](https://packagist.org/packages/ahinest/laravel-permission-manager)
[![Licencia MIT](https://img.shields.io/github/license/ahinest-labs/laravel-permission-manager)](https://github.com/ahinest-labs/laravel-permission-manager/blob/main/LICENSE)

## Guía de uso

[![English](https://img.shields.io/badge/lang-en-red.svg)](README.md)
[![Español](https://img.shields.io/badge/lang-es-yellow.svg)](README.es.md)

`ahinest/laravel-permission-manager` controla quién puede administrar roles, delegar permisos y modificar cuentas en aplicaciones Laravel que utilizan Spatie Permission. La aplicación conserva su modelo de usuario, catálogo de permisos y autenticación.

## Características

- Definición independiente de los permisos que un rol puede usar y los que sus miembros pueden delegar.
- Búsqueda y paginación de metadatos de roles y consulta del catálogo completo con permisos y capacidades.
- Comprobación de la jerarquía, las identidades reservadas y el impacto de los cambios en cada miembro de un rol o política compartidos.
- Actualización de cuentas y asignaciones en una transacción, protección del último administrador elegible y registro de cambios efectivos de autoridad mediante un adaptador de auditoría de la aplicación.
- Retirada opcional de roles y permisos directos al eliminar una cuenta, con restauración o eliminación definitiva de cuentas borradas lógicamente sin recuperar su autoridad.
- Servicios PHP de uso directo y API HTTP autenticada opcional.

## Requisitos y compatibilidad

Se requieren PHP `^8.2`, PDO, filter, JSON y el controlador correspondiente a la base de datos. El paquete utiliza Illuminate Support, Database y Validation `^12.0 || ^13.0` y Spatie Permission `^6.25 || ^8.0`.

| Laravel | Spatie Permission | PHP mínimo | PHP en ejecuciones anteriores de GitHub Actions | PHP en pruebas locales anteriores |
| --- | --- | --- | --- | --- |
| 12.x | 6.25+ (6.x) | 8.2 | 8.2, 8.3, 8.4 | 8.2, 8.3, 8.4, 8.5 |
| 12.x | 8.x | 8.3 | 8.3, 8.4 | 8.3, 8.4, 8.5 |
| 13.x | 6.25+ (6.x) | 8.3 | 8.3, 8.4 | 8.3, 8.4, 8.5 |
| 13.x | 8.x | 8.3 | 8.3, 8.4 | 8.3, 8.4, 8.5 |

Los mínimos expresan requisitos de Composer. La resolución `lowest` depende de las restricciones transitivas y los avisos de seguridad vigentes. La [validación local de v1.4.0](docs/status.es.md) cubrió las cuatro combinaciones con PHP 8.3.37 y dos aplicaciones Laravel 13. Queda pendiente la verificación de la candidata en GitHub Actions.

Utiliza un solo guard RBAC, claves enteras para roles y permisos y una conexión predeterminada de base de datos. No se admiten Teams, wildcards ni actores con credenciales de cliente de Passport. Revisa la [compatibilidad verificada](docs/compatibility.es.md) antes de cambiar dependencias, especialmente al actualizar de Spatie 6 a 8.

## Instalación

Cuando v1.4.0 esté disponible en Packagist, usa `^1.4` para exigir las consultas de metadatos de políticas y el orden por fechas de los roles. Las restricciones `^1.1`, `^1.2` y `^1.3` también admiten la [actualización a v1.4.0](docs/integration.es.md#actualización-a-v140). Laravel descubre `PermissionManagerServiceProvider` automáticamente.

```bash
composer require "ahinest/laravel-permission-manager:^1.4"
php artisan vendor:publish --tag=permission-manager-config
```

Aplica primero el esquema de Spatie. Si ya está instalado, conserva sus migraciones. La [guía de instalación](docs/installation.es.md) cubre las instalaciones nuevas y la alternativa de usar un repositorio Composer `path` para desarrollo local.

## Configuración

1. Añade el trait `HasRoles` de Spatie al modelo de usuario de la aplicación. En `config/permission.php`, selecciona `Ahinest\LaravelPermissionManager\Models\Role` o una subclase del rol de Spatie con `HasDelegationPolicy`.
2. En `config/permission-manager.php`, define `user_model`, verifica `guard` (por defecto `web`) y asigna a `abilities` nombres de permisos existentes. Los mapeos vacíos deniegan el acceso a operadores ordinarios. Si necesitas administración global, asigna a `admin_role` el nombre exacto del rol administrativo. Su valor predeterminado, `null`, la deshabilita.
3. Una vez aplicado el esquema de Spatie, publica la migración de la extensión una sola vez y ejecuta el diagnóstico de infraestructura.

```bash
php artisan config:clear
php artisan vendor:publish --tag=permission-manager-migrations
php artisan migrate
php artisan permission-manager:check
```

La instalación no crea cuentas, roles, permisos ni concesiones implícitas. Revisa la [propiedad del esquema y la recuperación](docs/migrations.es.md) antes de revertir una migración.

## Uso y ejemplos

Para añadir un rol sin reemplazar las asignaciones existentes, ejecuta este ejemplo en una petición autenticada con el guard `web` y el modelo de rol del paquete. Deben existir el usuario 42 y el rol `support`. El operador autenticado debe ser elegible, tener acceso a `users.roles` y poder administrar tanto al usuario como al rol.

```php
use Ahinest\LaravelPermissionManager\Models\Role;
use Ahinest\LaravelPermissionManager\Services\UserPermissionManagementService;
use App\Models\User;

$actor = auth('web')->user();
$target = User::query()->findOrFail(42);
$roleId = Role::findByName('support', 'web')->getKey();

$user = app(UserPermissionManagementService::class)
    ->assignRole($actor, $target, $roleId);

$assigned = $user->roles->contains($roleId);
```

Si la operación tiene éxito, `$assigned` vale `true`. El servicio devuelve el usuario con sus roles y permisos directos recargados. Comprueba la jerarquía, el alcance de delegación y las identidades administrativas bajo bloqueo. La denegación de acceso produce `AuthorizationException`. Los identificadores inválidos o la pérdida del último administrador elegible producen `ValidationException`.

Para un selector de roles, usa [`AuthorityQueryService::roleMetadata()` y `roleMetadataById()`](docs/integration.es.md#catálogo-ligero-de-roles). Ambas consultas comprueban `roles.view`. Usa `roles()` cuando la pantalla también necesite permisos y capacidades. Cada escritura vuelve a comprobar la autorización.

En v1.4.0, [`policyMetadata()` y `policyMetadataById()`](docs/integration.es.md#catálogo-ligero-de-políticas) permiten consultar políticas y sus asociaciones explícitas con `policies.view`. Usa `policies()` o `policy()` para obtener capacidades. El directorio de roles admite además ordenar por las fechas de creación y actualización del modelo antes de paginar.

## Personalización

Utiliza los [contratos de integración de la aplicación](docs/integration.es.md) para definir la elegibilidad (`ActorEligibility`), las restricciones de identidad (`AdministrativeIdentity`) y los roles sensibles (`SensitiveRoleResolver`). Vincula `UserAccountWriter` para las operaciones de cuentas mediante `AuthorizedUserMutation::execute`. Al crear, actualizar, suspender o reactivar, `null` conserva un conjunto de asignaciones y `[]` lo vacía. Omite las dos listas al eliminar, restaurar o purgar una cuenta.

Ambas opciones de cuentas valen `false` por defecto. Activa `accounts.detach_authority_on_delete` para retirar las asignaciones durante `Delete`. Para [gestionar las cuentas eliminadas lógicamente](docs/integration.es.md#restauración-y-eliminación-definitiva), activa también `accounts.manage_trashed`. Cada escritura sobre esas cuentas exige un administrador global con el permiso explícito correspondiente, un escritor que implemente la operación y un `TransactionalAuditStore` incluso con `audit.required=false`.

Para la [auditoría persistente](docs/auditing.es.md), vincula `TransactionalAuditStore` en la misma conexión e instala sus tablas antes de activar `audit.required` (por defecto `false`). El adaptador registra las diferencias efectivas dentro de la transacción. Un fallo de persistencia revierte la operación.

## API HTTP y comandos Artisan

La [API HTTP](docs/api.es.md) es opcional. Con `http.enabled=false` (valor predeterminado), el proveedor no registra rutas. Configura la autenticación antes de habilitar la API con el prefijo predeterminado `/api/v1/permission-manager`. Por ejemplo, `GET /api/v1/permission-manager/capabilities` devuelve las capacidades del operador en `data`. La falta de autenticación devuelve 401 y el acceso denegado devuelve 403. La aplicación gestiona el ciclo de vida de las cuentas.

- `php artisan permission-manager:check` informa de errores de infraestructura sin repararlos.
- `php artisan permission-manager:provision --dry-run` muestra el plan de políticas vacías para los roles existentes indicados en `provisioning`.
- `php artisan permission-manager:provision` vuelve a calcular el plan bajo bloqueo. Los conflictos impiden aplicar cambios. El aprovisionamiento nunca copia permisos funcionales a una política de delegación.

## Arquitectura

El [modelo de autorización](docs/authorization-model.es.md) separa tres conjuntos.

- **P(rol)** contiene los permisos funcionales que Spatie concede al rol.
- **Q(rol)** contiene los permisos de la [política de delegación](docs/delegation.es.md) activa del rol. El conjunto queda vacío si la política falta o está inactiva.
- **D(usuario)** reúne los conjuntos Q de los roles persistidos del usuario en el guard configurado. Los permisos funcionales, las concesiones directas y la identidad de gestor de políticas no amplían D implícitamente.

Los niveles menores confieren mayor autoridad jerárquica. Un administrador global autorizado por la aplicación puede delegar todo el catálogo del guard. El paquete no instala una excepción funcional con `Gate::before`. Cada escritura administrativa vuelve a comprobar la autoridad persistida bajo el bloqueo transaccional común. Consulta los servicios, contratos y eventos en la [API pública](docs/public-api.es.md).

## Pruebas

Desde una copia del repositorio con SQLite habilitado, instala las dependencias de desarrollo y ejecuta Pest con Testbench y el análisis estático con PHPStan y Larastan.

```bash
composer install
composer check-platform-reqs
composer audit --locked
composer test
composer analyse
```

Para las pruebas de concurrencia, configura un [servidor MariaDB descartable](docs/security.es.md#pruebas-mariadb-descartables) antes de ejecutar `composer test:mariadb`. Instala Pint por separado con PHP 8.3 o posterior. Las pruebas y el análisis con PHP 8.2 no requieren Pint.

```bash
composer --working-dir=tools/pint install --no-interaction --prefer-dist
composer --working-dir=tools/pint check-platform-reqs
composer --working-dir=tools/pint audit --locked
composer format:test
```

Ejecuta `composer format` para aplicar el formato. Consulta los [resultados de verificación](docs/status.es.md), el [análisis estático](docs/static-analysis.es.md) y el [proceso de publicación](docs/releasing.es.md).

## Seguridad

El paquete se distribuye sin `composer.lock`. Ejecuta `composer audit --locked` en la aplicación y revisa su propia resolución antes de desplegar.

Las escrituras directas mediante SQL, Spatie o Eloquent fuera de los servicios autorizados eluden las comprobaciones del paquete. Difiere los efectos externos hasta que se confirme la transacción. El paquete invalida la caché de permisos de Spatie tras confirmar o revertir la transacción. Si la invalidación falla después de la confirmación, concilia el estado persistido y el historial de auditoría antes de reintentar.

Revisa los [límites de seguridad](docs/security.es.md). Para contactar en privado con los responsables, utiliza la dirección del campo `email` de la [ficha pública de Ahinest Labs en GitHub](https://api.github.com/orgs/ahinest-labs). Evita incluir detalles sensibles en incidencias públicas.

## Historial de cambios

[Historial de versiones](CHANGELOG.es.md)

## Licencia

[MIT](LICENSE)
