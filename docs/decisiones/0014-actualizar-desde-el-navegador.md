# 0014 — Actualizar la base de datos desde el navegador

- Estado: aceptada
- Fecha: 2026-12-08

## Contexto
Brújula se instala sin terminal, pero hasta la 1.2 actualizar exigía `php console migrate`. En un
hosting compartido no siempre hay consola, y subir archivos nuevos sin migrar rompía las páginas que
usan tablas nuevas.

## Decisión
- `App\Core\Database\EstadoEsquema` compara las migraciones aplicadas con `Application::SCHEMA_VERSION`.
  La versión verificada se guarda en `storage/cache/esquema.json`: en el caso normal cuesta leer un
  fichero; un código con otra `SCHEMA_VERSION` invalida la caché solo.
- `ActualizacionMiddleware` (grupo autenticado, tras el login): con migraciones pendientes, quien tiene
  `ajustes.gestionar` va a `/actualizar`; el resto recibe 503 «en mantenimiento» (`Retry-After`), y
  ninguna escritura se procesa. El login siempre funciona (sus tablas existen desde la 0001).
- `/actualizar` muestra el esquema actual, el nuevo y las migraciones pendientes, pide hacer una copia
  y aplica con un botón (POST, CSRF, permiso `ajustes.gestionar`): migraciones + `RbacSeeder`,
  auditado como `system.updated`. Si una migración ya aplicada ha cambiado (drift), no actualiza (409).
- El cron web no se ejecuta mientras haya migraciones pendientes.
- `console migrate` sigue disponible y es equivalente.

## Consecuencias
- Actualizar = subir los archivos nuevos (sin tocar `config/` ni `storage/`) y entrar como administrador.
- La copia previa es responsabilidad de quien actualiza (panel del hosting); `backup:crear` necesita consola.
