<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Crm\PaisDelComercial;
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

    /**
     * Además de datos(): abiertas (en curso, etapa no final) emitidas en 2030 — A-1 de Vera vencida ayer (400 €),
     * A-2 de Vera vence en 10 días (700 €), A-3 de Otto vence en 60 días (900 €); cliente «Dormido» sin ofertas desde 2020.
     *
     * @return array{vera: int, otto: int}
     */
    private function datosAbiertas(): array
    {
        $ids = $this->datos();
        $enCurso = (int) $this->db->scalar("SELECT id FROM status_oferta WHERE tipo = 'en_curso' ORDER BY orden LIMIT 1");
        $etapa = (int) $this->db->scalar('SELECT id FROM estado_proceso WHERE es_final = 0 ORDER BY orden LIMIT 1');
        $cliente = (int) $this->db->scalar("SELECT id FROM clientes WHERE nombre = 'Cliente Uno'");
        // El país de la oportunidad es el de su comercial (v2.1).
        $this->db->execute("UPDATE vendedores SET pais_id = (SELECT id FROM paises WHERE codigo = 'ES') WHERE id IN (?, ?)", [$ids['vera'], $ids['otto']]);
        foreach ([['A-1', $ids['vera'], '-1 day', '400'], ['A-2', $ids['vera'], '+10 days', '700'], ['A-3', $ids['otto'], '+60 days', '900']] as [$nro, $v, $vence, $importe]) {
            $this->db->insert('oportunidades', [
                'nro_oferta' => $nro, 'fecha_emision' => '2030-06-01', 'fecha_vencimiento' => date('Y-m-d', (int) strtotime($vence)),
                'referencia' => 'Ref ' . $nro, 'cliente_id' => $cliente, 'comercial_id' => $v, 'quien_oferta_id' => $v,
                'status_oferta_id' => $enCurso, 'estado_proceso_id' => $etapa, 'monto_ofertado' => $importe, 'moneda' => 'EUR',
            ]);
        }
        $dormido = (int) $this->db->insert('clientes', ['nombre' => 'Dormido SL', 'activo' => 1]);
        $this->db->insert('oportunidades', ['nro_oferta' => 'D-1', 'fecha_emision' => '2020-01-15', 'cliente_id' => $dormido, 'moneda' => 'EUR']);
        PaisDelComercial::todas($this->db);
        return $ids;
    }

    public function testCifrasDeLosInformesDeV2b(): void
    {
        $this->withApp(function (): void {
            ['otto' => $otto] = $this->datosAbiertas();
            $repo = new InformeRepository($this->db);
            $f = new FiltrosInforme(self::ANIO);

            $r = $repo->resumen($f);
            $this->assertSame([8, 1], [$r['kpi']['ofertas'], $r['anterior']['ofertas']]);
            $this->assertSame(['n' => 3, 'importe' => 2000.0, 'vencidas' => 1], $r['abiertas'], 'cartera abierta de cualquier año');
            $this->assertSame('Cliente Uno', $r['topClientes'][0]['nombre']);
            $this->assertSame(800.0, round($r['mensualAnterior'][6]['ganado'], 2), 'junio de 2029');

            $e = $repo->embudo($f);
            $this->assertSame(8, $e['total']);
            $this->assertSame(8, array_sum(array_column($e['porEtapa'], 'n')));
            $this->assertTrue(count($e['porEtapa']) === (int) $this->db->scalar('SELECT COUNT(*) FROM estado_proceso'), 'también las etapas vacías');

            $s = $repo->seguimiento($f);
            $this->assertSame(['A-1'], array_column($s['vencidas']['filas'], 'nro_oferta'));
            $this->assertSame(-1, (int) $s['vencidas']['filas'][0]['dias']);
            $this->assertSame(['A-2'], array_column($s['porVencer']['filas'], 'nro_oferta'), 'A-3 vence fuera de los 30 días');
            $this->assertSame(0, $repo->seguimiento(new FiltrosInforme(self::ANIO, null, '', $otto))['vencidas']['n'], 'alcance');
            $this->assertSame(1, $repo->seguimiento(new FiltrosInforme(1999))['vencidas']['n'], 'no depende del año');

            $c = $repo->clientes($f);
            $this->assertSame(4500.0, round($c['totalGanado'], 2));
            $this->assertSame(1.0, $c['concentracion']);
            $this->assertSame(['Dormido SL'], array_column($c['inactivos'], 'nombre'));

            $res = $repo->resultados($f);
            $this->assertSame([4, 1], [$res['total']['ganadas'], $res['total']['perdidas']]);
            $this->assertSame(0.8, $res['total']['exito'], 'ganadas / cerradas; las abiertas no cuentan');
            $this->assertSame(300.0, round($res['total']['perdido'], 2));
            $this->assertSame(2000.0, round($res['mensual'][5]['ganado'], 2), 'mayo: O-1');

            $p = $repo->paises($f);
            $this->assertSame('ES', $p['porPais'][0]['codigo']);
            $usd = array_column($p['porMoneda'], null, 'moneda')['USD'];
            $this->assertSame([1100.0, 1000.0], [round((float) $usd['ganado_orig'], 2), round((float) $usd['ganado_eur'], 2)]);
        });
    }

    public function testLosInformesDeV2bSeImprimenConSuAlcance(): void
    {
        $this->withApp(function (): void {
            $this->datosAbiertas();
            $this->actingAs('full-access');
            $esperado = ['resumen' => 'Cartera abierta', 'embudo' => 'Detalle por etapa', 'seguimiento' => 'A-1',
                'clientes' => 'Dormido SL', 'resultados' => 'Éxito sobre cerradas', 'paises' => 'Exposición por moneda'];
            foreach ($esperado as $tipo => $texto) {
                $r = $this->request('GET', '/informes/' . $tipo . '?anio=' . self::ANIO);
                $this->assertSame(200, $r->status(), $tipo);
                $this->assertContains($texto, $r->body(), $tipo);
                $this->assertStringNotContains('<b>Vendedora</b>', $r->body(), "{$tipo}: escapado");
            }
            $this->assertContains('Situación a ' . date('d/m/Y'), $this->request('GET', '/informes/seguimiento')->body());
            $this->assertContains('informe-a4-horizontal.css', $this->request('GET', '/informes/resultados?anio=' . self::ANIO)->body());
        });

        $this->withApp(function (): void {
            ['vera' => $vera] = $this->datosAbiertas();
            $this->actingAs('comercial', $vera);
            $index = $this->request('GET', '/informes')->body();
            $this->assertContains('Embudo por etapas', $index);
            $this->assertContains('Vencidas y por vencer', $index);
            foreach (['Resumen ejecutivo', 'Por cliente', 'Ganadas frente a perdidas', 'Por país y moneda'] as $t) {
                $this->assertStringNotContains($t, $index, $t);
            }
            foreach (['resumen', 'clientes', 'resultados', 'paises'] as $tipo) {
                $this->assertSame(403, $this->request('GET', '/informes/' . $tipo)->status(), $tipo);
            }
            $seg = $this->request('GET', '/informes/seguimiento')->body();
            $this->assertContains('A-2', $seg);
            $this->assertStringNotContains('A-3', $seg, 'no ve las de otros');
        });
    }

    public function testFichaImprimibleConAlcanceYSinCostesParaLectura(): void
    {
        $this->withApp(function (): void {
            $this->datos();
            $propia = (int) $this->db->scalar("SELECT id FROM oportunidades WHERE nro_oferta = 'V-2'");
            $this->db->execute("UPDATE oportunidades SET observacion = 'Línea 1\n<script>x</script>', pedido_venta = 'PV-77' WHERE id = ?", [$propia]);
            $this->db->insert('oportunidad_log', ['oportunidad_id' => $propia, 'tipo_evento' => 'NOTA', 'nota' => 'Llamar el lunes', 'usuario' => 'vera']);

            $this->actingAs('full-access');
            $r = $this->request('GET', '/oportunidades/' . $propia . '/imprimir');
            $this->assertSame(200, $r->status());
            $html = $r->body();
            foreach (['Oportunidad V-2', 'informe-a4.css', 'img/brujula.svg', 'PV-77', 'Llamar el lunes', '<span>Coste</span>', '1 € = 1,1000 USD', 'Línea 1<br'] as $t) {
                $this->assertContains($t, $html, $t);
            }
            $this->assertStringNotContains('<script>x</script>', $html);
            $this->assertContains('/imprimir', $this->request('GET', '/oportunidades/' . $propia)->body(), 'botón en la ficha');
            $this->assertSame('oportunidad.impresa', $this->db->scalar("SELECT action FROM audit_logs WHERE action = 'oportunidad.impresa' ORDER BY id DESC LIMIT 1"));
        });

        $this->withApp(function (): void {
            ['vera' => $vera] = $this->datos();
            $propia = (int) $this->db->scalar("SELECT id FROM oportunidades WHERE nro_oferta = 'V-1'");
            $ajena = (int) $this->db->scalar("SELECT id FROM oportunidades WHERE nro_oferta = 'O-1'");
            $this->actingAs('lectura', $vera);
            $r = $this->request('GET', '/oportunidades/' . $propia . '/imprimir');
            $this->assertSame(200, $r->status());
            $this->assertStringNotContains('<span>Coste</span>', $r->body(), 'sin ver_costes no hay coste ni margen');
            $this->assertStringNotContains('<span>Margen</span>', $r->body());
            $this->assertSame(404, $this->request('GET', '/oportunidades/' . $ajena . '/imprimir')->status(), 'fuera de su alcance');
        });
    }
}
