<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Core\Spreadsheet\XlsxReader;
use App\Domain\Datos\ImportacionesPendientes;
use App\Domain\Datos\ImportadorDirectorio;
use App\Domain\Datos\ImportadorOportunidades as Imp;
use App\Domain\Datos\ResultadoImportacion as R;
use App\Tests\HttpTestCase;

/** V2-e: NIF/CIF y importación de contactos, clientes, proveedores y equipo. */
final class ImportarDirectorioHttpTest extends HttpTestCase
{
    private function imp(): ImportadorDirectorio
    {
        return $this->app->container()->get(ImportadorDirectorio::class);
    }

    public function testNifEnElFormularioNormalizadoYSinDuplicados(): void
    {
        $this->withApp(function (): void {
            $this->actingAs('jefe-ventas');
            $this->assertRedirectContains('ok=created', $this->post('/clientes/guardar', ['nombre' => 'Con NIF', 'nif' => ' b-12.345.678 ']));
            $this->assertSame('B12345678', $this->db->scalar("SELECT nif FROM clientes WHERE nombre = 'Con NIF'"));
            $this->assertSame(422, $this->post('/clientes/guardar', ['nombre' => 'Otro', 'nif' => 'B12345678'])->status(), 'NIF repetido');
            $this->assertSame(422, $this->post('/clientes/guardar', ['nombre' => 'Otro', 'nif' => 'B12_ñ'])->status(), 'caracteres no válidos');
            $id = (int) $this->db->scalar("SELECT id FROM clientes WHERE nombre = 'Con NIF'");
            $this->assertRedirectContains('ok=updated', $this->post('/clientes/guardar', ['id' => (string) $id, 'nombre' => 'Con NIF SL', 'nif' => 'B12345678']), 'el suyo no cuenta');
            $this->assertContains('B12345678', $this->request('GET', '/clientes?buscar=b1234')->body(), 'se busca por NIF');
            $this->assertRedirectContains('ok', $this->post('/proveedores/guardar', ['nombre' => 'Prov', 'nif' => 'B12345678']), 'clientes y proveedores son independientes');
            $filas = XlsxReader::leer($this->request('GET', '/exportar/clientes')->body(), 100);
            $this->assertSame('NIF/CIF', $filas[0][1]);
        });
    }

