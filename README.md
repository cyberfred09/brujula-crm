<p align="center"><img src="public/img/brujula.svg" width="96" alt="Brújula CRM"></p>

<h1 align="center">Brújula CRM</h1>

<p align="center">CRM libre para equipos comerciales: oportunidades en Kanban, clientes, contactos,
proveedores, márgenes multimoneda, roles y auditoría inalterable.<br>
Se instala desde el navegador, sin terminal ni cron.</p>

---

## Qué incluye
- **Oportunidades** en lista y en Kanban por etapas, con vencimientos, importes ofertado/aprobado/rechazado,
  coste y margen, en la moneda de cada oferta (153 monedas; tipos de cambio diarios congelados al registrar).
- **Clientes, contactos, proveedores, equipo comercial** y departamentos.
- **Dashboard** de KPIs: tasa de éxito, pipeline, márgenes por comercial, departamento y periodo.
- **Tu marca**: el logo y los datos de tu empresa aparecen arriba a la derecha en todas las páginas
  y en la pantalla de acceso.
- **Etapas y estados a tu medida** (o una plantilla básica con un clic). Ningún dato precargado,
  salvo las listas de países y monedas del mundo si las eliges al instalar.
- **Roles** (Lectura, Comercial, Jefe de ventas, Administrador) con permisos `modulo.accion`; cada
  comercial ve solo lo suyo.
- **Auditoría** append-only con hash encadenado, verificada automáticamente cada semana.
- **Tareas automáticas** sin configurar nada (tipos de cambio, verificación, limpieza).
- **Copias de seguridad cifradas** desde la consola.

## Requisitos
- PHP 8.2+ con `pdo_mysql`, `mbstring`, `json`, `ctype` (recomendadas: `gd`, `curl`, `intl`, `sodium`).
- MariaDB 10.4+ o MySQL 8+ (sin privilegios especiales: basta un usuario con permisos sobre su base).
- Apache con `mod_rewrite` (vale un hosting compartido, también en una subcarpeta).

## Instalación
1. Sube la carpeta a tu servidor (por FTP o `git clone`), por ejemplo a `public_html/crm/`.
2. Crea una base de datos vacía y un usuario con permisos sobre ella (desde el panel de tu hosting, o
   con `database/crear_usuario_app.sql`).
3. Abre `https://tu-dominio/crm/` en el navegador. El asistente:
   - te pedirá la **clave de instalación**, que está en el fichero `storage/install.key` (ábrelo con
     el administrador de archivos del hosting o por FTP; demuestra que eres el dueño del servidor);
   - comprobará los requisitos y que ningún fichero interno sea accesible desde la web;
   - te pedirá la base de datos, **los datos y el logo de tu empresa** (y si quieres cargar los 249
     países y las 153 monedas del mundo), y la cuenta de administrador.
4. Listo. El asistente se bloquea y borra la clave. Entra en **Ajustes → Etapas y estados** para
   definir tu proceso de venta (o usa la plantilla básica).

No hace falta programar ningún cron: las tareas periódicas se ejecutan solas con el uso normal
(ver [docs/operaciones/tareas-programadas.md](docs/operaciones/tareas-programadas.md)).

## Actualizar
1. Haz una copia de la base de datos (desde el panel de tu hosting).
2. Sube los archivos de la versión nueva encima de los actuales, **sin borrar `config/` ni `storage/`**.
3. Entra como administrador: si la versión trae cambios en la base de datos, verás la pantalla
   «Actualizar» con un botón. Mientras tanto, el resto de usuarios ve «en mantenimiento».

## Consola (opcional)
| Acción | Comando |
|---|---|
| Aplicar migraciones (igual que el botón «Actualizar») | `php console migrate` · `php console migrate:status` |
| Tareas programadas | `php console cron:status` · `php console cron:run [--todas]` |
| Verificar la auditoría | `php console audit:verify` |
| Restablecer una contraseña olvidada | `php console user:password USUARIO` (o `--generar`) |
| Copias cifradas | `php console backup:crear` · `backup:verificar` · `backup:restaurar` ([guía](docs/operaciones/copias-de-seguridad.md)) |
| Tests | `php tests/run.php [filtro]` |

## Seguridad
Contraseñas Argon2id, limitación de intentos por cuenta e IP, CSRF, CSP con nonce y sin scripts
inline, consultas parametrizadas, configuración con permisos 0600 y solo `public/` servido.
Para informar de una vulnerabilidad, lee [SECURITY.md](SECURITY.md).

## Licencia
[GNU AGPL-3.0](LICENSE). Puedes usarlo, modificarlo y redistribuirlo; si ofreces una versión
modificada a otros a través de la red, debes publicar su código fuente con la misma licencia.

Incluye Bootstrap, Bootstrap Icons y Chart.js (MIT) y la fuente Plus Jakarta Sans (OFL-1.1) en
`public/assets/vendor/` (ver [THIRD_PARTY.md](THIRD_PARTY.md)).
