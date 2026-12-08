<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Domain\Crm\DepartamentoRepository;
use App\Domain\Crm\PaisRepository;
use App\Domain\Crm\VendedorRepository;
use App\Http\CrmView;

defined('APP_ENTRY') || exit;

/** Equipo comercial. Ver: equipo.ver · Gestionar: equipo.gestionar. */
final class VendedorController extends CrmController
{
    public function __construct(
        CrmView $view,
        AuditTrail $audit,
        Rbac $rbac,
        private readonly VendedorRepository $vendedores,
        private readonly DepartamentoRepository $departamentos,
        private readonly PaisRepository $paises,
    ) {
        parent::__construct($view, $audit, $rbac);
    }

    public function index(Request $request): Response
    {
        $buscar = mb_substr(trim((string) $request->query('buscar', '')), 0, 100);
        $dep = mb_substr(trim((string) $request->query('dep', '')), 0, 20);
        $puedeGestionar = $this->can($request, 'equipo.gestionar');
        return $this->view->page($request, 'equipo/index', [
            'vendedores' => $this->vendedores->listar($buscar, $dep),
            'deptos' => $this->departamentos->todos(),
            'paises' => $this->paises->activos(),
            'f_buscar' => $buscar,
            'f_dep' => $dep,
            'ok' => (string) $request->query('ok', ''),
            'puedeGestionar' => $puedeGestionar,
        ], ['title' => 'Equipo', 'active' => 'equipo', 'js' => ['equipo.js'],
            'btnNuevo' => $puedeGestionar ? ['label' => 'Nuevo Miembro', 'modal' => '#modalVendedor'] : null]);
    }

    public function guardar(Request $request): Response
    {
        $id = self::intOrNull($request, 'id');
        $data = [
            'nombre' => self::text($request, 'nombre', 100),
            'apellidos' => self::text($request, 'apellidos', 150),
            'email' => self::emailOrNull($request, 'email'),
            'departamento_id' => self::text($request, 'departamento_id', 20),
            'pais_id' => self::intOrNull($request, 'pais_id'),
        ];
        if ($data['nombre'] === null) {
            throw new HttpException(422, 'El nombre es obligatorio.');
        }

        if ($id !== null) {
            $antes = $this->vendedores->find($id) ?? throw new HttpException(404);
            $this->vendedores->actualizar($id, $data);
            $this->audit($request, 'vendedor.updated', 'vendedor', $id, self::diff($antes, $data));
        } else {
            $id = $this->vendedores->crear($data);
            $this->audit($request, 'vendedor.created', 'vendedor', $id, $data);
        }
        return $this->redirect($request, '/equipo', ['ok' => 1]);
    }

    /** Si tiene oportunidades o usuarios asociados se da de baja (activo = 0); si no, se borra. */
    public function eliminar(Request $request): Response
    {
        $id = $this->id($request);
        $v = $this->vendedores->find($id) ?? throw new HttpException(404);
        if ($this->vendedores->enUso($id)) {
            $this->vendedores->desactivar($id);
            $this->audit($request, 'vendedor.deactivated', 'vendedor', $id, ['nombre' => trim($v['nombre'] . ' ' . $v['apellidos'])]);
        } else {
            $this->vendedores->eliminar($id);
            $this->audit($request, 'vendedor.deleted', 'vendedor', $id, ['nombre' => trim($v['nombre'] . ' ' . $v['apellidos'])]);
        }
        return $this->redirect($request, '/equipo', ['ok' => 1]);
    }
}
