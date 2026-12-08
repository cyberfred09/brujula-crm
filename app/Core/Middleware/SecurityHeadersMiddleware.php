<?php
declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Http\MiddlewareInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;

defined('APP_ENTRY') || exit;

/**
 * Cabeceras de seguridad centralizadas y CSP basada en nonce por petición.
 * Las plantillas usan $request->attribute('csp_nonce') en sus <script>/<style>.
 */
final class SecurityHeadersMiddleware implements MiddlewareInterface
{
    public const NONCE_ATTRIBUTE = 'csp_nonce';

    public function process(Request $request, callable $next): Response
    {
        $nonce = base64_encode(random_bytes(18));
        $response = $next($request->withAttribute(self::NONCE_ATTRIBUTE, $nonce));

        $headers = [
            'Content-Security-Policy' => implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}'",
                "style-src 'self' 'nonce-{$nonce}'",
                // Excepción v1 (ADR 0003): atributos style="" heredados de las vistas del CRM.
                // No afecta a <style> ni a scripts, que siguen exigiendo 'self' o nonce.
                "style-src-attr 'unsafe-inline'",
                "img-src 'self' data:",
                "font-src 'self'",
                "connect-src 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'none'",
            ]),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), payment=(), usb=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];
        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            if ($response->header($name) === null) {
                $response = $response->withHeader($name, $value);
            }
        }
        return $response;
    }
}
