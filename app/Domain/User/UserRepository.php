<?php
declare(strict_types=1);

namespace App\Domain\User;

use App\Core\Database\Connection;

defined('APP_ENTRY') || exit;

/**
 * Acceso a la tabla `usuarios` (los nombres de columna del CRM se conservan).
 */
final class UserRepository
{
    private const SELECT = 'SELECT u.id, u.username, u.email, u.password_hash, u.nombre_completo, u.telefono,
                                   u.role_id, u.sesion_version, u.activo, u.vendedor_id, u.ultimo_acceso,
                                   u.created_at, u.updated_at, r.name AS role_name, r.slug AS role_slug
                              FROM usuarios u
                              LEFT JOIN roles r ON r.id = u.role_id';

    public function __construct(private readonly Connection $db)
    {
    }

    /** Busca por nombre de usuario o por email (el login acepta ambos). */
    public function findByLogin(string $login): ?array
    {
        $login = trim($login);
        $user = $this->db->selectOne(self::SELECT . ' WHERE u.username = ?', [$login])
            ?? $this->db->selectOne(self::SELECT . ' WHERE u.email = ?', [self::normalizeEmail($login)]);
        return $user === null ? null : self::cast($user);
    }

    public function findById(int $id): ?array
    {
        $user = $this->db->selectOne(self::SELECT . ' WHERE u.id = ?', [$id]);
        return $user === null ? null : self::cast($user);
    }

    public function findActiveById(int $id): ?array
    {
        $user = $this->findById($id);
        return $user !== null && $user['is_active'] ? $user : null;
    }

    /**
     * Listado para la gestión de usuarios. NUNCA incluye password_hash (los datos van al navegador).
     *
     * @return list<array<string, mixed>>
     */
    public function listar(string $buscar = ''): array
    {
        $where = '1=1';
        $params = [];
        if ($buscar !== '') {
            $where = '(u.username LIKE ? OR u.nombre_completo LIKE ? OR u.email LIKE ?)';
            $params = array_fill(0, 3, '%' . $buscar . '%');
        }
        return $this->db->select(
            "SELECT u.id, u.username, u.email, u.nombre_completo, u.telefono, u.role_id, u.activo, u.vendedor_id,
                    u.ultimo_acceso, r.name AS role_name, r.slug AS role_slug, r.description AS role_description,
                    v.nombre AS vendedor_nombre, v.apellidos AS vendedor_apellidos
               FROM usuarios u
               LEFT JOIN roles r ON r.id = u.role_id
               LEFT JOIN vendedores v ON v.id = u.vendedor_id
              WHERE {$where}
              ORDER BY (r.slug = 'full-access') DESC, u.nombre_completo ASC",
            $params
        );
    }

    /** @return list<array<string, mixed>> */
    public function roles(): array
    {
        return $this->db->select('SELECT id, name, slug, description FROM roles ORDER BY id');
    }

    public function updatePasswordHash(int $id, string $hash): void
    {
        $this->db->execute('UPDATE usuarios SET password_hash = ? WHERE id = ?', [$hash, $id]);
    }

    public function touchLastAccess(int $id): void
    {
        $this->db->execute('UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = ?', [$id]);
    }

    public function count(): int
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM usuarios');
    }

    /** Usuarios activos con el rol de acceso total. */
    public function countActiveFullAccess(?int $excludingId = null): int
    {
        return (int) $this->db->scalar(
            'SELECT COUNT(*) FROM usuarios u JOIN roles r ON r.id = u.role_id
              WHERE u.activo = 1 AND r.slug = ? AND (? IS NULL OR u.id <> ?)',
            [RbacSeeder::FULL_ACCESS, $excludingId, $excludingId]
        );
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    public static function displayName(array $user): string
    {
        $name = trim((string) ($user['nombre_completo'] ?? ''));
        return $name !== '' ? $name : (string) ($user['username'] ?? '');
    }

    /** Tipos homogéneos sea cual sea el driver (MySQL devuelve 0/1 para los booleanos). */
    private static function cast(array $user): array
    {
        $user['id'] = (int) $user['id'];
        $user['role_id'] = $user['role_id'] === null ? null : (int) $user['role_id'];
        $user['sesion_version'] = (int) $user['sesion_version'];
        $user['vendedor_id'] = $user['vendedor_id'] === null ? null : (int) $user['vendedor_id'];
        $user['is_active'] = (bool) $user['activo'];
        return $user;
    }
}
