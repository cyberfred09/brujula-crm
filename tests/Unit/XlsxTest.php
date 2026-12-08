<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Spreadsheet\SpreadsheetException;
use App\Core\Spreadsheet\XlsxWriter;
use App\Core\Spreadsheet\ZipReader;
use App\Core\Spreadsheet\ZipWriter;
use App\Tests\TestCase;

/** V2-c: ZIP y .xlsx propios (sin la extensión zip, ADR 0016). */
final class XlsxTest extends TestCase
{
    private function assertContains(string $aguja, string $pajar, string $mensaje = ''): void
    {
        $this->assertTrue(str_contains($pajar, $aguja), $mensaje !== '' ? $mensaje : "no contiene «{$aguja}»");
    }

    public function testZipIdaYVuelta(): void
    {
        $zip = new ZipWriter();
        $zip->add('a.txt', 'hola');
        $zip->add('dir/b.xml', str_repeat('Ñandú ', 5000));
        $zip->add('vacio.txt', '');
        $r = new ZipReader($zip->bytes());
        $this->assertSame(['a.txt', 'dir/b.xml', 'vacio.txt'], $r->nombres());
        $this->assertSame('hola', $r->get('a.txt'));
        $this->assertSame(str_repeat('Ñandú ', 5000), $r->get('dir/b.xml'));
        $this->assertSame('', $r->get('vacio.txt'));
        $this->assertThrows(SpreadsheetException::class, static fn () => $r->get('no-existe'));
    }

    public function testZipRechazaFicherosNoValidosYDanados(): void
    {
        $this->assertThrows(SpreadsheetException::class, static fn () => new ZipReader('esto no es un zip'));
        $this->assertThrows(SpreadsheetException::class, static fn () => new ZipReader("Nombre;Email\nAna;ana@x\n"));
        $zip = new ZipWriter();
        $zip->add('a.txt', str_repeat('x', 1000));
        $bytes = $zip->bytes();
        $danado = substr_replace($bytes, chr(ord($bytes[40]) ^ 0xFF), 40, 1); // un byte de los datos comprimidos
        $this->assertThrows(SpreadsheetException::class, static fn () => (new ZipReader($danado))->get('a.txt'));
        $this->assertThrows(\InvalidArgumentException::class, static fn () => (new ZipWriter())->add('../fuera.txt', 'x'));
    }

    public function testColumnasYFechasDeExcel(): void
    {
        $this->assertSame(['A', 'Z', 'AA', 'AZ', 'ZZ', 'AAA'], array_map([XlsxWriter::class, 'columna'], [1, 26, 27, 52, 702, 703]));
        $this->assertSame(36526, XlsxWriter::serieExcel('2000-01-01'));
        $this->assertSame(46096, XlsxWriter::serieExcel('2026-03-15'));
        $this->assertSame(46096, XlsxWriter::serieExcel(new \DateTimeImmutable('2026-03-15 23:59:59', new \DateTimeZone('Pacific/Auckland'))));
        $this->assertSame(null, XlsxWriter::serieExcel('15/03/2026'));
    }

    public function testLibroBienFormadoConTiposYTextosSeguros(): void
    {
        $x = new XlsxWriter();
        $x->hoja('Datos: [prueba]', [
            ['titulo' => 'Texto'], ['titulo' => 'Fecha', 'tipo' => XlsxWriter::FECHA],
            ['titulo' => 'Importe', 'tipo' => XlsxWriter::NUMERO], ['titulo' => 'N', 'tipo' => XlsxWriter::ENTERO],
        ], [
            ['=HYPERLINK("http://x","clic")', '2026-03-15', '1234.50', 3],
            ["<b>A & B</b>\x07", null, 0.1 + 0.2, '7'],
            ['00123', 'no es fecha', 'n/d', null],
        ]);
        $x->hoja('Información', [['titulo' => 'Dato']], [['ok']]);
        $r = new ZipReader($x->bytes());
        foreach ($r->nombres() as $parte) {
            $dom = new \DOMDocument();
            $this->assertTrue(@$dom->loadXML($r->get($parte), LIBXML_NONET), "{$parte} es XML bien formado");
        }
        $hoja = $r->get('xl/worksheets/sheet1.xml');
        $this->assertContains('t="inlineStr"><is><t xml:space="preserve">=HYPERLINK(&quot;http://x&quot;,&quot;clic&quot;)</t>', $hoja, 'fórmula como texto');
        $this->assertStringNotContains('<f>', $hoja, 'ninguna fórmula');
        $this->assertContains('&lt;b&gt;A &amp; B&lt;/b&gt;</t>', $hoja, 'escapado y sin caracteres de control');
        $this->assertContains('<c r="B2" s="2"><v>46096</v></c>', $hoja, 'fecha como número de serie');
        $this->assertContains('<c r="C2" s="3"><v>1234.50</v></c>', $hoja);
        $this->assertContains('<c r="C3" s="3"><v>0.3</v></c>', $hoja, 'sin ruido de coma flotante');
        $this->assertContains('<c r="A4" s="6" t="inlineStr"><is><t xml:space="preserve">00123</t>', $hoja, 'conserva los ceros');
        $this->assertContains('<c r="B4" s="6" t="inlineStr"><is><t xml:space="preserve">no es fecha</t>', $hoja);
        $this->assertContains('<autoFilter ref="A1:D4"/>', $hoja);
        $this->assertContains('state="frozen"', $hoja);
        $this->assertContains('<sheet name="Datos   prueba"', $r->get('xl/workbook.xml'), 'nombre de hoja saneado');
    }
}
