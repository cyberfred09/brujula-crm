<?php
/**
 * Brújula CRM - Bootstrap: constantes base y autoloader PSR-4.
 */
declare(strict_types=1);

defined('APP_ENTRY') || exit;
defined('APP_ROOT') || define('APP_ROOT', dirname(__DIR__));

require __DIR__ . '/Core/Autoloader.php';

$appLoader = new App\Core\Autoloader();
$appLoader->addNamespace('App', __DIR__);
$appLoader->addNamespace('App\\Installer', APP_ROOT . '/installer/src');
$appLoader->addNamespace('Modules', APP_ROOT . '/modules');
$appLoader->register();
unset($appLoader);
