<?php
declare(strict_types=1);

namespace App\Core\Http;

defined('APP_ENTRY') || exit;

/**
 * Error HTTP controlado: su mensaje es seguro para mostrarse al usuario.
 */
final class HttpException extends \RuntimeException
{
    /** @param array<string, string> $headers */
    public function __construct(
        private readonly int $status,
        string $message = '',
        private readonly array $headers = [],
    ) {
        parent::__construct($message !== '' ? $message : self::defaultMessage($status), $status);
    }

    public function status(): int
    {
        return $this->status;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    private static function defaultMessage(int $status): string
    {
        return match ($status) {
            400 => 'Petición incorrecta',
            401 => 'Autenticación requerida',
            403 => 'Acceso denegado',
            404 => 'Página no encontrada',
            405 => 'Método no permitido',
            429 => 'Demasiadas peticiones',
            503 => 'Servicio no disponible',
            default => 'Error',
        };
    }
}
