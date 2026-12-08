<?php
declare(strict_types=1);

namespace App\Domain\User;

use App\Core\Database\Connection;
use App\Core\Security\Auth;

defined('APP_ENTRY') || exit;

/**
 * Gestión de usuarios con las protecciones del estándar (04-identidad-rbac-auditoria):
 *
 * - Nadie se desactiva a sí mismo ni se quita el acceso total.
 * - Siempre queda al menos un usuario activo con acceso total (comprobado en la transacción,
 *   con bloqueo de filas para que dos cambios simultáneos no dejen el sistema sin administrador).
 * - Cambiar rol, estado o contraseña invalida las sesiones del afectado (sesion_version + 1).
 * - Contraseñas: mínimo 12 caracteres, sin contener el usuario; hash Argon2id.
 *
 * Los errores de negocio se lanzan como UserException con un código corto (dup_user, last_admin...).
 */
final class UserService
{
    public const MIN_PASSWORD = 12;

    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * Crea o actualiza. Devuelve [id, diff para auditoría].
     *
     * @param array{username: string, email: string, nombre_completo: string, telefono: ?string, role_id: int, activo: int, vendedor_id: ?int} $data
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function guardar(?int $id, array $data, ?string $password, int $actorId): array
    {
        $data['username'] = trim($data['username']);
        $data['email'] = UserRepository::normalizeEmail($data['email']);
        if (!preg_match('/^[A-Za-z0-9._\-]{3,50}$/', $data['username'])) {
            throw new UserException('username_invalido');
        }
        if (filter_var($data['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw new UserException('email_invalido');
        }
        if ($data['nombre_completo'] === '') {
            throw new UserException('campos');
        }
        if ($id === null || $password !== null) {
            self::validarPassword((string) $password, $data['username']);
        }

        return $this->db->transaction(function (Connection $db) use ($id, $data, $password, $actorId): array {
            if ((int) $db->scalar('SELECT COUNT(*) FROM roles WHERE id = ?', [$data['role_id']]) === 0) {
                throw new UserException('rol_invalido');
            }
            if ($data['vendedor_id'] !== null && (int) $db->scalar('SELECT COUNT(*) FROM vendedores WHERE id = ?', [$data['vendedor_id']]) === 0) {
                $data['vendedor_id'] = null;
            }
            if ((int) $db->scalar('SELECT COUNT(*) FROM usuarios WHERE username = ? AND (? IS NULL OR id <> ?)', [$data['username'], $id, $id]) > 0) {
                throw new UserException('dup_user');
            }
            if ((int) $db->scalar('SELECT COUNT(*) FROM usuarios WHERE email = ? AND (? IS NULL OR id <> ?)', [$data['email'], $id, $id]) > 0) {
                throw new UserException('dup_email');
            }

            if ($id === null) {
                $newId = (int) $db->insert('usuarios', $data + ['password_hash' => Auth::hashPassword((string) $password)]);
                return [$newId, $data];
            }

            $antes = $db->selectOne(
                'SELECT u.username, u.email, u.nombre_completo, u.telefono, u.role_id, u.activo, u.vendedor_id
                   FROM usuarios u WHERE u.id = ? FOR UPDATE',
                [$id]
            ) ?? throw new UserException('no_existe');

            $full = $this->fullAccessRoleId($db);
            $perdiaTotal = (int) $antes['role_id'] === $full && ((int) $data['role_id'] !== $full || $data['activo'] === 0);
            if ($id === $actorId && $data['activo'] === 0) {
                throw new UserException('self_disable');
            }
            if ($id === $actorId && $perdiaTotal) {
                throw new UserException('self_role');
            }
            if ($perdiaTotal && (int) $antes['activo'] === 1 && $this->otrosAdminsActivos($db, $id) === 0) {
                throw new UserException('last_admin');
            }

            $invalidar = (int) $antes['role_id'] !== (int) $data['role_id'] || (int) $antes['activo'] !== $data['activo'] || $password !== null;
            $sets = $data;
            if ($password !== null) {
                $sets['password_hash'] = Auth::hashPassword($password);
            }
            $cols = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($sets)));
            $db->execute("UPDATE usuarios SET {$cols}" . ($invalidar ? ', sesion_version = sesion_version + 1' : '') . ' WHERE id = ?', [...array_values($sets), $id]);

            $diff = [];
            foreach ($data as $k => $v) {
                if ((string) ($antes[$k] ?? '') !== (string) $v) {
                    $diff[$k] = [$antes[$k], $v];
                }
            }
            if ($password !== null) {
                $diff['password'] = 'cambiada';
            }
            return [$id, $diff];
        });
    }

    public function cambiarPassword(int $id, string $password, string $confirmacion): void
    {
        $username = (string) ($this->db->scalar('SELECT username FROM usuarios WHERE id = ?', [$id]) ?? throw new UserException('no_existe'));
        if (!hash_equals($password, $confirmacion)) {
            throw new UserException('pass_distinta');
        }
        self::validarPassword($password, $username);
        $this->db->execute(
            'UPDATE usuarios SET password_hash = ?, sesion_version = sesion_version + 1 WHERE id = ?',
            [Auth::hashPassword($password), $id]
        );
    }

    /** @return array<string, mixed> datos del usuario eliminado (para la auditoría) */
    public function eliminar(int $id, int $actorId): array
    {
        if ($id === $actorId) {
            throw new UserException('self_delete');
        }
        return $this->db->transaction(function (Connection $db) use ($id): array {
            $u = $db->selectOne('SELECT id, username, role_id, activo FROM usuarios WHERE id = ? FOR UPDATE', [$id])
                ?? throw new UserException('no_existe');
            if ((int) $u['role_id'] === $this->fullAccessRoleId($db) && (int) $u['activo'] === 1 && $this->otrosAdminsActivos($db, $id) === 0) {
                throw new UserException('last_admin');
            }
            $db->execute('DELETE FROM usuarios WHERE id = ?', [$id]);
            return ['username' => $u['username']];
        });
    }

    public static function validarPassword(string $password, string $username): void
    {
        if (mb_strlen($password) < self::MIN_PASSWORD || strlen($password) > 1024) {
            throw new UserException('pass_corta');
        }
        if (strlen($username) >= 4 && stripos($password, $username) !== false) {
            throw new UserException('pass_usuario');
        }
    }

    private function fullAccessRoleId(Connection $db): int
    {
        return (int) $db->scalar('SELECT id FROM roles WHERE slug = ?', [RbacSeeder::FULL_ACCESS]);
    }

    /** Administradores activos distintos de $id, bloqueando sus filas hasta el COMMIT. */
    private function otrosAdminsActivos(Connection $db, int $id): int
    {
        return count($db->select(
            'SELECT u.id FROM usuarios u JOIN roles r ON r.id = u.role_id
              WHERE r.slug = ? AND u.activo = 1 AND u.id <> ? FOR UPDATE',
            [RbacSeeder::FULL_ACCESS, $id]
        ));
    }
}
