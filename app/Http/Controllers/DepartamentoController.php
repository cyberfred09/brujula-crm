<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Domain\Crm\DepartamentoRepository;
use App\Http\CrmView;

defined('APP_ENTRY') || exit;

/** Departamentos. Permiso de todas las rutas: catalogos.gestionar. */
final class DepartamentoController extends CrmController
{
    public function __construct(CrmView $view, AuditTrail $audit, Rbac $rbac, private readonly DepartamentoRepository $departamentos)
    {
        parent::__construct($view, $audit, $rbac);
    }

    public function index(Request $request): Response
    {
        $buscar = mb_substr(trim((string) $request->query('buscar', '')), 0, 100);
        return $this->view->page($request, 'departamentos/index', [
            'departamentos' => $this->departamentos->listar($buscar),
            'f_buscar' => $buscar,
            'ok' => (string) $request->query('ok', ''),
            'err' => (string) $request->query('err', ''),
        ], ['title' => 'Departamentos', 'active' => 'departamentos', 'js' => ['departamentos.js'],
            'btnNuevo' => ['label' => 'Nuevo Departamento', 'modal' => '#modalDep']]);
    }

    public function guardar(Request $request): Response
    {
        $original = self::text($request, 'id_original', 20);
        $codigo = strtoupper((string) self::text($request, 'id_dep', 5));
        $nombre = self::text($request, 'departamento', 100);
        if ($nombre === null || !preg_match('/^[A-Z0-9_\-]{1,5}$/', $codigo)) {
            throw new HttpException(422, 'Indica un código (1-5 letras o números) y el nombre del departamento.');
        }

        if ($original !== null) {
            $antes = $this->departamentos->find($original) ?? throw new HttpException(404);
            $this->departamentos->renombrar($original, $nombre);
            $this->audit($request, 'departamento.updated', 'departamento', $original, self::diff($antes, ['nombre' => $nombre]));
            return $this->redirect($request, '/departamentos', ['ok' => 'updated']);
        }
        if ($this->departamentos->find($codigo) !== null) {
            return $this->redirect($request, '/departamentos', ['err' => 'dup_id']);
        }
        $this->departamentos->crear($codigo, $nombre);
        $this->audit($request, 'departamento.created', 'departamento', $codigo, ['nombre' => $nombre]);
        return $this->redirect($request, '/departamentos', ['ok' => 'created']);
    }

    public function eliminar(Request $request): Response
    {
        $id = (string) $request->attribute('id');
        $dep = $this->departamentos->find($id) ?? throw new HttpException(404);
        if ($this->departamentos->enUso($id)) {
            return $this->redirect($request, '/departamentos', ['err' => 'in_use']);
        }
        $this->departamentos->eliminar($id);
        $this->audit($request, 'departamento.deleted', 'departamento', $id, ['nombre' => $dep['nombre']]);
        return $this->redirect($request, '/departamentos', ['ok' => 'deleted']);
    }
}
