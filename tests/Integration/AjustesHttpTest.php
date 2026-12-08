<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Domain\Crm\EtapaRepository;
use App\Domain\Empresa\LogoStore;
use App\Tests\HttpTestCase;

/** Ajustes: empresa y logo, etapas y estados editables, plantilla básica y permisos. */
final class AjustesHttpTest extends HttpTestCase
{
    public function testEmpresaEditableSoloPorElAdministradorYAuditada(): void
    {
        $this->withApp(function (): void {
            $this->db->insert('empresa', ['id' => 1, 'nombre' => 'Empresa Inicial']);
            $this->actingAs('full-access');

            $pagina = $this->request('GET', '/oportunidades')->body();
            $this->assertContains('topbar-company', $pagina, 'la empresa aparece arriba a la derecha');
            $this->assertContains('Empresa Inicial', $pagina);

            $r = $this->post('/ajustes/empresa', ['nombre' => 'Ñandú <b>S.L.</b>', 'web' => 'nandu.test', 'telefono' => '+34 600 000 000', 'email' => 'Hola@Nandu.test']);
            $this->assertRedirectContains('/crm/ajustes/empresa?ok=saved', $r);
            $fila = $this->db->selectOne('SELECT * FROM empresa WHERE id = 1');
            $this->assertSame('Ñandú <b>S.L.</b>', $fila['nombre']);
            $this->assertSame('https://nandu.test', $fila['web']);
            $this->assertContains('Ñandú &lt;b&gt;S.L.&lt;/b&gt;', $this->request('GET', '/ajustes/empresa')->body(), 'escapado');
            $this->assertSame('empresa.updated', $this->db->scalar("SELECT action FROM audit_logs WHERE entity_type = 'empresa' ORDER BY id DESC LIMIT 1"));

            $this->assertSame(422, $this->post('/ajustes/empresa', ['nombre' => '', 'web' => 'javascript:alert(1)'])->status());
            $this->assertSame('Ñandú <b>S.L.</b>', $this->db->scalar('SELECT nombre FROM empresa WHERE id = 1'), 'sin cambios si no valida');
        });

        $this->withApp(function (): void {
            $this->db->insert('empresa', ['id' => 1, 'nombre' => 'X']);
            $this->actingAs('jefe-ventas');
            $this->assertSame(403, $this->request('GET', '/ajustes/empresa')->status(), 'jefe de ventas: no toca la empresa');
            $this->assertSame(403, $this->post('/ajustes/empresa', ['nombre' => 'Otra'])->status());
            $this->assertSame(200, $this->request('GET', '/ajustes/etapas')->status(), 'pero sí las etapas');
        });
    }

    public function testLogoPublicoConCacheYSinFugasDeRuta(): void
    {
        if (!function_exists('imagepng')) {
            echo "\n  (logo omitido: sin GD)\n";
            return;
        }
        $this->withApp(function (): void {
            $this->db->insert('empresa', ['id' => 1, 'nombre' => 'Con logo']);
            $this->assertSame(404, $this->request('GET', '/empresa/logo')->status(), 'sin logo: 404');

            $logo = LogoStore::enStorage($this->storage)->guardarFichero(self::png(400, 100));
            $this->db->execute('UPDATE empresa SET logo = ? WHERE id = 1', [$logo]);

            $r = $this->request('GET', '/empresa/logo');
            $this->assertSame(200, $r->status(), 'público: también en el login');
            $this->assertSame('image/png', $r->header('Content-Type'));
            $this->assertContains('immutable', (string) $r->header('Cache-Control'));
            $this->assertContains('sandbox', (string) $r->header('Content-Security-Policy'));
            $this->assertSame(304, $this->request('GET', '/empresa/logo', [], ['HTTP_IF_NONE_MATCH' => (string) $r->header('ETag')])->status());

            $this->assertContains('/crm/empresa/logo?v=', $this->request('GET', '/login')->body(), 'logo en la pantalla de acceso');

            // Un valor manipulado en la BD no permite leer otros ficheros.
            $this->db->execute("UPDATE empresa SET logo = '../../config/app.php' WHERE id = 1");
            $this->assertSame(404, $this->request('GET', '/empresa/logo')->status());
        });
    }

