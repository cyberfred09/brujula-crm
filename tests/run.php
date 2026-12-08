<?php
/**
 * Brújula CRM - Ejecutor de tests nativo (sin dependencias).
 *
 * Uso: php tests/run.php [filtro]
 *
 * Suites: Unit y Security siempre; Integration si hay BD de pruebas
 * (variables APP_TEST_DB_* o tests/database.local.php). Ver tests/TestDatabase.php.
 */
declare(strict_types=1);

PHP_SAPI === 'cli' || exit(1);

define('APP_ENTRY', true);
define('APP_ROOT', dirname(__DIR__));

require APP_ROOT . '/app/bootstrap.php';
require __DIR__ . '/TestCase.php';
require __DIR__ . '/TestDatabase.php';
require __DIR__ . '/CatalogosDePrueba.php';
require __DIR__ . '/HttpTestCase.php';
require __DIR__ . '/FakeTiposCambio.php';

// Cualquier aviso de PHP (variable indefinida, índice inexistente...) hace fallar el test.
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$filter = $argv[1] ?? '';
$passed = $failed = $assertions = 0;
$failures = [];

$suites = ['Unit', 'Security'];
if (App\Tests\TestDatabase::available()) {
    $suites[] = 'Integration';
}

$files = [];
foreach ($suites as $suite) {
    foreach (glob(__DIR__ . "/{$suite}/*Test.php") ?: [] as $file) {
        $files[$file] = "App\\Tests\\{$suite}\\" . basename($file, '.php');
    }
}

foreach ($files as $file => $class) {
    require_once $file;
    foreach (get_class_methods($class) as $method) {
        if (!str_starts_with($method, 'test') || ($filter !== '' && !str_contains("{$class}::{$method}", $filter))) {
            continue;
        }
        $test = new $class();
        try {
            $test->{$method}();
            $passed++;
            echo "\e[32m✔\e[0m";
        } catch (Throwable $e) {
            $failed++;
            $failures[] = sprintf("%s::%s\n    %s: %s\n    %s:%d", basename($file, '.php'), $method, $e::class, $e->getMessage(), $e->getFile(), $e->getLine());
            echo "\e[31m✘\e[0m";
        }
        $assertions += $test->assertions;
    }
}

echo "\n\n";
foreach ($failures as $failure) {
    echo "\e[31mFALLO\e[0m {$failure}\n\n";
}
printf("Suites: %s\n", implode(', ', $suites));
printf("Tests: %d  ·  Correctos: %d  ·  Fallidos: %d  ·  Aserciones: %d\n", $passed + $failed, $passed, $failed, $assertions);
exit($failed > 0 ? 1 : 0);
