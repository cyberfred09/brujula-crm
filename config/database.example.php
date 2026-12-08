<?php
/**
 * Plantilla de conexión. El Wizard genera config/database.php (permisos 0600).
 * Usuario con privilegios SOLO sobre su base de datos: ver database/crear_usuario_app.sql.
 */
defined('APP_ENTRY') || exit;

return [
    'driver' => 'mysql',
    'host' => '127.0.0.1',
    'port' => 3306,
    'database' => 'brujula',
    'username' => 'brujula_app',
    'password' => '',
];
