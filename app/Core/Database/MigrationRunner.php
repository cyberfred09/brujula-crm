<?php
declare(strict_types=1);

namespace App\Core\Database;

defined('APP_ENTRY') || exit;

/**
 * Motor de migraciones SQL incrementales.
 *
 * - Lee database/migrations/*.sql en orden lexicográfico (0001_, 0002_...).
 * - PostgreSQL: cada migración se aplica en su propia transacción junto con su registro
 *   en schema_migrations (DDL transaccional: todo o nada).
 * - MySQL/MariaDB: sentencia a sentencia (SqlSplitter), porque el DDL hace COMMIT implícito.
 * - Guarda el SHA-256 de cada archivo para detectar migraciones modificadas
 *   después de aplicarse.
 * - Bloqueo consultivo para impedir ejecuciones concurrentes (doble envío del Wizard).
 */
final class MigrationRunner
{
    private const TABLE = 'schema_migrations';
    private const LOCK_ID = 727_100_001;
    /** Errores de privilegios que permiten omitir una sentencia `-- brujula:opcional`
     *  (1419: triggers con binlog y sin SUPER; 1227/1142: privilegio insuficiente). */
    private const ERRORES_OPCIONALES = [1419, 1227, 1142];

    /** @var list<string> sentencias opcionales omitidas en la última ejecución */
    private array $avisos = [];

    public function __construct(
        private readonly Connection $db,
        private readonly string $directory,
    ) {
    }

    /** @return array<string, string> versión => ruta, ordenado */
    public function available(): array
    {
        $files = [];
        foreach (glob(rtrim($this->directory, '/') . '/*.sql') ?: [] as $file) {
            $files[basename($file, '.sql')] = $file;
        }
        ksort($files, SORT_STRING);
        return $files;
    }

    /** @return array<string, string> versión => checksum registrado */
    public function applied(): array
    {
        if (!$this->tableExists()) {
            return [];
        }
        $rows = $this->db->select('SELECT version, checksum FROM ' . self::TABLE . ' ORDER BY version');
        return array_column($rows, 'checksum', 'version');
    }

    /**
     * Migraciones pendientes hasta $target incluido (null = todas).
     *
     * @return array<string, string> versión => ruta
     */
    public function pending(?string $target = null): array
    {
        $applied = $this->applied();
        return array_filter(
            $this->available(),
            static fn (string $version): bool => !isset($applied[$version])
                && ($target === null || strcmp($version, $target) <= 0),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * Aplica las migraciones pendientes hasta $target.
     *
     * @return list<string> versiones aplicadas en esta ejecución
     */
    public function migrate(?string $target = null): array
    {
        if ($target !== null && !isset($this->available()[$target])) {
            throw new DatabaseException("La migración objetivo '{$target}' no existe.");
        }

        $this->lock();
        try {
            $this->ensureTable();
            $done = [];
            foreach ($this->pending($target) as $version => $file) {
                $sql = (string) file_get_contents($file);
                try {
                    if ($this->db->driver()->name() === 'pgsql') {
                        // DDL transaccional: todo o nada.
                        $this->db->transaction(function (Connection $db) use ($sql, $version, $file): void {
                            $db->exec($sql);
                            $this->record($db, $version, $file);
                        });
                    } else {
                        // MySQL/MariaDB: el DDL hace COMMIT implícito, así que no hay transacción posible.
                        // Se ejecuta sentencia a sentencia; si una falla, el error indica cuál para
                        // revertir a mano (por eso las migraciones de MySQL deben ser pequeñas).
                        foreach (SqlSplitter::splitMarcado($sql) as $n => [$statement, $opcional]) {
                            try {
                                $this->db->exec($statement);
                            } catch (\PDOException $e) {
                                if ($opcional && in_array((int) ($e->errorInfo[1] ?? 0), self::ERRORES_OPCIONALES, true)) {
                                    $this->avisos[] = "{$version}: omitida por falta de privilegios en el servidor: " . strtok($statement, "\n");
                                    continue;
                                }
                                throw new DatabaseException(sprintf(
                                    'Sentencia %d de %s: %s', $n + 1, $version, $e->getMessage()
                                ), 0, $e);
                            }
                        }
                        $this->record($this->db, $version, $file);
                    }
                } catch (\PDOException | DatabaseException $e) {
                    throw new DatabaseException("Error al aplicar la migración {$version}: " . $e->getMessage(), 0, $e);
                }
                $done[] = $version;
            }
            return $done;
        } finally {
            $this->unlock();
        }
    }

    /** @return list<string> sentencias opcionales omitidas (p. ej. triggers sin SUPER con binlog) */
    public function avisos(): array
    {
        return $this->avisos;
    }

    /** SHA-256 con finales de línea normalizados (el mismo valor en Windows y en Linux). */
    public static function checksum(string $file): string
    {
        return hash('sha256', str_replace("\r\n", "\n", (string) file_get_contents($file)));
    }

    private function record(Connection $db, string $version, string $file): void
    {
        $db->execute(
            'INSERT INTO ' . self::TABLE . ' (version, checksum) VALUES (?, ?)',
            [$version, self::checksum($file)]
        );
    }

    /**
     * Migraciones aplicadas cuyo archivo ha cambiado o ya no existe.
     *
     * @return array<string, string> versión => 'modified' | 'missing'
     */
    public function drift(): array
    {
        $available = $this->available();
        $drift = [];
        foreach ($this->applied() as $version => $checksum) {
            if (!isset($available[$version])) {
                $drift[$version] = 'missing';
            } elseif (!hash_equals($checksum, self::checksum($available[$version]))) {
                $drift[$version] = 'modified';
            }
        }
        return $drift;
    }

    private function tableExists(): bool
    {
        if ($this->db->driver()->name() === 'pgsql') {
            return $this->db->scalar("SELECT to_regclass('public." . self::TABLE . "') IS NOT NULL") === true;
        }
        return $this->db->scalar(
            'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?',
            [self::TABLE]
        ) !== null;
    }

    private function ensureTable(): void
    {
        $timestamp = $this->db->driver()->name() === 'pgsql' ? 'TIMESTAMP WITH TIME ZONE' : 'TIMESTAMP';
        $this->db->exec(
            'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
                version VARCHAR(100) PRIMARY KEY,
                checksum CHAR(64) NOT NULL,
                applied_at ' . $timestamp . ' NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );
    }

    private function lock(): void
    {
        if ($this->db->driver()->name() === 'pgsql') {
            $this->db->scalar('SELECT pg_advisory_lock(' . self::LOCK_ID . ')');
        } else {
            $this->db->scalar("SELECT GET_LOCK('app_migrations', 30)");
        }
    }

    private function unlock(): void
    {
        if ($this->db->driver()->name() === 'pgsql') {
            $this->db->scalar('SELECT pg_advisory_unlock(' . self::LOCK_ID . ')');
        } else {
            $this->db->scalar("SELECT RELEASE_LOCK('app_migrations')");
        }
    }
}
