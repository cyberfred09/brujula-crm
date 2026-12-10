# Brújula CRM

> Proyecto libre (AGPL-3.0) desarrollado según el estándar `dev-standard` (plugin `estandar`).
> Núcleo basado en `plantilla-php-base@ca4f7db` adaptado a MariaDB (ADR 0002).
> Las excepciones al estándar están en `docs/decisiones/`.

## Qué es
CRM para equipos comerciales que cualquiera instala desde el navegador: oportunidades (lista y Kanban
por etapas), clientes, contactos, proveedores, equipo, dashboard de KPIs y márgenes multimoneda,
usuarios con roles y auditoría. Cada instalación lleva los datos y el logo de su empresa (ADR 0009).
Nace del código de un CRM interno privado, publicado sin su historial, datos ni marca.

## Stack
- PHP 8.2+ (`strict_types`, PSR-4 `App\` → `app/`, `App\Installer` → `installer/src`), sin Composer.
- MariaDB 10.4+ / MySQL 8+ (ADR 0001). Usuario de la app dueño solo de su base (ADR 0005).
- Frontend: Bootstrap 5.3.2, Bootstrap Icons y Chart.js en local (ADR 0004, THIRD_PARTY.md). JS sin inline.
- Apache con `mod_rewrite`, instalable en subcarpeta (`.htaccess` raíz → `public/`).

## Comandos
| Acción | Comando |
|---|---|
| Instalar | Navegador → `/install` (clave en `storage/install.key`) |
| Migraciones | `php console migrate` · `php console migrate:status` |
| Roles y permisos | `php console db:seed` (idempotente; `migrate` ya lo ejecuta) |
| Tareas programadas | `php console cron:status` · `cron:run [--todas]` (normalmente las lanza el cron web) |
| Verificar la auditoría | `php console audit:verify` |
| Restablecer una contraseña olvidada | `php console user:password USUARIO` (o `--generar`) |
| Copias cifradas | `php console backup:crear` · `backup:verificar` · `backup:restaurar` |
| Tests | `php tests/run.php [filtro]` |
| Lint | `find . -name '*.php' -print0 \| xargs -0 -n1 php -l` |

Tests de integración: `tests/database.local.php` (no versionado) o variables `APP_TEST_DB_*` con un
usuario que solo tenga privilegios sobre `brujula_test_%`. Crean y borran BD `brujula_test_<aleatorio>`
con catálogos propios de prueba (`tests/CatalogosDePrueba.php`).
`CRM_DEBUG=1` muestra el error de las respuestas 500; `CRM_PAGINAS=/clientes,/paises` limita el recorrido.

## Estructura
- `public/` único directorio servido: `index.php`, `assets/`, `img/brujula.svg`, `favicon.svg`.
- `app/Core/` núcleo (router, middlewares, seguridad, BD, migraciones, `Scheduler/` = cron web).
- `app/Domain/` dominio: `User/` (login, RBAC), `Crm/` (repositorios, `Margen`, `EtapaRepository`),
  `Empresa/` (datos y `LogoStore`), `Tareas/` (tareas programadas).
- `app/Http/` controladores, `CrmView`, `templates/`. `app/routes.php` rutas con su permiso.
  `app/schedule.php` registro de tareas.
- `installer/` Wizard: bienvenida → BD → empresa → administrador → listo.
- `database/migrations/` migraciones inmutables (`0001_esquema_inicial`, `0002_monedas`).
- `config/` `*.example.php` versionados; `app.php` y `database.php` generados (0600, no versionados).
- `storage/` sesiones, logs, caché, `cron.json`, `app/empresa/` (logo), `installed.lock` (no versionado).

## Reglas del código (obligatorias)
- Toda ruta del grupo autenticado declara su permiso: `->can('modulo.accion')`. `tests/Security/RoutesTest.php`
  falla si no. Las públicas son solo login, logout, `/install*` y `/empresa/logo`.
  Permiso nuevo → `RbacSeeder::PERMISSIONS` (+ roles que lo tengan).
- Escrituras solo por POST (CSRF global; formularios con `<?= $csrfField ?>`, `fetch` con `CRM.postJson`).
- Plantillas: escapar siempre con `$e()`; datos para JS con `$json('id', $datos)`; nada de `<script>`
  inline ni `on*=`: `data-action="nombre"` + `CRM.action('nombre', fn)` en `public/assets/js/`.
- **Ningún id fijo de catálogos** en el código: aceptada/rechazada/en curso por `status_oferta.tipo` y
  cierre por `estado_proceso.es_final` (`Margen::aceptada()`, `cerrada()`, `vencida()`, `Margen::*_SQL`; ADR 0010).
- **Sin datos de negocio precargados**: los seeders solo crean roles y permisos (ADR 0006). Única excepción,
  siempre a elección del usuario: los países y las monedas del mundo (`PaisesDelMundo`, `MonedasDelMundo`,
  ADR 0012 y 0013). El EUR (moneda base) existe siempre.
- Monedas: las admitidas son las activas de la tabla `monedas` (`MonedaRepository::esActiva`/`activas`);
  formato con `Monedas::formatear` / `$money`. Nunca una lista fija de monedas en el código.
- **Ningún trigger obligatorio** (MySQL con binlog no los permite sin SUPER): la lógica va en la aplicación;
  un trigger solo como defensa extra y precedido de `-- brujula:opcional` (ADR 0011). El historial de
  oportunidades lo escribe `OportunidadRepository` (crear/actualizar/moverProceso con el usuario).
- Oportunidades: respetar el alcance (`OportunidadRepository`; sin `ver_todas` solo las propias, 404 a lo ajeno).
- Costes y márgenes solo con `oportunidades.ver_costes`. Totales en EUR con `Margen::aEur()` / `Margen::TASA_SQL`.
- Toda acción que modifica datos se audita con `$this->audit(...)` (sin contraseñas ni hashes).
- Ficheros subidos: solo por `LogoStore` (o equivalente): validar, recodificar, nombre aleatorio, fuera de `public/`.
- Tarea periódica nueva → `TareasProgramadas` (idempotente, rápida, lanza excepción si falla). Nada de cron del sistema.
- Cambio de esquema → migración nueva `database/migrations/NNNN_*.sql` + subir `Application::SCHEMA_VERSION`
  (el administrador la aplica desde `/actualizar`, ADR 0014; la migración debe conservar los datos existentes).
  Validarla con los tests de integración. Una migración aplicada no se edita.
- Errores: nunca `getMessage()` al usuario; el `ErrorHandlerMiddleware` registra y da una referencia.
- Marca: nada de nombres, logos ni datos de empresas reales en el código, los tests ni la documentación.

## Estado y roadmap
- Versión: 1.3.0 (2026-12-08) · `SCHEMA_VERSION`: `0002_monedas`.
- Siguiente: ver `docs/roadmap.md`.

## Notas para Claude
- Credenciales: solo en `config/*.php` y `tests/database.local.php` (no versionados). No mostrar su valor.
- `audit_logs` es append-only: no lanzar pruebas que escriban en una BD real; usar los tests (BD temporal).
