<?php
declare(strict_types=1);

namespace App\Http;

defined('APP_ENTRY') || exit;

/** Ayudas de presentación comunes a las plantillas de los informes A4. */
final class InformeVista
{
    /**
     * Las primeras filas y el resto sumado en una fila «Resto (n)», para que la tabla quepa en la hoja.
     * Las filas llevan la marca «resto» => true; los derivados (tasa, ticket, margen) se recalculan.
     *
     * @param list<array<string, mixed>> $filas
     * @param list<string> $sumar campos numéricos que se suman
     * @return list<array<string, mixed>>
     */
    public static function topConResto(array $filas, int $max, array $sumar, string $etiqueta = 'nombre'): array
    {
        if (count($filas) <= $max) {
            return $filas;
        }
        $resto = array_slice($filas, $max - 1);
        $suma = [$etiqueta => 'Resto (' . count($resto) . ')', 'resto' => true];
        foreach ($sumar as $k) {
            $suma[$k] = array_sum(array_column($resto, $k));
        }
        return [...array_slice($filas, 0, $max - 1), self::derivados($suma)];
    }

    /** Recalcula tasa, ticket medio y margen % de una fila de agregados. @param array<string, mixed> $r @return array<string, mixed> */
    public static function derivados(array $r): array
    {
        if (isset($r['ofertas'], $r['ganadas'])) {
            $r['tasa'] = $r['ofertas'] > 0 ? $r['ganadas'] / $r['ofertas'] : null;
        }
        if (isset($r['ganadas'], $r['ganado'])) {
            $r['ticket'] = $r['ganadas'] > 0 ? $r['ganado'] / $r['ganadas'] : null;
        }
        if (isset($r['beneficio'], $r['venta_con_coste'])) {
            $r['margen_pct'] = $r['venta_con_coste'] > 0 ? $r['beneficio'] / $r['venta_con_coste'] : null;
        }
        return $r;
    }

    /** Variación frente al año anterior: «▲ +12 %», «▼ -8 %» o '' si no se puede calcular. */
    public static function variacion(?float $actual, ?float $previo): string
    {
        if ($actual === null || $previo === null || $previo == 0.0) {
            return '';
        }
        $d = ($actual - $previo) / abs($previo) * 100;
        return ($d >= 0 ? '▲ +' : '▼ ') . number_format($d, 0, ',', '.') . ' %';
    }

    public static function fecha(mixed $valor): string
    {
        return is_string($valor) && $valor !== '' ? date('d/m/Y', (int) strtotime($valor)) : '—';
    }
}
