<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Crm\MonedasDelMundo;
use App\Tests\HttpTestCase;

/** Ajustes → Monedas y su efecto en las oportunidades. */
final class MonedasHttpTest extends HttpTestCase
{
    public function testGestionDeMonedas(): void
    {
        $this->withApp(function (): void {
            $this->actingAs('jefe-ventas');
            $pagina = $this->request('GET', '/ajustes/monedas')->body();
            $this->assertContains('Moneda base', $pagina);
            $this->assertContains('Cargar todas las monedas del mundo (faltan 145)', $pagina);
            $this->assertStringNotContains('onclick=', $pagina);

            // Añadir una
            $this->assertRedirectContains('ok=added', $this->post('/ajustes/monedas/anadir', ['codigo' => 'jpy']));
            $this->assertSame(1, (int) $this->db->scalar("SELECT activa FROM monedas WHERE codigo = 'JPY'"));
            $this->assertSame(422, $this->post('/ajustes/monedas/anadir', ['codigo' => 'XXX'])->status());

            // Desactivar: deja de ofrecerse en oportunidades nuevas
            $this->assertRedirectContains('ok=disabled', $this->post('/ajustes/monedas/MAD/estado', ['activa' => '0']));
            $form = $this->request('GET', '/oportunidades')->body();
            $this->assertStringNotContains('value="MAD"', $form);
            $this->assertContains('value="JPY"', $form);
            $this->assertSame(422, $this->post('/ajustes/monedas/EUR/estado', ['activa' => '0'])->status(), 'el EUR no se desactiva');

            // Cargar todas: solo las que faltan, sin reactivar las desactivadas
            $this->assertRedirectContains('n=144', $this->post('/ajustes/monedas/cargar-todas'));
            $this->assertSame(count(MonedasDelMundo::LISTA), (int) $this->db->scalar('SELECT COUNT(*) FROM monedas'));
            $this->assertSame(0, (int) $this->db->scalar("SELECT activa FROM monedas WHERE codigo = 'MAD'"));
            $this->assertRedirectContains('n=0', $this->post('/ajustes/monedas/cargar-todas'));

            $acciones = array_column($this->db->select("SELECT action FROM audit_logs WHERE entity_type = 'moneda' ORDER BY id"), 'action');
            $this->assertSame(['moneda.added', 'moneda.disabled', 'moneda.world_loaded'], $acciones);
        });
    }

    public function testOportunidadesSoloEnMonedasActivas(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $this->actingAs('full-access');
            $base = ['fecha_emision' => '2026-12-01', 'fecha_vencimiento' => '2026-12-31', 'referencia' => 'Prueba', 'cliente_id' => (string) $d['cliente'],
                'comercial_id' => (string) $d['vendedor'], 'estado_proceso_id' => '1', 'status_oferta_id' => '1', 'monto_ofertado' => '100'];

            $this->assertSame(422, $this->post('/oportunidades', $base + ['nro_oferta' => 'M-1', 'moneda' => 'JPY'])->status(), 'JPY no está');
            $this->assertRedirectContains('ok=1', $this->post('/oportunidades', $base + ['nro_oferta' => 'M-2', 'moneda' => 'USD']));
            $id = (int) $this->db->scalar("SELECT id FROM oportunidades WHERE nro_oferta = 'M-2'");

            // Se desactiva el USD: la oportunidad existente se sigue editando con su moneda, pero no se puede elegir de nuevo.
            $this->post('/ajustes/monedas/USD/estado', ['activa' => '0']);
            $this->assertContains('value="USD"', $this->request('GET', "/oportunidades/{$id}/editar")->body());
            $this->assertRedirectContains("/oportunidades/{$id}", $this->post("/oportunidades/{$id}", ['nro_oferta' => 'M-2', 'moneda' => 'USD', 'monto_ofertado' => '200'] + $base));
            $this->assertSame('200.00', $this->db->scalar('SELECT monto_ofertado FROM oportunidades WHERE id = ?', [$id]));
            $this->assertSame(422, $this->post('/oportunidades', $base + ['nro_oferta' => 'M-3', 'moneda' => 'USD'])->status());
        });
    }

    public function testComercialNoGestionaMonedas(): void
    {
        $this->withApp(function (): void {
            $this->actingAs('comercial');
            $this->assertSame(403, $this->request('GET', '/ajustes/monedas')->status());
            $this->assertSame(403, $this->post('/ajustes/monedas/cargar-todas')->status());
            $this->assertSame(0, (int) $this->db->scalar("SELECT COUNT(*) FROM monedas WHERE codigo = 'JPY'"));
        });
    }
}
