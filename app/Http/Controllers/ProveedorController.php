<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Domain\Crm\PaisRepository;
use App\Domain\Crm\ProveedorRepository;
use App\Http\CrmView;

defined('APP_ENTRY') || exit;

/** Proveedores. Ver: proveedores.ver · Gestionar: proveedores.gestionar. */
final class ProveedorController extends DirectorioController
{
    protected const RUTA = 'proveedores';
    protected const MODULO = 'proveedores';
    protected const ENTIDAD = 'proveedor';
    protected const LISTA = 'proveedores';
    protected const CONTACTOS = 'ctcPorProv';
    protected const TITULO = 'Proveedores';
    protected const MODAL = '#modalProveedor';
    protected const BOTON = 'Nuevo Proveedor';

    public function __construct(CrmView $view, AuditTrail $audit, Rbac $rbac, ProveedorRepository $repo, PaisRepository $paises)
    {
        parent::__construct($view, $audit, $rbac, $repo, $paises);
    }
}
