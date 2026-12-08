<?php
declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Application;
use App\Core\Http\MiddlewareInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\Session;

defined('APP_ENTRY') || exit;

/**
 * Arranca la sesión con la cookie limitada a la carpeta de instalación
 * (p. ej. /miapp/), aislada de otras aplicaciones del mismo dominio.
 */
final class StartSessionMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly Session $session,
        private readonly Application $app,
    ) {
    }

    public function process(Request $request, callable $next): Response
    {
        $this->session->configure(
            $request->isSecure(),
            $this->app->storage() . '/sessions',
            $request->basePath() . '/',
            $request->cookie(Session::COOKIE_NAME) !== null
        );
        return $next($request);
    }
}
