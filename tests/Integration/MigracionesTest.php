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
        $triggers = (int) $db->scalar("SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = DATABASE() AND event_object_table = 'audit_logs'");
        if ($triggers === 0) {
            // Servidor sin permiso para triggers (MySQL con binlog y sin SUPER): solo queda la cadena de hashes.
            echo "\n  (triggers append-only omitidos por el servidor: se verifica solo la cadena de hashes)\n";
        } else {
            $this->assertSame(2, $triggers);
            $this->assertThrows(\PDOException::class, fn () => $db->execute("UPDATE audit_logs SET action = 'x' WHERE id = ?", [$last]));
            $this->assertThrows(\PDOException::class, fn () => $db->execute('DELETE FROM audit_logs WHERE id = ?', [$last]));
            // Manipulación saltándose los triggers (como haría alguien con acceso de administrador a la BD).
            $db->exec('DROP TRIGGER trg_audit_logs_no_update');
        }
        try {
            $db->execute("UPDATE audit_logs SET entity_id = '999' WHERE id = ?", [$last - 1]);
            $this->assertSame($last - 1, $audit->verify(), 'verify() señala la fila manipulada');
        } finally {
            $db->execute("UPDATE audit_logs SET entity_id = '-' WHERE id = ?", [$last - 1]);
            $sql = (string) file_get_contents(APP_ROOT . '/database/migrations/0001_esquema_inicial.sql');
            foreach (SqlSplitter::split($sql) as $statement) {
                if ($triggers > 0 && str_starts_with($statement, 'CREATE TRIGGER `trg_audit_logs_no_update`')) {
                    $db->exec($statement);
                }
            }
        }
        $this->assertSame(null, $audit->verify(), 'restaurada');
    }

    public function testHistorialDeOportunidadRegistraUsuarioYNota(): void
    {
        TestDatabase::rollback(function (Connection $db): void {
            $ops = new \App\Domain\Crm\OportunidadRepository($db);
            $id = $ops->crear([
                'nro_oferta' => 'T-0001', 'fecha_emision' => '2026-12-01', 'referencia' => 'Prueba',
                'estado_proceso_id' => 1, 'status_oferta_id' => 1, 'monto_ofertado' => '1000',
            ], 'ana');
            $ops->moverProceso($id, 2, 'ana');
            $ops->actualizar($id, ['monto_rechazado' => '10', 'monto_ofertado' => '1000.00', 'referencia' => 'Otra'], 'luis');
            $ops->actualizar($id, ['monto_rechazado' => '10'], 'luis'); // sin cambios: sin eventos

            $log = $db->select('SELECT tipo_evento, campo, valor_anterior, valor_nuevo, usuario, nota FROM oportunidad_log WHERE oportunidad_id = ? ORDER BY id', [$id]);
            $this->assertSame(['CREACION', 'CAMBIO_PROCESO', 'CAMBIO_MONTO'], array_column($log, 'tipo_evento'));
            $this->assertSame(['ana', 'ana', 'luis'], array_column($log, 'usuario'));
            $this->assertSame('Oportunidad creada: Prueba', $log[0]['nota']);
            $this->assertSame(['1', '2', 'Movido desde Kanban'], [$log[1]['valor_anterior'], $log[1]['valor_nuevo'], $log[1]['nota']]);
            $this->assertSame(['monto_rechazado', null, '10.00'], [$log[2]['campo'], $log[2]['valor_anterior'], $log[2]['valor_nuevo']]);
        });
    }

    public function testSentenciasOpcionalesSoloSeOmitenPorPrivilegios(): void
    {
        $sql = "CREATE TABLE a (id INT);\n-- brujula:opcional\nDELIMITER $$\nCREATE TRIGGER t BEFORE DELETE ON a FOR EACH ROW BEGIN\n  SET @x = 1;\nEND$$\nDELIMITER ;\n-- comentario normal\nCREATE TABLE b (id INT);";
        $partes = SqlSplitter::splitMarcado($sql);
        $this->assertSame([false, true, false], array_column($partes, 1));
        $this->assertTrue(str_starts_with($partes[1][0], 'CREATE TRIGGER t'));
        $this->assertSame(3, count(SqlSplitter::split($sql)));
        // En la migración inicial solo son opcionales los triggers append-only de la auditoría.
        $opcionales = array_filter(SqlSplitter::splitMarcado((string) file_get_contents(APP_ROOT . '/database/migrations/0001_esquema_inicial.sql')), static fn (array $p): bool => $p[1]);
        $this->assertSame(2, count($opcionales));
        foreach ($opcionales as [$sentencia]) {
            $this->assertTrue(str_starts_with($sentencia, 'CREATE TRIGGER `trg_audit_logs_'), $sentencia);
        }
    }

    public function testInstalacionNuevaNoTraeNingunDatoDeNegocio(): void
    {
        $db = TestDatabase::createEmpty();
        $aplicadas = Installer::prepareDatabase($db, APP_ROOT);
        $this->assertSame(array_keys((new MigrationRunner($db, APP_ROOT . '/database/migrations'))->available()), $aplicadas);
        $this->assertSame(Application::SCHEMA_VERSION, end($aplicadas));

        // Solo roles y permisos (imprescindibles para entrar) y el EUR, moneda base. Nada de países, etapas, estados ni ejemplos.
        $this->assertSame(['EUR'], array_column($db->select('SELECT codigo FROM monedas'), 'codigo'));
        $this->assertSame(count(RbacSeeder::ROLES), (int) $db->scalar('SELECT COUNT(*) FROM roles'));
        foreach (['paises', 'departamentos', 'estado_proceso', 'status_oferta', 'clientes', 'contactos', 'proveedores',
                  'vendedores', 'oportunidades', 'tipos_cambio', 'usuarios', 'empresa', 'audit_logs'] as $tabla) {
            $this->assertSame(0, (int) $db->scalar("SELECT COUNT(*) FROM {$tabla}"), "{$tabla} vacía");
        }

        // Idempotente.
        $this->assertSame([], Installer::prepareDatabase($db, APP_ROOT));
        $this->assertSame([], (new MigrationRunner($db, APP_ROOT . '/database/migrations'))->drift());
    }

    public function testActualizarDesde11ConservaLasMonedasEnUso(): void
    {
        $db = TestDatabase::createEmpty();
        $runner = new MigrationRunner($db, APP_ROOT . '/database/migrations');
        $runner->migrate('0001_esquema_inicial');
        foreach ([['V-1', 'USD'], ['V-2', 'USD'], ['V-3', 'CLP'], ['V-4', 'EUR']] as [$nro, $moneda]) {
            $db->insert('oportunidades', ['nro_oferta' => $nro, 'moneda' => $moneda]);
        }
        $this->assertSame(['0002_monedas', '0003_permiso_informes', '0004_permisos_excel', '0005_nif', '0006_comentarios_pais_comercial'], $runner->migrate());
        $this->assertSame(['CLP', 'EUR', 'USD'], array_column($db->select('SELECT codigo FROM monedas WHERE activa = 1 ORDER BY codigo'), 'codigo'));
    }

    public function testActualizarDesde13ConcedeLosInformesALosRolesExistentes(): void
    {
        $db = TestDatabase::createEmpty();
        $runner = new MigrationRunner($db, APP_ROOT . '/database/migrations');
        $runner->migrate('0002_monedas');
        \App\Domain\User\RbacSeeder::run($db); // instalación 1.3 (el seeder de entonces no tenía informes.ver)
        $db->execute("DELETE FROM permissions WHERE name = 'informes.ver'");
        $db->insert('clientes', ['nombre' => 'Cliente de la 1.3', 'activo' => 1]);
        $this->assertSame(['0003_permiso_informes', '0004_permisos_excel', '0005_nif', '0006_comentarios_pais_comercial'], $runner->migrate());
        $this->assertSame(null, $db->scalar("SELECT nif FROM clientes WHERE nombre = 'Cliente de la 1.3'"), 'los clientes existentes quedan sin NIF');
        $this->assertSame(0, (int) $db->scalar('SELECT COUNT(*) FROM proveedores WHERE nif IS NOT NULL'));
        $roles = array_column($db->select("SELECT r.slug FROM role_permissions rp JOIN roles r ON r.id = rp.role_id
            JOIN permissions p ON p.id = rp.permission_id WHERE p.name = 'informes.ver' ORDER BY r.slug"), 'slug');
        $this->assertSame(['comercial', 'jefe-ventas'], $roles, 'lectura no; el administrador ya lo tiene por el comodín');
        $permisos = static fn (string $p): array => array_column($db->select("SELECT r.slug FROM role_permissions rp JOIN roles r ON r.id = rp.role_id
            JOIN permissions p ON p.id = rp.permission_id WHERE p.name = ? ORDER BY r.slug", [$p]), 'slug');
        $this->assertSame(['comercial', 'jefe-ventas', 'lectura'], $permisos('datos.exportar'));
        $this->assertSame(['comercial', 'jefe-ventas'], $permisos('datos.importar'));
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
