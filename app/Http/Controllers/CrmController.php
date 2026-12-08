<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Http\AuthenticateMiddleware;
use App\Http\CrmView;

defined('APP_ENTRY') || exit;

/**
 * Utilidades comunes de los controladores del CRM.
 *
 * La autorización por ruta la hace RbacMiddleware (->can() en routes.php). Aquí solo se
 * añaden comprobaciones finas (propiedad del recurso, permisos condicionales).
 */
abstract class CrmController
{
    public function __construct(
        protected readonly CrmView $view,
        protected readonly AuditTrail $audit,
        protected readonly Rbac $rbac,
    ) {
    }

    /** @return array<string, mixed> */
    protected function user(Request $request): array
    {
        return (array) $request->attribute(AuthenticateMiddleware::USER_ATTRIBUTE);
    }

    /** Nombre de usuario para el historial de oportunidades. */
    protected function usuario(Request $request): string
    {
        return (string) ($this->user($request)['username'] ?? 'sistema');
    }

    protected function userId(Request $request): int
    {
        return (int) $this->user($request)['id'];
    }

    protected function can(Request $request, string $permission): bool
    {
        return $this->rbac->can($this->userId($request), $permission);
    }

    protected function requirePermission(Request $request, string $permission): void
    {
        if (!$this->can($request, $permission)) {
            throw new HttpException(403);
        }
    }

    /** @param array<string, mixed>|null $diff */
    protected function audit(Request $request, string $action, string $entityType, int|string $entityId, ?array $diff = null): void
    {
        $this->audit->record($this->userId($request), $action, $entityType, (string) $entityId, $diff, $request->ip(), $request->userAgent());
    }

    /** Redirección interna con parámetros de mensaje (?ok=... / ?err=...). @param array<string, scalar> $query */
    protected function redirect(Request $request, string $path, array $query = []): Response
    {
        return Response::redirect($request->url($path) . ($query !== [] ? '?' . http_build_query($query) : ''), 303);
    }

    // ---------------------------------------------------------------- Entrada

    protected function id(Request $request, string $name = 'id'): int
    {
        $value = $request->attribute($name);
        if (!is_string($value) || !ctype_digit($value) || (int) $value < 1) {
            throw new HttpException(404);
        }
        return (int) $value;
    }

    /** Texto recortado; null si está vacío. Lanza 422 si supera $max. */
    protected static function text(Request $request, string $name, int $max = 255): ?string
    {
        $value = $request->input($name);
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (mb_strlen($value) > $max) {
            throw new HttpException(422, "El campo «{$name}» supera {$max} caracteres.");
        }
        return $value;
    }

    protected static function intOrNull(Request $request, string $name): ?int
    {
        $value = $request->input($name);
        if (is_string($value) && ctype_digit($value) && (int) $value > 0) {
            return (int) $value;
        }
        return null;
    }

    protected static function decimalOrNull(Request $request, string $name): ?string
    {
        $value = $request->input($name);
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $value = str_replace([' ', '€'], '', trim($value));
        if (str_contains($value, ',')) {
            // Formato español: «1.234,50» → punto de miles y coma decimal.
            $value = str_replace(['.', ','], ['', '.'], $value);
        }
        if (!preg_match('/^-?\d{1,13}(\.\d{1,2})?$/', $value)) {
            throw new HttpException(422, "El importe «{$name}» no es válido.");
        }
        return $value;
    }

    protected static function dateOrNull(Request $request, string $name): ?string
    {
        $value = $request->input($name);
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($value));
        if ($d === false || $d->format('Y-m-d') !== trim($value)) {
            throw new HttpException(422, "La fecha «{$name}» no es válida.");
        }
        return $d->format('Y-m-d');
    }

    protected static function emailOrNull(Request $request, string $name): ?string
    {
        $value = self::text($request, $name, 255);
        if ($value !== null && filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            throw new HttpException(422, "El email «{$value}» no es válido.");
        }
        return $value === null ? null : mb_strtolower($value);
    }

    protected static function flag(Request $request, string $name): int
    {
        return $request->input($name) !== null ? 1 : 0;
    }

    /**
     * Diferencias entre dos registros para la auditoría (solo los campos indicados).
     *
     * @param array<string, mixed>|null $before
     * @param array<string, mixed> $after
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    protected static function diff(?array $before, array $after): array
    {
        $diff = [];
        foreach ($after as $key => $value) {
            $old = $before[$key] ?? null;
            if ((string) $old !== (string) $value) {
                $diff[$key] = [$old, $value];
            }
        }
        return $diff;
    }
}
