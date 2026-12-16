<?php
declare(strict_types=1);

namespace App\Domain\Crm;

use App\Core\Database\Connection;

defined('APP_ENTRY') || exit;

/**
 * El país de una oportunidad es el de su comercial (v2.1). Se guarda en oportunidades.pais_id para
 * los informes y se recalcula al guardar la oportunidad y al cambiar el país de un comercial.
 * No toca updated_at: no es un cambio hecho por un usuario en la oportunidad.
 */
final class PaisDelComercial
{
    private const SQL = 'UPDATE oportunidades o LEFT JOIN vendedores v ON v.id = o.comercial_id
                            SET o.pais_id = v.pais_id, o.updated_at = o.updated_at
                          WHERE NOT (o.pais_id <=> v.pais_id)';

    public static function deOportunidad(Connection $db, int $id): void
    {
        $db->execute(self::SQL . ' AND o.id = ?', [$id]);
    }

    public static function deComercial(Connection $db, int $vendedorId): void
    {
        $db->execute(self::SQL . ' AND o.comercial_id = ?', [$vendedorId]);
    }

    public static function todas(Connection $db): void
    {
        $db->execute(self::SQL);
    }
}
