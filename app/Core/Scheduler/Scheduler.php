<?php
declare(strict_types=1);

namespace App\Core\Scheduler;

use App\Core\Support\Logger;
use Throwable;

defined('APP_ENTRY') || exit;

/**
 * Tareas programadas sin cron del sistema («cron web», como WP-Cron).
 *
 * Las lanza la propia aplicación al final de una petición web, después de enviar la respuesta,
 * cuando alguna toca. Así el CRM funciona en cualquier hosting sin configurar nada. Quien prefiera
 * un cron real puede ejecutar `php console cron:run` (mismo código, mismo estado).
 *
 * - Estado en storage/cache/cron.json: próxima ejecución, último resultado y error de cada tarea.
 * - Bloqueo con flock: nunca hay dos ejecuciones a la vez (varias peticiones simultáneas no duplican).
 * - Una tarea que falla se reintenta antes (retry) que una que va bien (intervalo).
 * - Comprobar si toca algo cuesta leer un JSON pequeño: no se abre la BD salvo que haya trabajo.
 */
final class Scheduler
{
    /** @var array<string, array{interval: int, retry: int, task: callable(): string}> */
    private array $tasks = [];

    /** @var callable(): int */
    private $clock;

    public function __construct(
        private readonly string $stateFile,
        private readonly string $lockFile,
        private readonly ?Logger $logger = null,
        ?callable $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /**
     * @param callable(): string $task devuelve un resumen para el estado; lanza una excepción si falla
     * @param int $interval segundos entre ejecuciones correctas
     * @param int $retry    segundos hasta el reintento tras un fallo
     */
    public function register(string $name, int $interval, callable $task, int $retry = 3600): void
    {
        $this->tasks[$name] = ['interval' => $interval, 'retry' => min($retry, $interval), 'task' => $task];
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->tasks);
    }

    /** ¿Hay alguna tarea pendiente? (barato: solo lee el estado) */
    public function hasDue(): bool
    {
        return $this->due() !== [];
    }

    /** @return list<string> */
    public function due(): array
    {
        $state = $this->state();
        $now = ($this->clock)();
        $due = [];
        foreach ($this->tasks as $name => $_) {
            if ((int) ($state[$name]['next_run'] ?? 0) <= $now) {
                $due[] = $name;
            }
        }
        return $due;
    }

    /**
     * Ejecuta las tareas pendientes (o todas con $force). Si otro proceso ya las está ejecutando, no hace nada.
     *
     * @return array<string, array{ok: bool, message: string}>|null null si no se obtuvo el bloqueo
     */
    public function run(bool $force = false): ?array
    {
        $dir = dirname($this->lockFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        $lock = @fopen($this->lockFile, 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            if ($lock !== false) {
                fclose($lock);
            }
            return null;
        }

        try {
            $results = [];
            // Se relee dentro del bloqueo: otro proceso puede haber terminado justo antes.
            foreach ($force ? $this->names() : $this->due() as $name) {
                $results[$name] = $this->runTask($name);
            }
            return $results;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @return array<string, array<string, mixed>> estado guardado de cada tarea */
    public function state(): array
    {
        $raw = @file_get_contents($this->stateFile);
        $data = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($data) ? $data : [];
    }

    /** @return array{ok: bool, message: string} */
    private function runTask(string $name): array
    {
        $task = $this->tasks[$name];
        $start = ($this->clock)();
        $error = null;
        try {
            $message = (string) ($task['task'])();
            $ok = true;
        } catch (Throwable $e) {
            $message = $e->getMessage();
            $ok = false;
            $error = $e::class;
            $this->logger?->warning("Tarea programada «{$name}» fallida: {$message}", ['exception' => $e::class]);
        }
        $end = ($this->clock)();

        $state = $this->state();
        $state[$name] = [
            'last_run' => $start,
            'duration' => max(0, $end - $start),
            'ok' => $ok,
            'message' => mb_substr($message, 0, 500),
            'error' => $error,
            'last_ok' => $ok ? $end : ($state[$name]['last_ok'] ?? null),
            'next_run' => $end + ($ok ? $task['interval'] : $task['retry']),
        ];
        $this->saveState($state);
        return ['ok' => $ok, 'message' => $message];
    }

    /** @param array<string, array<string, mixed>> $state */
    private function saveState(array $state): void
    {
        $tmp = $this->stateFile . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) !== false) {
            @chmod($tmp, 0660);
            if (!@rename($tmp, $this->stateFile)) {
                @unlink($tmp);
            }
        }
    }
}
