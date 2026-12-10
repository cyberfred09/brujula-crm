<?php
declare(strict_types=1);

namespace App\Domain\User;

use App\Core\Database\Connection;
use App\Core\Security\AuditTrail;
use App\Core\Security\RateLimiter;

defined('APP_ENTRY') || exit;

/**
 * Restablece la contraseña de un usuario desde el servidor (`php console user:password`), para cuando
 * nadie puede entrar (p. ej. el único administrador la olvidó). Mismas reglas que en la aplicación,
 * cierra sus sesiones, levanta el bloqueo por intentos fallidos de esa cuenta y queda auditado
 * (`usuario.password_reset`, sin actor: lo hizo quien tiene acceso al servidor).
 */
final class RestablecerPassword
{
    /** Alfabeto sin caracteres confundibles (0/O, 1/l/I). */
    private const ALFABETO = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';

    public function __construct(
        private readonly Connection $db,
        private readonly UserService $usuarios,
        private readonly AuditTrail $audit,
        private readonly RateLimiter $limiter,
    ) {
    }

    /**
     * @return array{id: int, username: string, activo: bool}
     * @throws UserException no_existe, pass_corta, pass_usuario, pass_distinta
     */
    public function ejecutar(string $login, string $password, string $confirmacion): array
    {
        $u = $this->db->selectOne('SELECT id, username, activo FROM usuarios WHERE username = ? OR email = ? ORDER BY username = ? DESC LIMIT 1',
            [$login, $login, $login]) ?? throw new UserException('no_existe');
        $id = (int) $u['id'];
        $this->usuarios->cambiarPassword($id, $password, $confirmacion);
        $this->limiter->clear('login:user:' . $id);
        $this->audit->record(null, 'usuario.password_reset', 'usuario', (string) $id,
            ['username' => $u['username'], 'via' => 'consola'], 'cli', 'php console user:password');
        return ['id' => $id, 'username' => (string) $u['username'], 'activo' => (int) $u['activo'] === 1];
    }

    public static function generar(int $largo = 20): string
    {
        $p = '';
        for ($i = 0; $i < $largo; $i++) {
            $p .= self::ALFABETO[random_int(0, strlen(self::ALFABETO) - 1)];
        }
        return $p;
    }

    public static function mensaje(UserException $e): string
    {
        return match ($e->codigo) {
            'no_existe' => 'No existe ningún usuario con ese nombre de usuario o email.',
            'pass_corta' => 'La contraseña debe tener al menos ' . UserService::MIN_PASSWORD . ' caracteres.',
            'pass_usuario' => 'La contraseña no puede contener el nombre de usuario.',
            'pass_distinta' => 'Las dos contraseñas no coinciden.',
            default => 'No se pudo cambiar la contraseña (' . $e->codigo . ').',
        };
    }
}
