<?php
declare(strict_types=1);

namespace App\Core\Spreadsheet;

defined('APP_ENTRY') || exit;

/** Lee la primera hoja de un fichero subido: .xlsx por su firma ZIP; si no, CSV. */
final class LectorHojas
{
    /** @return list<list<string|float|null>> */
    public static function leer(string $nombre, string $bytes, int $maxFilas): array
    {
        $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
        if ($bytes === '') {
            throw new SpreadsheetException('El fichero está vacío.');
        }
        if (str_starts_with($bytes, "\xD0\xCF\x11\xE0") || $ext === 'xls') {
            throw new SpreadsheetException('Los ficheros .xls (Excel 97-2003) no se admiten: guárdalo como .xlsx («Guardar como» → Libro de Excel).');
        }
        if (in_array($ext, ['ods', 'numbers'], true)) {
            throw new SpreadsheetException('Guarda el fichero como .xlsx o .csv antes de importarlo.');
        }
        if (str_starts_with($bytes, "PK\x03\x04")) {
            if (!function_exists('gzinflate') || !class_exists(\XMLReader::class)) {
                throw new SpreadsheetException('Este servidor no tiene las extensiones zlib y xmlreader de PHP: guarda el fichero como .csv e impórtalo así.');
            }
            return XlsxReader::leer($bytes, $maxFilas);
        }
        return CsvReader::leer($bytes, $maxFilas);
    }
}
