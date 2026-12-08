<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Informes\FiltrosInforme;
use App\Domain\Informes\InformeRepository;
use App\Tests\HttpTestCase;

/** v2 (V2-a): informes A4 por vendedor, beneficio bruto, costes y departamento. */
final class InformesHttpTest extends HttpTestCase
{
    private const ANIO = 2030;

    /**
     * 2030 — Vera (dep. VEN): ganada 1000 € coste 600 €; ganada 1100 US$ (1,10) coste 550 US$; ganada 500 € sin coste;
     * perdida 300 €. Otto (dep. SRV): ganada 2000 € coste 2500 € (margen negativo). 2029 — Otto (SRV): ganada 800 €.
     *
     * @return array{vera: int, otto: int}
     */
    private function datos(): array
    {
        $this->db->execute("INSERT INTO departamentos (id, nombre) VALUES ('VEN', 'Ventas'), ('SRV', 'Servicios')");
        $vera = (int) $this->db->insert('vendedores', ['nombre' => 'Vera', 'apellidos' => '<b>Vendedora</b>', 'departamento_id' => 'VEN', 'activo' => 1]);
        $otto = (int) $this->db->insert('vendedores', ['nombre' => 'Otto', 'apellidos' => 'Otro', 'departamento_id' => 'SRV', 'activo' => 1]);
        $cliente = (int) $this->db->insert('clientes', ['nombre' => 'Cliente Uno', 'activo' => 1]);
        $proveedor = (int) $this->db->insert('proveedores', ['nombre' => 'Proveedor Uno', 'activo' => 1]);
        $ganada = (int) $this->db->scalar("SELECT id FROM status_oferta WHERE tipo = 'aceptada' ORDER BY orden LIMIT 1");
        $perdida = (int) $this->db->scalar("SELECT id FROM status_oferta WHERE tipo = 'rechazada' ORDER BY orden LIMIT 1");
        $etapa = (int) $this->db->scalar('SELECT id FROM estado_proceso ORDER BY orden LIMIT 1');
        $op = function (string $nro, int $vend, string $dep, string $fecha, int $status, string $ofertado, ?string $coste, string $moneda = 'EUR', ?string $tasa = null) use ($cliente, $proveedor, $etapa): void {
            $this->db->insert('oportunidades', [
                'nro_oferta' => $nro, 'fecha_emision' => $fecha, 'fecha_vencimiento' => $fecha, 'referencia' => 'Ref ' . $nro,
                'cliente_id' => $cliente, 'comercial_id' => $vend, 'quien_oferta_id' => $vend, 'departamento_id' => $dep,
                'proveedor_id' => $proveedor, 'status_oferta_id' => $status, 'estado_proceso_id' => $etapa,
                'monto_ofertado' => $ofertado, 'monto_coste' => $coste, 'moneda' => $moneda, 'tasa_eur' => $tasa,
            ]);
        };
        $op('V-1', $vera, 'VEN', '2030-02-10', $ganada, '1000', '600');
        $op('V-2', $vera, 'VEN', '2030-03-10', $ganada, '1100', '550', 'USD', '1.1');
        $op('V-3', $vera, 'VEN', '2030-03-20', $ganada, '500', null);
        $op('V-4', $vera, 'VEN', '2030-04-01', $perdida, '300', null);
        $op('O-1', $otto, 'SRV', '2030-05-05', $ganada, '2000', '2500');
        $op('O-0', $otto, 'SRV', '2029-06-06', $ganada, '800', '400');
        return ['vera' => $vera, 'otto' => $otto];
    }

    public function testCifrasDeLosCuatroInformes(): void
    {
        $this->withApp(function (): void {
            ['vera' => $vera, 'otto' => $otto] = $this->datos();
            $repo = new InformeRepository($this->db);
            $f = new FiltrosInforme(self::ANIO);

            $filas = array_column($repo->vendedores($f), null, 'id');
            $v = $filas[$vera];
            $this->assertSame([4, 3, 1], [$v['ofertas'], $v['ganadas'], $v['perdidas']]);
            $this->assertSame(2500.0, round($v['ganado'], 2), '1000 € + 1100 US$/1,10 + 500 €');
            $this->assertSame(300.0, $v['perdido']);
            $this->assertSame(0.75, $v['tasa']);
            $this->assertSame(900.0, round($v['beneficio'], 2), '(1000 − 600) + (1000 − 500); la ganada sin coste no cuenta');
            $this->assertSame(0.45, round((float) $v['margen_pct'], 4));
            $this->assertSame(-500.0, round($filas[$otto]['beneficio'], 2));
            $this->assertSame([$vera, $otto], array_keys($filas), 'ordenado por importe ganado');

            $b = $repo->beneficio($f);
            $this->assertSame([3, 4000.0, 3600.0, 400.0], [$b['total']['n'], round($b['total']['venta'], 2), round($b['total']['coste'], 2), round($b['total']['beneficio'], 2)]);
            $this->assertSame(['O-1'], array_column($b['negativas'], 'nro_oferta'));
            $this->assertSame(['V-2', 'V-1', 'O-1'], array_column($b['top'], 'nro_oferta'), 'por beneficio: 500, 400, −500');
            $this->assertSame(['n' => 1, 'importe' => 500.0], ['n' => $b['sinCoste']['n'], 'importe' => $b['sinCoste']['importe']]);
            $this->assertSame(500.0, round($b['mensual'][3]['beneficio'], 2), 'marzo: V-2');

            $c = $repo->costes($f);
            $this->assertSame(3600.0, round($c['total']['coste'], 2));
            $this->assertSame([['Servicios', 2500.0], ['Ventas', 1100.0]], array_map(static fn (array $r): array => [$r['etiqueta'], round($r['coste'], 2)], $c['porDepartamento']));
            $this->assertSame('Proveedor Uno', $c['porProveedor'][0]['etiqueta']);

            $d = array_column($repo->departamentos($f), null, 'nombre');
            $this->assertSame(2000.0, round($d['Servicios']['actual']['ganado'], 2));
            $this->assertSame(800.0, round($d['Servicios']['anterior']['ganado'], 2), 'año anterior');
            $this->assertSame(null, $d['Ventas']['anterior']);

            $hoja = $repo->vendedor($f, $vera);
            $this->assertSame(['V-1', 'V-2', 'V-3'], array_column($hoja['top'], 'nro_oferta'));
            $this->assertSame(0, $hoja['anterior']['ofertas']);

            // Alcance: un comercial solo suma sus oportunidades; filtro de departamento
            $this->assertSame([$vera], array_column($repo->vendedores(new FiltrosInforme(self::ANIO, null, '', $vera)), 'id'));
            $this->assertSame([$otto], array_column($repo->vendedores(new FiltrosInforme(self::ANIO, null, 'SRV')), 'id'));
            $this->assertSame([], $repo->vendedores(new FiltrosInforme(self::ANIO, null, '', \App\Domain\Crm\OportunidadRepository::SIN_ALCANCE)));
        });
    }

