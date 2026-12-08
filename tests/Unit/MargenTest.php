<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Crm\Margen;
use App\Domain\Crm\Monedas;
use App\Tests\TestCase;

/** Reglas de precio, coste y margen (docs/especificaciones/v1.1-costes-y-margen.md). */
final class MargenTest extends TestCase
{
    public function testElPrecioEsElOfertadoHastaQueLaOfertaSeAcepta(): void
    {
        $op = ['monto_ofertado' => '1000', 'monto_aprobado' => '900', 'status_oferta_id' => 2, 'status_tipo' => 'en_curso'];
        $this->assertSame(1000.0, Margen::precio($op), 'en curso: ofertado');
        $op['status_tipo'] = 'rechazada';
        $this->assertSame(1000.0, Margen::precio($op), 'rechazada: ofertado');
        $op['status_tipo'] = 'aceptada';
        $this->assertSame(900.0, Margen::precio($op), 'aceptada (por tipo, no por id): aprobado');
        $op['monto_aprobado'] = null;
        $this->assertSame(1000.0, Margen::precio($op), 'aceptada sin aprobado: ofertado');
        $this->assertSame(null, Margen::precio(['status_oferta_id' => 1]), 'sin importes');
    }

    public function testVencidaSoloSiNoEstaEnEtapaFinal(): void
    {
        $ayer = date('Y-m-d', strtotime('-1 day'));
        $this->assertTrue(Margen::vencida(['fecha_vencimiento' => $ayer, 'proceso_final' => 0]));
        $this->assertFalse(Margen::vencida(['fecha_vencimiento' => $ayer, 'proceso_final' => 1]), 'cerrada: no vence');
        $this->assertFalse(Margen::vencida(['fecha_vencimiento' => date('Y-m-d'), 'proceso_final' => 0]), 'vence hoy: aún no');
        $this->assertFalse(Margen::vencida(['fecha_vencimiento' => null]));
    }

    public function testMargenEnMonedaYPorcentaje(): void
    {
        $m = Margen::calcular(['monto_ofertado' => '1000', 'monto_coste' => '750', 'status_oferta_id' => 1, 'moneda' => 'USD']);
        $this->assertSame(250.0, $m['margen'], 'Precio − Coste');
        $this->assertSame(0.25, round($m['pct'], 6), '1 − (Coste / Precio)');
        $this->assertSame('USD', $m['moneda']);
    }

    public function testCasosLimite(): void
    {
        $sinCoste = Margen::calcular(['monto_ofertado' => '1000', 'monto_coste' => null, 'status_oferta_id' => 1]);
        $this->assertSame(null, $sinCoste['margen'], 'sin coste no se asume 0');
        $this->assertSame(null, $sinCoste['pct']);

        $precioCero = Margen::calcular(['monto_ofertado' => '0', 'monto_coste' => '50', 'status_oferta_id' => 1]);
        $this->assertSame(-50.0, $precioCero['margen']);
        $this->assertSame(null, $precioCero['pct'], 'no se divide por cero');

        $perdida = Margen::calcular(['monto_ofertado' => '100', 'monto_coste' => '150', 'status_oferta_id' => 1]);
        $this->assertSame(-50.0, $perdida['margen']);
        $this->assertSame(-0.5, round($perdida['pct'], 6), 'margen negativo');

        $this->assertSame('EUR', Margen::calcular(['monto_ofertado' => '1'])['moneda'], 'EUR por defecto');
    }

    public function testConversionAEurYMargenPonderado(): void
    {
        $this->assertSame(1000.0, Margen::aEur(1100.0, 'USD', '1.1'), '1 EUR = 1,10 USD');
        $this->assertSame(500.0, Margen::aEur(500.0, 'EUR', null), 'EUR no se convierte');
        $this->assertSame(null, Margen::aEur(500.0, 'CLP', null), 'sin tipo de cambio → sin conversión');
        $this->assertSame(null, Margen::aEur(null, 'USD', '1.1'));

        // Ponderado: (1000 de coste sobre 2000 de precio) = 50 %, no la media de 10 % y 90 %
        $this->assertSame(0.5, Margen::pctPonderado(1000.0, 2000.0));
        $this->assertSame(null, Margen::pctPonderado(10.0, 0.0));
    }

    public function testFormatoDeImportes(): void
    {
        $this->assertSame('1.234,50 €', Monedas::formatear('1234.5'));
        $this->assertSame('1.234,50 US$', Monedas::formatear(1234.5, 'USD'));
        $this->assertSame('1.234.568 CLP$', Monedas::formatear(1234567.8, 'CLP'), 'CLP sin decimales');
        $this->assertSame('—', Monedas::formatear(null, 'USD'));
        $this->assertSame('1.234,568 KWD', Monedas::formatear(1234.5678, 'KWD'), 'KWD con 3 decimales');
        $this->assertSame('1.234,50 XXX', Monedas::formatear(1234.5, 'XXX'), 'desconocida: código y 2 decimales');
    }
}
