<?php
declare(strict_types=1);

namespace App\Tests\Security;

use App\Core\Application;
use App\Core\Config;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Router\Router;
use App\Tests\TestCase;

/** En producción (debug = false) los errores no muestran rutas, clases ni mensajes internos. */
final class ErroresTest extends TestCase
{
    private function app(bool $debug, string $storage): Application
    {
        @mkdir($storage . '/logs', 0700, true);
        file_put_contents($storage . '/installed.lock', '{}');
        $app = new Application(APP_ROOT, $storage, new Config(['app' => ['name' => 'CRM test', 'debug' => $debug]]));
        $router = new Router();
        $router->get('/aviso', static function (Request $r): Response {
            $datos = [];
            return Response::html((string) $datos['inexistente']); // aviso de PHP: índice indefinido
        });
        $app->container()->instance(Router::class, $router);
        return $app;
    }

    public function testEnProduccionUnAvisoDaPaginaGenericaSinDetallesYQuedaEnElLog(): void
    {
        $storage = sys_get_temp_dir() . '/crm-err-' . bin2hex(random_bytes(4));
        $app = $this->app(false, $storage);
        $prevDisplay = ini_get('display_errors');
        $app->configureErrorReporting();
        try {
            $this->assertSame('0', ini_get('display_errors'), 'display_errors desactivado');
            $r = $app->handle(Request::create('GET', '/crm/aviso', [], ['SCRIPT_NAME' => '/crm/public/index.php']));
            $this->assertSame(500, $r->status());
            $this->assertTrue(str_contains($r->body(), 'Error interno del servidor.'));
            $this->assertTrue(str_contains($r->body(), 'Referencia'));
            $this->assertStringNotContains('inexistente', $r->body(), 'sin el mensaje interno');
            $this->assertStringNotContains('ErroresTest', $r->body(), 'sin rutas de ficheros');
            $this->assertStringNotContains('ErrorException', $r->body(), 'sin nombres de clase');
            $this->assertTrue(str_contains($r->body(), 'CRM test'), 'título con el nombre de la app');
            $log = implode('', array_map('file_get_contents', glob($storage . '/logs/*') ?: []));
            $this->assertTrue(str_contains($log, 'inexistente'), 'el detalle queda en el log');
        } finally {
            restore_error_handler();
            ini_set('display_errors', (string) $prevDisplay);
            array_map('unlink', glob($storage . '/logs/*') ?: []);
            @unlink($storage . '/installed.lock');
            @rmdir($storage . '/logs');
            @rmdir($storage);
        }
    }
}
