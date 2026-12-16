<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Core\Database\Connection;
use App\Tests\HttpTestCase;
use App\Tests\TestDatabase;

require_once __DIR__ . '/DatosDeEjemplo.php';

/** v2.1: comentarios de las oportunidades y país de la oportunidad = país de su comercial. */
final class ComentariosYPaisHttpTest extends HttpTestCase
{
    public function testComentariosSoloSeAnadenConAutorFechaYPermisos(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $uid = $this->actingAs('comercial', (int) $d['vendedor']);
            $op = (int) $d['op'];

            // Sin comentarios al crear: la ficha lo dice y ofrece la caja
            $ficha = $this->request('GET', "/oportunidades/{$op}")->body();
            $this->assertContains('Aún no hay comentarios.', $ficha);
            $this->assertContains('name="comentario"', $ficha);

            $this->assertSame(403, $this->request('POST', "/oportunidades/{$op}/comentarios", ['comentario' => 'x'])->status(), 'sin CSRF');
            $this->assertSame(422, $this->post("/oportunidades/{$op}/comentarios", ['comentario' => "  \n "])->status(), 'vacío');
            $this->assertSame(422, $this->post("/oportunidades/{$op}/comentarios", ['comentario' => str_repeat('a', 2001)])->status(), 'demasiado largo');
            $this->assertSame(404, $this->post("/oportunidades/{$d['opAjena']}/comentarios", ['comentario' => 'ajena'])->status(), 'fuera de su alcance');

            $this->assertRedirectContains("/oportunidades/{$op}", $this->post("/oportunidades/{$op}/comentarios", ['comentario' => "El cliente pide <b>prórroga</b>\nhasta enero"]));
            $c = $this->db->selectOne('SELECT * FROM oportunidad_comentarios WHERE oportunidad_id = ?', [$op]);
            $this->assertSame($uid, (int) $c['usuario_id']);
            $this->assertContains('Usuario t_comercial_', (string) $c['usuario'], 'guarda el nombre del autor');
            $this->assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM audit_logs WHERE action = 'oportunidad.comentada' AND entity_id = ?", [(string) $op]));

            $ficha = $this->request('GET', "/oportunidades/{$op}")->body();
            $this->assertContains('El cliente pide &lt;b&gt;prórroga&lt;/b&gt;<br />', $ficha, 'escapado y con saltos de línea');
            $this->assertContains(date('d/m/Y', strtotime((string) $c['created_at'])), $ficha);
            $this->assertContains((string) $c['usuario'], $ficha);

            // Desde «Editar»: opcional; si se escribe, se añade al guardar junto con los cambios
            $base = ['nro_oferta' => 'OF-T-001', 'fecha_emision' => date('Y-m-d'), 'fecha_vencimiento' => date('Y-m-d'), 'referencia' => 'Ref',
                'cliente_id' => (string) $d['cliente'], 'comercial_id' => (string) $d['vendedor'], 'estado_proceso_id' => '1', 'status_oferta_id' => '2'];
            $this->post("/oportunidades/{$op}", $base + ['comentario' => '']);
            $this->assertSame(1, (int) $this->db->scalar('SELECT COUNT(*) FROM oportunidad_comentarios WHERE oportunidad_id = ?', [$op]), 'vacío: no añade');
            $this->assertSame(422, $this->post("/oportunidades/{$op}", $base + ['status_oferta_id' => '3', 'comentario' => str_repeat('b', 2001)])->status());
            $this->assertSame(2, (int) $this->db->scalar('SELECT status_oferta_id FROM oportunidades WHERE id = ?', [$op]), 'comentario no válido: no guarda nada');
            $this->post("/oportunidades/{$op}", $base + ['comentario' => 'Pasa a negociación']);
            $this->assertSame(['Pasa a negociación', 'El cliente pide <b>prórroga</b>' . "\n" . 'hasta enero'],
                array_column($this->db->select('SELECT texto FROM oportunidad_comentarios WHERE oportunidad_id = ? ORDER BY id DESC', [$op]), 'texto'));
            $editar = $this->request('GET', "/oportunidades/{$op}/editar")->body();
            $this->assertContains('Pasa a negociación', $editar, 'la edición muestra el histórico');
            $this->assertTrue(strpos($editar, 'Pasa a negociación') < strpos($editar, 'prórroga'), 'el más reciente primero');

            // La ficha impresa también los lleva
            $this->assertContains('Pasa a negociación', $this->request('GET', "/oportunidades/{$op}/imprimir")->body());

            // No hay rutas para editar ni borrar comentarios
            $this->assertSame(404, $this->post("/oportunidades/{$op}/comentarios/1/eliminar")->status());
        });
    }

    public function testLaBaseDeDatosUsaLaHoraDeLaAplicacion(): void
    {
        $this->withApp(function (): void {
            // Los comentarios (y el historial) se fechan con DEFAULT current_timestamp: debe ser la hora que
            // muestra PHP. Conexión nueva, como en cada petición (la de los tests se comparte entre tests).
            $db = new Connection(['driver' => 'mysql', 'database' => (string) $this->db->scalar('SELECT DATABASE()')] + (array) TestDatabase::credentials());
            $bd = (string) $db->scalar('SELECT NOW()');
            $this->assertTrue(abs(strtotime($bd) - time()) < 120, "NOW() de la BD ({$bd}) = hora de la aplicación (" . date('Y-m-d H:i:s T') . ')');
        });
    }

    public function testLecturaVeLosComentariosPeroNoComenta(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $this->db->insert('oportunidad_comentarios', ['oportunidad_id' => $d['op'], 'usuario' => 'Ana', 'texto' => 'Visible para lectura']);
            $this->actingAs('lectura', (int) $d['vendedor']);
            $ficha = $this->request('GET', "/oportunidades/{$d['op']}")->body();
            $this->assertContains('Visible para lectura', $ficha);
            $this->assertStringNotContains('name="comentario"', $ficha);
            $this->assertSame(403, $this->post("/oportunidades/{$d['op']}/comentarios", ['comentario' => 'no'])->status());
        });
    }

    public function testElPaisDeLaOportunidadEsElDeSuComercial(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $pt = (int) ($this->db->scalar("SELECT id FROM paises WHERE codigo = 'PT'") ?? $this->db->insert('paises', ['nombre' => 'Portugal', 'codigo' => 'PT']));
            $fr = (int) ($this->db->scalar("SELECT id FROM paises WHERE codigo = 'FR'") ?? $this->db->insert('paises', ['nombre' => 'Francia', 'codigo' => 'FR']));
            $luis = (int) $this->db->insert('vendedores', ['nombre' => 'Luis', 'apellidos' => 'Lisboa', 'pais_id' => $pt, 'activo' => 1]);
            $this->actingAs('jefe-ventas');

            // Alta: el país sale del comercial (el cliente es de España)
            $base = ['fecha_emision' => '2026-12-01', 'fecha_vencimiento' => '2026-12-31', 'referencia' => 'Lisboa', 'cliente_id' => (string) $d['cliente'],
                'estado_proceso_id' => '1', 'status_oferta_id' => '1', 'monto_ofertado' => '100'];
            $this->post('/oportunidades', $base + ['nro_oferta' => 'OF-PT-1', 'comercial_id' => (string) $luis, 'quien_oferta_id' => (string) $d['vendedor']]);
            $id = (int) $this->db->scalar("SELECT id FROM oportunidades WHERE nro_oferta = 'OF-PT-1'");
            $this->assertSame($pt, (int) $this->db->scalar('SELECT pais_id FROM oportunidades WHERE id = ?', [$id]), 'del comercial, no de quien oferta ni del cliente');
            $this->assertContains('data-pais="Portugal"', $this->request('GET', '/oportunidades')->body(), 'el formulario muestra el país del comercial');

            // Cambiar de comercial cambia el país
            $this->post("/oportunidades/{$id}", $base + ['nro_oferta' => 'OF-PT-1', 'comercial_id' => (string) $d['vendedor']]);
            $this->assertSame((int) $d['pais'], (int) $this->db->scalar('SELECT pais_id FROM oportunidades WHERE id = ?', [$id]));
            $this->post("/oportunidades/{$id}", $base + ['nro_oferta' => 'OF-PT-1', 'comercial_id' => (string) $luis]);

            // Si el comercial cambia de país en Equipo, sus oportunidades lo siguen (sin tocar la fecha de modificación)
            $this->db->execute("UPDATE oportunidades SET updated_at = '2026-01-01 10:00:00' WHERE id = ?", [$id]);
            $this->post('/equipo/guardar', ['id' => (string) $luis, 'nombre' => 'Luis', 'apellidos' => 'Lisboa', 'pais_id' => (string) $fr]);
            $this->assertSame($fr, (int) $this->db->scalar('SELECT pais_id FROM oportunidades WHERE id = ?', [$id]));
            $this->assertSame('2026-01-01 10:00:00', (string) $this->db->scalar('SELECT updated_at FROM oportunidades WHERE id = ?', [$id]));
            $this->assertContains('Francia', $this->request('GET', "/oportunidades/{$id}")->body());

            // El informe agrupa por el país del comercial
            $inf = $this->request('GET', '/informes/paises?anio=2026')->body();
            $this->assertContains('Ganado por país del comercial', $inf);
            $this->assertContains('Francia', $inf);
        });
    }
}
