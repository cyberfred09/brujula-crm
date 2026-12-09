<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Core\Spreadsheet\XlsxReader;
use App\Domain\Datos\ImportacionesPendientes;
use App\Domain\Datos\ImportadorOportunidades;
use App\Domain\Datos\ResultadoImportacion as R;
use App\Tests\HttpTestCase;

/** V2-d: importar oportunidades (vista previa, todo o nada, alcance, permisos, historial y auditoría). */
final class ImportarHttpTest extends HttpTestCase
{
    private const CABECERA = ['Nº oferta', 'Fecha de emisión', 'Fecha de vencimiento', 'Referencia', 'Cliente', 'Comercial', 'Moneda', 'Importe ofertado', 'Coste', 'Etapa'];

    /** @param array<string, int|string> $d @return list<list<string|float|null>> */
    private function hoja(array $d, array ...$extra): array
    {
        return [self::CABECERA,
            ['IMP-1', '15/03/2026', 46127.0, 'Motor fueraborda', 'cliente o\'brien "sa"', 'Vera Vendedora', 'EUR', '1.234,50', 800.0, null],
            ['IMP-2', '2026-03-20', '30/04/2026', 'Velas', "Cliente O'Brien \"SA\"", 'vera@test.local', 'USD', 1000.0, null, null],
            ...$extra];
    }

    private function importador(): ImportadorOportunidades
    {
        return $this->app->container()->get(ImportadorOportunidades::class);
    }

