<?php
declare(strict_types=1);

namespace App\Domain\User;

use App\Core\Security\AuditTrail;
use App\Core\Security\RateLimiter;

defined('APP_ENTRY') || exit;

/**
 * Autenticación con usuario o email + contraseña.
 *
 * - Throttling por cuenta (5) y por IP (30) en ventanas de 15 minutos.
 * - Tiempo constante: si el usuario no existe se verifica contra un hash ficticio.
 * - Mensaje genérico (lo decide el controlador): no revela si el usuario existe o está inactivo.
 * - Rehash transparente a Argon2id (las cuentas heredadas usan bcrypt).
 * - Todo intento queda en la auditoría.
 */
final class LoginService
{
    public const MAX_ATTEMPTS_PER_ACCOUNT = 5;
    public const MAX_ATTEMPTS_PER_IP = 30;
    public const DECAY_SECONDS = 900;

    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$RHJ2YmNQY1p2RUlVUUFZUw$vEcFAlMXQpS/VivtpSTcMAsnmCNVNtF9BaotJQtVEkk';

    public function __construct(
        private readonly UserRepository $users,
        private readonly RateLimiter $limiter,
        private readonly AuditTrail $audit,
    ) {
    }

    public function attempt(string $login, string $password, string $ip, string $userAgent): LoginResult
    {
        $login = mb_strtolower(trim($login));
        $user = $login !== '' && strlen($login) <= 255 ? $this->users->findByLogin($login) : null;
        // Un contador por CUENTA (sea cual sea el identificador usado: usuario o email).
        $accountKey = $user !== null ? 'login:user:' . $user['id'] : 'login:account:' . $login;
        $ipKey = 'login:ip:' . $ip;
        // En la auditoría (inmutable) nunca se guarda texto que no sea un usuario existente:
        // podría ser una contraseña escrita por error en el campo de usuario.
        $loginAuditado = $user !== null ? (string) $user['username'] : 'sha256:' . substr(hash('sha256', $login), 0, 16);

        if ($this->limiter->tooManyAttempts($accountKey, self::MAX_ATTEMPTS_PER_ACCOUNT)
            || $this->limiter->tooManyAttempts($ipKey, self::MAX_ATTEMPTS_PER_IP)) {
            $this->audit->record(null, 'auth.throttled', 'user', $user !== null ? (string) $user['id'] : '-', ['login' => $loginAuditado], $ip, $userAgent);
            return LoginResult::throttled(max($this->limiter->availableIn($accountKey), $this->limiter->availableIn($ipKey)));
        }

        $passwordOk = password_verify($password, $user['password_hash'] ?? self::DUMMY_HASH);

        if ($user === null || !$passwordOk || !$user['is_active'] || $user['role_id'] === null) {
            $this->limiter->hit($accountKey, self::DECAY_SECONDS);
            $this->limiter->hit($ipKey, self::DECAY_SECONDS);
            $this->audit->record(null, 'auth.login_failed', 'user', $user !== null ? (string) $user['id'] : '-', [
                'login' => $loginAuditado,
                'reason' => match (true) {
                    $user === null => 'unknown_user',
                    !$passwordOk => 'bad_password',
                    !$user['is_active'] => 'inactive_user',
                    default => 'no_role',
                },
            ], $ip, $userAgent);
            return LoginResult::failed();
        }

        $this->limiter->clear($accountKey);
        if (password_needs_rehash($user['password_hash'], PASSWORD_ARGON2ID)) {
            $this->users->updatePasswordHash($user['id'], password_hash($password, PASSWORD_ARGON2ID));
        }
        $this->users->touchLastAccess($user['id']);
        $this->audit->record($user['id'], 'auth.login', 'user', (string) $user['id'], null, $ip, $userAgent);

        return LoginResult::success($user);
    }
}
