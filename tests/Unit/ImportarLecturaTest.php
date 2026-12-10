<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Spreadsheet\CsvReader;
use App\Core\Spreadsheet\LectorHojas;
use App\Core\Spreadsheet\SpreadsheetException;
use App\Core\Spreadsheet\XlsxReader;
use App\Core\Spreadsheet\XlsxWriter;
use App\Core\Spreadsheet\ZipWriter;
use App\Domain\Datos\Texto;
use App\Tests\TestCase;

/** V2-d: lectura de .xlsx y CSV y conversión de valores de celda. */
final class ImportarLecturaTest extends TestCase
{
    public function testLeeElXlsxQueEscribe(): void
    {
        $w = new XlsxWriter();
        $w->hoja('Datos', [['titulo' => 'Nº', 'tipo' => 'texto'], ['titulo' => 'Fecha', 'tipo' => 'fecha'], ['titulo' => 'Importe', 'tipo' => 'numero']], [
            ['00123', '2026-03-15', 1234.5],
            ['=1+1', null, -7],
        ]);
        $filas = XlsxReader::leer($w->bytes(), 100);
        $this->assertSame(['Nº', 'Fecha', 'Importe'], $filas[0]);
        $this->assertSame(['00123', '2026-03-15', 1234.5], $filas[1]);
        $this->assertSame(['=1+1', null, -7.0], $filas[2], 'texto con «=» se lee como texto, nunca se evalúa');
    }

    /** Lo que guardan Excel y LibreOffice: cadenas compartidas, estilos de fecha propios, celdas sin «r» y huecos. */
    public function testLeeCadenasCompartidasFechasYHuecos(): void
    {
        $zip = $this->libro(
            '<sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="C1" t="s"><v>1</v></c></row>'
            . '<row r="3"><c r="A3" s="1"><v>46096</v></c><c r="B3" t="b"><v>1</v></c><c r="C3" t="e"><v>#N/A</v></c></row>'
            . '<row r="4"><c t="inlineStr"><is><t>sin ref</t></is></c><c s="2"><v>0.25</v></c></row><row r="9"/></sheetData>',
            '<sst><si><t>Título</t></si><si><r><t>Ri</t></r><r><t>co</t></r><rPh><t>x</t></rPh></si></sst>',
            '<styleSheet><numFmts><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/><numFmt numFmtId="165" formatCode="0.00%"/></numFmts>'
            . '<cellXfs><xf numFmtId="0"/><xf numFmtId="164"/><xf numFmtId="165"/></cellXfs></styleSheet>'
        );
        $this->assertSame([['Título', null, 'Rico'], [], ['2026-03-15', 'Sí', null], ['sin ref', 0.25]], XlsxReader::leer($zip, 100));
    }

    public function testRechazaXxeYLibrosDemasiadoGrandes(): void
    {
        $xxe = $this->libro('<sheetData/>', null, null, '<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]>');
        $this->assertThrows(SpreadsheetException::class, fn () => XlsxReader::leer($xxe, 100));
        $escondido = $this->libro('<sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>&f;</t></is></c></row></sheetData>', null, null,
            '<!--' . str_repeat('x', 5000) . '--><!DOCTYPE x [<!ENTITY f SYSTEM "file:///etc/passwd">]>');
        $this->assertThrows(SpreadsheetException::class, fn () => XlsxReader::leer($escondido, 100)); // DOCTYPE tras un comentario largo
        $filas = '';
        for ($i = 1; $i <= 12; $i++) {
            $filas .= '<row r="' . $i . '"><c r="A' . $i . '"><v>' . $i . '</v></c></row>';
        }
        $this->assertThrows(SpreadsheetException::class, fn () => XlsxReader::leer($this->libro('<sheetData>' . $filas . '</sheetData>'), 10));
        $this->assertThrows(SpreadsheetException::class, fn () => XlsxReader::leer($this->libro('<sheetData><row><c><v>1</c></row>'), 10)); // XML roto
        $this->assertThrows(SpreadsheetException::class, fn () => LectorHojas::leer('viejo.xls', "\xD0\xCF\x11\xE0resto", 10));
        $this->assertThrows(SpreadsheetException::class, fn () => LectorHojas::leer('vacio.csv', '', 10));
    }

