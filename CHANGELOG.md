# Changelog

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/); versiones SemVer.

## [1.1.0] — 2026-12-08

### Añadido
- Países del mundo (249, ISO 3166-1, en español): casilla en el paso Empresa del Wizard (marcada por
  defecto) y botón «Cargar todos los países del mundo» en Ajustes → Países para instalaciones existentes.
  Solo añade los que faltan, sin tocar los existentes (ADR 0012).

### Corregido
- Las oportunidades nuevas ya no reciben el país con id 1 por defecto (herencia del CRM de origen).

## [1.0.0] — 2026-12-08

Primera versión libre (AGPL-3.0). Nace del código de un CRM interno, sin su historial ni sus datos.

### Añadido
- Marca propia Brújula CRM (logo y favicon).
- Paso «Empresa» en el Wizard: razón social, teléfono, web, email, dirección y logo (validado y
  recodificado a PNG). Se muestra arriba a la derecha en todas las páginas y en el login.
- Ajustes: Empresa (solo Administrador) y Etapas y estados (alta, edición, color, orden, borrado
  protegido y plantilla básica opcional). Usuarios y Auditoría agrupados en Ajustes.
- Etapas con «etapa final» y estados con tipo (en curso, aceptada, rechazada): los KPIs ya no
  dependen de ids fijos.
- Tareas programadas sin cron del sistema (cron web): tipos de cambio, verificación semanal de la
  auditoría con aviso en la interfaz y limpieza. `console cron:run` y `cron:status`.
- Compatible con MySQL 8 y MariaDB sin privilegios especiales: el historial de oportunidades lo escribe
  la aplicación y los triggers append-only de la auditoría son opcionales (ADR 0011). CI en ambos motores.

### Cambiado
- Esquema consolidado en una sola migración `0001_esquema_inicial` sin columnas ni vistas heredadas.
- La instalación no carga ningún dato de negocio (ni países, ni etapas, ni estados): solo roles y permisos.

### Eliminado
- Adopción de instalaciones antiguas (`crm:adoptar`, modo adopción del Wizard) y redirecciones `*.php`.
