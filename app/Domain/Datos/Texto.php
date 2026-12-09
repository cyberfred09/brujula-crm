<?php
declare(strict_types=1);

namespace App\Domain\Datos;

defined('APP_ENTRY') || exit;

/** Normalización y conversión de valores leídos de una hoja de cálculo. */
final class Texto
{
    private const SIN_TILDES = [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a', 'å' => 'a', 'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i', 'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o', 'ø' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u', 'ñ' => 'n', 'ç' => 'c', 'ß' => 'ss', 'œ' => 'oe', 'æ' => 'ae',
        'º' => 'o', 'ª' => 'a',
    ];

    /** Clave de comparación: minúsculas, sin tildes, espacios simples. «  Náutica  SUR » → «nautica sur». */
    public static function clave(mixed $v): string
    {
        $s = mb_strtolower(trim((string) $v));
        $s = strtr($s, self::SIN_TILDES);
        return (string) preg_replace('/\s+/u', ' ', $s);
    }

    /** Valor de celda como texto: los números enteros sin «.0» (Excel guarda «00123» o «2026» como número). */
    public static function texto(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        if (is_float($v)) {
            $v = floor($v) === $v && abs($v) < 1e15 ? (string) (int) $v : rtrim(rtrim(sprintf('%.10F', $v), '0'), '.');
        }
        $s = trim((string) $v);
        return $s === '' ? null : $s;
    }

    /**
     * Fecha de una celda: 'Y-m-d' (Excel), dd/mm/aaaa, d/m/aa, dd-mm-aaaa, dd.mm.aaaa, aaaa-mm-dd o número
     * de serie de Excel. Devuelve false si no se reconoce o no existe (31/02).
     */
    public static function fecha(mixed $v): string|false|null
    {
        if ($v === null || (is_string($v) && trim($v) === '')) {
            return null;
        }
        if (is_float($v) || is_int($v) || (is_string($v) && preg_match('/^\d{5}(\.\d+)?$/', trim($v)))) {
            $serie = (float) $v;
            return $serie >= 1 && $serie <= 2958465
                ? (new \DateTimeImmutable('1899-12-30', new \DateTimeZone('UTC')))->modify('+' . (int) floor($serie) . ' days')->format('Y-m-d')
                : false;
        }
        $s = trim((string) $v);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $s, $m)) {
            [$a, $mes, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2}|\d{4})$#', $s, $m)) {
            [$d, $mes, $a] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            if ($a < 100) {
                $a += $a < 70 ? 2000 : 1900;
            }
        } else {
            return false;
        }
        return checkdate($mes, $d, $a) ? sprintf('%04d-%02d-%02d', $a, $mes, $d) : false;
    }

    /**
     * Importe: número de Excel o texto «1.234,56», «1234,56», «1234.56», «1,234.56», «1.234» (miles),
     * con o sin símbolo de moneda. Devuelve false si no es un número.
     */
    public static function numero(mixed $v): float|false|null
    {
        if ($v === null || (is_string($v) && trim($v) === '')) {
            return null;
        }
        if (is_float($v) || is_int($v)) {
            return (float) $v;
        }
        $s = (string) preg_replace('/[\s\x{00A0}\x{202F}€$£]|[A-Z]{3}$|US\$|^[A-Z]{3}/u', '', trim((string) $v));
        $coma = strrpos($s, ',');
        $punto = strrpos($s, '.');
        if ($coma !== false && $punto !== false) {
            // El último separador es el decimal.
            $s = $coma > $punto ? str_replace(['.', ','], ['', '.'], $s) : str_replace(',', '', $s);
        } elseif ($coma !== false) {
            $s = preg_match('/^-?\d{1,3}(,\d{3}){2,}$/', $s) ? str_replace(',', '', $s) : str_replace(',', '.', $s);
        } elseif ($punto !== false && preg_match('/^-?\d{1,3}(\.\d{3})+$/', $s)) {
            $s = str_replace('.', '', $s); // «1.234» o «1.234.567»: separador de miles (formato español)
        }
        return is_numeric($s) ? (float) $s : false;
    }
}
