<?php
declare(strict_types=1);

namespace App\Core\Spreadsheet;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

defined('APP_ENTRY') || exit;

/**
 * Escritor .xlsx (Office Open XML) mínimo y sin dependencias (ADR 0016): varias hojas, cabecera en
 * negrita fija con autofiltro, anchos de columna y tipos (texto, número, entero, fecha, tipo de cambio).
 *
 * Los textos se escriben como «inline strings»: Excel nunca los interpreta como fórmulas, así que
 * un valor como «=HYPERLINK(...)» llega como texto (sin inyección de fórmulas) y se conserva tal
 * cual para volver a importarlo.
 */
final class XlsxWriter
{
    public const TEXTO = 'texto';
    public const NUMERO = 'numero';
    public const ENTERO = 'entero';
    public const FECHA = 'fecha';
    public const TASA = 'tasa';

    /** Estilo (índice de cellXfs) de cada tipo. */
    private const ESTILOS = [self::TEXTO => 6, self::NUMERO => 3, self::ENTERO => 4, self::FECHA => 2, self::TASA => 5];
    private const MAX_TEXTO = 32767;

    /** @var list<array{nombre: string, xml: string}> */
    private array $hojas = [];

    /**
     * @param list<array{titulo: string, tipo?: string, ancho?: int}> $columnas
     * @param iterable<list<mixed>> $filas valores en el orden de las columnas (null = celda vacía)
     * @param array<int, string> $listas índice de columna (base 0) => rango con los valores sugeridos
     *     (p. ej. "'Valores válidos'!\$A\$2:\$A\$9"): desplegable en las filas 2…$filasLista, sin impedir otros valores
     */
    public function hoja(string $nombre, array $columnas, iterable $filas, array $listas = [], int $filasLista = 1000): void
    {
        $nombre = self::nombreHoja($nombre, count($this->hojas) + 1);
        $ncol = count($columnas);
        $ultima = self::columna(max(1, $ncol));

        $cols = '';
        foreach ($columnas as $i => $c) {
            $cols .= sprintf('<col min="%d" max="%d" width="%d" customWidth="1"/>', $i + 1, $i + 1, max(6, (int) ($c['ancho'] ?? 15)));
        }
        $xml = '<row r="1">';
        foreach ($columnas as $i => $c) {
            $xml .= self::celdaTexto(self::columna($i + 1) . '1', $c['titulo'], 1);
        }
        $xml .= '</row>';

        $r = 1;
        foreach ($filas as $fila) {
            $r++;
            $xml .= '<row r="' . $r . '">';
            foreach ($columnas as $i => $c) {
                $xml .= self::celda(self::columna($i + 1) . $r, $fila[$i] ?? null, $c['tipo'] ?? self::TEXTO);
            }
            $xml .= '</row>';
        }

        $this->hojas[] = ['nombre' => $nombre, 'xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<dimension ref="A1:' . $ultima . $r . '"/>'
            . '<sheetViews><sheetView workbookViewId="0"' . (count($this->hojas) === 0 ? ' tabSelected="1"' : '') . '>'
            . '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A2" sqref="A2"/></sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="15"/>'
            . ($cols !== '' ? '<cols>' . $cols . '</cols>' : '')
            . '<sheetData>' . $xml . '</sheetData>'
            . ($ncol > 0 ? '<autoFilter ref="A1:' . $ultima . $r . '"/>' : '')
            . self::validaciones($listas, max($filasLista, $r))
            . '<pageMargins left="0.5" right="0.5" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="9" orientation="landscape"/>'
            . '</worksheet>'];
    }

