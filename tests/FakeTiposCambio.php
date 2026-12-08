<?php
declare(strict_types=1);

namespace App\Tests;

use App\Domain\Crm\TipoCambioService;

/**
 * Respuestas fijas del BCE y de ExchangeRate-API: los tests nunca salen a internet.
 * Tasas: 1 EUR = 1.10 USD = 0.85 GBP = 1000 CLP (y el resto de monedas admitidas).
 */
final class FakeTiposCambio
{
    public const FECHA = '2026-12-04';

    public static string $ultimaUrl = '';
    public static bool $sinConexion = false;

    public static function fetch(string $url): ?string
    {
        self::$ultimaUrl = $url;
        if (self::$sinConexion) {
            return null;
        }
        if ($url === TipoCambioService::URL_BCE) {
            return '<?xml version="1.0" encoding="UTF-8"?><gesmes:Envelope xmlns:gesmes="http://www.gesmes.org/xml/2002-08-01" '
                . 'xmlns="http://www.ecb.int/vocabulary/2002-08-01/eurofxref"><Cube><Cube time="' . self::FECHA . '">'
                . "<Cube currency='USD' rate='1.1000'/><Cube currency='GBP' rate='0.8500'/>"
                . "<Cube currency='CHF' rate='0.9400'/><Cube currency='MXN' rate='21.5000'/></Cube></Cube></gesmes:Envelope>";
        }
        if ($url === TipoCambioService::URL_ERAPI) {
            return json_encode([
                'result' => 'success',
                'time_last_update_unix' => strtotime(self::FECHA . ' 00:02:31 UTC'),
                'rates' => ['EUR' => 1, 'USD' => 1.09, 'CLP' => 1000, 'COP' => 4500, 'MAD' => 10.8],
            ]);
        }
        return null;
    }
}