    public function testCsvConSeparadoresYCodificaciones(): void
    {
        $this->assertSame([['Nº', 'Cliente'], ['1', 'Náutica; Sur'], ['2', null]],
            CsvReader::leer("\xEF\xBB\xBFNº;Cliente\r\n1;\"Náutica; Sur\"\r\n2;\r\n;\r\n", 100));
        $this->assertSame([['a', 'b'], ['1', '2']], CsvReader::leer("a,b\n1,2\n", 100));
        $this->assertSame([['a', 'b']], CsvReader::leer("a\tb\n", 100));
        $this->assertSame([['Año', 'Señal']], CsvReader::leer(mb_convert_encoding("Año;Señal\n", 'Windows-1252', 'UTF-8'), 100), 'Excel en español guarda en Windows-1252');
        $this->assertThrows(SpreadsheetException::class, fn () => CsvReader::leer("a\n1\n2\n3\n", 2));
        $this->assertThrows(SpreadsheetException::class, fn () => CsvReader::leer(str_repeat('x;', 250) . "\n", 10)); // demasiadas columnas
        $this->assertThrows(SpreadsheetException::class, fn () => XlsxReader::leer($this->libro('<sheetData><row r="1"><c r="XFD1"><v>1</v></c></row></sheetData>'), 10));
    }

    public function testConversionDeValores(): void
    {
        $this->assertSame('nautica sur', Texto::clave('  Náutica   SUR '));
        $this->assertSame('123', Texto::texto(123.0));
        $this->assertSame('1.5', Texto::texto(1.5));
        $this->assertSame(null, Texto::texto('  '));

        foreach (['15/03/2026', '15-03-2026', '15.03.2026', '2026-03-15', '15/3/26', 46096.0, '46096'] as $v) {
            $this->assertSame('2026-03-15', Texto::fecha($v), 'fecha ' . var_export($v, true));
        }
        $this->assertSame(false, Texto::fecha('31/02/2026'));
        $this->assertSame(false, Texto::fecha('mañana'));
        $this->assertSame(null, Texto::fecha(''));

        foreach (['1.234,56' => 1234.56, '1234,56' => 1234.56, '1234.56' => 1234.56, '1,234.56' => 1234.56, '1.234' => 1234.0,
            '1.234.567' => 1234567.0, '1,5' => 1.5, '12 €' => 12.0, '-3' => -3.0, '1,234,567' => 1234567.0] as $txt => $esperado) {
            $this->assertSame($esperado, Texto::numero((string) $txt), "número «{$txt}»");
        }
        $this->assertSame(99.5, Texto::numero(99.5));
        $this->assertSame(false, Texto::numero('mucho'));
        $this->assertSame(null, Texto::numero(null));
    }

    private function libro(string $hoja, ?string $sst = null, ?string $estilos = null, string $prologo = ''): string
    {
        $zip = new ZipWriter();
        $zip->add('[Content_Types].xml', '<Types/>');
        $zip->add('xl/workbook.xml', '<workbook xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="A" sheetId="1" r:id="rId7"/></sheets></workbook>');
        $zip->add('xl/_rels/workbook.xml.rels', '<Relationships><Relationship Id="rId7" Target="worksheets/hoja.xml"/></Relationships>');
        $zip->add('xl/worksheets/hoja.xml', '<?xml version="1.0"?>' . $prologo . '<worksheet>' . $hoja . '</worksheet>');
        if ($sst !== null) {
            $zip->add('xl/sharedStrings.xml', $sst);
        }
        if ($estilos !== null) {
            $zip->add('xl/styles.xml', $estilos);
        }
        return $zip->bytes();
    }
}
