<?php
declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Container;
use App\Core\Http\HttpException;
use App\Core\Http\MiddlewareInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Router\Route;
use App\Core\Security\Auth;
use App\Core\Security\Rbac;

defined('APP_ENTRY') || exit;

/**
 * Aplica el permiso declarado en la ruta con ->can('permiso').
 * Rbac (y por tanto la BD) solo se resuelve si la ruta exige permiso.
 */
final class RbacMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly Auth $auth,
        private readonly Container $container,
    ) {
    }

    public function process(Request $request, callable $next): Response
    {
        $route = $request->attribute('_route');
        $permission = $route instanceof Route ? $route->getPermission() : null;
        if ($permission === null) {
            return $next($request);
        }

        $userId = $this->auth->id();
        if ($userId === null) {
            throw new HttpException(401);
        }
        if (!$this->container->get(Rbac::class)->can($userId, $permission)) {
            throw new HttpException(403);
        }
        return $next($request);
    }
}
