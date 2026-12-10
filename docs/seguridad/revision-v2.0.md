# Revisión de seguridad — v2.0.0

- Fecha: 2026-12-10
- Alcance: cambios de la v2 (`git diff main...develop`, 97 ficheros): informes A4, exportar e importar
  Excel/CSV (lector `.xlsx` y CSV propios, subidas), NIF/CIF, comando `user:password`.
- Checklist: `estandar/metodologia/checklist-seguridad.md`.

## Resultado

Sin hallazgos críticos, altos ni medios. Tres hallazgos bajos, **corregidos** con tests en esta versión.

| # | Severidad | Hallazgo | Estado |
|---|---|---|---|
| 1 | Baja | El lector `.xlsx` solo buscaba `<!DOCTYPE` en los primeros 2 KB de cada XML: un comentario largo delante lo escondía. No era explotable (libxml no resuelve entidades externas sin `LIBXML_NOENT` y frena el «billion laughs»; probado), pero la defensa quedaba en manos de libxml. | Corregido: se rechaza `<!DOCTYPE`/`<!ENTITY` en todo el documento (`XlsxReader::xml`, `ImportarLecturaTest`). |
| 2 | Baja | Sin límite de columnas por fila: una hoja con miles de columnas (autenticado, con `datos.importar`) podía agotar la memoria al densificar filas y guardar la importación pendiente. | Corregido: máximo 200 columnas en `.xlsx` y CSV. |
| 3 | Baja | Dos confirmaciones simultáneas de la misma importación (doble clic, dos pestañas) podían aplicarla dos veces (en el directorio, registros duplicados). | Corregido: la importación se reclama con un `rename` atómico antes de guardar (`ImportacionesPendientes::reclamar`). |

## Verificado (sin hallazgos)

- **Secretos**: ninguno en el historial de la v2 ni ficheros `.env`/claves versionados.
- **Dependencias**: ninguna nueva (ADR 0016: ZIP/XLSX propios sobre zlib y XMLReader).
- **SQL**: todas las consultas usan parámetros; lo interpolado son nombres de tabla/columna de constantes
  internas (`ImportadorDirectorio::TABLA/PIVOTE`, claves de `Columnas`, `Margen::*_SQL`, `FiltrosInforme`).
  Las columnas que actualiza una importación salen de mapas internos, nunca de los títulos de la hoja.
- **Salida**: plantillas nuevas escapan con `$e()`; los SVG escapan etiquetas (`Escaper::html`); el Excel
  se escribe con cadenas en línea (sin inyección de fórmulas, también en el informe de errores).
- **Ejecución**: único `shell_exec` con cadenas constantes (`stty`), solo en la consola (CLI).
- **RBAC**: todas las rutas nuevas declaran permiso (`RoutesTest`); el controlador exige además el de la
  entidad, el de edición para actualizar, el alcance del comercial y `ver_costes` para el coste.
- **Subidas**: tamaño (5 MB), firma del fichero (no la extensión), `.xls`/`.ods` rechazados, límites de
  ZIP (200 entradas, 50 MiB descomprimidos con tamaño y CRC verificados), 5.000 filas. Se guardan las
  filas leídas (nunca el fichero) fuera de `public/`, ligadas a usuario y entidad, 2 h, token de 128 bits.
- **CSRF**: los POST de subida y confirmación pasan por `CsrfMiddleware` (probado con multipart).
- **`user:password`**: solo CLI; contraseña sin eco o por tubería (nunca en argv); mismas reglas que la
  web; cierra sesiones; auditado sin la contraseña.
- **Entorno** (`/brujula`): `/config/`, `/storage/` (también `storage/app/importaciones/`), `/.env`,
  `/.git/HEAD`, `/database/`, `/app/`, `/tests/`, `/docs/`, `/console` → 403; `/install` → 404 tras
  instalar. Cabeceras: CSP con nonce, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`,
  `Permissions-Policy`; cookie HttpOnly + SameSite=Strict (Secure al servirse por HTTPS).

## A confirmar / informativo

- Un `.xlsx` legítimo de hasta 50 MiB descomprimidos se procesa en memoria: con `memory_limit` 128M un
  fichero cercano al límite puede fallar con un error 500 (sin efecto en los datos: todo o nada).
