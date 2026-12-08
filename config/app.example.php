<?php
/**
 * Plantilla de configuración. El Wizard genera config/app.php (permisos 0600).
 */
defined('APP_ENTRY') || exit;

return [
    'name' => 'Brújula CRM',
    'url' => 'http://localhost',
    'debug' => false,
    'timezone' => 'Europe/Madrid',
    'locale' => 'es',
    // Clave simétrica de 32 bytes en base64: App\Core\Security\Crypto::generateKey()
    'key' => '',
    // Directorio de mysqldump/mysql para las copias ('' = en el PATH). XAMPP: 'C:\\xampp\\mysql\\bin'
    'mysql_bin' => '',
    // Tareas automáticas lanzadas por las visitas (sin cron). Pon false si usas un cron real con `php console cron:run`.
    'cron_web' => true,
];
