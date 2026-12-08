<?php
declare(strict_types=1);

namespace App\Core\Database;

use PDO;
use PDOException;
use PDOStatement;
use Throwable;

defined('APP_ENTRY') || exit;

/**
 * Capa de acceso a datos (DAL) sobre PDO.
 *
 * - Prepared statements reales (ATTR_EMULATE_PREPARES = false) en todas las consultas.
 * - Conexión perezosa: no se abre hasta la primera consulta.
 * - Los identificadores dinámicos (tablas/columnas) se citan siempre vía el driver.
 */
final class Connection
{
    private ?PDO $pdo = null;
    private ?DriverInterface $driver = null;

    /** @param array<string, mixed> $config driver, host, port, database, username, password */
    public function __construct(private readonly array $config)
    {
    }

    public function driver(): DriverInterface
    {
        return $this->driver ??= match ($this->config['driver'] ?? null) {
            'pgsql' => new PgsqlDriver(),
            'mysql' => new MysqlDriver(),
            null => throw new DatabaseException('Base de datos no configurada.'),
            default => throw new DatabaseException('Driver de base de datos no soportado.'),
        };
    }

    public function pdo(): PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }
        $driver = $this->driver();
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::ATTR_TIMEOUT => 5,
        ] + $driver->options();

        try {
            $this->pdo = new PDO(
                $driver->dsn($this->config),
                (string) ($this->config['username'] ?? ''),
                (string) ($this->config['password'] ?? ''),
                $options
            );
        } catch (PDOException $e) {
            throw new DatabaseException('No se pudo conectar con la base de datos.', 0, $e);
        }
        return $this->pdo;
    }

    /** @param array<int|string, mixed> $params */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $statement = $this->pdo()->prepare($sql);
        foreach ($params as $key => $value) {
            $statement->bindValue(
                is_int($key) ? $key + 1 : ':' . ltrim($key, ':'),
                $value,
                match (true) {
                    is_int($value) => PDO::PARAM_INT,
                    is_bool($value) => PDO::PARAM_BOOL,
                    $value === null => PDO::PARAM_NULL,
                    default => PDO::PARAM_STR,
                }
            );
        }
        $statement->execute();
        return $statement;
    }

    /**
     * @param array<int|string, mixed> $params
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    /**
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     */
    public function selectOne(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** @param array<int|string, mixed> $params */
    public function scalar(string $sql, array $params = []): mixed
    {
        $value = $this->run($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /**
     * Ejecuta una sentencia de escritura y devuelve las filas afectadas.
     *
     * @param array<int|string, mixed> $params
     */
    public function execute(string $sql, array $params = []): int
    {
        return $this->run($sql, $params)->rowCount();
    }

    /**
     * Inserta una fila y devuelve el id generado.
     *
     * @param array<string, mixed> $data columna => valor
     */
    public function insert(string $table, array $data, string $idColumn = 'id'): int|string|null
    {
        if ($data === []) {
            throw new DatabaseException('insert() requiere al menos una columna.');
        }
        $driver = $this->driver();
        $columns = implode(', ', array_map($driver->quoteIdentifier(...), array_keys($data)));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        $sql = "INSERT INTO {$driver->quoteIdentifier($table)} ({$columns}) VALUES ({$placeholders})";

        if ($driver->supportsReturning()) {
            $id = $this->scalar($sql . ' RETURNING ' . $driver->quoteIdentifier($idColumn), array_values($data));
        } else {
            $this->run($sql, array_values($data));
            $id = $this->pdo()->lastInsertId();
        }
        return is_numeric($id) ? (int) $id : $id;
    }

    /**
     * Ejecuta $callback dentro de una transacción. Rollback automático ante cualquier excepción.
     *
     * @template T
     * @param callable(Connection): T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $pdo = $this->pdo();
        if ($pdo->inTransaction()) {
            // Transacción ya abierta por el llamador: se integra en ella.
            return $callback($this);
        }
        $pdo->beginTransaction();
        try {
            $result = $callback($this);
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Ejecuta SQL sin parámetros (puede contener varias sentencias en PostgreSQL).
     * Uso exclusivo de MigrationRunner con archivos de confianza del repositorio.
     */
    public function exec(string $sql): void
    {
        $this->pdo()->exec($sql);
    }
}