    public function testContactosClientesProveedoresYEquipo(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $imp = $this->imp();

            // Contactos: por email; Sí/No.
            $r = $imp->analizar('contactos', [['Nombre', 'Email', 'Teléfono', 'Es cliente', 'Es proveedor'],
                ['Ana Nueva', 'ANA@x.test', '600', 'Sí', 'no'],
                ['Carla cambiada', 'carla@test.local', '611', null, null],
                ['Malo', 'no-es-email', null, 'quizá', null],
                ['Ana Otra', 'ana@x.test', null, null, null]], Imp::ACTUALIZAR);
            $this->assertSame([R::NUEVA, R::ACTUALIZA, R::ERROR, R::ERROR], array_column($r->filas, 'estado'));
            $this->assertContains('no es un email válido', implode(' ', $r->filas[2]['errores']));
            $this->assertContains('debe ser Sí o No', implode(' ', $r->filas[2]['errores']));
            $this->assertContains('Repite el registro de la fila 2', implode(' ', $r->filas[3]['errores']));
            $this->assertSame(['nombre' => 'Carla cambiada', 'telefono' => '611'], $r->filas[1]['datos'], 'solo lo que cambia; vacío conserva');
            array_pop($r->filas);
            array_splice($r->filas, 2, 1);
            $hecho = $imp->aplicar('contactos', $r);
            $this->assertSame([1, 1], [$hecho['creadas'], $hecho['actualizadas']]);
            $ana = $this->db->selectOne("SELECT * FROM contactos WHERE email = 'ana@x.test'");
            $this->assertSame([1, 0], [(int) $ana['es_cliente'], (int) $ana['es_proveedor']]);

            // Clientes: por NIF, si no por nombre; país por ISO o nombre; contacto por email o nombre.
            $hoja = [['Nombre *', 'NIF/CIF', 'Ciudad', 'País', 'Contacto principal'],
                ['Astilleros Norte', 'A-11.111.111', 'Bilbao', 'es', 'ana@x.test'],
                ["cliente o'brien \"sa\"", 'B22222222', null, 'España', null],
                ['Sin país', null, null, 'Narnia', 'Nadie'],
                ['Otro con NIF repetido', 'A11111111', null, null, null]];
            $r = $imp->analizar('clientes', $hoja, Imp::OMITIR);
            $this->assertSame([R::NUEVA, R::OMITIDA, R::ERROR, R::ERROR], array_column($r->filas, 'estado'), 'el existente sin NIF se reconoce por nombre');
            $this->assertContains('El país «Narnia» no existe', implode(' ', $r->filas[2]['errores']));
            $this->assertContains('El contacto «Nadie» no existe', implode(' ', $r->filas[2]['errores']));
            $r = $imp->analizar('clientes', array_slice($hoja, 0, 3), Imp::ACTUALIZAR);
            $this->assertSame([R::NUEVA, R::ACTUALIZA], array_column($r->filas, 'estado'));
            $this->assertSame(['nif' => 'B22222222'], $r->filas[1]['datos'], 'recibe el NIF; el nombre igual no cambia');
            $imp->aplicar('clientes', $r);
            $norte = $this->db->selectOne("SELECT * FROM clientes WHERE nif = 'A11111111'");
            $this->assertSame('Bilbao', $norte['ciudad']);
            $this->assertSame((int) $d['pais'], (int) $norte['pais_id']);
            $this->assertSame((int) $ana['id'], (int) $norte['contacto_id']);
            $this->assertSame(1, (int) $this->db->scalar('SELECT es_principal FROM cliente_contactos WHERE cliente_id = ? AND contacto_id = ?', [$norte['id'], $ana['id']]));
            $this->assertSame('B22222222', $this->db->scalar('SELECT nif FROM clientes WHERE id = ?', [$d['cliente']]));

            // Mismo nombre con otro NIF: es otra empresa. Sin NIF y dos con ese nombre: ambiguo.
            $r = $imp->analizar('clientes', [['Nombre', 'NIF/CIF'], ['Astilleros Norte', 'C33333333']], Imp::OMITIR);
            $this->assertSame(R::NUEVA, $r->filas[0]['estado']);
            $imp->aplicar('clientes', $r);
            $r = $imp->analizar('clientes', [['Nombre'], ['ASTILLEROS norte']], Imp::OMITIR);
            $this->assertContains('añade el NIF/CIF', implode(' ', $r->filas[0]['errores']));

            // Proveedores: el contacto principal (Carla, también de proveedores) pasa a ser el principal.
            $r = $imp->analizar('proveedores', [['Nombre', 'Contacto principal'], ['Proveedor nuevo', 'Ana Nueva']], Imp::OMITIR);
            $this->assertContains('se marcará como contacto de proveedor', implode(' ', $r->filas[0]['notas']));
            $imp->aplicar('proveedores', $r);
            $this->assertSame(1, (int) $this->db->scalar('SELECT es_proveedor FROM contactos WHERE id = ?', [$ana['id']]));

            // Equipo: por email, si no por nombre y apellidos; departamento por nombre o código.
            $r = $imp->analizar('equipo', [['Nombre', 'Apellidos', 'Email', 'Departamento'],
                ['Vera', 'Vendedora', null, 'Departamento de prueba'],
                ['Nuevo', 'Comercial', 'nuevo@x.test', 'tst'],
                ['Sin', 'Dep', 'sin@x.test', 'Marketing']], Imp::ACTUALIZAR);
            $this->assertSame([R::OMITIDA, R::NUEVA, R::ERROR], array_column($r->filas, 'estado'));
            $this->assertSame('TST', $r->filas[1]['datos']['departamento_id']);
            $this->assertContains('El departamento «Marketing» no existe', implode(' ', $r->filas[2]['errores']));
        });
    }

    public function testFlujoHttpPermisosYAuditoria(): void
    {
        $this->withApp(function (): void {
            DatosDeEjemplo::crear($this->db);
            $uid = $this->actingAs('jefe-ventas');
            $pend = $this->app->container()->get(ImportacionesPendientes::class);

            $inicio = $this->request('GET', '/importar')->body();
            foreach (['/importar/contactos', '/importar/clientes', '/importar/proveedores', '/importar/equipo', '/importar/oportunidades'] as $ruta) {
                $this->assertContains($ruta, $inicio);
            }
            $this->assertContains('/importar/clientes', $this->request('GET', '/clientes')->body(), 'botón Importar');
            $this->assertSame(404, $this->request('GET', '/importar/usuarios')->status());
            foreach (['contactos', 'clientes', 'proveedores', 'equipo'] as $ent) {
                $this->assertSame(200, $this->request('GET', "/importar/{$ent}")->status(), $ent);
                $plantilla = XlsxReader::leer($this->request('GET', "/importar/{$ent}/plantilla")->body(), 10);
                $this->assertSame('Nombre *', $plantilla[0][0], "plantilla de {$ent}");
            }

            $tok = $pend->guardar($uid, 'clientes', 'clientes.xlsx', [['Nombre', 'NIF/CIF'], ['Importado SL', 'B99999999']]);
            $this->assertSame(404, $this->request('GET', "/importar/proveedores/{$tok}")->status(), 'el token es de una entidad');
            $this->assertTrue($pend->reclamar($tok), 'la primera petición lo reclama');
            $this->assertFalse($pend->reclamar($tok), 'una segunda simultánea no');
            $this->assertSame(404, $this->post("/importar/clientes/{$tok}/confirmar", ['modo' => 'omitir'])->status(), 'reclamada por otra petición: no se aplica');
            $this->assertSame(0, (int) $this->db->scalar("SELECT COUNT(*) FROM clientes WHERE nif = 'B99999999'"));
            $pend->liberar($tok);
            $this->assertContains('Importar 1 clientes', $this->request('GET', "/importar/clientes/{$tok}")->body());
            $this->assertRedirectContains('/importar/clientes?hecho=1&creadas=1', $this->post("/importar/clientes/{$tok}/confirmar", ['modo' => 'omitir']));
            $this->assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM clientes WHERE nif = 'B99999999' AND activo = 1"));
            $diff = json_decode((string) $this->db->scalar("SELECT diff_payload FROM audit_logs WHERE action = 'clientes.importados' ORDER BY id DESC LIMIT 1"), true);
            $this->assertSame(1, $diff['creadas']);
        });
    }

    public function testComercialSoloImportaOportunidades(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $this->actingAs('comercial', (int) $d['vendedor']);
            $inicio = $this->request('GET', '/importar')->body();
            $this->assertContains('/importar/oportunidades', $inicio);
            $this->assertStringNotContains('/importar/clientes', $inicio);
            $this->assertSame(403, $this->request('GET', '/importar/clientes')->status());
            $this->assertSame(403, $this->request('GET', '/importar/equipo/plantilla')->status());
            $this->assertStringNotContains('/importar/clientes', $this->request('GET', '/clientes')->body());
        });
    }
}
