# 0002 — Núcleo de plantilla-php-base adaptado a MariaDB

- Estado: aceptada
- Fecha: 2026-12-06

## Contexto
El CRM del que nace Brújula (un CRM interno, «v0») era PHP plano: cada página hacía sus consultas, su HTML y su control de acceso, y no había
instalador, migraciones, RBAC ni auditoría. El estándar ya tiene una implementación de referencia de
todo eso en `plantilla-php-base` (origen KALYX CMS), pensada para PostgreSQL.

## Decisión
Se copia el núcleo de `plantilla-php-base@ca4f7db` (router, middlewares, sesión, CSRF, cabeceras,
auditoría encadenada, Wizard, consola y runner de tests) y se adapta a MySQL/MariaDB. La dependencia se
declara en `harness/registry/projects.toml` (`usa`).

Adaptaciones que la plantilla necesitaba para funcionar con MySQL (candidatas a devolverse a la plantilla):

| Pieza | Problema en MySQL | Solución |
|---|---|---|
| `MigrationRunner` | El driver no admite multi-sentencias y el DDL no es transaccional | `SqlSplitter` (con `DELIMITER`) y ejecución sentencia a sentencia |
| Checksum de migraciones | Distinto en Windows (CRLF) y Linux (LF) | Normalizar finales de línea antes del SHA-256 |
| `RbacSeeder` | `ON CONFLICT` no existe | `INSERT IGNORE` en MySQL |
| `LoginService` | `is_active !== true` (MySQL devuelve `1`) impedía cualquier login | Tipos normalizados en el repositorio |
| `AuditTrail` | Fecha ISO con zona rechazada por DATETIME; sin bloqueo en MySQL | `DATETIME(6)` en UTC y `SELECT … FOR UPDATE` hasta el COMMIT |
| `Crypto::generateKey` | Exigía la extensión sodium solo para generar 32 bytes | `random_bytes(32)` |
| `Application` | Sin forma de aislar `storage/` y config en tests | Parámetros opcionales `$storage` y `$config` |

(La adopción de instalaciones v0 con `MigrationRunner::baseline()` existió en el CRM de origen y se
eliminó en Brújula CRM, que siempre parte de una base vacía: ADR 0006.)

## Consecuencias
- El CRM sigue el flujo del estándar: front controller en `public/`, permiso por ruta, CSRF global,
  auditoría append-only, Wizard y `console migrate`.
- Mantener sincronizado el núcleo con la plantilla es manual: antes de cambiar algo del núcleo,
  `harness impacto plantilla-php-base`.
