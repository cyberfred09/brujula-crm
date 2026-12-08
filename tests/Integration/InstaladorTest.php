<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Core\Application;
use App\Core\Database\Connection;
use App\Domain\Empresa\EmpresaRepository;
use App\Domain\Empresa\LogoStore;
use App\Installer\Installer;
use App\Installer\InstallerException;
use App\Tests\TestCase;
use App\Tests\TestDatabase;

/** Wizard: detección de modos e instalación completa en un directorio temporal (nunca en el árbol real). */
final class InstaladorTest extends TestCase
{
    private function config(Connection $db): array
    {
        return ['driver' => 'mysql', 'database' => (string) $db->scalar('SELECT DATABASE()')] + (array) TestDatabase::credentials();
    }

    public function testModosDeInstalacion(): void
    {
        $installer = new Installer(APP_ROOT);

        $vacia = TestDatabase::createEmpty();
        $r = $installer->inspectDatabase($this->config($vacia));
        $this->assertSame([], $r['errors']);
        $this->assertSame('fresh', $r['mode']);

        // Instalación a medias (migrada, sin administrador): se reanuda.
        $aMedias = TestDatabase::createEmpty();
        Installer::prepareDatabase($aMedias, APP_ROOT);
        $r = $installer->inspectDatabase($this->config($aMedias));
        $this->assertSame([], $r['errors']);
        $this->assertSame('resume', $r['mode']);

        // Ya instalada (tiene schema_migrations y un admin activo): se rechaza
        $instalada = TestDatabase::connection();
        $role = (int) $instalada->scalar("SELECT id FROM roles WHERE slug = 'full-access'");
        $instalada->insert('usuarios', ['username' => 'inst_admin', 'email' => 'inst@test.local', 'nombre_completo' => 'A', 'password_hash' => 'x', 'role_id' => $role, 'activo' => 1]);
        try {
            $r = $installer->inspectDatabase($this->config($instalada));
            $this->assertTrue($r['errors'] !== [], 'una instalación no se sobrescribe');
        } finally {
            $instalada->execute("DELETE FROM usuarios WHERE username = 'inst_admin'");
        }

        // BD ajena no vacía
        $ajena = TestDatabase::createEmpty();
        $ajena->exec('CREATE TABLE otra (id INT)');
        $r = $installer->inspectDatabase($this->config($ajena));
        $this->assertTrue($r['errors'] !== [], 'BD ajena rechazada');
    }

    public function testInstalacionCompletaConEmpresaYLogo(): void
    {
        if (!function_exists('imagepng')) {
            echo "\n  (instalación completa omitida: sin GD)\n";
            return;
        }
        $root = self::raizTemporal();
        try {
            $db = TestDatabase::createEmpty();
            $logo = LogoStore::enStorage($root . '/storage')->guardarFichero(self::png(900, 300));

            $installer = new Installer($root);
            $installer->ensureInstallKey();
            $this->assertTrue(is_file($installer->keyPath()));

            $adminId = $installer->install(
                $this->config($db),
                ['url' => 'https://crm.ejemplo.test/brujula', 'timezone' => 'Europe/Madrid'],
                ['nombre' => 'Talleres Ñandú S.L.', 'telefono' => '+34 600 000 000', 'web' => 'https://nandu.test',
                 'email' => 'hola@nandu.test', 'direccion' => "Calle Mayor 1\n28001 Madrid", 'logo' => $logo],
                ['username' => 'admin', 'email' => 'admin@nandu.test', 'nombre_completo' => 'Ada Admin', 'password' => 'una-clave-larga-123'],
                '127.0.0.1',
                'test',
                true,
                true
            );

            // Configuración 0600, bloqueo creado y clave de instalación eliminada.
            foreach (['app', 'database'] as $f) {
                $this->assertSame('0600', substr(sprintf('%o', fileperms("{$root}/config/{$f}.php")), -4), "config/{$f}.php con 0600");
            }
            $app = require "{$root}/config/app.php";
            $this->assertSame(Application::NAME, $app['name']);
            $this->assertTrue($app['key'] !== '', 'APP_KEY generada');
            $this->assertTrue(is_file("{$root}/storage/installed.lock"));
            $this->assertFalse(is_file($installer->keyPath()), 'clave de instalación borrada');

            // Empresa con su logo, administrador y auditoría; solo los datos que se pidieron.
            $empresa = (new EmpresaRepository($db))->obtener();
            $this->assertSame('Talleres Ñandú S.L.', $empresa['nombre']);
            $this->assertSame($logo, $empresa['logo']);
            $this->assertSame('admin', $db->scalar('SELECT username FROM usuarios WHERE id = ?', [$adminId]));
            $this->assertSame('system.installed', $db->scalar('SELECT action FROM audit_logs ORDER BY id LIMIT 1'));
            $this->assertSame(249, (int) $db->scalar('SELECT COUNT(*) FROM paises'), 'países del mundo, porque se pidieron');
            $this->assertSame(153, (int) $db->scalar('SELECT COUNT(*) FROM monedas'), 'monedas del mundo, porque se pidieron');
            foreach (['estado_proceso', 'status_oferta', 'clientes', 'oportunidades'] as $tabla) {
                $this->assertSame(0, (int) $db->scalar("SELECT COUNT(*) FROM {$tabla}"), "{$tabla} vacía");
            }

            // Segunda instalación: rechazada.
            $this->assertThrows(InstallerException::class, fn () => $installer->install(
                $this->config($db),
                ['url' => 'https://x.test', 'timezone' => 'UTC'],
                ['nombre' => 'X'],
                ['username' => 'otro', 'email' => 'o@x.test', 'nombre_completo' => 'O', 'password' => 'una-clave-larga-123'],
                '127.0.0.1',
                'test'
            ));
        } finally {
            self::borrarArbol($root);
        }
    }

    /** Árbol mínimo de instalación: config/ y storage/ propios; migraciones del proyecto. */
    private static function raizTemporal(): string
    {
        $root = sys_get_temp_dir() . '/brujula-inst-' . bin2hex(random_bytes(4));
        mkdir($root . '/config', 0770, true);
        mkdir($root . '/storage', 0770, true);
        mkdir($root . '/database', 0770, true);
        symlink(APP_ROOT . '/database/migrations', $root . '/database/migrations');
        return $root;
    }

    private static function borrarArbol(string $dir): void
    {
        if (is_link($dir) || is_file($dir)) {
            @unlink($dir);
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item !== '.' && $item !== '..') {
                self::borrarArbol($dir . '/' . $item);
            }
        }
        @rmdir($dir);
    }
}
