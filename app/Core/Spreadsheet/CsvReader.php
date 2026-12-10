<?php
declare(strict_types=1);

namespace App\Core\Spreadsheet;

defined('APP_ENTRY') || exit;

/**
 * Lector CSV tolerante: separador «;», «,» o tabulador (el más frecuente en la cabecera), comillas
 * dobles, UTF-8 (con o sin BOM) o Windows-1252 (Excel en español). Todos los valores llegan como texto.
 */
final class CsvReader
{
    /** @return list<list<string|null>> */
    public static function leer(string $bytes, int $maxFilas): array
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        } elseif (!mb_check_encoding($bytes, 'UTF-8')) {
            $bytes = (string) mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        }
        if (str_contains($bytes, "\0")) {
            throw new SpreadsheetException('El fichero no es un CSV ni un .xlsx válido.');
        }
        $primera = strtok($bytes, "\r\n") ?: '';
        $sep = ';';
        $max = -1;
        foreach ([';', ',', "\t"] as $s) {
            $n = substr_count($primera, $s);
            if ($n > $max) {
                [$sep, $max] = [$s, $n];
            }
        }
        $h = fopen('php://memory', 'r+');
        fwrite($h, $bytes);
        rewind($h);
        $filas = [];
        while (($f = fgetcsv($h, null, $sep, '"', '')) !== false) {
            if (count($filas) > $maxFilas) {
                fclose($h);
                throw new SpreadsheetException('El fichero tiene más de ' . number_format($maxFilas, 0, ',', '.') . ' filas: divídelo en varios ficheros.');
            }
            if (count($f) > XlsxReader::MAX_COLUMNAS) {
                fclose($h);
                throw new SpreadsheetException('El fichero tiene más de ' . XlsxReader::MAX_COLUMNAS . ' columnas: deja solo las de la plantilla.');
            }
            $filas[] = array_map(static fn (?string $v): ?string => $v === null || trim($v) === '' ? null : $v, $f);
        }
        fclose($h);
        while ($filas !== [] && array_filter(end($filas), static fn (?string $v): bool => $v !== null) === []) {
            array_pop($filas);
        }
        return $filas;
    }
}
