<?php
declare(strict_types=1);

namespace App\Core\Spreadsheet;

use XMLReader;

defined('APP_ENTRY') || exit;

/**
 * Lector de la primera hoja de un .xlsx (Excel, LibreOffice, Google Sheets, Numbers) sin dependencias
 * (ADR 0016). Devuelve filas de valores: texto (string), número (float), fecha ('Y-m-d', por el formato
 * de la celda) o null. Las fórmulas se leen por su último resultado guardado; nunca se evalúan.
 *
 * Seguridad: XML sin red ni DTD (se rechaza cualquier DOCTYPE: sin XXE ni «billion laughs»), límites
 * del ZipReader y un máximo de filas.
 */
final class XlsxReader
{
    private const NS_REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    /** Formatos de número integrados de Excel que son fechas u horas. */
    /** Ninguna importación usa más de ~25 columnas: más es un error o un abuso (memoria). */
    public const MAX_COLUMNAS = 200;
    private const FORMATOS_FECHA = [14, 15, 16, 17, 18, 19, 20, 21, 22, 27, 30, 36, 45, 46, 47, 50, 57];

    /**
     * @return list<list<string|float|null>>
     * @throws SpreadsheetException
     */
    public static function leer(string $bytes, int $maxFilas): array
    {
        $zip = new ZipReader($bytes);
        $previo = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $hoja = self::rutaPrimeraHoja($zip);
            $compartidas = $zip->has('xl/sharedStrings.xml') ? self::cadenasCompartidas($zip->get('xl/sharedStrings.xml')) : [];
            $fechas = $zip->has('xl/styles.xml') ? self::estilosFecha($zip->get('xl/styles.xml')) : [];
            $base1904 = (bool) preg_match('~<workbookPr[^>]*date1904="(1|true)"~', $zip->get('xl/workbook.xml'));
            $filas = self::filas($zip->get($hoja), $compartidas, $fechas, $base1904, $maxFilas);
            foreach (libxml_get_errors() as $error) {
                if ($error->level >= LIBXML_ERR_ERROR) {
                    throw new SpreadsheetException('El fichero está dañado (XML no válido).');
                }
            }
            return $filas;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previo);
        }
    }

    private static function rutaPrimeraHoja(ZipReader $zip): string
    {
        $libro = self::xml($zip->get('xl/workbook.xml'));
        $rid = null;
        while ($libro->read()) {
            if ($libro->nodeType === XMLReader::ELEMENT && $libro->localName === 'sheet') {
                $rid = $libro->getAttributeNs('id', self::NS_REL);
                break;
            }
        }
        if ($rid === null || $rid === '') {
            throw new SpreadsheetException('El libro no tiene ninguna hoja.');
        }
        $rels = self::xml($zip->get('xl/_rels/workbook.xml.rels'));
        while ($rels->read()) {
            if ($rels->nodeType === XMLReader::ELEMENT && $rels->localName === 'Relationship' && $rels->getAttribute('Id') === $rid) {
                $destino = (string) $rels->getAttribute('Target');
                $ruta = str_starts_with($destino, '/') ? ltrim($destino, '/') : 'xl/' . $destino;
                return self::normalizarRuta($ruta);
            }
        }
        throw new SpreadsheetException('No se encuentra la primera hoja del libro.');
    }

    /** @return list<string> */
    private static function cadenasCompartidas(string $xml): array
    {
        $r = self::xml($xml);
        $out = [];
        $actual = null;
        $enFonetica = 0;
        while ($r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT) {
                if ($r->localName === 'si') {
                    $actual = '';
                    if ($r->isEmptyElement) {
                        $out[] = '';
                        $actual = null;
                    }
                } elseif ($r->localName === 'rPh') {
                    $enFonetica++;
                } elseif ($r->localName === 't' && $actual !== null && $enFonetica === 0 && !$r->isEmptyElement) {
                    $actual .= $r->readString();
                }
            } elseif ($r->nodeType === XMLReader::END_ELEMENT) {
                if ($r->localName === 'rPh') {
                    $enFonetica--;
                } elseif ($r->localName === 'si' && $actual !== null) {
                    $out[] = $actual;
                    $actual = null;
                }
            }
        }
        return $out;
    }

    /** Índices de estilo (cellXfs) con formato de fecha. @return array<int, true> */
    private static function estilosFecha(string $xml): array
    {
        $r = self::xml($xml);
        $propios = [];
        $fechas = [];
        $enCellXfs = false;
        $i = 0;
        while ($r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'numFmt') {
                $propios[(int) $r->getAttribute('numFmtId')] = (string) $r->getAttribute('formatCode');
            } elseif ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'cellXfs') {
                $enCellXfs = !$r->isEmptyElement;
            } elseif ($r->nodeType === XMLReader::END_ELEMENT && $r->localName === 'cellXfs') {
                $enCellXfs = false;
            } elseif ($enCellXfs && $r->nodeType === XMLReader::ELEMENT && $r->localName === 'xf') {
                $id = (int) $r->getAttribute('numFmtId');
                if (in_array($id, self::FORMATOS_FECHA, true) || (isset($propios[$id]) && self::esFormatoFecha($propios[$id]))) {
                    $fechas[$i] = true;
                }
                $i++;
            }
        }
        return $fechas;
    }

    /** «dd/mm/yyyy», «d-mmm-yy», «[$-es-ES]d "de" mmmm»… sí; «#,##0.00», «0%» no. */
    private static function esFormatoFecha(string $codigo): bool
    {
        $limpio = (string) preg_replace(['~"[^"]*"~', '~\[[^\]]*\]~', '~\\\\.~'], '', $codigo);
        return (bool) preg_match('~[dmyh]~i', $limpio) && !preg_match('~[0#]~', $limpio);
    }

    /**
     * @param list<string> $compartidas
     * @param array<int, true> $fechas
     * @return list<list<string|float|null>>
     */
    private static function filas(string $xml, array $compartidas, array $fechas, bool $base1904, int $maxFilas): array
    {
        $r = self::xml($xml);
        $filas = [];
        $fila = null;
        $numFila = 0;
        $celda = null;
        while ($r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT) {
                switch ($r->localName) {
                    case 'row':
                        $numFila = $r->getAttribute('r') !== null ? (int) $r->getAttribute('r') : $numFila + 1;
                        if ($numFila > $maxFilas + 1) {
                            throw new SpreadsheetException('La hoja tiene más de ' . number_format($maxFilas, 0, ',', '.') . ' filas: divídela en varios ficheros.');
                        }
                        $fila = [];
                        if ($r->isEmptyElement) {
                            $filas[$numFila] = [];
                            $fila = null;
                        }
                        break;
                    case 'c':
                        if ($fila === null) {
                            break;
                        }
                        $ref = (string) $r->getAttribute('r');
                        $col = $ref !== '' ? self::indiceColumna($ref) : count($fila);
                        if ($col >= self::MAX_COLUMNAS) {
                            throw new SpreadsheetException('La hoja tiene más de ' . self::MAX_COLUMNAS . ' columnas: deja solo las de la plantilla.');
                        }
                        $celda = ['col' => $col, 't' => (string) ($r->getAttribute('t') ?? 'n'), 's' => (int) $r->getAttribute('s'), 'v' => null];
                        if ($r->isEmptyElement) {
                            $celda = null;
                        }
                        break;
                    case 'v':
                        if ($celda !== null && !$r->isEmptyElement) {
                            $celda['v'] = $r->readString();
                        }
                        break;
                    case 't':
                        if ($celda !== null && $celda['t'] === 'inlineStr' && !$r->isEmptyElement) {
                            $celda['v'] = ($celda['v'] ?? '') . $r->readString();
                        }
                        break;
                }
            } elseif ($r->nodeType === XMLReader::END_ELEMENT) {
                if ($r->localName === 'c' && $celda !== null && $fila !== null) {
                    $fila[$celda['col']] = self::valor($celda, $compartidas, $fechas, $base1904);
                    $celda = null;
                } elseif ($r->localName === 'row' && $fila !== null) {
                    $filas[$numFila] = $fila;
                    $fila = null;
                }
            }
        }
        // Filas y columnas densas (huecos = null), sin las filas vacías del final.
        $out = [];
        $max = $filas === [] ? 0 : max(array_keys($filas));
        for ($n = 1; $n <= $max; $n++) {
            $f = $filas[$n] ?? [];
            $ancho = $f === [] ? 0 : max(array_keys($f)) + 1;
            $densa = [];
            for ($c = 0; $c < $ancho; $c++) {
                $densa[] = $f[$c] ?? null;
            }
            $out[] = $densa;
        }
        while ($out !== [] && self::vacia(end($out))) {
            array_pop($out);
        }
        return $out;
    }

    /**
     * @param array{col: int, t: string, s: int, v: ?string} $c
     * @param list<string> $compartidas
     * @param array<int, true> $fechas
     */
    private static function valor(array $c, array $compartidas, array $fechas, bool $base1904): string|float|null
    {
        $v = $c['v'];
        if ($v === null) {
            return null;
        }
        switch ($c['t']) {
            case 's':
                return $compartidas[(int) $v] ?? null;
            case 'inlineStr':
            case 'str':
                return $v;
            case 'b':
                return $v === '1' ? 'Sí' : 'No';
            case 'e':
                return null; // #N/A, #¡REF!…
            case 'd':
                return preg_match('/^\d{4}-\d{2}-\d{2}/', $v) ? substr($v, 0, 10) : $v;
            default:
                if (!is_numeric($v)) {
                    return $v;
                }
                $n = (float) $v;
                if (isset($fechas[$c['s']])) {
                    return self::fechaDeSerie($n, $base1904);
                }
                return $n;
        }
    }

    public static function fechaDeSerie(float $serie, bool $base1904 = false): ?string
    {
        if ($serie < 1 || $serie > 2958465) { // hasta 31/12/9999
            return null;
        }
        $base = $base1904 ? new \DateTimeImmutable('1904-01-01', new \DateTimeZone('UTC')) : new \DateTimeImmutable('1899-12-30', new \DateTimeZone('UTC'));
        return $base->modify('+' . (int) floor($serie) . ' days')->format('Y-m-d');
    }

    /** «C12» → 2 (base 0). */
    public static function indiceColumna(string $ref): int
    {
        $n = 0;
        $len = strlen($ref);
        for ($i = 0; $i < $len && ctype_alpha($ref[$i]); $i++) {
            $n = $n * 26 + (ord(strtoupper($ref[$i])) - 64);
        }
        return max(0, $n - 1);
    }

    /** @param list<mixed> $fila */
    private static function vacia(array $fila): bool
    {
        foreach ($fila as $v) {
            if ($v !== null && trim((string) $v) !== '') {
                return false;
            }
        }
        return true;
    }

    private static function xml(string $xml): XMLReader
    {
        // En todo el documento: un comentario o espacios delante no lo esconden (DTD = XXE o «billion laughs»).
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new SpreadsheetException('El fichero contiene XML no permitido.');
        }
        $r = new XMLReader();
        if (!$r->XML($xml, 'UTF-8', LIBXML_NONET | LIBXML_COMPACT)) {
            throw new SpreadsheetException('El fichero no es un .xlsx válido.');
        }
        return $r;
    }

    private static function normalizarRuta(string $ruta): string
    {
        $partes = [];
        foreach (explode('/', $ruta) as $p) {
            if ($p === '..') {
                array_pop($partes);
            } elseif ($p !== '' && $p !== '.') {
                $partes[] = $p;
            }
        }
        return implode('/', $partes);
    }
}
