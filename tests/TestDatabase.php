<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Application;
use App\Core\Database\Connection;
use App\Core\Database\MigrationRunner;
use App\Domain\User\RbacSeeder;

/**
 * Base de datos temporal para los tests de integración (MySQL/MariaDB).
 *
 * El DDL de MySQL no es transaccional, así que en lugar de ROLLBACK se crea una BD
 * `brujula_test_<aleatorio>` por ejecución, se migra hasta SCHEMA_VERSION, se siembra y se
 * BORRA al terminar. Nunca toca la BD real del CRM.
 *
 * Credenciales: variables APP_TEST_DB_* (CI) o tests/database.local.php (local, no versionado).
 * El usuario solo necesita privilegios sobre `brujula_test_%`.
 */
final class TestDatabase
{
    private static ?Connection $connection = null;
    private static ?string $name = null;

    /** @return array{host: string, port: int, username: string, password: string}|null */
    public static function credentials(): ?array
    {
        if (getenv('APP_TEST_DB_PASSWORD') !== false) {
            return [
                'host' => getenv('APP_TEST_DB_HOST') ?: '127.0.0.1',
                'port' => (int) (getenv('APP_TEST_DB_PORT') ?: 3306),
                'username' => getenv('APP_TEST_DB_USER') ?: 'brujula_test',
                'password' => (string) getenv('APP_TEST_DB_PASSWORD'),
            ];
        }
        $local = __DIR__ . '/database.local.php';
        return is_file($local) ? (array) require $local : null;
    }

    public static function available(): bool
    {
        return self::credentials() !== null;
    }

    /** Conexión a la BD temporal ya migrada y sembrada (se crea en la primera llamada). */
    public static function connection(): Connection
    {
        if (self::$connection !== null) {
            return self::$connection;
        }
        self::purgeStale();
        $db = self::create();
        self::$name = (string) $db->scalar('SELECT DATABASE()');
        (new MigrationRunner($db, APP_ROOT . '/database/migrations'))->migrate(Application::SCHEMA_VERSION);
        RbacSeeder::run($db);
        CatalogosDePrueba::sembrar($db);
        return self::$connection = $db;
    }

    /**
     * Otra BD temporal VACÍA (sin migrar), también borrada al terminar.
     * Para probar instalaciones desde cero.
     */
    public static function createEmpty(): Connection
    {
        self::connection(); // antes: al inicializarse purga las brujula_test_* antiguas (borraría esta)
        return self::create();
    }

    /** Crea una BD brujula_test_<aleatorio> vacía y programa su borrado al terminar el proceso. */
    private static function create(): Connection
    {
        $c = self::credentials() ?? throw new \RuntimeException('Sin credenciales de BD de pruebas.');
        $name = 'brujula_test_' . bin2hex(random_bytes(4));
        $server = self::server();
        $server->exec('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $db = new Connection(['driver' => 'mysql', 'database' => $name] + $c);
        register_shutdown_function(static function () use ($server, $name): void {
            try {
                $server->exec('DROP DATABASE IF EXISTS `' . $name . '`');
            } catch (\Throwable $e) {
                fwrite(STDERR, "Aviso: no se pudo borrar la BD de pruebas {$name}: {$e->getMessage()}\n");
            }
        });
        return $db;
    }

    /** Borra BD de pruebas que quedaran de ejecuciones interrumpidas (solo brujula_test_*). */
    private static function purgeStale(): void
    {
        $server = self::server();
        foreach ($server->select("SELECT schema_name AS n FROM information_schema.schemata WHERE schema_name LIKE 'brujula\\_test\\_%'") as $row) {
            if (preg_match('/^brujula_test_[0-9a-f]{8}$/', (string) $row['n'])) {
                $server->exec('DROP DATABASE IF EXISTS `' . $row['n'] . '`');
            }
        }
    }

    private static function server(): Connection
    {
        $c = self::credentials() ?? throw new \RuntimeException('Sin credenciales de BD de pruebas.');
        return new Connection(['driver' => 'mysql', 'database' => 'information_schema'] + $c);
    }

    /** Configuración de conexión a la BD temporal (para crear conexiones nuevas). */
    public static function config(): array
    {
        self::connection();
        return ['driver' => 'mysql', 'database' => self::$name] + (array) self::credentials();
    }

    /**
     * Ejecuta $test dentro de una transacción que siempre se revierte.
     *
     * @param callable(Connection): void $test
     */
    public static function rollback(callable $test): void
    {
        $db = self::connection();
        $db->pdo()->beginTransaction();
        try {
            $test($db);
        } finally {
            if ($db->pdo()->inTransaction()) {
                $db->pdo()->rollBack();
            }
        }
    }
}
