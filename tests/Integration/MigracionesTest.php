<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Core\Application;
use App\Core\Database\Connection;
use App\Core\Database\MigrationRunner;
use App\Core\Database\SqlSplitter;
use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Domain\User\RbacSeeder;
use App\Installer\Installer;
use App\Tests\TestCase;
use App\Tests\TestDatabase;

/**
 * Migraciones, seeders, RBAC y auditoría encadenada, siempre sobre BD temporales (TestDatabase).
 */
final class MigracionesTest extends TestCase
{
    public function testInstalacionNuevaMigraHastaSchemaVersionSinDrift(): void
    {
        $db = TestDatabase::connection();
        $runner = new MigrationRunner($db, APP_ROOT . '/database/migrations');
        $this->assertSame([], $runner->pending(Application::SCHEMA_VERSION), 'no quedan migraciones pendientes');
        $this->assertSame([], $runner->drift(), 'sin drift');
        $this->assertSame([], $runner->migrate(Application::SCHEMA_VERSION), 'migrate es idempotente');
        $this->assertSame(Application::SCHEMA_VERSION, (string) $db->scalar('SELECT MAX(version) FROM schema_migrations'));

        // Seeder idempotente
        RbacSeeder::run($db);
        $this->assertSame(count(RbacSeeder::ROLES), (int) $db->scalar('SELECT COUNT(*) FROM roles'));
        $this->assertSame(count(RbacSeeder::PERMISSIONS), (int) $db->scalar('SELECT COUNT(*) FROM permissions'));

        // Vistas sin DEFINER de superusuario
        $this->assertSame(0, (int) $db->scalar(
            "SELECT COUNT(*) FROM information_schema.views WHERE table_schema = DATABASE() AND security_type <> 'INVOKER'"
        ), 'todas las vistas son SQL SECURITY INVOKER');
        $this->assertSame(0, (int) $db->scalar('SELECT COUNT(*) FROM v_tiempos_entre_etapas'));
    }

    public function testRbacDenyByDefaultComodinYUsuarioDesactivado(): void
    {
        TestDatabase::rollback(function (Connection $db): void {
            $role = static fn (string $slug): int => (int) $db->scalar('SELECT id FROM roles WHERE slug = ?', [$slug]);
            $user = static fn (string $u, ?string $slug): int => (int) $db->insert('usuarios', [
                'username' => $u, 'email' => "{$u}@test.local", 'nombre_completo' => $u,
                'password_hash' => 'x', 'role_id' => $slug === null ? null : $role($slug),
            ]);
            $admin = $user('t_admin', 'full-access');
            $jefe = $user('t_jefe', 'jefe-ventas');
            $comercial = $user('t_comercial', 'comercial');
            $lector = $user('t_lector', 'lectura');
            $sinRol = $user('t_sinrol', null);

            $rbac = new Rbac($db);
            $this->assertTrue($rbac->can($admin, 'usuarios.gestionar'), 'admin vía comodín');
            $this->assertTrue($rbac->can($admin, 'permiso.futuro'), 'el comodín cubre permisos futuros');
            $this->assertTrue($rbac->can($jefe, 'oportunidades.ver_todas'));
            $this->assertFalse($rbac->can($jefe, 'usuarios.gestionar'), 'el jefe de ventas no gestiona usuarios');
            $this->assertTrue($rbac->can($comercial, 'oportunidades.crear'));
            $this->assertFalse($rbac->can($comercial, 'oportunidades.ver_todas'));
            $this->assertFalse($rbac->can($comercial, 'clientes.gestionar'));
            $this->assertTrue($rbac->can($lector, 'clientes.ver'));
            $this->assertFalse($rbac->can($lector, 'oportunidades.crear'));
            $this->assertFalse($rbac->can($sinRol, 'oportunidades.ver'), 'sin rol = sin permisos');

            $db->execute('UPDATE usuarios SET activo = 0 WHERE id = ?', [$admin]);
            $this->assertFalse((new Rbac($db))->can($admin, 'oportunidades.ver'), 'desactivado = sin permisos');
        });
    }

