<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Crm\Monedas;
use App\Domain\Crm\MonedasDelMundo;
use App\Tests\TestCase;

/** Lista de monedas ISO 4217 que se puede cargar en el Wizard o en Ajustes → Monedas. */
final class MonedasDelMundoTest extends TestCase
{
    public function testLista(): void
    {
        $lista = MonedasDelMundo::LISTA;
        $this->assertSame(153, count($lista));
        foreach ($lista as $codigo => [$nombre, $simbolo, $dec]) {
            $this->assertTrue((bool) preg_match('/^[A-Z]{3}$/', (string) $codigo), "código {$codigo}");
            $this->assertTrue($nombre !== '' && $simbolo !== '' && mb_strlen($simbolo) <= 10, "datos de {$codigo}");
            $this->assertTrue(in_array($dec, [0, 2, 3], true), "decimales de {$codigo}");
        }
        $this->assertTrue(isset($lista[Monedas::BASE]), 'incluye la moneda base');
        foreach (['XCG', 'ZWG', 'VES', 'JPY'] as $vigente) {
            $this->assertTrue(isset($lista[$vigente]), "vigente: {$vigente}");
        }
        foreach (['HRK', 'ANG', 'SLL', 'ZWL', 'XDR', 'CNH'] as $retirada) {
            $this->assertFalse(isset($lista[$retirada]), "retirada o no ISO: {$retirada}");
        }
        // Las 8 monedas de la v1.0 conservan su formato.
        $this->assertSame(['Dólar estadounidense', 'US$', 2], $lista['USD']);
        $this->assertSame(['Peso colombiano', 'COL$', 0], $lista['COP']);
    }
}
