# Tareas programadas

Brújula CRM **no necesita cron**: las tareas se ejecutan solas con el tráfico normal de la aplicación
(«cron web», ADR 0008). Tras enviar cada respuesta al navegador, si alguna tarea está pendiente se ejecuta
en segundo plano en ese mismo proceso; el usuario no espera. Un bloqueo de fichero impide que dos
peticiones las ejecuten a la vez y el estado queda en `storage/cache/cron.json`.

| Tarea | Qué hace | Cada | Si falla, reintenta en |
|---|---|---|---|
| `tipos_cambio` | Descarga los tipos de cambio (BCE / ExchangeRate-API, ADR 0007) y completa las oportunidades sin tipo | 6 h | 1 h |
| `auditoria` | Verifica la cadena de hashes de `audit_logs`; si está rota, avisa en la interfaz a quien tenga `auditoria.ver` | 7 días | 1 día |
| `limpieza` | Borra sesiones caducadas y logos que ya no usa la empresa | 1 día | 1 día |

Consulta del estado: `php console cron:status`. Ejecución manual: `php console cron:run` (solo lo
pendiente) o `php console cron:run --todas`.

## Sitios con muy poco tráfico o servidores propios (opcional)
Si nadie usa el CRM durante días, las tareas esperan a la siguiente visita (no se pierde nada: se
ejecutan entonces). Quien prefiera un cron de sistema puede desactivar el cron web en
`config/app.php` (`'cron_web' => false`) y programar:

```cron
*/15 * * * *  cd /ruta/brujula && php console cron:run >> storage/logs/cron.log 2>&1
```

En Windows (Programador de tareas): programa `php.exe`, argumentos `console cron:run`, iniciar en la
carpeta del CRM.

## Copias de seguridad
Las copias cifradas **no** son automáticas, porque necesitan una frase de paso que el CRM no guarda.
Ver `copias-de-seguridad.md`.
