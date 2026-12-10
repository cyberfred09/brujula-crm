<?php
declare(strict_types=1);

namespace App\Domain\Crm;

defined('APP_ENTRY') || exit;

final class ProveedorRepository extends DirectorioRepository
{
    protected const TABLE = 'proveedores';
    protected const PIVOT = 'proveedor_contactos';
    protected const FK = 'proveedor_id';
    public const CAMPOS = ['nombre', 'nif', 'pais_id', 'direccion', 'email', 'telefono'];
    protected const BUSQUEDA = ['nombre', 'nif', 'email'];
    protected const TIPO_CONTACTO = 'es_proveedor';
}
