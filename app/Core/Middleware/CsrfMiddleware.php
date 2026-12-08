<?php
declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Http\HttpException;
use App\Core\Http\MiddlewareInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\Csrf;

defined('APP_ENTRY') || exit;

/**
 * Exige token CSRF válido en todo método que modifica estado.
 * Acepta el campo de formulario "_csrf" o la cabecera X-CSRF-Token (fetch/XHR).
 */
final class CsrfMiddleware implements MiddlewareInterface
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function __construct(private readonly Csrf $csrf)
    {
    }

    public function process(Request $request, callable $next): Response
    {
        if (!in_array($request->method(), self::SAFE_METHODS, true)) {
            $candidate = $request->input(Csrf::FIELD) ?? $request->header(Csrf::HEADER);
            if (!$this->csrf->validate($candidate)) {
                throw new HttpException(403, 'El formulario ha caducado o no es válido. Recarga la página e inténtalo de nuevo.');
            }
        }
        return $next($request);
    }
}
