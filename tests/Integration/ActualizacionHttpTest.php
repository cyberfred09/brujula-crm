<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Core\Database\Connection;
use App\Core\Database\MigrationRunner;
use App\Domain\User\RbacSeeder;
use App\Tests\HttpTestCase;
use App\Tests\TestDatabase;

/** Actualizar la base de datos desde el navegador tras subir una versión nueva (ADR 0014). */
final class ActualizacionHttpTest extends HttpTestCase
{
    /** BD temporal como la de una instalación 1.0/1.1 (esquema 0001) con una oportunidad en USD. */
    private static function bdAntigua(): Connection
    {
        $db = TestDatabase::createEmpty();
        (new MigrationRunner($db, APP_ROOT . '/database/migrations'))->migrate('0001_esquema_inicial');
        RbacSeeder::run($db);
        $db->insert('oportunidades', ['nro_oferta' => 'ANT-1', 'moneda' => 'USD']);
        return $db;
    }

    public function testElAdministradorActualizaYLosDemasEsperan(): void
    {
        $this->withAppEn(self::bdAntigua(), function (): void {
            // Usuario normal: «en mantenimiento», sin ver ni tocar nada.
            $this->actingAs('comercial');
            $r = $this->request('GET', '/oportunidades');
            $this->assertSame(503, $r->status());
            $this->assertContains('Estamos actualizando el CRM', $r->body());
            $this->assertSame('300', $r->header('Retry-After'));
            $this->assertSame(503, $this->post('/clientes/guardar', ['nombre' => 'X'])->status(), 'tampoco escribe');
            $this->assertSame(403, $this->request('GET', '/actualizar')->status(), 'no puede actualizar');
            $this->assertSame(403, $this->post('/actualizar')->status());
            $this->post('/logout');

            // Administrador: lo lleva a /actualizar.
            $this->actingAs('full-access');
            $this->assertRedirectContains('/crm/actualizar', $this->request('GET', '/oportunidades'));
            $pagina = $this->request('GET', '/actualizar');
            $this->assertSame(200, $pagina->status());
            $this->assertContains('0002_monedas', $pagina->body());
            $this->assertContains('haz una copia de la base de datos', $pagina->body());
            $this->assertSame(403, $this->request('POST', '/actualizar')->status(), 'sin token CSRF');
            $this->assertSame(0, (int) $this->db->scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'monedas'"));

            $this->assertRedirectContains('/crm/ajustes?ok=updated', $this->post('/actualizar'));
            $this->assertSame(['EUR', 'USD'], array_column($this->db->select('SELECT codigo FROM monedas ORDER BY codigo'), 'codigo'), 'migrada conservando el USD');
            $evento = $this->db->selectOne("SELECT diff_payload FROM audit_logs WHERE action = 'system.updated'");
            $this->assertTrue($evento !== null, 'auditado');
            $this->assertContains('0002_monedas', (string) $evento['diff_payload']);
            $this->assertContains('Base de datos actualizada', $this->request('GET', '/ajustes?ok=updated')->body());
            $this->assertSame(200, $this->request('GET', '/oportunidades')->status(), 'ya se trabaja con normalidad');
            $this->assertRedirectContains('/crm/oportunidades', $this->request('GET', '/actualizar'));
        });
    }

    public function testNoActualizaSiUnaMigracionAplicadaCambio(): void
    {
        $db = self::bdAntigua();
        $db->execute("UPDATE schema_migrations SET checksum = 'manipulado' WHERE version = '0001_esquema_inicial'");
        $this->withAppEn($db, function (): void {
            $this->actingAs('full-access');
            $r = $this->post('/actualizar');
            $this->assertSame(409, $r->status());
            $this->assertContains('han cambiado', $r->body());
            $this->assertSame(['0001_esquema_inicial'], array_column($this->db->select('SELECT version FROM schema_migrations'), 'version'), 'nada aplicado');
        });
    }

    public function testAlDiaNoMolestaYGuardaLaComprobacion(): void
    {
        $this->withApp(function (): void {
            $this->actingAs('full-access');
            $this->assertSame(200, $this->request('GET', '/oportunidades')->status());
            $this->assertTrue(is_file($this->storage . '/cache/esquema.json'), 'comprobación en caché');
            $this->assertRedirectContains('/crm/oportunidades', $this->request('GET', '/actualizar'));
        });
    }
}
