<?php
declare(strict_types=1);

namespace App\Core\Database;

use App\Core\Application;

defined('APP_ENTRY') || exit;

/**
 * ¿Está la base de datos en la versión de esquema que necesita el código (Application::SCHEMA_VERSION)?
 *
 * Tras subir una versión nueva puede haber migraciones pendientes: la aplicación lo detecta y el
 * administrador las aplica desde el navegador (/actualizar), sin consola. Para no consultar la BD en
 * cada petición, la versión ya verificada se guarda en storage/cache/esquema.json; un código con otra
 * SCHEMA_VERSION invalida la caché por sí solo.
 */
final class EstadoEsquema
{
    private readonly string $directorio;
    private readonly string $cache;
    private ?bool $alDia = null;

    public function __construct(private readonly Connection $db, Application $app)
    {
        $this->directorio = $app->root() . '/database/migrations';
        $this->cache = $app->storage() . '/cache/esquema.json';
    }

    public function objetivo(): string
    {
        return Application::SCHEMA_VERSION;
    }

    public function alDia(): bool
    {
        if ($this->alDia !== null) {
            return $this->alDia;
        }
        $guardado = is_file($this->cache) ? json_decode((string) @file_get_contents($this->cache), true) : null;
        if (is_array($guardado) && ($guardado['schema'] ?? null) === $this->objetivo()) {
            return $this->alDia = true;
        }
        $alDia = $this->pendientes() === [] && $this->modificadas() === [];
        if ($alDia) {
            $this->marcarAlDia();
        }
        return $this->alDia = $alDia;
    }

    /** @return list<string> migraciones que faltan hasta la versión del código */
    public function pendientes(): array
    {
        return array_keys($this->runner()->pending($this->objetivo()));
    }

    /** @return array<string, string> migraciones aplicadas cuyo fichero cambió o desapareció (no se actualiza) */
    public function modificadas(): array
    {
        return $this->runner()->drift();
    }

    /** Última migración aplicada en la BD (o null si no hay ninguna). */
    public function actual(): ?string
    {
        $aplicadas = array_keys($this->runner()->applied());
        return $aplicadas === [] ? null : end($aplicadas);
    }

    /**
     * Aplica las migraciones pendientes.
     *
     * @return array{aplicadas: list<string>, avisos: list<string>}
     */
    public function migrar(): array
    {
        $runner = $this->runner();
        $aplicadas = $runner->migrate($this->objetivo());
        $this->alDia = null;
        @unlink($this->cache);
        return ['aplicadas' => $aplicadas, 'avisos' => $runner->avisos()];
    }

    public function marcarAlDia(): void
    {
        $tmp = $this->cache . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, json_encode(['schema' => $this->objetivo(), 'checked_at' => date('c')])) !== false) {
            @rename($tmp, $this->cache);
        }
        $this->alDia = true;
    }

    private function runner(): MigrationRunner
    {
        return new MigrationRunner($this->db, $this->directorio);
    }
}
