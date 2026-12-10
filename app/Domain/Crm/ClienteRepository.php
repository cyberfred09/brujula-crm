<?php
declare(strict_types=1);

namespace App\Domain\Crm;

defined('APP_ENTRY') || exit;

final class ClienteRepository extends DirectorioRepository
{
    protected const TABLE = 'clientes';
    protected const PIVOT = 'cliente_contactos';
    protected const FK = 'cliente_id';
    public const CAMPOS = ['nombre', 'nif', 'pais_id', 'direccion', 'ciudad', 'codigo_postal', 'email', 'telefono'];
    protected const BUSQUEDA = ['nombre', 'nif', 'ciudad', 'email'];
    protected const TIPO_CONTACTO = 'es_cliente';
}
