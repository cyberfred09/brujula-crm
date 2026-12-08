<?php
declare(strict_types=1);

namespace App\Tests\Security;

use App\Core\Router\Router;
use App\Domain\User\RbacSeeder;
use App\Http\AuthenticateMiddleware;
use App\Tests\TestCase;

/** Reglas de seguridad de la tabla de rutas (deny by default). */
final class RoutesTest extends TestCase
{
    private function routes(): array
    {
        $router = new Router();
        (require APP_ROOT . '/app/routes.php')($router);
        return $router->routes();
    }

    public function testTodaRutaAutenticadaDeclaraUnPermisoExistente(): void
    {
        foreach ($this->routes() as $route) {
            $auth = in_array(AuthenticateMiddleware::class, $route->getMiddleware(), true);
            $publica = in_array($route->pattern, ['/login', '/logout', '/empresa/logo'], true)
                || str_starts_with($route->pattern, '/install');
            $this->assertTrue($auth || $publica, "ruta {$route->pattern} sin AuthenticateMiddleware y no es pública");
            if ($auth) {
                $perm = $route->getPermission();
                $this->assertTrue($perm !== null, "ruta {$route->pattern} sin ->can(): deny by default");
                $this->assertTrue(isset(RbacSeeder::PERMISSIONS[$perm]), "permiso «{$perm}» de {$route->pattern} no existe en RbacSeeder");
            }
        }
    }

    public function testLasAccionesQueModificanSonPost(): void
    {
        foreach ($this->routes() as $route) {
            if (preg_match('~/(guardar|eliminar|password|proceso)$~', $route->pattern)) {
                $this->assertSame(['POST'], $route->methods, "{$route->pattern} debe ser solo POST");
            }
        }
    }

    public function testLasRedireccionesHeredadasSonSoloInternas(): void
    {
        foreach (['//evil.com', 'https://evil.com', '/\\evil.com', '/login', 'javascript:alert(1)', "/a\r\nb"] as $malo) {
            $this->assertSame('/', \App\Http\Controllers\AuthController::safeNext($malo), "safeNext({$malo})");
        }
        $this->assertSame('/clientes', \App\Http\Controllers\AuthController::safeNext('/clientes'));
        $this->assertSame('/oportunidades/12/editar', \App\Http\Controllers\AuthController::safeNext('/oportunidades/12/editar'));
    }
}
