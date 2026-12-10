<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\HttpTestCase;

require_once __DIR__ . '/DatosDeEjemplo.php';

final class DirectorioHttpTest extends HttpTestCase
{
    public function testAltaDeClienteConVariosContactosYPrincipal(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $otro = (int) $this->db->insert('contactos', ['nombre' => 'Segundo', 'es_cliente' => 1]);
            $this->actingAs('jefe-ventas');

            $r = $this->post('/clientes/guardar', [
                'nombre' => 'Cliente nuevo', 'pais_id' => (string) $d['pais'], 'email' => 'NUEVO@Test.local',
                'contactos_ids' => [(string) $d['contacto'], (string) $otro, '999999'], 'contacto_principal_id' => (string) $otro,
            ]);
            $this->assertRedirectContains('ok=created', $r);
            $id = (int) $this->db->scalar("SELECT id FROM clientes WHERE nombre = 'Cliente nuevo'");
            $this->assertSame('nuevo@test.local', $this->db->scalar('SELECT email FROM clientes WHERE id = ?', [$id]));
            $this->assertSame($otro, (int) $this->db->scalar('SELECT contacto_id FROM clientes WHERE id = ?', [$id]), 'principal en la columna heredada');
            $pivot = $this->db->select('SELECT contacto_id, es_principal FROM cliente_contactos WHERE cliente_id = ? ORDER BY contacto_id', [$id]);
            $this->assertSame(2, count($pivot), 'el contacto inexistente se descarta');
            $this->assertSame(1, (int) $this->db->scalar('SELECT es_principal FROM cliente_contactos WHERE cliente_id = ? AND contacto_id = ?', [$id, $otro]));
            $this->assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM audit_logs WHERE action = 'cliente.created' AND entity_id = ?", [(string) $id]));

            // Edición: quitar un contacto
            $this->assertRedirectContains('ok=updated', $this->post('/clientes/guardar', [
                'id' => (string) $id, 'nombre' => 'Cliente nuevo', 'contactos_ids' => [(string) $d['contacto']],
            ]));
            $this->assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM cliente_contactos WHERE cliente_id = ?', [$id]));
            $this->assertSame((int) $d['contacto'], (int) $this->db->scalar('SELECT contacto_id FROM clientes WHERE id = ?', [$id]));
        });
    }

    public function testBajaConOportunidadesEsLogicaYComercialNoGestiona(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $this->actingAs('comercial');
            $this->assertSame(200, $this->request('GET', '/clientes')->status(), 'el comercial ve clientes');
            $this->assertSame(403, $this->post("/clientes/{$d['cliente']}/eliminar")->status());
            $this->assertSame(403, $this->post('/proveedores/guardar', ['nombre' => 'X'])->status());

            $this->post('/logout');
            $this->actingAs('jefe-ventas');
            $this->assertRedirectContains('ok=deleted', $this->post("/clientes/{$d['cliente']}/eliminar"));
            $this->assertSame(0, (int) $this->db->scalar('SELECT activo FROM clientes WHERE id = ?', [$d['cliente']]), 'baja lógica: tiene oportunidades');
            $this->assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM audit_logs WHERE action = 'cliente.deactivated'"));
        });
    }

    public function testEquipoRespetaLasLongitudesDeLaBaseDeDatos(): void
    {
        $this->withApp(function (): void {
            DatosDeEjemplo::crear($this->db);
            $this->actingAs('jefe-ventas');
            $this->assertSame(422, $this->post('/equipo/guardar', ['nombre' => 'Ana', 'apellidos' => str_repeat('a', 101)])->status(), 'apellidos > 100: 422, no 500');
            $this->assertSame(422, $this->post('/equipo/guardar', ['nombre' => 'Ana', 'departamento_id' => 'DEMASIADO'])->status(), 'departamento > 5');
            $this->assertRedirectContains('/equipo', $this->post('/equipo/guardar', ['nombre' => 'Ana', 'apellidos' => str_repeat('a', 100), 'departamento_id' => 'TST']));
        });
    }
}
