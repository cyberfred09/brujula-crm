<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\AuditTrail;
use App\Core\Security\Auth;
use App\Domain\User\LoginService;
use App\Http\CrmView;

defined('APP_ENTRY') || exit;

final class AuthController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly LoginService $login,
        private readonly CrmView $view,
        private readonly AuditTrail $audit,
    ) {
    }

    public function showLogin(Request $request): Response
    {
        if ($this->auth->check()) {
            return Response::redirect($request->url('/'));
        }
        return $this->form($request);
    }

    public function login(Request $request): Response
    {
        $username = (string) $request->input('username', '');
        $result = $this->login->attempt($username, (string) $request->input('password', ''), $request->ip(), $request->userAgent());

        if ($result->isThrottled()) {
            $minutes = (int) ceil($result->retryAfter / 60);
            return $this->form($request, $username, "Demasiados intentos fallidos. Vuelve a intentarlo en {$minutes} min.", 429)
                ->withHeader('Retry-After', (string) $result->retryAfter);
        }
        if (!$result->ok || $result->user === null) {
            // Mensaje genérico: no revela si el usuario existe, está desactivado o no tiene rol.
            return $this->form($request, $username, 'Usuario o contraseña incorrectos.', 422);
        }

        $this->auth->login((int) $result->user['id'], (int) $result->user['sesion_version']);
        return Response::redirect($request->url(self::safeNext((string) $request->input('next', ''))));
    }

    public function logout(Request $request): Response
    {
        $userId = $this->auth->id();
        if ($userId !== null) {
            $this->audit->record($userId, 'auth.logout', 'user', (string) $userId, null, $request->ip(), $request->userAgent());
        }
        $this->auth->logout();
        return Response::redirect($request->url('/login') . '?msg=logout');
    }

    private function form(Request $request, string $username = '', ?string $error = null, int $status = 200): Response
    {
        return $this->view->standalone($request, 'auth/login', [
            'username' => $username,
            'error' => $error,
            'next' => self::safeNext((string) ($request->input('next') ?? $request->query('next', ''))),
            'msg' => (string) $request->query('msg', ''),
        ], $status);
    }

    /** Solo rutas internas conocidas: sin esquemas, sin //, sin barras invertidas (anti open redirect). */
    public static function safeNext(string $next): string
    {
        return preg_match('~^/[A-Za-z0-9_\-]+(?:/[A-Za-z0-9_\-]+)*$~', $next) && $next !== '/login' ? $next : '/';
    }
}
