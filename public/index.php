<?php
/**
 * Brújula CRM - Front Controller (único punto de entrada servido).
 */
declare(strict_types=1);

if (PHP_VERSION_ID < 80200) {
    http_response_code(500);
    exit('Se requiere PHP 8.2 o superior.');
}

define('APP_ENTRY', true);
define('APP_ROOT', dirname(__DIR__));

require APP_ROOT . '/app/bootstrap.php';

$app = new App\Core\Application(APP_ROOT);
$app->configureErrorReporting();
$app->send($app->handle(App\Core\Http\Request::fromGlobals()));
