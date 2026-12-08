<?php
declare(strict_types=1);

namespace App\Domain\Crm;

defined('APP_ENTRY') || exit;

/**
 * Moneda base y formato de importes. Qué monedas puede usar cada instalación está en la tabla
 * `monedas` (MonedaRepository); sus datos (nombre, símbolo, decimales) en MonedasDelMundo.
 */
final class Monedas
{
    public const BASE = 'EUR';

    /** @return array{0: string, 1: string, 2: int} [nombre, símbolo, decimales] */
    public static function info(string $codigo): array
    {
        return MonedasDelMundo::LISTA[$codigo] ?? [$codigo, $codigo, 2];
    }

    /** Importe con su moneda en formato español: «1.234,50 €», «1.234.567 CLP$». */
    public static function formatear(mixed $importe, string $moneda = self::BASE, ?int $decimales = null): string
    {
        if ($importe === null || $importe === '') {
            return '—';
        }
        [, $simbolo, $dec] = self::info($moneda);
        return number_format((float) $importe, $decimales ?? $dec, ',', '.') . ' ' . $simbolo;
    }
}
