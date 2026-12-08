<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\HttpTestCase;

final class PaisesHttpTest extends HttpTestCase
{
    public function testJefeDeVentasGestionaPaisesYQuedaAuditado(): void
    {
        $this->withApp(function (): void {
            $this->actingAs('jefe-ventas');

            $page = $this->request('GET', '/paises');
            $this->assertSame(200, $page->status());
            $this->assertContains('España', $page->body());
            $this->assertStringNotContains('onclick=', $page->body(), 'sin manejadores inline (CSP)');

            $r = $this->post('/paises/guardar', ['nombre' => 'Argentina <script>', 'codigo' => 'ar']);
            $this->assertRedirectContains('/crm/paises?ok=created', $r);
            $id = (int) $this->db->scalar("SELECT id FROM paises WHERE codigo = 'AR'");
            $this->assertTrue($id > 0);
            $this->assertContains('Argentina &lt;script&gt;', $this->request('GET', '/paises')->body(), 'el nombre se escapa');

            $this->assertRedirectContains('ok=deleted', $this->post("/paises/{$id}/eliminar"));
            $this->assertSame(0, (int) $this->db->scalar('SELECT activo FROM paises WHERE id = ?', [$id]));
            $acciones = array_column($this->db->select("SELECT action FROM audit_logs WHERE entity_type = 'pais' AND entity_id = ?", [(string) $id]), 'action');
            $this->assertSame(['pais.created', 'pais.deleted'], $acciones);
        });
    }

    public function testComercialNoPuedeGestionarCatalogos(): void
    {
        $this->withApp(function (): void {
            $this->actingAs('comercial');
            $this->assertSame(403, $this->request('GET', '/paises')->status());
            $this->assertSame(403, $this->post('/paises/guardar', ['nombre' => 'X', 'codigo' => 'XX'])->status());
            $this->assertSame(0, (int) $this->db->scalar("SELECT COUNT(*) FROM paises WHERE codigo = 'XX'"));
        });
    }

    public function testSinCsrfOSinSesionSeRechaza(): void
    {
        $this->withApp(function (): void {
            // Sin sesión: redirección al login (GET) o 401 (POST).
            $this->assertRedirectContains('/crm/login?next=%2Fpaises', $this->request('GET', '/paises'));
            $this->assertSame(401, $this->post('/paises/guardar', ['nombre' => 'X', 'codigo' => 'XX'])->status());

            $this->actingAs('full-access');
            $this->assertSame(403, $this->request('POST', '/paises/guardar', ['nombre' => 'X', 'codigo' => 'XX'])->status(), 'sin token CSRF');
            $this->assertSame(405, $this->request('GET', '/paises/1/eliminar')->status(), 'borrar por GET no existe');
            $this->assertSame(0, (int) $this->db->scalar("SELECT COUNT(*) FROM paises WHERE codigo = 'XX'"));
        });
    }
}
