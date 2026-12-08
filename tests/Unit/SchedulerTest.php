<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Scheduler\Scheduler;
use App\Tests\TestCase;
use RuntimeException;

/** Cron web: cuándo toca cada tarea, reintentos y exclusión mutua. */
final class SchedulerTest extends TestCase
{
    private int $now = 1_000_000;

    public function testEjecutaLoPendienteYProgramaLaSiguiente(): void
    {
        [$scheduler, $llamadas] = $this->scheduler();
        $this->assertTrue($scheduler->hasDue(), 'sin estado: todo pendiente');
        $r = $scheduler->run();
        $this->assertSame(['ok' => true, 'message' => 'hecho'], $r['diaria']);
        $this->assertFalse($r['fallida']['ok']);
        $this->assertSame(['diaria' => 1, 'fallida' => 1], $llamadas->n);

        $estado = $scheduler->state();
        $this->assertSame($this->now + 86400, $estado['diaria']['next_run'], 'correcta: intervalo completo');
        $this->assertSame($this->now + 600, $estado['fallida']['next_run'], 'fallida: reintento antes');
        $this->assertSame('sin conexión', $estado['fallida']['message']);

        $this->assertSame([], $scheduler->run(), 'nada pendiente ahora');
        $this->now += 601;
        $this->assertSame(['fallida'], $scheduler->due());
        $this->now += 86400;
        $this->assertSame(['diaria', 'fallida'], $scheduler->due());
    }

    public function testNoEjecutaDosVecesALaVez(): void
    {
        [$scheduler, $llamadas, $lock] = $this->scheduler();
        $h = fopen($lock, 'c');
        flock($h, LOCK_EX);
        try {
            $this->assertSame(null, $scheduler->run(), 'otro proceso tiene el bloqueo');
            $this->assertSame([], $llamadas->n);
        } finally {
            flock($h, LOCK_UN);
            fclose($h);
        }
        $this->assertTrue($scheduler->run() !== null);
    }

    /** @return array{0: Scheduler, 1: object, 2: string} */
    private function scheduler(): array
    {
        $dir = sys_get_temp_dir() . '/brujula-cron-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        register_shutdown_function(static function () use ($dir): void {
            array_map('unlink', glob($dir . '/*') ?: []);
            @rmdir($dir);
        });
        $llamadas = new class { public array $n = []; };
        $scheduler = new Scheduler($dir . '/cron.json', $dir . '/cron.lock', null, fn (): int => $this->now);
        $scheduler->register('diaria', 86400, function () use ($llamadas): string {
            $llamadas->n['diaria'] = ($llamadas->n['diaria'] ?? 0) + 1;
            return 'hecho';
        });
        $scheduler->register('fallida', 86400, function () use ($llamadas): string {
            $llamadas->n['fallida'] = ($llamadas->n['fallida'] ?? 0) + 1;
            throw new RuntimeException('sin conexión');
        }, 600);
        return [$scheduler, $llamadas, $dir . '/cron.lock'];
    }
}
