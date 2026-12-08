<?php
declare(strict_types=1);

namespace App\Http;

use App\Core\Database\EstadoEsquema;
use App\Core\Http\HttpException;
use App\Core\Http\MiddlewareInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\Rbac;

defined('APP_ENTRY') || exit;

/**
 * Tras subir una versión nueva con migraciones pendientes, nadie trabaja sobre un esquema a medias:
 * - quien puede actualizar (ajustes.gestionar) va a /actualizar;
 * - el resto ve «en mantenimiento» (503) hasta que el administrador actualice.
 * Va detrás de AuthenticateMiddleware: el login funciona siempre (sus tablas existen desde la 0001).
 */
final class ActualizacionMiddleware implements MiddlewareInterface
{
    public const RUTA = '/actualizar';
    public const PERMISO = 'ajustes.gestionar';

    public function __construct(
        private readonly EstadoEsquema $esquema,
        private readonly Rbac $rbac,
        private readonly CrmView $view,
    ) {
    }

    public function process(Request $request, callable $next): Response
    {
        if ($this->esquema->alDia() || $request->path() === self::RUTA) {
            return $next($request);
        }
        $user = (array) $request->attribute(AuthenticateMiddleware::USER_ATTRIBUTE);
        $puede = $this->rbac->can((int) ($user['id'] ?? 0), self::PERMISO);
        if ($request->wantsJson() || $request->method() !== 'GET') {
            throw new HttpException(503, 'El CRM se está actualizando. Vuelve a intentarlo en unos minutos.');
        }
        if ($puede) {
            return Response::redirect($request->url(self::RUTA));
        }
        return $this->view->standalone($request, 'sistema/mantenimiento', [], 503)->withHeader('Retry-After', '300');
    }
}
