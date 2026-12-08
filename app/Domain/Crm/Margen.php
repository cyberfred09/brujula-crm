<?php
declare(strict_types=1);

namespace App\Domain\Crm;

defined('APP_ENTRY') || exit;

/**
 * Precio, coste y margen de una oportunidad (cálculos puros, sin BD).
 *
 * Reglas (v1.1, docs/especificaciones/v1.1-costes-y-margen.md):
 *   Precio   = monto_aprobado si la oferta está en un estado de tipo «aceptada»; si no, monto_ofertado.
 *              (Aceptada sin monto aprobado → se usa el ofertado.)
 *   Margen   = Precio − Coste
 *   Margen % = 1 − (Coste / Precio)
 *   Sin coste → sin margen (no se asume coste 0). Precio 0 o sin precio → sin margen %.
 *   Conversión a EUR: importe / tasa_eur (1 EUR = tasa_eur moneda); EUR → tasa 1.
 */
final class Margen
{
    /**
     * Condiciones SQL sobre el significado de estados y etapas (alias de oportunidades = o).
     * Los estados y etapas los define cada instalación: nunca se usan ids fijos.
     */
    public const ACEPTADA_SQL = "EXISTS (SELECT 1 FROM status_oferta s_ WHERE s_.id = o.status_oferta_id AND s_.tipo = 'aceptada')";
    public const RECHAZADA_SQL = "EXISTS (SELECT 1 FROM status_oferta s_ WHERE s_.id = o.status_oferta_id AND s_.tipo = 'rechazada')";
    public const EN_CURSO_SQL = "EXISTS (SELECT 1 FROM status_oferta s_ WHERE s_.id = o.status_oferta_id AND s_.tipo = 'en_curso')";
    /** La oportunidad está en una etapa final (cerrada: no vence). */
    public const FINAL_SQL = 'EXISTS (SELECT 1 FROM estado_proceso e_ WHERE e_.id = o.estado_proceso_id AND e_.es_final = 1)';

    /** Expresión SQL del precio. Misma regla que precio(). */
    public const PRECIO_SQL = 'CASE WHEN ' . self::ACEPTADA_SQL . ' THEN COALESCE(o.monto_aprobado, o.monto_ofertado) ELSE o.monto_ofertado END';

    /** Divisor para pasar un importe de la oportunidad a EUR (NULL si falta el tipo de cambio). */
    public const TASA_SQL = "(CASE WHEN o.moneda = 'EUR' THEN 1 ELSE o.tasa_eur END)";

    /** ¿La oportunidad está en un estado de oferta de tipo «aceptada»? (necesita la columna status_tipo) */
    public static function aceptada(array $op): bool
    {
        return ($op['status_tipo'] ?? null) === 'aceptada';
    }

    /** ¿La oportunidad está en una etapa final? (necesita la columna proceso_final) */
    public static function cerrada(array $op): bool
    {
        return (int) ($op['proceso_final'] ?? 0) === 1;
    }

    /** Vencida: tiene fecha de vencimiento pasada y no está en una etapa final. */
    public static function vencida(array $op): bool
    {
        $f = $op['fecha_vencimiento'] ?? null;
        return is_string($f) && $f !== '' && strtotime($f) < strtotime('today') && !self::cerrada($op);
    }

    public static function precio(array $op): ?float
    {
        $aceptada = self::aceptada($op);
        $valor = $aceptada ? ($op['monto_aprobado'] ?? $op['monto_ofertado'] ?? null) : ($op['monto_ofertado'] ?? null);
        return $valor === null || $valor === '' ? null : (float) $valor;
    }

    /**
     * @return array{precio: ?float, coste: ?float, margen: ?float, pct: ?float, moneda: string}
     *         pct en tanto por uno (0.25 = 25 %)
     */
    public static function calcular(array $op): array
    {
        $precio = self::precio($op);
        $coste = ($op['monto_coste'] ?? null) === null || $op['monto_coste'] === '' ? null : (float) $op['monto_coste'];
        $margen = $precio !== null && $coste !== null ? round($precio - $coste, 2) : null;
        $pct = $precio !== null && $coste !== null && $precio > 0 ? 1 - ($coste / $precio) : null;
        return ['precio' => $precio, 'coste' => $coste, 'margen' => $margen, 'pct' => $pct, 'moneda' => (string) ($op['moneda'] ?? Monedas::BASE)];
    }

    /** Importe en EUR, o null si la moneda no es EUR y no hay tipo de cambio. */
    public static function aEur(?float $importe, string $moneda, mixed $tasa): ?float
    {
        if ($importe === null) {
            return null;
        }
        if ($moneda === Monedas::BASE) {
            return $importe;
        }
        return $tasa === null || (float) $tasa <= 0 ? null : round($importe / (float) $tasa, 2);
    }

    /** Margen % ponderado de un conjunto: 1 − Σcoste / Σprecio (no la media de porcentajes). */
    public static function pctPonderado(?float $sumaCoste, ?float $sumaPrecio): ?float
    {
        return $sumaCoste === null || $sumaPrecio === null || $sumaPrecio <= 0 ? null : 1 - ($sumaCoste / $sumaPrecio);
    }
}
