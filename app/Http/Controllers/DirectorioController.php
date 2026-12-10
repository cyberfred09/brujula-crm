<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Domain\Crm\DirectorioRepository;
use App\Domain\Crm\Nif;
use App\Domain\Crm\PaisRepository;
use App\Http\CrmView;

defined('APP_ENTRY') || exit;

/** Base común de clientes y proveedores (listado, alta/edición con contactos y baja). */
abstract class DirectorioController extends CrmController
{
    /** Ruta base, módulo RBAC, entidad de auditoría, plantilla y textos. */
    protected const RUTA = '';
    protected const MODULO = '';
    protected const ENTIDAD = '';
    protected const LISTA = '';
    protected const CONTACTOS = '';
    protected const TITULO = '';
    protected const MODAL = '';
    protected const BOTON = '';

    public function __construct(
        CrmView $view,
        AuditTrail $audit,
        Rbac $rbac,
        protected readonly DirectorioRepository $repo,
        protected readonly PaisRepository $paises,
    ) {
        parent::__construct($view, $audit, $rbac);
    }

    public function index(Request $request): Response
    {
        $buscar = mb_substr(trim((string) $request->query('buscar', '')), 0, 100);
        $paisQ = (string) $request->query('pais', '');
        $pais = ctype_digit($paisQ) ? (int) $paisQ : null;
        $filas = $this->repo->listar($buscar, $pais);
        $puedeGestionar = $this->can($request, static::MODULO . '.gestionar');

        return $this->view->page($request, static::RUTA . '/index', [
            static::LISTA => $filas,
            static::CONTACTOS => $this->repo->contactosPor(array_map('intval', array_column($filas, 'id'))),
            'paises' => $this->paises->activos(),
            'contactosSeleccionables' => $puedeGestionar ? $this->repo->contactosSeleccionables() : [],
            'f_buscar' => $buscar,
            'f_pais' => $pais ?? '',
            'ok' => (string) $request->query('ok', ''),
            'puedeGestionar' => $puedeGestionar,
        ], ['title' => static::TITULO, 'active' => static::RUTA, 'js' => ['contactos-multiples.js', static::RUTA . '.js'],
            'btnNuevo' => $puedeGestionar ? ['label' => static::BOTON, 'modal' => static::MODAL] : null]);
    }

    public function guardar(Request $request): Response
    {
        $id = self::intOrNull($request, 'id');
        $data = [];
        foreach ($this->repo::CAMPOS as $campo) {
            $data[$campo] = match ($campo) {
                'pais_id' => self::intOrNull($request, 'pais_id'),
                'nif' => Nif::normalizar(self::text($request, 'nif', 40)),
                'email' => self::emailOrNull($request, 'email'),
                'codigo_postal' => self::text($request, $campo, 15),
                'telefono' => self::text($request, $campo, 50),
                'ciudad' => self::text($request, $campo, 100),
                default => self::text($request, $campo, 255),
            };
        }
        if ($data['nombre'] === null) {
            throw new HttpException(422, 'El nombre es obligatorio.');
        }
        if ($data['nif'] !== null && !Nif::valido($data['nif'])) {
            throw new HttpException(422, 'El NIF/CIF solo puede tener letras y números (máximo 20).');
        }
        if ($data['nif'] !== null && $this->repo->idPorNif($data['nif'], $id) !== null) {
            throw new HttpException(422, 'Ya existe otro registro con el NIF/CIF ' . $data['nif'] . '.');
        }
        $ids = $request->input('contactos_ids', []);
        $contactos = is_array($ids) ? array_values(array_map('intval', array_filter($ids, 'is_scalar'))) : [];
        $principal = self::intOrNull($request, 'contacto_principal_id');

        $antes = null;
        if ($id !== null) {
            $antes = $this->repo->find($id) ?? throw new HttpException(404);
            $antes['contactos'] = implode(',', $this->repo->contactoIds($id));
        }
        $id = $this->repo->guardar($id, $data, $contactos, $principal);
        $despues = $data + ['contactos' => implode(',', $this->repo->contactoIds($id))];

        $this->audit($request, static::ENTIDAD . ($antes === null ? '.created' : '.updated'), static::ENTIDAD, $id,
            $antes === null ? $despues : self::diff($antes, $despues));
        return $this->redirect($request, '/' . static::RUTA, ['ok' => $antes === null ? 'created' : 'updated']);
    }

    /** Con oportunidades: baja lógica (se conserva el historial). Sin ellas: borrado. */
    public function eliminar(Request $request): Response
    {
        $id = $this->id($request);
        $fila = $this->repo->find($id) ?? throw new HttpException(404);
        if ($this->repo->tieneOportunidades($id)) {
            $this->repo->desactivar($id);
            $this->audit($request, static::ENTIDAD . '.deactivated', static::ENTIDAD, $id, ['nombre' => $fila['nombre']]);
        } else {
            $this->repo->eliminar($id);
            $this->audit($request, static::ENTIDAD . '.deleted', static::ENTIDAD, $id, ['nombre' => $fila['nombre']]);
        }
        return $this->redirect($request, '/' . static::RUTA, ['ok' => 'deleted']);
    }
}
