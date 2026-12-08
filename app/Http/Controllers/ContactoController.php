<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Domain\Crm\ContactoRepository;
use App\Http\CrmView;

defined('APP_ENTRY') || exit;

/** Contactos. Ver: contactos.ver · Gestionar: contactos.gestionar. */
final class ContactoController extends CrmController
{
    public function __construct(CrmView $view, AuditTrail $audit, Rbac $rbac, private readonly ContactoRepository $contactos)
    {
        parent::__construct($view, $audit, $rbac);
    }

    public function index(Request $request): Response
    {
        $buscar = mb_substr(trim((string) $request->query('buscar', '')), 0, 100);
        $tipo = (string) $request->query('tipo', '');
        $tipo = in_array($tipo, ['cliente', 'proveedor'], true) ? $tipo : '';
        $puedeGestionar = $this->can($request, 'contactos.gestionar');
        return $this->view->page($request, 'contactos/index', [
            'contactos' => $this->contactos->listar($buscar, $tipo),
            'f_buscar' => $buscar,
            'f_tipo' => $tipo,
            'ok' => (string) $request->query('ok', ''),
            'err' => (string) $request->query('err', ''),
            'puedeGestionar' => $puedeGestionar,
        ], ['title' => 'Contactos', 'active' => 'contactos', 'js' => ['contactos.js'],
            'btnNuevo' => $puedeGestionar ? ['label' => 'Nuevo Contacto', 'modal' => '#modalContacto'] : null]);
    }

    public function guardar(Request $request): Response
    {
        $id = self::intOrNull($request, 'id');
        $data = [
            'nombre' => self::text($request, 'nombre', 255),
            'email' => self::emailOrNull($request, 'email'),
            'telefono' => self::text($request, 'telefono', 50),
            'es_cliente' => self::flag($request, 'es_cliente'),
            'es_proveedor' => self::flag($request, 'es_proveedor'),
        ];
        if ($data['nombre'] === null) {
            throw new HttpException(422, 'El nombre del contacto es obligatorio.');
        }
        if ($id !== null) {
            $antes = $this->contactos->find($id) ?? throw new HttpException(404);
            $this->contactos->actualizar($id, $data);
            $this->audit($request, 'contacto.updated', 'contacto', $id, self::diff($antes, $data));
        } else {
            $id = $this->contactos->crear($data);
            $this->audit($request, 'contacto.created', 'contacto', $id, $data);
        }
        return $this->redirect($request, '/contactos', ['ok' => 1]);
    }

    public function eliminar(Request $request): Response
    {
        $id = $this->id($request);
        $c = $this->contactos->find($id) ?? throw new HttpException(404);
        if ($this->contactos->enUso($id)) {
            return $this->redirect($request, '/contactos', ['err' => 'in_use']);
        }
        $this->contactos->eliminar($id);
        $this->audit($request, 'contacto.deleted', 'contacto', $id, ['nombre' => $c['nombre']]);
        return $this->redirect($request, '/contactos', ['ok' => 'deleted']);
    }
}
