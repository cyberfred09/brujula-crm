<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Core\Database\Connection;

/** Datos de ejemplo mínimos para renderizar todas las páginas (dentro de la transacción del test). */
final class DatosDeEjemplo
{
    /** @return array<string, int|string> ids creados */
    public static function crear(Connection $db): array
    {
        $db->execute("INSERT IGNORE INTO departamentos (id, nombre) VALUES ('TST', 'Departamento de prueba')");
        $pais = (int) $db->scalar("SELECT id FROM paises WHERE codigo = 'ES'");
        $vendedor = (int) $db->insert('vendedores', ['nombre' => 'Vera', 'apellidos' => 'Vendedora', 'email' => 'vera@test.local', 'departamento_id' => 'TST', 'pais_id' => $pais, 'activo' => 1]);
        $otroVendedor = (int) $db->insert('vendedores', ['nombre' => 'Otto', 'apellidos' => 'Otro', 'email' => 'otto@test.local', 'departamento_id' => 'TST', 'pais_id' => $pais, 'activo' => 1]);
        $contacto = (int) $db->insert('contactos', ['nombre' => 'Carla <b>Contacto</b>', 'email' => 'carla@test.local', 'telefono' => '600000000', 'es_cliente' => 1, 'es_proveedor' => 1]);
        $cliente = (int) $db->insert('clientes', ['nombre' => "Cliente O'Brien \"SA\"", 'pais_id' => $pais, 'ciudad' => 'Madrid', 'email' => 'cli@test.local', 'contacto_id' => $contacto, 'activo' => 1]);
        $db->insert('cliente_contactos', ['cliente_id' => $cliente, 'contacto_id' => $contacto, 'es_principal' => 1]);
        $proveedor = (int) $db->insert('proveedores', ['nombre' => 'Proveedor <script>x</script>', 'pais_id' => $pais, 'email' => 'prov@test.local', 'activo' => 1]);
        $db->insert('proveedor_contactos', ['proveedor_id' => $proveedor, 'contacto_id' => $contacto, 'es_principal' => 1]);
        $op = (int) $db->insert('oportunidades', [
            'nro_oferta' => 'OF-T-001', 'fecha_emision' => date('Y-m-d'), 'departamento_id' => 'TST', 'referencia' => 'Referencia <i>de prueba</i>',
            'cliente_id' => $cliente, 'quien_oferta_id' => $vendedor, 'comercial_id' => $vendedor, 'proveedor_id' => $proveedor,
            'pais_id' => $pais, 'monto_ofertado' => '1500.50', 'estado_proceso_id' => 1, 'status_oferta_id' => 1,
        ]);
        $opAjena = (int) $db->insert('oportunidades', [
            'nro_oferta' => 'OF-T-002', 'fecha_emision' => date('Y-m-d'), 'departamento_id' => 'TST', 'referencia' => 'De otro vendedor',
            'cliente_id' => $cliente, 'quien_oferta_id' => $otroVendedor, 'comercial_id' => $otroVendedor,
            'pais_id' => $pais, 'monto_ofertado' => '99.00', 'estado_proceso_id' => 2, 'status_oferta_id' => 2,
        ]);
        return compact('pais', 'vendedor', 'otroVendedor', 'contacto', 'cliente', 'proveedor', 'op', 'opAjena') + ['departamento' => 'TST'];
    }
}
