<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Core\Database\Backup;
use App\Core\Database\Connection;
use App\Core\Database\DatabaseException;
use App\Core\Security\AuditTrail;
use App\Tests\TestCase;
use App\Tests\TestDatabase;

require_once __DIR__ . '/DatosDeEjemplo.php';

/**
 * Copia cifrada y restauración probada (checklist: «copia cifrada y restauración probada»).
 * Necesita mysqldump/mysql: CRM_MYSQL_BIN, o C:\xampp\mysql\bin, o el PATH.
 */
final class BackupTest extends TestCase
{
    private const FRASE = 'frase-de-paso-de-prueba-larga';

    private static function binDir(): ?string
    {
        foreach ([getenv('CRM_MYSQL_BIN') ?: null, 'C:\\xampp\\mysql\\bin', '/usr/bin'] as $dir) {
            if ($dir !== null && (is_file($dir . '/mysqldump') || is_file($dir . '/mysqldump.exe'))) {
                return $dir;
            }
        }
        return null;
    }

    private static function config(Connection $db): array
    {
        return ['driver' => 'mysql', 'database' => (string) $db->scalar('SELECT DATABASE()')] + (array) TestDatabase::credentials();
    }

    /** @return array<string, int> filas por tabla */
    private static function conteos(Connection $db): array
    {
        $out = [];
        foreach ($db->select("SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name") as $r) {
            $out[$r['t']] = (int) $db->scalar('SELECT COUNT(*) FROM `' . $r['t'] . '`');
        }
        return $out;
    }

    public function testCopiaCifradaYRestauracionCompleta(): void
    {
        $bin = self::binDir();
        if ($bin === null) {
            echo "\n  (BackupTest omitido: no se encuentra mysqldump; define CRM_MYSQL_BIN)\n";
            return;
        }
        // Origen: BD temporal migrada, con datos y eventos de auditoría
        $origen = TestDatabase::createEmpty();
        (new \App\Core\Database\MigrationRunner($origen, APP_ROOT . '/database/migrations'))->migrate(\App\Core\Application::SCHEMA_VERSION);
        \App\Domain\User\RbacSeeder::run($origen);
        \App\Tests\CatalogosDePrueba::sembrar($origen);
        DatosDeEjemplo::crear($origen);
        $audit = new AuditTrail($origen);
        $audit->record(1, 'prueba.backup', 'system', 'x', ['ñ' => 'acentos y "comillas"'], '127.0.0.1');
        $audit->record(null, 'prueba.backup2', 'system', 'y', null, '127.0.0.1');

        $file = tempnam(sys_get_temp_dir(), 'crmbk');
        try {
            $bytes = (new Backup(self::config($origen), $bin))->crear($file, self::FRASE);
            $this->assertTrue($bytes > 1000, 'copia no vacía');
            $raw = (string) file_get_contents($file);
            $this->assertTrue(str_starts_with($raw, 'CRMBK1'));
            $this->assertStringNotContains('CREATE TABLE', $raw, 'el contenido va cifrado');
            $this->assertStringNotContains('Carla', $raw, 'sin datos en claro');

            // Frase incorrecta y fichero alterado: se rechazan
            $this->assertThrows(DatabaseException::class, fn () => Backup::descifrar($file, 'otra-frase-incorrecta-larga'));
            $alterado = $file . '.alt';
            file_put_contents($alterado, substr_replace($raw, chr(ord($raw[100]) ^ 1), 100, 1));
            $this->assertThrows(DatabaseException::class, fn () => Backup::descifrar($alterado, self::FRASE));
            @unlink($alterado);
            $this->assertThrows(DatabaseException::class, fn () => (new Backup(self::config($origen), $bin))->crear($file . '.x', 'corta'));

            $sql = Backup::descifrar($file, self::FRASE);
            $this->assertStringNotContains('DEFINER=', $sql, 'sin DEFINER');

            // Restauración en una BD vacía
            $destino = TestDatabase::createEmpty();
            (new Backup(self::config($destino), $bin))->restaurar($file, self::FRASE);
            $this->assertSame(self::conteos($origen), self::conteos($destino), 'mismas filas en todas las tablas');
            $this->assertSame(null, (new AuditTrail($destino))->verify(), 'cadena de auditoría íntegra tras restaurar');
            $vistas = "SELECT table_name FROM information_schema.views WHERE table_schema = DATABASE() ORDER BY table_name";
            $triggers = "SELECT trigger_name FROM information_schema.triggers WHERE trigger_schema = DATABASE() ORDER BY trigger_name";
            $this->assertTrue(count($origen->select($vistas)) >= 2, 'el esquema tiene vistas');
            $this->assertSame($origen->select($vistas), $destino->select($vistas), 'vistas restauradas');
            $this->assertSame($origen->select($triggers), $destino->select($triggers), 'triggers restaurados');
            if ($destino->select($triggers) !== []) {
                $this->assertThrows(\PDOException::class, fn () => $destino->execute('DELETE FROM audit_logs')); // append-only también tras restaurar
            }

            // No se restaura encima de una BD con datos
            $this->assertThrows(DatabaseException::class, fn () => (new Backup(self::config($destino), $bin))->restaurar($file, self::FRASE));
        } finally {
            @unlink($file);
        }
    }
}
