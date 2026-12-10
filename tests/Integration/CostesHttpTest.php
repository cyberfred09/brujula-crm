<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Crm\DashboardRepository;
use App\Domain\Crm\TipoCambioService;
use App\Tests\FakeTiposCambio;
use App\Tests\HttpTestCase;

require_once __DIR__ . '/DatosDeEjemplo.php';

/** v1.1: coste, margen, multimoneda, permisos de costes y KPI del dashboard. */
final class CostesHttpTest extends HttpTestCase
{
    private function base(array $d): array
    {
        return ['fecha_emision' => date('Y') . '-03-15', 'fecha_vencimiento' => date('Y') . '-04-15', 'referencia' => 'Prueba', 'cliente_id' => (string) $d['cliente'], 'departamento_id' => 'TST',
            'estado_proceso_id' => '1', 'status_oferta_id' => '1', 'comercial_id' => (string) $d['vendedor']];
    }

    public function testTiposDeCambioDelBceYExchangeRateApiConCacheYSinConexion(): void
    {
        $this->withApp(function (): void {
            $svc = new TipoCambioService($this->db, FakeTiposCambio::fetch(...));
            $tasas = $svc->actualizar();
            $this->assertSame(1.1, $tasas['USD'], 'USD del BCE (no de ExchangeRate-API)');
            $this->assertSame(1000.0, $tasas['CLP'], 'CLP de ExchangeRate-API (el BCE no lo publica)');
            $this->assertSame('BCE', $svc->ultima('USD')['fuente']);
            $this->assertSame('ExchangeRate-API', $svc->ultima('CLP')['fuente']);
            $this->assertSame(1.0, $svc->tasa('EUR')['tasa']);
            // Un tipo más reciente de la fuente secundaria no desplaza al del BCE de hace pocos días
            $this->db->execute("INSERT INTO tipos_cambio (moneda, fecha, tasa, fuente) VALUES ('USD', ?, 1.05, 'ExchangeRate-API')", [date('Y-m-d')]);
            $this->db->execute("UPDATE tipos_cambio SET fecha = ? WHERE moneda = 'USD' AND fuente = 'BCE'", [date('Y-m-d', strtotime('-2 days'))]);
            $this->assertSame('BCE', $svc->ultima('USD')['fuente'], 'BCE reciente tiene prioridad');
            $this->db->execute("UPDATE tipos_cambio SET fecha = ? WHERE moneda = 'USD' AND fuente = 'BCE'", [date('Y-m-d', strtotime('-10 days'))]);
            $this->assertSame('ExchangeRate-API', $svc->ultima('USD')['fuente'], 'BCE antiguo: el más reciente');
            $this->db->execute("DELETE FROM tipos_cambio WHERE moneda = 'USD' AND fuente = 'ExchangeRate-API'");
            $this->db->execute("UPDATE tipos_cambio SET fecha = ? WHERE moneda = 'USD'", [FakeTiposCambio::FECHA]);
            $this->assertSame(null, $svc->tasa('XXX'));

            FakeTiposCambio::$sinConexion = true;
            $offline = new TipoCambioService($this->db, FakeTiposCambio::fetch(...));
            $this->assertSame(1.1, $offline->tasa('USD')['tasa'], 'sin conexión: último guardado');
            $this->assertSame(FakeTiposCambio::FECHA, $offline->tasa('USD')['fecha']);
            $offline->actualizar();
            $this->assertSame(['BCE', 'ExchangeRate-API'], array_keys($offline->errores()), 'se informa de qué fuente falla');
        });
    }