    public function testAdministradorImprimeLosInformesConLosDosLogos(): void
    {
        $this->withApp(function (): void {
            ['otto' => $otto] = $this->datos();
            if ((int) $this->db->scalar('SELECT COUNT(*) FROM empresa') === 0) {
                $this->db->insert('empresa', ['id' => 1, 'nombre' => 'Mi Empresa <SL>']);
            } else {
                $this->db->execute('UPDATE empresa SET nombre = ?', ['Mi Empresa <SL>']);
            }
            $this->actingAs('full-access');

            $index = $this->request('GET', '/informes');
            $this->assertSame(200, $index->status());
            foreach (['Por vendedor', 'Beneficio bruto', 'Costes', 'Por departamento'] as $t) {
                $this->assertContains($t, $index->body());
            }

            foreach (['vendedores', 'beneficio', 'costes', 'departamentos'] as $tipo) {
                $r = $this->request('GET', '/informes/' . $tipo . '?anio=' . self::ANIO);
                $this->assertSame(200, $r->status(), $tipo);
                $html = $r->body();
                $this->assertContains('informe-a4.css', $html, $tipo);
                $this->assertContains('img/brujula.svg', $html, "{$tipo}: logo de Brújula en el pie");
                $this->assertContains('Mi Empresa &lt;SL&gt;', $html, "{$tipo}: empresa escapada");
                $this->assertContains('<svg', $html, "{$tipo}: gráfico");
                $this->assertStringNotContains('<b>Vendedora</b>', $html, "{$tipo}: nombres escapados");
            }
            $this->assertContains('informe-a4-horizontal.css', $this->request('GET', '/informes/departamentos?anio=' . self::ANIO)->body());

            $benef = $this->request('GET', '/informes/beneficio?anio=' . self::ANIO)->body();
            $this->assertContains('O-1', $benef, 'margen negativo');
            $this->assertContains('sin coste registrado', $benef);

            $hoja = $this->request('GET', '/informes/vendedores?anio=' . self::ANIO . '&comercial=' . $otto)->body();
            $this->assertContains('Vendedor: Otto Otro', $hoja, 'con comercial elegido: hoja individual');

            $evento = $this->db->selectOne("SELECT entity_id, diff_payload FROM audit_logs WHERE action = 'informe.generado' ORDER BY id DESC LIMIT 1");
            $this->assertSame('vendedores', $evento['entity_id']);
            $this->assertContains('"comercial":' . $otto, (string) $evento['diff_payload']);

            $this->assertSame(404, $this->request('GET', '/informes/inexistente')->status());
        });
    }

    public function testComercialSoloVeLoSuyoYLecturaNoEntra(): void
    {
        $this->withApp(function (): void {
            ['vera' => $vera, 'otto' => $otto] = $this->datos();
            $this->actingAs('comercial', $vera);

            $index = $this->request('GET', '/informes')->body();
            $this->assertContains('Beneficio bruto', $index);
            $this->assertStringNotContains('Por departamento', $index, 'el departamental es del equipo');
            $this->assertStringNotContains('name="comercial"', $index);

            $hoja = $this->request('GET', '/informes/vendedores?anio=' . self::ANIO . '&comercial=' . $otto)->body();
            $this->assertContains('Vendedor: Vera', $hoja, 'siempre su propia hoja, aunque pida la de otro');
            $this->assertContains('Solo mis oportunidades', $hoja);
            $this->assertStringNotContains('Otto', $hoja);

            $benef = $this->request('GET', '/informes/beneficio?anio=' . self::ANIO)->body();
            $this->assertContains('V-1', $benef);
            $this->assertStringNotContains('O-1', $benef, 'no ve las oportunidades de otros');

            $this->assertSame(403, $this->request('GET', '/informes/departamentos?anio=' . self::ANIO)->status());
        });

        $this->withApp(function (): void {
            $this->actingAs('comercial'); // sin ficha de vendedor
            $this->assertSame(403, $this->request('GET', '/informes/vendedores')->status());
        });

        $this->withApp(function (): void {
            $this->actingAs('lectura');
            $this->assertSame(403, $this->request('GET', '/informes')->status());
            $this->assertStringNotContains('/informes"', $this->request('GET', '/oportunidades')->body(), 'sin entrada de menú');
        });
    }
}
