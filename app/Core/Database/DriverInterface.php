<?php
declare(strict_types=1);

namespace App\Core\Database;

defined('APP_ENTRY') || exit;

interface DriverInterface
{
    /** Identificador del motor: 'pgsql' | 'mysql'. */
    public function name(): string;

    /** @param array<string, mixed> $config */
    public function dsn(array $config): string;

    /** @return array<int, mixed> Opciones PDO específicas del motor. */
    public function options(): array;

    public function quoteIdentifier(string $identifier): string;

    /** Indica si el motor soporta INSERT ... RETURNING. */
    public function supportsReturning(): bool;
}
