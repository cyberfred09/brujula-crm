<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Domain\Crm\ClienteRepository;
use App\Domain\Crm\PaisRepository;
use App\Http\CrmView;

defined('APP_ENTRY') || exit;

/** Clientes. Ver: clientes.ver · Gestionar: clientes.gestionar. */
final class ClienteController extends DirectorioController
{
    protected const RUTA = 'clientes';
    protected const MODULO = 'clientes';
    protected const ENTIDAD = 'cliente';
    protected const LISTA = 'clientes';
    protected const CONTACTOS = 'ctcPorCliente';
    protected const TITULO = 'Clientes';
    protected const MODAL = '#modalCliente';
    protected const BOTON = 'Nuevo Cliente';

    public function __construct(CrmView $view, AuditTrail $audit, Rbac $rbac, ClienteRepository $repo, PaisRepository $paises)
    {
        parent::__construct($view, $audit, $rbac, $repo, $paises);
    }
}
