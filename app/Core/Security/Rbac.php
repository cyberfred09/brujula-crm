<?php
declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Database\Connection;

defined('APP_ENTRY') || exit;

/**
 * Comprobación de permisos `modulo.accion`. Deny by default: sin rol, sin permiso o
 * con el usuario desactivado, no hay acceso. El comodín `*` cubre cualquier permiso.
 */
final class Rbac
{
    public const WILDCARD = '*';

    /** @var array<int, list<string>> */
    private array $cache = [];

    public function __construct(private readonly Connection $db)
    {
    }

    public function can(int $userId, string $permission): bool
    {
        $permissions = $this->permissionsOf($userId);
        return in_array(self::WILDCARD, $permissions, true) || in_array($permission, $permissions, true);
    }

    /** @return list<string> permisos efectivos (vacío si el usuario no está activo) */
    public function permissionsOf(int $userId): array
    {
        return $this->cache[$userId] ??= array_map('strval', array_column($this->db->select(
            'SELECT p.name
               FROM usuarios u
               JOIN role_permissions rp ON rp.role_id = u.role_id
               JOIN permissions p ON p.id = rp.permission_id
              WHERE u.id = ? AND u.activo = 1',
            [$userId]
        ), 'name'));
    }

    public function forget(?int $userId = null): void
    {
        if ($userId === null) {
            $this->cache = [];
        } else {
            unset($this->cache[$userId]);
        }
    }
}