    public function testVistaPreviaYAplicarTodoONada(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $this->db->execute("INSERT INTO tipos_cambio (moneda, fecha, tasa, fuente) VALUES ('USD', '2026-03-18', 1.08, 'BCE'), ('USD', '2026-03-25', 1.2, 'BCE')");
            $imp = $this->importador();

            $r = $imp->analizar($this->hoja($d), null, true, ImportadorOportunidades::OMITIR);
            $this->assertSame([], $r->errores);
            $this->assertSame(2, $r->cuenta(R::NUEVA));
            $this->assertTrue($r->importable());
            $this->assertSame('2026-04-15', $r->filas[0]['datos']['fecha_vencimiento'], 'serie de Excel');
            $this->assertSame('1234.50', $r->filas[0]['datos']['monto_ofertado']);
            $this->assertSame('1.08000000', $r->filas[1]['datos']['tasa_eur'], 'tipo guardado del día anterior más próximo a la emisión');
            $this->assertSame((int) $d['vendedor'], $r->filas[1]['datos']['comercial_id'], 'comercial por email');

            // Una fila mala bloquea todo.
            $mala = $imp->analizar($this->hoja($d, ['IMP-3', '31/02/2026', null, '', 'No existe SL', 'Nadie', 'JPY', 'mucho', null, 'Etapa rara'], ['IMP-1', '01/01/2026', '02/01/2026', 'x', 'Cliente O\'Brien "SA"', 'Otto', null, null, null, null]),
                null, true, ImportadorOportunidades::OMITIR);
            $this->assertFalse($mala->importable());
            $errores = implode(' | ', $mala->filas[2]['errores']);
            foreach (['no es una fecha válida', 'Falta «Fecha de vencimiento»', 'Falta «Referencia»', 'El cliente «No existe SL» no existe', 'El comercial «Nadie» no existe',
                'La moneda «JPY» no está activa', 'no es un número', 'La etapa «Etapa rara» no existe'] as $m) {
                $this->assertContains($m, $errores);
            }
            $this->assertContains('ya aparece en la fila 2', implode(' ', $mala->filas[3]['errores']));
            $this->assertThrows(\LogicException::class, fn () => $imp->aplicar($mala, 'test', 'x.xlsx'));

            $hecho = $imp->aplicar($r, 'tester', 'mis-ofertas.xlsx');
            $this->assertSame(2, $hecho['creadas']);
            $op = $this->db->selectOne("SELECT * FROM oportunidades WHERE nro_oferta = 'IMP-1'");
            $this->assertSame('2026', (string) $op['anio']);
            $this->assertSame('800.00', (string) $op['monto_coste']);
            $this->assertSame(1, (int) $op['estado_proceso_id'] > 0 ? 1 : 0, 'etapa inicial por defecto');
            $this->assertSame('Importada desde Excel (mis-ofertas.xlsx)', $this->db->scalar("SELECT nota FROM oportunidad_log WHERE oportunidad_id = ? AND tipo_evento = 'CREACION'", [$op['id']]));
        });
    }

    public function testExistentesSeOmitenOActualizanSinBorrarCeldasVacias(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $imp = $this->importador();
            $fila = ['of-t-001', '2026-03-15', '2026-04-15', null, "Cliente O'Brien \"SA\"", 'Vera Vendedora', null, '2000', null, null];

            $r = $imp->analizar([self::CABECERA, $fila], null, true, ImportadorOportunidades::OMITIR);
            $this->assertSame(R::OMITIDA, $r->filas[0]['estado'], 'mismo nº sin distinguir mayúsculas');
            $this->assertFalse($r->importable(), 'nada que importar');

            $r = $imp->analizar([self::CABECERA, $fila], null, true, ImportadorOportunidades::ACTUALIZAR);
            $this->assertSame(R::ERROR, $r->filas[0]['estado'], 'la referencia sigue siendo obligatoria');
            $fila[3] = 'Nueva referencia';
            $r = $imp->analizar([self::CABECERA, $fila], null, true, ImportadorOportunidades::ACTUALIZAR);
            $this->assertSame(R::ACTUALIZA, $r->filas[0]['estado']);
            $this->assertFalse(isset($r->filas[0]['datos']['monto_coste']), 'celda vacía no toca el valor');
            $imp->aplicar($r, 'tester', 'act.xlsx');
            $op = $this->db->selectOne('SELECT * FROM oportunidades WHERE id = ?', [$d['op']]);
            $this->assertSame('2000.00', (string) $op['monto_ofertado']);
            $this->assertSame('Nueva referencia', $op['referencia']);
            $this->assertSame('OF-T-001', $op['nro_oferta'], 'el nº no cambia de mayúsculas');
            $this->assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM oportunidad_log WHERE oportunidad_id = ? AND tipo_evento = 'CAMBIO_MONTO' AND nota LIKE 'Actualizada desde Excel%'", [$d['op']]));
        });
    }

    public function testAlcanceCostesYCabeceras(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $imp = $this->importador();
            $hoja = $this->hoja($d, ['IMP-9', '01/03/2026', '01/04/2026', 'Ajena', "Cliente O'Brien \"SA\"", 'Otto Otro', null, null, null, null]);

            $r = $imp->analizar($hoja, (int) $d['vendedor'], false, ImportadorOportunidades::OMITIR);
            $this->assertContains('Se ignora la columna «Coste»', implode(' ', $r->avisos));
            $this->assertSame(R::NUEVA, $r->filas[0]['estado']);
            $this->assertFalse(array_key_exists('monto_coste', $r->filas[0]['datos']), 'sin ver_costes no se importa el coste');
            $this->assertContains('figures como comercial', implode(' ', $r->filas[2]['errores']));

            $ajena = $imp->analizar([self::CABECERA, ['OF-T-002', '2026-03-01', '2026-04-01', 'x', "Cliente O'Brien \"SA\"", 'Vera Vendedora', null, null, null, null]],
                (int) $d['vendedor'], false, ImportadorOportunidades::ACTUALIZAR);
            $this->assertContains('no es tuya', implode(' ', $ajena->filas[0]['errores']));

            $sin = $imp->analizar($hoja, 0, false, ImportadorOportunidades::OMITIR);
            $this->assertContains('no está vinculado', implode(' ', $sin->errores));

            $cab = $imp->analizar([['Nro oferta', 'Cliente', 'Otra cosa'], ['1', 'x', 'y']], null, true, ImportadorOportunidades::OMITIR);
            $this->assertContains('Faltan columnas obligatorias', implode(' ', $cab->errores));
            $this->assertContains('«Fecha de emisión»', implode(' ', $cab->errores));
            $this->assertContains('«Otra cosa»', implode(' ', $cab->avisos));
            $this->assertContains('vacía', implode(' ', $imp->analizar([], null, true, 'omitir')->errores));
        });
    }

    public function testFlujoHttpConfirmarErroresYPermisos(): void
    {
        $this->withApp(function (): void {
            $d = DatosDeEjemplo::crear($this->db);
            $uid = $this->actingAs('jefe-ventas');
            $pend = $this->app->container()->get(ImportacionesPendientes::class);

            $this->assertContains('Descargar plantilla', $this->request('GET', '/importar/oportunidades')->body());
            $this->assertContains('/importar/oportunidades', $this->request('GET', '/oportunidades')->body(), 'botón Importar');
            $plantilla = $this->request('GET', '/importar/oportunidades/plantilla');
            $this->assertSame(200, $plantilla->status());
            $filas = XlsxReader::leer($plantilla->body(), 10);
            $this->assertSame('Nº oferta *', $filas[0][0]);

            $this->assertSame(422, $this->post('/importar/oportunidades')->status(), 'sin fichero');

            // Con errores: no se guarda nada, se ofrece el informe de errores.
            $malo = $pend->guardar($uid, 'oportunidades', 'malo.xlsx', $this->hoja($d, ['IMP-3', 'x', null, null, null, null, null, null, null, null]));
            $this->assertContains('Descargar filas con errores', $this->request('GET', "/importar/oportunidades/{$malo}")->body());
            $this->assertSame(422, $this->post("/importar/oportunidades/{$malo}/confirmar", ['modo' => 'omitir'])->status());
            $this->assertSame(0, (int) $this->db->scalar("SELECT COUNT(*) FROM oportunidades WHERE nro_oferta LIKE 'IMP-%'"));
            $errores = XlsxReader::leer($this->request('GET', "/importar/oportunidades/{$malo}/errores")->body(), 10);
            $this->assertSame(2, count($errores), 'cabecera + la fila mala');
            $this->assertSame('IMP-3', $errores[1][0]);
            $this->assertContains('Fila 4:', (string) end($errores[1]));

            // Bien: se importa, se audita y el token deja de valer.
            $bueno = $pend->guardar($uid, 'oportunidades', 'bueno.xlsx', $this->hoja($d));
            $this->assertContains('Importar 2 oportunidades', $this->request('GET', "/importar/oportunidades/{$bueno}")->body());
            $this->assertRedirectContains('hecho=1', $this->post("/importar/oportunidades/{$bueno}/confirmar", ['modo' => 'omitir']));
            $this->assertSame(2, (int) $this->db->scalar("SELECT COUNT(*) FROM oportunidades WHERE nro_oferta LIKE 'IMP-%'"));
            $diff = json_decode((string) $this->db->scalar("SELECT diff_payload FROM audit_logs WHERE action = 'oportunidades.importadas' ORDER BY id DESC LIMIT 1"), true);
            $this->assertSame(2, $diff['creadas']);
            $this->assertSame(404, $this->request('GET', "/importar/oportunidades/{$bueno}")->status(), 'un solo uso');

            // El token es de quien lo subió.
            $otro = $pend->guardar($uid + 1000, 'oportunidades', 'x.xlsx', $this->hoja($d));
            $this->assertSame(404, $this->request('GET', "/importar/oportunidades/{$otro}")->status());
            $pend->borrar($otro);
            $pend->borrar($malo);
        });
    }

    public function testSinPermisoNoSeImporta(): void
    {
        $this->withApp(function (): void {
            $this->actingAs('lectura');
            $this->assertSame(403, $this->request('GET', '/importar/oportunidades')->status());
            $this->assertSame(403, $this->request('GET', '/importar/oportunidades/plantilla')->status());
            $this->assertStringNotContains('/importar/oportunidades', $this->request('GET', '/oportunidades')->body());
        });
    }
}
