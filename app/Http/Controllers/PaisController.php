<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Domain\Crm\PaisesDelMundo;
use App\Domain\Crm\PaisRepository;
use App\Http\CrmView;

defined('APP_ENTRY') || exit;

/** Países. Permiso de todas las rutas: catalogos.gestionar. */
final class PaisController extends CrmController
{
    public function __construct(CrmView $view, AuditTrail $audit, Rbac $rbac, private readonly PaisRepository $paises)
    {
        parent::__construct($view, $audit, $rbac);
    }

    public function index(Request $request): Response
    {
        $buscar = mb_substr(trim((string) $request->query('buscar', '')), 0, 100);
        return $this->view->page($request, 'paises/index', [
            'paises' => $this->paises->listar($buscar),
            'buscar' => $buscar,
            'ok' => (string) $request->query('ok', ''),
            'nuevos' => (int) $request->query('n', 0),
            'faltan' => count(PaisesDelMundo::LISTA) - $this->paises->codigosDelMundo(),
            'err' => (string) $request->query('err', ''),
        ], ['title' => 'Países', 'active' => 'paises', 'js' => ['paises.js'],
            'btnNuevo' => ['label' => 'Nuevo País', 'modal' => '#modalPais', 'action' => 'pais-nuevo']]);
    }

    /** Añade los países de ISO 3166-1 que falten (no toca los existentes). */
    public function cargarTodos(Request $request): Response
    {
        $nuevos = $this->paises->cargarDelMundo();
        if ($nuevos > 0) {
            $this->audit($request, 'pais.world_loaded', 'pais', '-', ['added' => $nuevos]);
        }
        return $this->redirect($request, '/paises', ['ok' => 'world', 'n' => $nuevos]);
    }

    public function guardar(Request $request): Response
    {
        $id = self::intOrNull($request, 'id');
        $nombre = self::text($request, 'nombre', 100);
        $codigo = strtoupper((string) self::text($request, 'codigo', 2));
        if ($nombre === null || !preg_match('/^[A-Z]{2}$/', $codigo)) {
            throw new HttpException(422, 'Indica el nombre y un código ISO de 2 letras.');
        }

        if ($id !== null) {
            $antes = $this->paises->find($id) ?? throw new HttpException(404);
            $this->paises->actualizar($id, $nombre, $codigo);
            $this->audit($request, 'pais.updated', 'pais', $id, self::diff($antes, ['nombre' => $nombre, 'codigo' => $codigo]));
            return $this->redirect($request, '/paises', ['ok' => 'updated']);
        }
        $id = $this->paises->crear($nombre, $codigo);
        $this->audit($request, 'pais.created', 'pais', $id, ['nombre' => $nombre, 'codigo' => $codigo]);
        return $this->redirect($request, '/paises', ['ok' => 'created']);
    }

    public function eliminar(Request $request): Response
    {
        $id = $this->id($request);
        $pais = $this->paises->find($id) ?? throw new HttpException(404);
        if ($this->paises->enUso($id)) {
            return $this->redirect($request, '/paises', ['err' => 'in_use']);
        }
        $this->paises->desactivar($id);
        $this->audit($request, 'pais.deleted', 'pais', $id, ['nombre' => $pais['nombre']]);
        return $this->redirect($request, '/paises', ['ok' => 'deleted']);
    }
}
