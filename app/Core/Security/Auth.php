<?php
declare(strict_types=1);

namespace App\Core\Security;

defined('APP_ENTRY') || exit;

/**
 * Estado de autenticación del usuario actual (basado en sesión).
 * La verificación de credenciales vive en el dominio User.
 */
final class Auth
{
    private const SESSION_KEY = '_auth_user_id';
    private const VERSION_KEY = '_auth_version';

    public function __construct(
        private readonly Session $session,
        private readonly Csrf $csrf,
    ) {
    }

    public function id(): ?int
    {
        $id = $this->session->get(self::SESSION_KEY);
        return is_int($id) ? $id : null;
    }

    public function check(): bool
    {
        return $this->id() !== null;
    }

    /** Versión de sesión del usuario al iniciar sesión (ver usuarios.sesion_version). */
    public function version(): int
    {
        return (int) $this->session->get(self::VERSION_KEY, 0);
    }

    /** Inicia sesión: regenera el id de sesión (anti session fixation) y rota el token CSRF. */
    public function login(int $userId, int $version = 0): void
    {
        $this->session->regenerate();
        $this->session->set(self::SESSION_KEY, $userId);
        $this->session->set(self::VERSION_KEY, $version);
        $this->csrf->rotate();
    }

    public function logout(): void
    {
        $this->session->destroy();
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_ARGON2ID);
    }

    public static function verifyPassword(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }
}