    public function bytes(): string
    {
        if ($this->hojas === []) {
            throw new \LogicException('El libro no tiene hojas.');
        }
        $zip = new ZipWriter();
        $n = count($this->hojas);
        $tipos = '';
        $rels = '';
        $sheets = '';
        foreach ($this->hojas as $i => $h) {
            $k = $i + 1;
            $tipos .= '<Override PartName="/xl/worksheets/sheet' . $k . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $rels .= '<Relationship Id="rId' . $k . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $k . '.xml"/>';
            $sheets .= '<sheet name="' . self::xml($h['nombre']) . '" sheetId="' . $k . '" r:id="rId' . $k . '"/>';
        }
        $definidos = '';
        foreach ($this->hojas as $i => $h) {
            if (preg_match('~<autoFilter ref="([A-Z]+1:[A-Z]+\d+)"~', $h['xml'], $m)) {
                [$a, $b] = explode(':', $m[1]);
                $ref = "'" . str_replace("'", "''", $h['nombre']) . "'!$" . preg_replace('~(\d+)$~', '\$$1', $a) . ':$' . preg_replace('~(\d+)$~', '\$$1', $b);
                $definidos .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $i . '" hidden="1">' . self::xml($ref) . '</definedName>';
            }
        }
        $cab = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $zip->add('[Content_Types].xml', $cab . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            . '<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            . $tipos . '</Types>');
        $zip->add('_rels/.rels', $cab . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            . '<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            . '</Relationships>');
        $ahora = gmdate('Y-m-d\TH:i:s\Z');
        $zip->add('docProps/core.xml', $cab . '<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            . '<dc:creator>Brújula CRM</dc:creator><dcterms:created xsi:type="dcterms:W3CDTF">' . $ahora . '</dcterms:created><dcterms:modified xsi:type="dcterms:W3CDTF">' . $ahora . '</dcterms:modified></cp:coreProperties>');
        $zip->add('docProps/app.xml', $cab . '<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties"><Application>Brújula CRM</Application></Properties>');
        $zip->add('xl/workbook.xml', $cab . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<bookViews><workbookView activeTab="0"/></bookViews><sheets>' . $sheets . '</sheets>'
            . ($definidos !== '' ? '<definedNames>' . $definidos . '</definedNames>' : '') . '</workbook>');
        $zip->add('xl/_rels/workbook.xml.rels', $cab . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels
            . '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->add('xl/styles.xml', $cab . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="3"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/><numFmt numFmtId="165" formatCode="#,##0.00"/><numFmt numFmtId="166" formatCode="0.0000"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/><family val="2"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1E3A5F"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="7">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="1" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="166" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        foreach ($this->hojas as $i => $h) {
            $zip->add('xl/worksheets/sheet' . ($i + 1) . '.xml', $h['xml']);
        }
        return $zip->bytes();
    }

    /** @param array<int, string> $listas */
    private static function validaciones(array $listas, int $hasta): string
    {
        if ($listas === []) {
            return '';
        }
        $xml = '<dataValidations count="' . count($listas) . '">';
        foreach ($listas as $i => $rango) {
            $col = self::columna($i + 1);
            $xml .= '<dataValidation type="list" allowBlank="1" showInputMessage="0" showErrorMessage="0" sqref="' . $col . '2:' . $col . $hasta . '">'
                . '<formula1>' . self::xml($rango) . '</formula1></dataValidation>';
        }
        return $xml . '</dataValidations>';
    }

    /** 1 → A, 27 → AA. */
    public static function columna(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $s = chr(65 + $m) . $s;
            $n = intdiv($n - 1, 26);
        }
        return $s;
    }

    /** Fecha → número de serie de Excel (días desde 1899-12-30). */
    public static function serieExcel(string|DateTimeInterface $fecha): ?int
    {
        if (is_string($fecha)) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}/', $fecha)) {
                return null;
            }
            $fecha = new DateTimeImmutable(substr($fecha, 0, 10), new DateTimeZone('UTC'));
        } else {
            $fecha = new DateTimeImmutable($fecha->format('Y-m-d'), new DateTimeZone('UTC'));
        }
        return intdiv($fecha->getTimestamp(), 86400) + 25569;
    }

    private static function celda(string $ref, mixed $valor, string $tipo): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }
        $estilo = self::ESTILOS[$tipo] ?? 6;
        switch ($tipo) {
            case self::FECHA:
                $serie = $valor instanceof DateTimeInterface || is_string($valor) ? self::serieExcel($valor) : null;
                return $serie === null ? self::celdaTexto($ref, (string) $valor, 6) : '<c r="' . $ref . '" s="' . $estilo . '"><v>' . $serie . '</v></c>';
            case self::NUMERO:
            case self::ENTERO:
            case self::TASA:
                if (is_numeric($valor)) {
                    return '<c r="' . $ref . '" s="' . $estilo . '"><v>' . self::numero($valor) . '</v></c>';
                }
                return self::celdaTexto($ref, (string) $valor, 6);
            default:
                return self::celdaTexto($ref, is_bool($valor) ? ($valor ? 'Sí' : 'No') : (string) $valor, $estilo);
        }
    }

    private static function celdaTexto(string $ref, string $texto, int $estilo): string
    {
        if (mb_strlen($texto) > self::MAX_TEXTO) {
            $texto = mb_substr($texto, 0, self::MAX_TEXTO);
        }
        return '<c r="' . $ref . '" s="' . $estilo . '" t="inlineStr"><is><t xml:space="preserve">' . self::xml($texto) . '</t></is></c>';
    }

    private static function numero(mixed $v): string
    {
        $s = is_float($v) ? rtrim(rtrim(sprintf('%.10F', $v), '0'), '.') : trim((string) $v);
        return $s === '' || $s === '-0' ? '0' : $s;
    }

    /** Escapa para XML y quita los caracteres de control que XML no admite. */
    private static function xml(string $s): string
    {
        $s = (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s);
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function nombreHoja(string $nombre, int $n): string
    {
        $nombre = trim((string) preg_replace('~[\[\]:*?/\\\\]~', ' ', $nombre));
        $nombre = mb_substr($nombre, 0, 31);
        return $nombre === '' || strcasecmp($nombre, 'History') === 0 ? 'Hoja' . $n : $nombre;
    }
}
