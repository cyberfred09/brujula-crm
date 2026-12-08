# 0008 — Tareas programadas sin cron del sistema («cron web»)

- Estado: aceptada
- Fecha: 2026-12-08

## Contexto
El CRM de origen pedía programar `tipos:actualizar` y `audit:verify` con cron o el Programador de
tareas. Muchos hostings compartidos no lo permiten y quien instala Brújula no debería tocar la terminal.

## Decisión
`App\Core\Scheduler\Scheduler` (estilo WP-Cron), registrado en `app/schedule.php`:
- `Application::send()` envía la respuesta completa (`Content-Length`, `Connection: close`,
  `fastcgi_finish_request()` si existe, cierre de sesión) y **después** ejecuta las tareas pendientes.
- Estado en `storage/cache/cron.json` (escritura atómica); exclusión mutua con `flock` no bloqueante
  sobre `storage/cache/cron.lock`. Si otro proceso tiene el bloqueo, no se hace nada.
- Cada tarea tiene intervalo y tiempo de reintento si falla; el error se guarda (clase y mensaje).
- No se ejecuta en la misma petición que completa la instalación ni si `app.cron_web` es `false`.
- `console cron:run [--todas]` y `cron:status` para quien prefiera cron de sistema.

## Consecuencias
- Cero configuración. Las tareas dependen del tráfico: en un CRM sin visitas durante días se ejecutan
  con la siguiente visita (aceptable: tipos de cambio y verificaciones no son urgentes).
- El aviso de auditoría rota solo se muestra si la verificación **encontró** la cadena rota
  (`AuditoriaRotaException`), no ante un fallo de ejecución.
