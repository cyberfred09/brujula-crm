<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Domain\Crm\VendedorRepository;
use App\Domain\User\UserException;
use App\Domain\User\UserRepository;
use App\Domain\User\UserService;
use App\Http\CrmView;

defined('APP_ENTRY') || exit;

/** Usuarios y roles. Permiso de todas las rutas: usuarios.gestionar. */
final class UsuarioController extends CrmController
{
    public const ERRORES = [
        'dup_user' => 'Ese nombre de usuario ya existe.',
        'dup_email' => 'Ese email ya está registrado.',
        'username_invalido' => 'Usuario no válido: 3-50 caracteres (letras, números, punto, guion y guion bajo).',
        'email_invalido' => 'El email no es válido.',
        'campos' => 'Completa los campos obligatorios.',
        'rol_invalido' => 'El rol indicado no existe.',
        'pass_corta' => 'La contraseña debe tener al menos 12 caracteres.',
        'pass_usuario' => 'La contraseña no puede contener el nombre de usuario.',
        'pass_distinta' => 'Las contraseñas no coinciden.',
        'self_delete' => 'No puedes eliminar tu propia cuenta.',
        'self_disable' => 'No puedes desactivar tu propia cuenta.',
        'self_role' => 'No puedes quitarte a ti mismo el rol de Administrador.',
        'last_admin' => 'Debe quedar al menos un Administrador activo.',
        'no_existe' => 'El usuario no existe.',
    ];

    public function __construct(
        CrmView $view,
        AuditTrail $audit,
        Rbac $rbac,
        private readonly UserRepository $users,
        private readonly UserService $service,
        private readonly VendedorRepository $vendedores,
    ) {
        parent::__construct($view, $audit, $rbac);
    }

    public function index(Request $request): Response
    {
        $buscar = mb_substr(trim((string) $request->query('buscar', '')), 0, 100);
        return $this->view->page($request, 'usuarios/index', [
            'usuarios' => $this->users->listar($buscar),
            'roles' => $this->users->roles(),
            'vendedores' => array_map(static fn (array $v): array => ['id' => $v['id'], 'nombre' => trim((string) $v['nombre_completo'])], $this->vendedores->activos()),
            'f_buscar' => $buscar,
            'ok' => (string) $request->query('ok', ''),
            'err' => (string) $request->query('err', ''),
            'errores' => self::ERRORES,
        ], ['title' => 'Usuarios', 'active' => 'usuarios', 'js' => ['usuarios.js'],
            'btnNuevo' => ['label' => 'Nuevo Usuario', 'modal' => '#modalUsuario']]);
    }

    public function guardar(Request $request): Response
    {
        $id = self::intOrNull($request, 'id');
        $password = (string) $request->input('password', '');
        $data = [
            'username' => (string) self::text($request, 'username', 50),
            'email' => (string) self::text($request, 'email', 255),
            'nombre_completo' => (string) self::text($request, 'nombre_completo', 150),
            'telefono' => self::text($request, 'telefono', 50),
            'role_id' => (int) self::intOrNull($request, 'role_id'),
            'activo' => self::flag($request, 'activo'),
            'vendedor_id' => self::intOrNull($request, 'vendedor_id'),
        ];
        $creado = $id === null;
        try {
            [$id, $diff] = $this->service->guardar($id, $data, $password === '' ? null : $password, $this->userId($request));
        } catch (UserException $e) {
            return $this->redirect($request, '/usuarios', ['err' => $e->codigo]);
        }
        unset($diff['password_hash']);
        $this->rbac->forget($id);
        $this->audit($request, $creado ? 'usuario.created' : 'usuario.updated', 'usuario', $id, $diff);
        return $this->redirect($request, '/usuarios', ['ok' => $creado ? 'created' : 'updated']);
    }

    public function cambiarPassword(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $this->service->cambiarPassword($id, (string) $request->input('nueva_pass', ''), (string) $request->input('confirmar_pass', ''));
        } catch (UserException $e) {
            return $this->redirect($request, '/usuarios', ['err' => $e->codigo]);
        }
        $this->audit($request, 'usuario.password_changed', 'usuario', $id);
        return $this->redirect($request, '/usuarios', ['ok' => 'pass_changed']);
    }

    public function eliminar(Request $request): Response
    {
        $id = $this->id($request);
        try {
            $datos = $this->service->eliminar($id, $this->userId($request));
        } catch (UserException $e) {
            if ($e->codigo === 'no_existe') {
                throw new HttpException(404);
            }
            return $this->redirect($request, '/usuarios', ['err' => $e->codigo]);
        }
        $this->audit($request, 'usuario.deleted', 'usuario', $id, $datos);
        return $this->redirect($request, '/usuarios', ['ok' => 'deleted']);
    }
}
