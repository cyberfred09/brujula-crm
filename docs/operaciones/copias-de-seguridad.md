# Copias de seguridad

Copias **cifradas** (AES-256-GCM, clave derivada de una frase de paso con PBKDF2) de la base de datos,
con `mysqldump`. Implementación: `app/Core/Database/Backup.php`. Probado por `tests/Integration/BackupTest.php`.

## Requisitos
- `mysqldump` y `mysql` accesibles: en el PATH o en `config/app.php` → `'mysql_bin' => 'C:\\xampp\\mysql\\bin'`.
- Extensión PHP `openssl`.
- Una **frase de paso** de al menos 16 caracteres, guardada fuera del servidor (gestor de contraseñas).
  Sin ella, las copias no se pueden abrir. No se guarda en ningún sitio del CRM.

La frase se pasa por la variable de entorno `CRM_BACKUP_CLAVE`, nunca como argumento (quedaría en el
historial de la consola).

## Crear una copia
```bash
# Linux
CRM_BACKUP_CLAVE='…' php console backup:crear --salida=/ruta/fuera/del/webroot
```
```powershell
# Windows (PowerShell)
$env:CRM_BACKUP_CLAVE = '…'; php console backup:crear --salida=C:\backups\brujula; Remove-Item Env:CRM_BACKUP_CLAVE
```
Sin `--salida` se guarda en `storage/backups/` (no servido por la web). Queda un evento `system.backup` en la
auditoría con el SHA-256 del fichero.

## Comprobar una copia
```bash
CRM_BACKUP_CLAVE='…' php console backup:verificar --fichero=crm_20261206_170000.crmbk
```
Falla si la frase es incorrecta o el fichero se ha alterado (GCM autentica el contenido).

## Restaurar
Siempre en una base de datos **vacía** (la herramienta se niega a escribir sobre una con tablas):
```bash
CRM_BACKUP_CLAVE='…' php console backup:restaurar --fichero=… --bd=brujula_restaurada --confirmar
php console audit:verify    # tras apuntar config/database.php a la BD restaurada
```
El usuario de `config/database.php` necesita privilegios sobre la BD destino. Para una restauración
de prueba, usa una BD temporal y bórrala después.

Al comparar con la BD original, `audit_logs` tendrá un evento más en el original: `backup:crear` registra
su evento `system.backup` después de hacer el volcado. Es lo esperado.

## Política recomendada
- **Frecuencia:** diaria (Programador de tareas de Windows o `cron`), y siempre antes de `migrate` o de actualizar.
- **Retención:** 7 diarias + 4 semanales + 12 mensuales.
- **Fuera del servidor:** copiar los `.crmbk` a otro equipo o almacenamiento (van cifrados).
- **Restauración de prueba:** al cerrar cada hito y al menos una vez al trimestre (definición de hecho).
- **Nunca** dejar copias dentro de `htdocs` ni de ningún directorio servido por la web.

## Registro de pruebas de restauración
| Fecha | Origen | Resultado |
|---|---|---|
| — | (ninguna todavía en Brújula CRM) | — |
