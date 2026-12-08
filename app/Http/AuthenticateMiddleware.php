<?php
declare(strict_types=1);

namespace App\Http;

use App\Core\Database\Connection;
use App\Core\Http\HttpException;
use App\Core\Http\MiddlewareInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\Auth;
use App\Domain\User\UserRepository;

defined('APP_ENTRY') || exit;

/**
 * Exige sesión iniciada con un usuario activo, con rol y con la sesión vigente.
 *
 * - Si el usuario se desactivó o cambió de rol (usuarios.sesion_version), la sesión se cierra.
 * - Fija @crm_usuario en la conexión: los triggers del historial registran quién hizo el cambio.
 */
final class AuthenticateMiddleware implements MiddlewareInterface
{
    public const USER_ATTRIBUTE = 'user';

    public function __construct(
        private readonly Auth $auth,
        private readonly UserRepository $users,
        private readonly Connection $db,
    ) {
    }

    public function process(Request $request, callable $next): Response
    {
        $id = $this->auth->id();
        $user = $id !== null ? $this->users->findActiveById($id) : null;

        $valid = $user !== null && $user['role_id'] !== null && $user['sesion_version'] === $this->auth->version();
        if (!$valid) {
            if ($id !== null) {
                $this->auth->logout();
            }
            if ($request->wantsJson() || $request->method() !== 'GET') {
                throw new HttpException(401, 'La sesión ha caducado. Vuelve a iniciar sesión.');
            }
            $next = $request->path() === '/' ? '' : '?next=' . rawurlencode($request->path());
            return Response::redirect($request->url('/login') . $next . ($id !== null ? ($next === '' ? '?' : '&') . 'msg=expirada' : ''));
        }

        $this->db->execute('SET @crm_usuario = ?, @crm_nota = NULL', [(string) $user['username']]);
        return $next($request->withAttribute(self::USER_ATTRIBUTE, $user));
    }
}