    public function testAuditoriaEncadenadaAppendOnlyYDeteccionDeManipulacion(): void
    {
        // No se usa rollback: los triggers append-only impiden limpiar; la BD es temporal.
        $db = TestDatabase::connection();
        $audit = new AuditTrail($db);
        $audit->record(1, 'item.created', 'item', '1', ['b' => 2, 'a' => ['y' => 1, 'x' => 'ñ']], '10.0.0.1', 'UA/1');
        $audit->record(null, 'auth.login_failed', 'user', '-', ['login' => 'x'], '10.0.0.2');
        $audit->record(2, 'item.deleted', 'item', '1', null, '10.0.0.3');
        $this->assertSame(null, $audit->verify(), 'cadena íntegra');

        $last = (int) $db->scalar('SELECT MAX(id) FROM audit_logs');
        $this->assertThrows(\PDOException::class, fn () => $db->execute("UPDATE audit_logs SET action = 'x' WHERE id = ?", [$last]));
        $this->assertThrows(\PDOException::class, fn () => $db->execute('DELETE FROM audit_logs WHERE id = ?', [$last]));

        // Manipulación saltándose los triggers (como haría alguien con acceso de administrador a la BD).
        $db->exec('DROP TRIGGER trg_audit_logs_no_update');
        try {
            $db->execute("UPDATE audit_logs SET entity_id = '999' WHERE id = ?", [$last - 1]);
            $this->assertSame($last - 1, $audit->verify(), 'verify() señala la fila manipulada');
        } finally {
            $db->execute("UPDATE audit_logs SET entity_id = '-' WHERE id = ?", [$last - 1]);
            $sql = (string) file_get_contents(APP_ROOT . '/database/migrations/0001_esquema_inicial.sql');
            foreach (SqlSplitter::split($sql) as $statement) {
                if (str_starts_with($statement, 'CREATE TRIGGER `trg_audit_logs_no_update`')) {
                    $db->exec($statement);
                }
            }
        }
        $this->assertSame(null, $audit->verify(), 'restaurada');
    }

    public function testHistorialDeOportunidadRegistraUsuarioYNota(): void
    {
        TestDatabase::rollback(function (Connection $db): void {
            $db->exec("SET @crm_usuario = 'ana', @crm_nota = 'Movido desde Kanban'");
            $id = (int) $db->insert('oportunidades', [
                'nro_oferta' => 'T-0001', 'fecha_emision' => '2026-12-01', 'referencia' => 'Prueba',
                'estado_proceso_id' => 1, 'status_oferta_id' => 1,
            ]);
            $db->execute('UPDATE oportunidades SET estado_proceso_id = 2, monto_rechazado = 10 WHERE id = ?', [$id]);
            $db->exec('SET @crm_usuario = NULL, @crm_nota = NULL');

            $log = $db->select('SELECT tipo_evento, campo, usuario, nota FROM oportunidad_log WHERE oportunidad_id = ? ORDER BY id', [$id]);
            $this->assertSame(['CREACION', 'CAMBIO_PROCESO', 'CAMBIO_MONTO'], array_column($log, 'tipo_evento'));
            $this->assertSame(['ana', 'ana', 'ana'], array_column($log, 'usuario'));
            $this->assertSame('Movido desde Kanban', $log[1]['nota']);
            $this->assertSame('monto_rechazado', $log[2]['campo']);
        });
    }

    public function testInstalacionNuevaNoTraeNingunDatoDeNegocio(): void
    {
        $db = TestDatabase::createEmpty();
        $aplicadas = Installer::prepareDatabase($db, APP_ROOT);
        $this->assertSame([Application::SCHEMA_VERSION], $aplicadas);

        // Solo roles y permisos (imprescindibles para entrar). Nada de países, etapas, estados ni ejemplos.
        $this->assertSame(count(RbacSeeder::ROLES), (int) $db->scalar('SELECT COUNT(*) FROM roles'));
        foreach (['paises', 'departamentos', 'estado_proceso', 'status_oferta', 'clientes', 'contactos', 'proveedores',
                  'vendedores', 'oportunidades', 'tipos_cambio', 'usuarios', 'empresa', 'audit_logs'] as $tabla) {
            $this->assertSame(0, (int) $db->scalar("SELECT COUNT(*) FROM {$tabla}"), "{$tabla} vacía");
        }

        // Idempotente.
        $this->assertSame([], Installer::prepareDatabase($db, APP_ROOT));
        $this->assertSame([], (new MigrationRunner($db, APP_ROOT . '/database/migrations'))->drift());
    }

    public function testEsquemaSinIdsFijosNiTablasHeredadas(): void
    {
        $sql = (string) file_get_contents(APP_ROOT . '/database/migrations/0001_esquema_inicial.sql');
        $this->assertFalse((bool) preg_match('/(status_oferta_id|estado_proceso_id)`?\s*(=|<>|!=|IN)\s*\(?\d/i', $sql), 'las vistas no dependen de ids');
        foreach (['sesiones_log', 'perm_ver_todas', 'CatalogoSeeder', 'DEFINER'] as $resto) {
            $this->assertFalse(str_contains($sql, $resto), "sin «{$resto}»");
        }
        $codigo = '';
        foreach (['app/Domain/Crm/DashboardRepository.php', 'app/Domain/Crm/Margen.php', 'app/Http/Controllers/OportunidadController.php'] as $f) {
            $codigo .= (string) file_get_contents(APP_ROOT . '/' . $f);
        }
        $this->assertFalse((bool) preg_match('/(status_oferta_id|estado_proceso_id)\s*(=|<>|!=|===|!==)\s*\d/', $codigo), 'el código no usa ids fijos');
    }
}
