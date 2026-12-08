<?php
declare(strict_types=1);

namespace App\Installer;

use App\Core\Application;
use App\Core\Database\Connection;
use App\Core\Database\DatabaseException;
use App\Core\Database\MigrationRunner;
use App\Domain\Crm\MonedaRepository;
use App\Domain\Crm\PaisRepository;
use App\Core\Security\AuditTrail;
use App\Core\Security\Auth;
use App\Core\Security\Crypto;
use App\Domain\Empresa\EmpresaRepository;
use App\Domain\User\RbacSeeder;
use Throwable;

defined('APP_ENTRY') || exit;

/**
 * Lógica de instalación, independiente de la interfaz web
 * (reutilizable por un futuro instalador CLI).
 */
final class Installer
{
    public const KEY_FILE = 'storage/install.key';
    public const LOCK_FILE = 'storage/installed.lock';

    public function __construct(private readonly string $root)
    {
    }

    // ------------------------------------------------------------------
    // Clave de instalación: prueba de que quien instala tiene acceso al servidor.
    // ------------------------------------------------------------------

    public function keyPath(): string
    {
        return $this->root . '/' . self::KEY_FILE;
    }

    public function ensureInstallKey(): void
    {
        if (is_file($this->keyPath())) {
            return;
        }
        $key = implode('-', str_split(Crypto::randomToken(12), 6));
        $tmp = $this->keyPath() . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $key . "\n", LOCK_EX) === false) {
            throw new InstallerException('No se pudo crear la clave de instalación en storage/.');
        }
        @chmod($tmp, 0640);
        // link() falla si otro proceso la creó a la vez: gana la primera.
        if (!@link($tmp, $this->keyPath()) && !is_file($this->keyPath())) {
            @rename($tmp, $this->keyPath());
        }
        @unlink($tmp);
    }

    public function verifyInstallKey(string $candidate): bool
    {
        $stored = @file_get_contents($this->keyPath());
        if (!is_string($stored)) {
            return false;
        }
        $normalize = static fn (string $v): string => strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', $v));
        $expected = $normalize($stored);
        return $expected !== '' && hash_equals($expected, $normalize($candidate));
    }

    // ------------------------------------------------------------------
    // Base de datos
    // ------------------------------------------------------------------

    /**
     * Prueba la conexión y valida que la base de datos es apta.
     *
     * @param array<string, mixed> $config
     * @return array{errors: list<string>, warnings: list<string>, info: list<string>}
     */
    public function inspectDatabase(array $config): array
    {
        $report = ['errors' => [], 'warnings' => [], 'info' => [], 'mode' => 'fresh'];
        $db = new Connection($config);
        try {
            $version = (string) $db->scalar('SELECT VERSION()');
        } catch (DatabaseException $e) {
            $detail = $e->getPrevious()?->getMessage() ?? $e->getMessage();
            $report['errors'][] = 'No se pudo conectar: ' . self::cleanPdoMessage($detail);
            return $report;
        }

        $isMaria = stripos($version, 'mariadb') !== false;
        $numeric = (string) preg_replace('/^(\d+\.\d+\.\d+).*/', '$1', $version);
        $report['info'][] = ($isMaria ? 'MariaDB ' : 'MySQL ') . $numeric;
        if (version_compare($numeric, $isMaria ? '10.4.0' : '8.0.0', '<')) {
            $report['errors'][] = 'Se requiere MariaDB 10.4+ o MySQL 8.0+.';
        }

        // Privilegios: la app no debe tener privilegios globales (root, SUPER, GRANT...).
        $grants = array_map(static fn (array $r): string => (string) reset($r), $db->select('SHOW GRANTS FOR CURRENT_USER()'));
        foreach ($grants as $grant) {
            if (preg_match('/^GRANT (.+) ON \*\.\* TO/i', $grant, $m) && strtoupper(trim($m[1])) !== 'USAGE') {
                $report['warnings'][] = 'El usuario tiene privilegios globales sobre todo el servidor (' . mb_substr($m[1], 0, 80)
                    . '). Recomendado: un usuario con privilegios solo sobre esta base de datos (database/crear_usuario_app.sql).';
                break;
            }
        }

        $tables = array_map(static fn (array $r): string => (string) reset($r), $db->select('SHOW TABLES'));
        if (in_array('schema_migrations', $tables, true)) {
            $hasAdmin = in_array('roles', $tables, true) && (int) $db->scalar(
                "SELECT COUNT(*) FROM usuarios u JOIN roles r ON r.id = u.role_id WHERE r.slug = ? AND u.activo = 1",
                [RbacSeeder::FULL_ACCESS]
            ) > 0;
            if ($hasAdmin) {
                $report['errors'][] = 'Esta base de datos ya contiene una instalación de Brújula CRM. Para actualizarla usa `php console migrate`.';
            } else {
                $report['mode'] = 'resume';
                $report['info'][] = 'Se reanudará una instalación anterior que no llegó a terminar.';
            }
        } elseif ($tables !== []) {
            $report['errors'][] = 'La base de datos no está vacía. Usa una base de datos vacía para Brújula CRM.';
        }

        return $report;
    }

    // ------------------------------------------------------------------
    // Instalación
    // ------------------------------------------------------------------

    /** @var list<string> sentencias opcionales que el servidor no permitió en la última instalación */
    private array $avisos = [];

    /** @return list<string> */
    public function avisos(): array
    {
        return $this->avisos;
    }

    /**
     * Instala sobre una BD vacía (o reanuda una instalación a medias) y crea la empresa y el administrador.
     *
     * @param array<string, mixed> $database
     * @param array{url: string, timezone: string} $site
     * @param array{nombre: string, telefono: ?string, web: ?string, email: ?string, direccion: ?string, logo: ?string} $empresa
     * @param array{username: string, email: string, nombre_completo: string, password: string} $admin
     * @param bool $paises cargar los países de ISO 3166-1 (opcional, lo elige quien instala)
     * @param bool $monedas cargar las monedas de ISO 4217 (opcional; sin ellas solo hay EUR)
     * @return int id del usuario administrador
     */
    public function install(array $database, array $site, array $empresa, array $admin, string $ip, string $userAgent, bool $paises = false, bool $monedas = false): int
    {
        if (is_file($this->root . '/' . self::LOCK_FILE)) {
            throw new InstallerException('La aplicación ya está instalada.');
        }
        $report = $this->inspectDatabase($database);
        if ($report['errors'] !== []) {
            throw new InstallerException(implode(' ', $report['errors']));
        }

        $this->writeConfig('database', $database);
        $this->writeConfig('app', [
            'name' => Application::NAME,
            'url' => rtrim($site['url'], '/'),
            'debug' => false,
            'timezone' => $site['timezone'],
            'locale' => 'es',
            'key' => Crypto::generateKey(),
        ]);

        $db = new Connection($database);
        try {
            $avisos = [];
            $migrations = self::prepareDatabase($db, $this->root, $avisos);
            $this->avisos = $avisos;
            $adminId = $db->transaction(function (Connection $db) use ($admin, $empresa, $ip, $userAgent, $migrations, $report, $avisos, $paises, $monedas): int {
                $exists = (int) $db->scalar('SELECT COUNT(*) FROM usuarios WHERE username = ? OR email = ?', [$admin['username'], $admin['email']]);
                if ($exists > 0) {
                    throw new InstallerException('Ya existe un usuario con ese nombre de usuario o email: elige otro.');
                }
                $id = (int) $db->insert('usuarios', [
                    'username' => $admin['username'],
                    'email' => $admin['email'],
                    'nombre_completo' => $admin['nombre_completo'],
                    'password_hash' => Auth::hashPassword($admin['password']),
                    'role_id' => (int) $db->scalar('SELECT id FROM roles WHERE slug = ?', [RbacSeeder::FULL_ACCESS]),
                    'activo' => 1,
                ]);
                (new EmpresaRepository($db))->guardar($empresa);
                $nPaises = $paises ? (new PaisRepository($db))->cargarDelMundo() : 0;
                $nMonedas = $monedas ? (new MonedaRepository($db))->cargarDelMundo() : 0;
                (new AuditTrail($db))->record($id, 'system.installed', 'system', 'app', [
                    'version' => Application::VERSION,
                    'schema' => Application::SCHEMA_VERSION,
                    'mode' => $report['mode'],
                    'migrations' => $migrations,
                    'omitidas' => $avisos,
                    'empresa' => $empresa['nombre'],
                    'paises' => $nPaises,
                    'monedas' => $nMonedas,
                    'admin' => $admin['username'],
                ], $ip, $userAgent);
                return $id;
            });
        } catch (InstallerException $e) {
            throw $e;
        } catch (DatabaseException $e) {
            throw new InstallerException(self::cleanPdoMessage($e->getMessage()), 0, $e);
        } catch (Throwable $e) {
            throw new InstallerException('Error inesperado durante la instalación: ' . $e->getMessage(), 0, $e);
        }

        $this->lock($adminId);
        return $adminId;
    }

    /**
     * Deja la BD en la versión de esquema del código (migraciones + roles y permisos). Idempotente.
     * No crea datos de negocio: países, etapas y demás catálogos los define cada instalación.
     *
     * @param list<string> $avisos sentencias opcionales omitidas (salida)
     * @return list<string> migraciones aplicadas
     */
    public static function prepareDatabase(Connection $db, string $root, array &$avisos = []): array
    {
        $runner = new MigrationRunner($db, $root . '/database/migrations');
        $migrations = $runner->migrate(Application::SCHEMA_VERSION);
        $avisos = $runner->avisos();
        RbacSeeder::run($db);
        return $migrations;
    }

    private function lock(int $adminId): void
    {
        $lock = json_encode([
            'installed_at' => date(DATE_ATOM),
            'version' => Application::VERSION,
            'schema' => Application::SCHEMA_VERSION,
            'admin_id' => $adminId,
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);

        if (@file_put_contents($this->root . '/' . self::LOCK_FILE, $lock . "\n", LOCK_EX) === false) {
            throw new InstallerException('Instalación completada, pero no se pudo crear storage/installed.lock. Créalo manualmente para bloquear el instalador.');
        }
        @chmod($this->root . '/' . self::LOCK_FILE, 0640);
        @unlink($this->keyPath());
    }

    /**
     * Escribe config/<name>.php de forma atómica con permisos 0600.
     *
     * @param array<string, mixed> $data
     */
    private function writeConfig(string $name, array $data): void
    {
        $path = $this->root . '/config/' . $name . '.php';
        $content = "<?php\n/**\n * Brújula CRM - Generado por el Wizard de instalación el " . date('Y-m-d H:i:s') . ".\n"
            . " * No subir al repositorio: contiene secretos.\n */\n"
            . "defined('APP_ENTRY') || exit;\n\nreturn " . var_export($data, true) . ";\n";

        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $old = umask(0077);
        try {
            if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
                throw new InstallerException("No se pudo escribir config/{$name}.php: revisa los permisos de config/.");
            }
        } finally {
            umask($old);
        }
        @chmod($tmp, 0600);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new InstallerException("No se pudo crear config/{$name}.php.");
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
    }

    /** Recorta el prefijo SQLSTATE y el DSN de los mensajes de PDO. */
    private static function cleanPdoMessage(string $message): string
    {
        $message = (string) preg_replace('/^SQLSTATE\[[^\]]+\]\s*(\[\d+\]\s*)?/', '', $message);
        return trim((string) preg_replace('/\s+/', ' ', $message));
    }
}
