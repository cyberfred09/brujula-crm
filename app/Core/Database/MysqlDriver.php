<?php
declare(strict_types=1);

namespace App\Core\Database;

use PDO;

defined('APP_ENTRY') || exit;

final class MysqlDriver extends AbstractDriver
{
    public function name(): string
    {
        return 'mysql';
    }

    public function dsn(array $config): string
    {
        $c = $this->validated($config, 3306);
        return "mysql:host={$c['host']};port={$c['port']};dbname={$c['database']};charset=utf8mb4";
    }

    public function options(): array
    {
        return [
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
            // La sesión usa la zona horaria de la aplicación (app.timezone): NOW() y los DEFAULT
            // current_timestamp guardan la misma hora que muestra PHP. Desfase numérico (p. ej. +01:00,
            // calculado al conectar): no requiere las tablas de zonas horarias del servidor.
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET SESSION sql_mode='STRICT_ALL_TABLES,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO', time_zone='"
                . (new \DateTimeImmutable())->format('P') . "'",
        ];
    }

    public function quoteIdentifier(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    public function supportsReturning(): bool
    {
        return false;
    }
}