    public function testComercialRegistraEnUsdConCosteYVeSuMargen(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $this->actingAs('comercial', (int) $d['vendedor']);
            $r = $this->post('/oportunidades', $this->base($d) + [
                'nro_oferta' => 'OF-USD-1', 'moneda' => 'USD', 'monto_ofertado' => '1100', 'monto_coste' => '825',
            ]);
            $this->assertRedirectContains('ok=1', $r);
            $op = $this->db->selectOne("SELECT * FROM oportunidades WHERE nro_oferta = 'OF-USD-1'");
            $this->assertSame('USD', $op['moneda']);
            $this->assertSame('825.00', (string) $op['monto_coste']);
            $this->assertSame(1.1, (float) $op['tasa_eur'], 'tipo de cambio congelado al guardar');

            $lista = $this->request('GET', '/oportunidades?vista=lista')->body();
            $this->assertContains('1.100,00 US$', $lista, 'importe en la moneda introducida');
            $this->assertContains('275,00 US$', $lista, 'margen en su moneda');
            $this->assertContains('25,0 %', $lista, 'margen %');

            $ficha = $this->request('GET', '/oportunidades/' . (int) $op['id'])->body();
            $this->assertContains('Equivalente en EUR', $ficha);
            $this->assertContains('1.000,00 €', $ficha, '1100 USD / 1,10');

            // Cambio de coste: historial con el usuario
            $this->post('/oportunidades/' . (int) $op['id'], $this->base($d) + ['nro_oferta' => 'OF-USD-1', 'moneda' => 'USD', 'monto_ofertado' => '1100', 'monto_coste' => '900']);
            $this->assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM oportunidad_log WHERE oportunidad_id = ? AND campo = 'monto_coste'", [(int) $op['id']]));
            $this->assertSame(422, $this->post('/oportunidades', $this->base($d) + ['nro_oferta' => 'OF-X', 'moneda' => 'XXX'])->status(), 'moneda no admitida');
        });
    }

    public function testSinPermisoNoSeVenNiSeModificanCostes(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $this->db->execute('UPDATE oportunidades SET monto_coste = 777.77 WHERE id = ?', [$d['op']]);

            // Lectura: sin costes en lista ni ficha
            $this->actingAs('lectura', (int) $d['vendedor']);
            foreach (['/oportunidades?vista=lista', '/oportunidades/' . $d['op']] as $ruta) {
                $html = $this->request('GET', $ruta)->body();
                $this->assertStringNotContains('777,77', $html, "{$ruta}: sin coste");
                $this->assertStringNotContains('Margen', $html, "{$ruta}: sin margen");
            }
            $this->post('/logout');

            // Rol con edición pero sin ver_costes: el coste enviado se ignora
            $this->db->insert('roles', ['name' => 'Editor sin costes', 'slug' => 'editor-sin-costes', 'description' => 'test']);
            $rid = (int) $this->db->scalar("SELECT id FROM roles WHERE slug = 'editor-sin-costes'");
            foreach (['oportunidades.ver', 'oportunidades.ver_todas', 'oportunidades.editar'] as $perm) {
                $this->db->execute('INSERT INTO role_permissions (role_id, permission_id) SELECT ?, id FROM permissions WHERE name = ?', [$rid, $perm]);
            }
            $this->actingAs('editor-sin-costes');
            $this->assertStringNotContains('monto_coste', $this->request('GET', '/oportunidades/' . $d['op'] . '/editar')->body());
            $this->post('/oportunidades/' . $d['op'], $this->base($d) + ['nro_oferta' => 'OF-T-001', 'monto_ofertado' => '1500.50', 'monto_coste' => '1']);
            $this->assertSame('777.77', (string) $this->db->scalar('SELECT monto_coste FROM oportunidades WHERE id = ?', [$d['op']]), 'coste intacto');
        });
    }

    public function testDashboardMargenesEnEurPorCompaniaVendedorYPeriodo(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $this->db->execute('UPDATE oportunidades SET fecha_emision = NULL WHERE id IN (?, ?)', [$d['op'], $d['opAjena']]);
            $anio = (int) date('Y');
            // EUR aceptada: precio = aprobado 1200, coste 600
            $this->db->insert('oportunidades', ['nro_oferta' => 'M-1', 'fecha_emision' => "{$anio}-01-10", 'comercial_id' => $d['vendedor'], 'departamento_id' => 'TST',
                'monto_ofertado' => '1000', 'monto_aprobado' => '1200', 'monto_coste' => '600', 'status_oferta_id' => 3, 'estado_proceso_id' => 2, 'moneda' => 'EUR', 'pedido_venta' => 'PV-1']);
            // USD no aceptada: precio = ofertado 1100 USD = 1000 €, coste 550 USD = 500 €
            $this->db->insert('oportunidades', ['nro_oferta' => 'M-2', 'fecha_emision' => "{$anio}-04-20", 'comercial_id' => $d['otroVendedor'], 'departamento_id' => 'TST',
                'monto_ofertado' => '1100', 'monto_coste' => '550', 'status_oferta_id' => 2, 'estado_proceso_id' => 1, 'moneda' => 'USD', 'tasa_eur' => '1.1', 'tasa_fecha' => "{$anio}-04-20"]);
            // CLP sin tipo de cambio: se excluye y se avisa
            $this->db->insert('oportunidades', ['nro_oferta' => 'M-3', 'fecha_emision' => "{$anio}-05-01", 'monto_ofertado' => '1000000', 'monto_coste' => '1',
                'status_oferta_id' => 1, 'estado_proceso_id' => 1, 'moneda' => 'CLP']);

            $m = (new DashboardRepository($this->db))->margenes($anio, null, '', 'trimestre');
            $this->assertSame(2200.0, round((float) $m['total']['precio'], 2), 'precio total en EUR');
            $this->assertSame(1100.0, round((float) $m['total']['coste'], 2));
            $this->assertSame(1100.0, round((float) $m['total']['margen'], 2), 'margen total compañía');
            $this->assertSame(1, $m['sinTasa'], 'CLP sin tipo de cambio');
            $this->assertSame(2, count($m['porVendedor']));
            $this->assertSame(["{$anio}-T1", "{$anio}-T2"], array_column($m['porPeriodo'], 'etiqueta'));
            $this->assertSame(['PV-1'], array_column($m['porPedido'], 'etiqueta'));
            $this->assertSame('M-1', $m['porOportunidad'][0]['nro_oferta'], 'ranking por margen');

            $this->actingAs('jefe-ventas');
            $html = $this->request('GET', "/dashboard?anio={$anio}&agrupar=trimestre")->body();
            $this->assertContains('Costes y márgenes', $html);
            $this->assertContains('50,0 %', $html, 'margen % ponderado = 1 − 1100/2200');
            $this->assertContains('en otra moneda sin tipo de cambio', $html);

            $this->post('/logout');
            $this->actingAs('comercial', (int) $d['vendedor']);
            $this->assertSame(403, $this->request('GET', '/dashboard')->status(), 'el comercial no ve el dashboard global');
        });
    }
}
