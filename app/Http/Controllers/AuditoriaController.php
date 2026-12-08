<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Domain\Crm\AuditoriaRepository;
use App\Domain\User\UserRepository;
use App\Http\CrmView;

defined('APP_ENTRY') || exit;

/** Visor del registro de auditoría (solo lectura). Permiso: auditoria.ver. */
final class AuditoriaController extends CrmController
{
    public function __construct(
        CrmView $view,
        AuditTrail $audit,
        Rbac $rbac,
        private readonly AuditoriaRepository $registros,
        private readonly UserRepository $users,
    ) {
        parent::__construct($view, $audit, $rbac);
    }

    public function index(Request $request): Response
    {
        $q = static fn (string $k): string => mb_substr(trim((string) $request->query($k, '')), 0, 100);
        $fecha = static fn (string $k): ?string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $q($k)) ? $q($k) : null;
        $filtros = [
            'accion' => preg_replace('/[^a-z_.]/', '', $q('accion')),
            'entidad' => preg_replace('/[^a-z_]/', '', $q('entidad')),
            'actor' => ctype_digit($q('actor')) ? (int) $q('actor') : null,
            'desde' => $fecha('desde'),
            'hasta' => $fecha('hasta'),
        ];
        $pagina = max(1, (int) $request->query('pagina', 1));
        $res = $this->registros->buscar($filtros, $pagina);

        // Verificación de la cadena completa: solo bajo demanda (recorre toda la tabla).
        $verificacion = null;
        if ($request->query('verificar') === '1') {
            $roto = $this->audit->verify();
            $verificacion = $roto === null ? ['ok' => true] : ['ok' => false, 'id' => $roto];
        }

        return $this->view->page($request, 'auditoria/index', [
            'filas' => $res['filas'],
            'total' => $res['total'],
            'pagina' => $pagina,
            'paginas' => max(1, (int) ceil($res['total'] / AuditoriaRepository::POR_PAGINA)),
            'filtros' => $filtros,
            'entidades' => $this->registros->entidades(),
            'usuarios' => array_map(static fn (array $u): array => ['id' => $u['id'], 'username' => $u['username']], $this->users->listar()),
            'verificacion' => $verificacion,
            'query' => array_filter($filtros, static fn ($v): bool => $v !== null && $v !== ''),
        ], ['title' => 'Auditoría', 'active' => 'auditoria']);
    }
}