    public function testEtapasYEstadosEditablesConPlantillaYProteccionDeUso(): void
    {
        $this->withApp(function (): void {
            // Partimos de cero, como una instalación nueva.
            $this->db->exec('DELETE FROM status_oferta');
            $this->db->exec('DELETE FROM estado_proceso');
            $this->actingAs('full-access');

            $this->assertContains('Primer paso', $this->request('GET', '/oportunidades')->body(), 'pide configurar las etapas');
            $this->assertContains('Usar la plantilla básica', $this->request('GET', '/ajustes/etapas')->body());

            $this->assertRedirectContains('ok=template', $this->post('/ajustes/etapas/plantilla'));
            $this->assertSame(count(EtapaRepository::PLANTILLA['etapa']), (int) $this->db->scalar('SELECT COUNT(*) FROM estado_proceso'));
            $this->assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM estado_proceso WHERE es_final = 1'));
            $this->assertRedirectContains('err=not_empty', $this->post('/ajustes/etapas/plantilla'), 'la plantilla nunca se mezcla');
            $this->assertStringNotContains('Primer paso', $this->request('GET', '/oportunidades')->body());

            // Alta, edición y reordenación
            $this->assertRedirectContains('ok=created', $this->post('/ajustes/estado/guardar', ['nombre' => 'Ganada <x>', 'color' => '#00AA00', 'tipo' => 'aceptada']));
            $ganada = (int) $this->db->scalar("SELECT id FROM status_oferta WHERE nombre = 'Ganada <x>'");
            $this->assertSame('#00aa00', $this->db->scalar('SELECT color FROM status_oferta WHERE id = ?', [$ganada]));
            $this->assertSame(422, $this->post('/ajustes/estado/guardar', ['nombre' => 'X', 'color' => 'red', 'tipo' => 'aceptada'])->status());
            $this->assertSame(422, $this->post('/ajustes/estado/guardar', ['nombre' => 'X', 'color' => '#000000', 'tipo' => 'inventado'])->status());

            $etapas = array_map('intval', array_column($this->db->select('SELECT id FROM estado_proceso ORDER BY orden'), 'id'));
            $this->post("/ajustes/etapa/{$etapas[1]}/mover", ['direccion' => 'subir']);
            $nuevas = array_map('intval', array_column($this->db->select('SELECT id FROM estado_proceso ORDER BY orden'), 'id'));
            $this->assertSame([$etapas[1], $etapas[0]], array_slice($nuevas, 0, 2), 'reordenada');
            $this->assertRedirectContains('ok=updated', $this->post('/ajustes/etapa/guardar', ['id' => (string) $etapas[0], 'nombre' => 'Primera', 'color' => '#123456', 'es_final' => '1']));
            $this->assertSame(1, (int) $this->db->scalar('SELECT es_final FROM estado_proceso WHERE id = ?', [$etapas[0]]));

            // Una etapa en uso no se borra; una libre sí.
            $this->db->insert('oportunidades', ['nro_oferta' => 'AJ-1', 'estado_proceso_id' => $etapas[2], 'status_oferta_id' => $ganada]);
            $this->assertRedirectContains('err=in_use', $this->post("/ajustes/etapa/{$etapas[2]}/eliminar"));
            $this->assertRedirectContains('ok=deleted', $this->post("/ajustes/etapa/{$etapas[3]}/eliminar"));
            $this->assertSame(0, (int) $this->db->scalar('SELECT COUNT(*) FROM estado_proceso WHERE id = ?', [$etapas[3]]));

            $acciones = array_column($this->db->select("SELECT action FROM audit_logs WHERE entity_type IN ('etapa', 'estado') ORDER BY id"), 'action');
            foreach (['etapa.template_loaded', 'estado.created', 'etapa.reordered', 'etapa.updated', 'etapa.deleted'] as $accion) {
                $this->assertTrue(in_array($accion, $acciones, true), "auditado: {$accion}");
            }
        });
    }

    public function testLosKpisUsanElTipoDelEstadoNoSuId(): void
    {
        $this->withApp(function (): void {
            $this->actingAs('full-access');
            // Un estado nuevo de tipo «aceptada» con un id cualquiera cuenta como éxito.
            $this->post('/ajustes/estado/guardar', ['nombre' => 'Firmado', 'color' => '#22c55e', 'tipo' => 'aceptada']);
            $firmado = (int) $this->db->scalar("SELECT id FROM status_oferta WHERE nombre = 'Firmado'");
            $this->assertTrue($firmado > 4);
            $this->db->insert('oportunidades', ['nro_oferta' => 'KPI-1', 'fecha_emision' => date('Y-m-d'), 'status_oferta_id' => $firmado,
                'estado_proceso_id' => 1, 'monto_ofertado' => '1000', 'monto_aprobado' => '800']);
            $kpi = (new \App\Domain\Crm\DashboardRepository($this->db))->datos((int) date('Y'), null, '');
            $this->assertSame(1, (int) $kpi['kpi']['aceptadas']);
        });
    }

    public function testComercialNoAccedeAAjustes(): void
    {
        $this->withApp(function (): void {
            $this->actingAs('comercial');
            foreach (['/ajustes', '/ajustes/etapas', '/ajustes/empresa'] as $ruta) {
                $this->assertSame(403, $this->request('GET', $ruta)->status(), $ruta);
            }
            $this->assertSame(403, $this->post('/ajustes/etapas/plantilla')->status());
            $this->assertStringNotContains('/crm/ajustes"', $this->request('GET', '/oportunidades')->body(), 'sin «Ajustes» en el menú');
        });
    }
}
