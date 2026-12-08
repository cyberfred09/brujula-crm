<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Core\Http\Response;
use App\Core\Spreadsheet\ZipReader;
use App\Tests\HttpTestCase;

/** V2-c: exportar a Excel lo que se ve en cada lista, con filtros, alcance y permisos. */
final class ExportarHttpTest extends HttpTestCase
{
    /** @return array{vera: int, otto: int} */
    private function datos(): array
    {
        $this->db->execute("INSERT INTO departamentos (id, nombre) VALUES ('VEN', 'Ventas')");
        $es = (int) $this->db->scalar("SELECT id FROM paises WHERE codigo = 'ES'");
        $vera = (int) $this->db->insert('vendedores', ['nombre' => 'Vera', 'apellidos' => 'Vendedora', 'email' => 'vera@x.test', 'departamento_id' => 'VEN', 'pais_id' => $es, 'activo' => 1]);
        $otto = (int) $this->db->insert('vendedores', ['nombre' => 'Otto', 'apellidos' => 'Otro', 'activo' => 1]);
        $contacto = (int) $this->db->insert('contactos', ['nombre' => 'Carla Contacto', 'email' => 'carla@x.test', 'es_cliente' => 1, 'es_proveedor' => 0]);
        $cliente = (int) $this->db->insert('clientes', ['nombre' => 'Cliente <b>Uno</b>', 'ciudad' => 'Cádiz', 'pais_id' => $es, 'contacto_id' => $contacto, 'activo' => 1]);
        $this->db->insert('proveedores', ['nombre' => 'Proveedor Uno', 'pais_id' => $es, 'activo' => 1]);
        $etapa = (int) $this->db->scalar('SELECT id FROM estado_proceso ORDER BY orden LIMIT 1');
        foreach ([['V-1', $vera, 'EUR', null], ['V-2', $vera, 'USD', '1.1'], ['O-1', $otto, 'EUR', null]] as [$nro, $v, $moneda, $tasa]) {
            $this->db->insert('oportunidades', [
                'nro_oferta' => $nro, 'fecha_emision' => '2026-03-15', 'fecha_vencimiento' => '2026-04-15', 'referencia' => 'Ref ' . $nro,
                'cliente_id' => $cliente, 'comercial_id' => $v, 'quien_oferta_id' => $v, 'departamento_id' => 'VEN', 'estado_proceso_id' => $etapa,
                'monto_ofertado' => '1500.50', 'monto_coste' => '900', 'moneda' => $moneda, 'tasa_eur' => $tasa, 'observacion' => '=1+1',
            ]);
        }
        return ['vera' => $vera, 'otto' => $otto];
    }

