<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\HttpTestCase;

require_once __DIR__ . '/DatosDeEjemplo.php';

/** Oportunidades: alcance (IDOR), alta, edición, Kanban (API) e historial. */
final class OportunidadesHttpTest extends HttpTestCase
{
    public function testComercialSoloVeYTocaSusOportunidades(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $this->actingAs('comercial', (int) $d['vendedor']);

            $lista = $this->request('GET', '/oportunidades?vista=lista')->body();
            $this->assertContains('OF-T-001', $lista);
            $this->assertStringNotContains('OF-T-002', $lista, 'no ve la de otro vendedor');
            $this->assertContains('Referencia &lt;i&gt;de prueba&lt;/i&gt;', $lista, 'referencia escapada');

            $this->assertSame(200, $this->request('GET', "/oportunidades/{$d['op']}")->status());
            $this->assertSame(200, $this->request('GET', "/oportunidades/{$d['op']}/editar")->status());

            // La ajena: 404 en ficha, edición, actualización y API (no se revela su existencia)
            $ajena = (int) $d['opAjena'];
            $this->assertSame(404, $this->request('GET', "/oportunidades/{$ajena}")->status());
            $this->assertSame(404, $this->request('GET', "/oportunidades/{$ajena}/editar")->status());
            $this->assertSame(404, $this->post("/oportunidades/{$ajena}", ['nro_oferta' => 'HACK', 'comercial_id' => (string) $d['vendedor']])->status());
            $this->assertSame(404, $this->postJson("/api/oportunidades/{$ajena}/proceso", ['estado_proceso_id' => 5])->status());
            $this->assertSame('OF-T-002', $this->db->scalar('SELECT nro_oferta FROM oportunidades WHERE id = ?', [$ajena]));
            $this->assertSame(2, (int) $this->db->scalar('SELECT estado_proceso_id FROM oportunidades WHERE id = ?', [$ajena]));

            // El comercial no puede eliminar (ni siquiera las suyas)
            $this->assertSame(403, $this->post("/oportunidades/{$d['op']}/eliminar")->status());

            // Alta: debe figurar él; si no, 422
            $base = ['fecha_emision' => '2026-12-01', 'fecha_vencimiento' => '2026-12-31', 'referencia' => 'Prueba', 'cliente_id' => (string) $d['cliente'], 'estado_proceso_id' => '1', 'status_oferta_id' => '1'];
            $this->assertSame(422, $this->post('/oportunidades', $base + ['nro_oferta' => 'OF-X-1', 'comercial_id' => (string) $d['otroVendedor']])->status());
            $this->assertRedirectContains('/crm/oportunidades?ok=1', $this->post('/oportunidades', $base + ['nro_oferta' => 'OF-X-2', 'comercial_id' => (string) $d['vendedor'], 'monto_ofertado' => '1.234,50']));
            $this->assertSame('1234.50', (string) $this->db->scalar("SELECT monto_ofertado FROM oportunidades WHERE nro_oferta = 'OF-X-2'"), 'acepta coma decimal');
            // ... y no puede «regalarla» a otro al editar
            $nueva = (int) $this->db->scalar("SELECT id FROM oportunidades WHERE nro_oferta = 'OF-X-2'");
            $this->assertSame(422, $this->post("/oportunidades/{$nueva}", $base + ['nro_oferta' => 'OF-X-2', 'comercial_id' => (string) $d['otroVendedor']])->status());
        });
    }

    public function testKanbanMueveConCsrfYRegistraUsuarioEnHistorial(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $this->actingAs('comercial', (int) $d['vendedor']);
            $username = (string) $this->db->scalar('SELECT username FROM usuarios WHERE vendedor_id = ? ORDER BY id DESC LIMIT 1', [$d['vendedor']]);

            $this->assertSame(403, $this->postJson("/api/oportunidades/{$d['op']}/proceso", ['estado_proceso_id' => 3], false)->status(), 'sin CSRF');
            $this->assertSame(422, $this->postJson("/api/oportunidades/{$d['op']}/proceso", ['estado_proceso_id' => 999])->status(), 'etapa inexistente');

            $r = $this->postJson("/api/oportunidades/{$d['op']}/proceso", ['estado_proceso_id' => 3]);
            $this->assertSame(200, $r->status());
            $this->assertSame(true, json_decode($r->body(), true)['changed']);
            $log = $this->db->selectOne("SELECT usuario, nota FROM oportunidad_log WHERE oportunidad_id = ? AND tipo_evento = 'CAMBIO_PROCESO' ORDER BY id DESC LIMIT 1", [$d['op']]);
            $this->assertSame($username, $log['usuario'], 'el historial registra el usuario real');
            $this->assertSame('Movido desde Kanban', $log['nota']);
            $this->assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM audit_logs WHERE action = 'oportunidad.moved' AND entity_id = ?", [(string) $d['op']]));

            // La ficha muestra el historial
            $this->assertContains('Movido desde Kanban', $this->request('GET', "/oportunidades/{$d['op']}")->body());
        });
    }

    public function testJefeDeVentasVeTodasYElimina(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $this->actingAs('jefe-ventas');
            $lista = $this->request('GET', '/oportunidades')->body();
            $this->assertContains('OF-T-001', $lista);
            $this->assertContains('OF-T-002', $lista);
            $this->assertRedirectContains('ok=deleted', $this->post("/oportunidades/{$d['opAjena']}/eliminar"));
            $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM oportunidades WHERE id = ?', [$d['opAjena']]));
            $this->assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM audit_logs WHERE action = 'oportunidad.deleted'"));
        });
    }

    public function testReferenciasInexistentesDan422YNo500(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $this->actingAs('jefe-ventas');
            $base = ['nro_oferta' => 'OF-REF-1', 'fecha_emision' => '2026-12-01', 'fecha_vencimiento' => '2026-12-31', 'referencia' => 'Prueba',
                'cliente_id' => (string) $d['cliente'], 'comercial_id' => (string) $d['vendedor']];
            foreach (['cliente_id' => '999999', 'proveedor_id' => '999999', 'comercial_id' => '999999', 'departamento_id' => 'NOEX', 'estado_proceso_id' => '99'] as $campo => $valor) {
                $r = $this->post('/oportunidades', [$campo => $valor] + $base);
                $this->assertSame(422, $r->status(), "{$campo} inexistente");
                $this->assertContains($campo, $r->body());
            }
            $this->assertSame(0, (int) $this->db->scalar("SELECT COUNT(*) FROM oportunidades WHERE nro_oferta = 'OF-REF-1'"));
            $this->assertSame(422, $this->post("/oportunidades/{$d['op']}", ['nro_oferta' => 'OF-T-001', 'cliente_id' => '999999'])->status());
        });
    }

    public function testUsuarioSinVendedorYSinVerTodasNoVeNinguna(): void
    {
        $this->withApp(function (): void {
            DatosDeEjemplo::crear($this->db);
            $this->actingAs('lectura');
            $body = $this->request('GET', '/oportunidades')->body();
            $this->assertStringNotContains('OF-T-001', $body);
            $this->assertStringNotContains('OF-T-002', $body);
        });
    }
}
