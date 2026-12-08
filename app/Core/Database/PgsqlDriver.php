<?php
declare(strict_types=1);

namespace App\Core\Database;

defined('APP_ENTRY') || exit;

final class PgsqlDriver extends AbstractDriver
{
    public function name(): string
    {
        return 'pgsql';
    }

    public function dsn(array $config): string
    {
        $c = $this->validated($config, 5432);
        return "pgsql:host={$c['host']};port={$c['port']};dbname={$c['database']};options='--client_encoding=UTF8'";
    }

    public function options(): array
    {
        return [];
    }

    public function quoteIdentifier(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    public function supportsReturning(): bool
    {
        return true;
    }
}
