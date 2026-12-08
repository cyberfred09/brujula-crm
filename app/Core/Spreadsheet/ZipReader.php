<?php
declare(strict_types=1);

namespace App\Core\Spreadsheet;

defined('APP_ENTRY') || exit;

/**
 * Lector ZIP mínimo (stored y deflate) para ficheros subidos por el usuario, sin la extensión zip
 * (ADR 0016). Defensivo: lee el directorio central, limita el número de entradas y el tamaño
 * descomprimido (zip bombs) y comprueba el CRC.
 */
final class ZipReader
{
    public const MAX_ENTRADAS = 200;
    public const MAX_DESCOMPRIMIDO = 50 * 1024 * 1024;

    /** @var array<string, array{metodo: int, crc: int, comprimido: int, tamano: int, offset: int}> */
    private array $entradas = [];

    public function __construct(private readonly string $datos)
    {
        $fin = strrpos($datos, "PK\x05\x06");
        if ($fin === false || strlen($datos) - $fin < 22) {
            throw new SpreadsheetException('El fichero no es un ZIP válido (¿es realmente un .xlsx?).');
        }
        $eocd = unpack('vdisco/vdiscoCd/vnDisco/vn/Vtam/Voffset', substr($datos, $fin + 4, 16));
        if ($eocd['n'] > self::MAX_ENTRADAS) {
            throw new SpreadsheetException('El fichero tiene demasiadas partes internas.');
        }
        $pos = $eocd['offset'];
        for ($i = 0; $i < $eocd['n']; $i++) {
            if (substr($datos, $pos, 4) !== "PK\x01\x02") {
                throw new SpreadsheetException('Directorio del ZIP dañado.');
            }
            $c = unpack('vver/vnecesita/vflags/vmetodo/vhora/vfecha/Vcrc/Vcomprimido/Vtamano/vlnombre/vlextra/vlcomentario/vdisco/vinternos/Vexternos/Voffset', substr($datos, $pos + 4, 42));
            $nombre = substr($datos, $pos + 46, $c['lnombre']);
            if (($c['flags'] & 0x1) !== 0) {
                throw new SpreadsheetException('El fichero está cifrado con contraseña.');
            }
            $this->entradas[$nombre] = ['metodo' => $c['metodo'], 'crc' => $c['crc'], 'comprimido' => $c['comprimido'], 'tamano' => $c['tamano'], 'offset' => $c['offset']];
            $pos += 46 + $c['lnombre'] + $c['lextra'] + $c['lcomentario'];
        }
        if (array_sum(array_column($this->entradas, 'tamano')) > self::MAX_DESCOMPRIMIDO) {
            throw new SpreadsheetException('El contenido del fichero es demasiado grande.');
        }
    }

    public function has(string $nombre): bool
    {
        return isset($this->entradas[$nombre]);
    }

    /** @return list<string> */
    public function nombres(): array
    {
        return array_keys($this->entradas);
    }

    public function get(string $nombre): string
    {
        $e = $this->entradas[$nombre] ?? throw new SpreadsheetException("Falta la parte {$nombre} en el fichero.");
        $local = unpack('Vfirma/vver/vflags/vmetodo/vhora/vfecha/Vcrc/Vcomp/Vtam/vlnombre/vlextra', substr($this->datos, $e['offset'], 30));
        if ($local === false || $local['firma'] !== 0x04034b50) {
            throw new SpreadsheetException('ZIP dañado.');
        }
        $crudo = substr($this->datos, $e['offset'] + 30 + $local['lnombre'] + $local['lextra'], $e['comprimido']);
        $contenido = match ($e['metodo']) {
            0 => $crudo,
            8 => @gzinflate($crudo, self::MAX_DESCOMPRIMIDO),
            default => throw new SpreadsheetException('Método de compresión no admitido.'),
        };
        if (!is_string($contenido) || strlen($contenido) !== $e['tamano'] || crc32($contenido) !== $e['crc']) {
            throw new SpreadsheetException('El fichero está dañado (no coincide la suma de control).');
        }
        return $contenido;
    }
}
