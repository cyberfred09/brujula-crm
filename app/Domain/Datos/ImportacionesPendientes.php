<?php
declare(strict_types=1);

namespace App\Domain\Datos;

use App\Core\Application;

defined('APP_ENTRY') || exit;

/**
 * Hojas subidas pendientes de confirmar (entre la vista previa y «Importar»). Se guardan las filas
 * leídas, nunca el fichero, en storage/app/importaciones (fuera de public/), ligadas al usuario y a la
 * entidad, y caducan a las 2 horas. Al confirmar se vuelven a validar contra los datos del momento.
 */
final class ImportacionesPendientes
{
    public const CADUCIDAD = 7200;

    private readonly string $dir;

    public function __construct(Application $app)
    {
        $this->dir = $app->storage() . '/app/importaciones';
    }

    /** @param list<list<string|float|null>> $filas */
    public function guardar(int $usuario, string $entidad, string $fichero, array $filas): string
    {
        $this->purgar();
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0770, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('No se puede escribir en storage/app/importaciones.');
        }
        $token = bin2hex(random_bytes(16));
        $json = json_encode(['usuario' => $usuario, 'entidad' => $entidad, 'fichero' => mb_substr($fichero, 0, 150), 'creado' => time(), 'filas' => $filas],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $ruta = $this->ruta($token);
        if (@file_put_contents($ruta, $json, LOCK_EX) === false) {
            throw new \RuntimeException('No se pudo guardar la importación pendiente.');
        }
        @chmod($ruta, 0640);
        return $token;
    }

    /** @return array{fichero: string, creado: int, filas: list<list<string|float|null>>}|null */
    public function cargar(string $token, int $usuario, string $entidad): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token) || !is_file($this->ruta($token))) {
            return null;
        }
        $d = json_decode((string) file_get_contents($this->ruta($token)), true);
        if (!is_array($d) || ($d['usuario'] ?? null) !== $usuario || ($d['entidad'] ?? null) !== $entidad
            || (int) ($d['creado'] ?? 0) < time() - self::CADUCIDAD) {
            return null;
        }
        return ['fichero' => (string) $d['fichero'], 'creado' => (int) $d['creado'], 'filas' => (array) $d['filas']];
    }

    /**
     * Reserva la importación para aplicarla: solo una petición lo consigue (rename atómico), así un doble
     * clic o dos pestañas no la aplican dos veces. Tras reclamar: borrar() si se guardó, liberar() si falló.
     */
    public function reclamar(string $token): bool
    {
        return preg_match('/^[a-f0-9]{32}$/', $token) === 1 && @rename($this->ruta($token), $this->ruta($token) . '.en-curso');
    }

    public function liberar(string $token): void
    {
        if (preg_match('/^[a-f0-9]{32}$/', $token)) {
            @rename($this->ruta($token) . '.en-curso', $this->ruta($token));
        }
    }

    public function borrar(string $token): void
    {
        if (preg_match('/^[a-f0-9]{32}$/', $token)) {
            @unlink($this->ruta($token));
            @unlink($this->ruta($token) . '.en-curso');
        }
    }

    private function purgar(): void
    {
        foreach ([...(glob($this->dir . '/*.json') ?: []), ...(glob($this->dir . '/*.json.en-curso') ?: [])] as $f) {
            if (@filemtime($f) < time() - self::CADUCIDAD) {
                @unlink($f);
            }
        }
    }

    private function ruta(string $token): string
    {
        return $this->dir . '/' . $token . '.json';
    }
}
