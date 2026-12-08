<?php
declare(strict_types=1);

namespace App\Core\Spreadsheet;

defined('APP_ENTRY') || exit;

/**
 * Escritor ZIP mínimo (deflate con zlib), sin la extensión zip de PHP, que falta en muchos hostings
 * (ADR 0016). Suficiente para .xlsx: pocos ficheros, en memoria, < 4 GiB, nombres ASCII.
 */
final class ZipWriter
{
    /** @var list<array{nombre: string, crc: int, comprimido: string, tamano: int, offset: int}> */
    private array $entradas = [];
    private string $datos = '';

    public function add(string $nombre, string $contenido): void
    {
        if (!preg_match('~^[A-Za-z0-9_\-./\[\]]+$~', $nombre) || str_starts_with($nombre, '/') || in_array('..', explode('/', $nombre), true)) {
            throw new \InvalidArgumentException("Nombre de entrada ZIP no válido: {$nombre}");
        }
        $comprimido = gzdeflate($contenido, 6);
        if ($comprimido === false) {
            throw new \RuntimeException('No se pudo comprimir ' . $nombre);
        }
        $entrada = ['nombre' => $nombre, 'crc' => crc32($contenido), 'comprimido' => $comprimido, 'tamano' => strlen($contenido), 'offset' => strlen($this->datos)];
        [$hora, $fecha] = self::dosFechaHora();
        $this->datos .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 8, $hora, $fecha, $entrada['crc'], strlen($comprimido), $entrada['tamano'], strlen($nombre), 0)
            . $nombre . $comprimido;
        $this->entradas[] = $entrada;
    }

    public function bytes(): string
    {
        [$hora, $fecha] = self::dosFechaHora();
        $central = '';
        foreach ($this->entradas as $e) {
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 8, $hora, $fecha, $e['crc'], strlen($e['comprimido']), $e['tamano'],
                strlen($e['nombre']), 0, 0, 0, 0, 0, $e['offset']) . $e['nombre'];
        }
        $n = count($this->entradas);
        return $this->datos . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, strlen($central), strlen($this->datos), 0);
    }

    /** @return array{0: int, 1: int} hora y fecha en formato MS-DOS */
    private static function dosFechaHora(): array
    {
        $t = getdate();
        return [($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2),
            (max(0, $t['year'] - 1980) << 9) | ($t['mon'] << 5) | $t['mday']];
    }
}