    /** Textos de la primera hoja, fila a fila. @return list<list<string>> */
    private function filas(Response $r): array
    {
        $this->assertSame(200, $r->status(), 'descarga');
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $r->header('Content-Type'));
        $this->assertContains('attachment; filename="', (string) $r->header('Content-Disposition'));
        $xml = (new ZipReader($r->body()))->get('xl/worksheets/sheet1.xml');
        preg_match_all('~<row r="\d+">(.*?)</row>~s', $xml, $rows);
        return array_map(static function (string $row): array {
            preg_match_all('~<c r="[A-Z]+\d+"[^>]*>(?:<is><t[^>]*>(.*?)</t></is>|<v>(.*?)</v>)</c>~s', $row, $c, PREG_SET_ORDER);
            return array_map(static fn (array $m): string => html_entity_decode(($m[1] ?? '') !== '' ? $m[1] : ($m[2] ?? ''), ENT_QUOTES | ENT_XML1, 'UTF-8'), $c);
        }, $rows[1]);
    }

    public function testAdministradorExportaOportunidadesConFiltrosYCostes(): void
    {
        $this->withApp(function (): void {
            $this->datos();
            $this->actingAs('full-access');
            $filas = $this->filas($this->request('GET', '/exportar/oportunidades'));
            $this->assertSame(['Nº oferta', 'Fecha de emisión', 'Fecha de vencimiento', 'Referencia', 'Cliente', 'Comercial'], array_slice($filas[0], 0, 6), 'obligatorias primero');
            $this->assertContains('Coste', implode('|', $filas[0]));
            $this->assertSame(4, count($filas), 'cabecera + 3');
            $v2 = array_values(array_filter($filas, static fn (array $f): bool => $f[0] === 'V-2'))[0];
            $this->assertSame(['V-2', '46096', '46127', 'Ref V-2', 'Cliente <b>Uno</b>', 'Vera Vendedora', 'Vera Vendedora', 'Ventas'], array_slice($v2, 0, 8));
            $this->assertContains('USD|1500.50|900.00|1.10000000', implode('|', $v2), 'importes como números y tipo de cambio');
            $this->assertContains('=1+1', implode('|', $v2), 'el texto con = se conserva como texto');

            $filtrada = $this->filas($this->request('GET', '/exportar/oportunidades?buscar=V-1'));
            $this->assertSame(['V-1'], array_column(array_slice($filtrada, 1), 0), 'mismos filtros que la lista');

            $ev = $this->db->selectOne("SELECT entity_type, diff_payload FROM audit_logs WHERE action = 'datos.exportados' ORDER BY id DESC LIMIT 1");
            $this->assertSame('oportunidades', $ev['entity_type']);
            $this->assertContains('"filas":1', (string) $ev['diff_payload']);
            $this->assertContains('"buscar":"V-1"', (string) $ev['diff_payload']);

            $this->assertContains('/exportar/oportunidades', $this->request('GET', '/oportunidades?vista=lista')->body(), 'botón en la lista');
            $this->assertSame(404, $this->request('GET', '/exportar/usuarios')->status());
        });
    }

    public function testComercialSoloLoSuyoYLecturaSinCostes(): void
    {
        $this->withApp(function (): void {
            ['vera' => $vera] = $this->datos();
            $this->actingAs('comercial', $vera);
            $filas = $this->filas($this->request('GET', '/exportar/oportunidades'));
            $this->assertSame(['V-1', 'V-2'], array_column(array_slice($filas, 1), 0));
            $this->assertContains('Coste', implode('|', $filas[0]), 'el comercial ve costes');
        });

        $this->withApp(function (): void {
            ['vera' => $vera] = $this->datos();
            $this->actingAs('lectura', $vera);
            $filas = $this->filas($this->request('GET', '/exportar/oportunidades'));
            $this->assertStringNotContains('Coste', implode('|', $filas[0]), 'sin ver_costes no hay columna de coste');
            $this->assertStringNotContains('900', implode('|', array_merge(...$filas)));
        });

        $this->withApp(function (): void {
            // Sin datos.exportar: ni botón ni descarga (antes de iniciar sesión: Rbac guarda los permisos por petición)
            $this->db->execute("DELETE rp FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id
                WHERE r.slug = 'lectura' AND p.name = 'datos.exportar'");
            $this->actingAs('lectura');
            $this->assertSame(403, $this->request('GET', '/exportar/oportunidades')->status());
            $this->assertStringNotContains('/exportar/', $this->request('GET', '/clientes')->body());
        });
    }

    public function testExportaElDirectorio(): void
    {
        $this->withApp(function (): void {
            $this->datos();
            $this->actingAs('jefe-ventas');
            $cli = $this->filas($this->request('GET', '/exportar/clientes'));
            $this->assertSame('Nombre', $cli[0][0]);
            $this->assertContains('Cliente <b>Uno</b>|Cádiz|España|Carla Contacto', implode('|', $cli[1]));
            $this->assertSame(1, count($this->filas($this->request('GET', '/exportar/clientes?buscar=nadie'))), 'solo cabecera con un filtro sin resultados');

            $con = $this->filas($this->request('GET', '/exportar/contactos'));
            $this->assertSame(['Carla Contacto', 'carla@x.test', 'Sí', 'No'], $con[1]);
            $this->assertSame(['Proveedor Uno', 'España'], $this->filas($this->request('GET', '/exportar/proveedores'))[1]);
            $eq = $this->filas($this->request('GET', '/exportar/equipo?dep=VEN'));
            $this->assertSame([['Nombre', 'Apellidos', 'Email', 'Departamento', 'País'], ['Vera', 'Vendedora', 'vera@x.test', 'Ventas', 'España']], $eq);
        });
    }
}
