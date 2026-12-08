<?php
declare(strict_types=1);

namespace App\Domain\Tareas;

use App\Core\Database\Connection;
use App\Core\Scheduler\Scheduler;
use App\Core\Security\AuditTrail;
use App\Domain\Crm\TipoCambioService;
use App\Domain\Empresa\LogoStore;
use RuntimeException;

defined('APP_ENTRY') || exit;

/**
 * Tareas automáticas del CRM. Se ejecutan solas (cron web) o con `php console cron:run`.
 */
final class TareasProgramadas
{
    public const TIPOS_CAMBIO = 'tipos_cambio';
    public const AUDITORIA = 'auditoria';
    public const LIMPIEZA = 'limpieza';

    /** Nombres para la interfaz y la consola. */
    public const NOMBRES = [
        self::TIPOS_CAMBIO => 'Tipos de cambio (BCE y ExchangeRate-API)',
        self::AUDITORIA => 'Verificación de la cadena de auditoría',
        self::LIMPIEZA => 'Limpieza de sesiones caducadas y logos huérfanos',
    ];

    private const HORA = 3600;
    private const DIA = 86400;

    /**
     * @param callable(): Connection $db perezosa: solo se conecta si alguna tarea se ejecuta
     */
    public static function registrar(Scheduler $scheduler, callable $db, string $storage): void
    {
        // Cada 6 h: el BCE publica una vez al día hábil (~16:00 CET); así el tipo nunca tiene más de unas horas de retraso.
        $scheduler->register(self::TIPOS_CAMBIO, 6 * self::HORA, static function () use ($db): string {
            $servicio = new TipoCambioService($db());
            $tasas = $servicio->actualizar();
            if ($tasas === []) {
                $motivos = implode('; ', array_map(static fn (string $f, string $m): string => "{$f}: {$m}", array_keys($servicio->errores()), $servicio->errores()));
                throw new RuntimeException('No se pudo obtener ningún tipo de cambio' . ($motivos !== '' ? " ({$motivos})" : '') . '.');
            }
            $completadas = $servicio->completarPendientes();
            return count($tasas) . ' monedas actualizadas' . ($completadas > 0 ? ", {$completadas} oportunidades completadas" : '') . '.';
        }, self::HORA);

        // Semanal: detecta cualquier manipulación del registro de auditoría (se avisa en la interfaz).
        $scheduler->register(self::AUDITORIA, 7 * self::DIA, static function () use ($db): string {
            $roto = (new AuditTrail($db()))->verify();
            if ($roto !== null) {
                throw new AuditoriaRotaException("Cadena de auditoría rota en audit_logs.id = {$roto}.");
            }
            return 'Cadena de auditoría íntegra.';
        }, self::DIA);

        // Diaria: archivos que el hosting podría no limpiar nunca.
        $scheduler->register(self::LIMPIEZA, self::DIA, static function () use ($db, $storage): string {
            $sesiones = self::borrarAntiguos($storage . '/sessions', 'sess_*', 2 * self::DIA);
            $logos = self::borrarLogosHuerfanos($db(), $storage);
            return "{$sesiones} sesiones caducadas y {$logos} logos sin usar eliminados.";
        }, self::HORA);
    }

    private static function borrarAntiguos(string $dir, string $patron, int $edad): int
    {
        $borrados = 0;
        foreach (glob($dir . '/' . $patron) ?: [] as $fichero) {
            if (is_file($fichero) && (int) @filemtime($fichero) < time() - $edad && @unlink($fichero)) {
                $borrados++;
            }
        }
        return $borrados;
    }

    /** Logos subidos en el Wizard o en Ajustes que ya no usa la empresa (con un día de margen). */
    private static function borrarLogosHuerfanos(Connection $db, string $storage): int
    {
        $actual = $db->scalar('SELECT logo FROM empresa WHERE id = 1');
        $store = LogoStore::enStorage($storage);
        $borrados = 0;
        foreach (glob($storage . '/app/empresa/logo-*') ?: [] as $fichero) {
            $nombre = basename($fichero);
            if ($nombre !== $actual && $store->ruta($nombre) !== null && (int) @filemtime($fichero) < time() - self::DIA) {
                $store->borrar($nombre);
                $borrados++;
            }
        }
        return $borrados;
    }
}
