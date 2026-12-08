<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Crm\PaisesDelMundo;
use App\Tests\TestCase;

/** Lista de países ISO 3166-1 que se puede cargar en el Wizard o en Ajustes → Países. */
final class PaisesDelMundoTest extends TestCase
{
    public function testLista(): void
    {
        $lista = PaisesDelMundo::LISTA;
        $this->assertSame(249, count($lista), 'ISO 3166-1 completo');
        foreach ($lista as $codigo => $nombre) {
            $this->assertTrue((bool) preg_match('/^[A-Z]{2}$/', (string) $codigo), "código {$codigo}");
            $this->assertTrue($nombre !== '' && mb_strlen($nombre) <= 100 && trim($nombre) === $nombre, "nombre de {$codigo}");
        }
        $this->assertSame(count($lista), count(array_unique(array_map('mb_strtolower', $lista))), 'sin nombres repetidos');
        foreach (['ES' => 'España', 'MX' => 'México', 'DZ' => 'Argelia', 'US' => 'Estados Unidos', 'CD' => 'República Democrática del Congo'] as $c => $n) {
            $this->assertSame($n, $lista[$c]);
        }
    }
}
