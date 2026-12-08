<?php
/**
 * Brújula CRM - Tareas programadas (cron web y `php console cron:run`).
 */
declare(strict_types=1);

use App\Core\Container;
use App\Core\Database\Connection;
use App\Core\Scheduler\Scheduler;
use App\Domain\Tareas\TareasProgramadas;

defined('APP_ENTRY') || exit;

return static function (Scheduler $scheduler, Container $container, string $storage): void {
    TareasProgramadas::registrar($scheduler, static fn (): Connection => $container->get(Connection::class), $storage);
};
