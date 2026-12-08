<?php
declare(strict_types=1);

namespace App\Domain\Crm;

defined('APP_ENTRY') || exit;

/**
 * Monedas admitidas en las oportunidades (lista blanca ISO 4217) y formato de importes.
 * Añadir una moneda = añadirla aquí (y comprobar que TipoCambioService la obtiene).
 */
final class Monedas
{
    public const BASE = 'EUR';

    /** código => [nombre, símbolo, decimales] */
    public const LISTA = [
        'EUR' => ['Euro', '€', 2],
        'USD' => ['Dólar estadounidense', 'US$', 2],
        'GBP' => ['Libra esterlina', '£', 2],
        'CHF' => ['Franco suizo', 'CHF', 2],
        'MXN' => ['Peso mexicano', 'MX$', 2],
        'CLP' => ['Peso chileno', 'CLP$', 0],
        'COP' => ['Peso colombiano', 'COL$', 0],
        'MAD' => ['Dírham marroquí', 'MAD', 2],
    ];

    public static function valida(?string $codigo): bool
    {
        return $codigo !== null && isset(self::LISTA[$codigo]);
    }

    /** Importe con su moneda en formato español: «1.234,50 €», «1.234.567 CLP$». */
    public static function formatear(mixed $importe, string $moneda = self::BASE, ?int $decimales = null): string
    {
        if ($importe === null || $importe === '') {
            return '—';
        }
        [, $simbolo, $dec] = self::LISTA[$moneda] ?? [$moneda, $moneda, 2];
        return number_format((float) $importe, $decimales ?? $dec, ',', '.') . ' ' . $simbolo;
    }
}
