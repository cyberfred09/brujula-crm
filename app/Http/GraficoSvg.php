<?php
declare(strict_types=1);

namespace App\Http;

use App\Core\Security\Escaper;

defined('APP_ENTRY') || exit;

/**
 * Gráficos SVG generados en el servidor para los informes A4: se imprimen nítidos, sin JavaScript
 * y se leen en blanco y negro (cada serie tiene además una trama distinta).
 */
final class GraficoSvg
{
    /** Colores de serie (2.ª con trama rayada para impresión en grises). */
    private const COLORES = ['#2563eb', '#16a34a', '#dc2626'];

    /** Segunda serie en rojo rayado (p. ej. «Perdido» frente a «Ganado»). */
    public const SEGUNDA_ROJA = 'rojo';

    /**
     * Barras verticales agrupadas por categoría (p. ej. 12 meses × 2 series).
     *
     * @param list<string> $etiquetas
     * @param array<string|int, list<float>> $series nombre => valores (uno por etiqueta); un nombre como «2030» llega como int
     */
    public static function barras(array $etiquetas, array $series, int $ancho = 680, int $alto = 210, string $segunda = 'verde'): string
    {
        $trama = $segunda === self::SEGUNDA_ROJA ? 'url(#trama2)' : 'url(#trama1)';
        $izq = 58;
        $abajo = 22;
        $arriba = 22;
        $max = self::maximo($series);
        $areaAlto = $alto - $abajo - $arriba;
        $areaAncho = $ancho - $izq - 6;
        $n = max(1, count($etiquetas));
        $hueco = $areaAncho / $n;
        $ns = max(1, count($series));
        $anchoBarra = min(22, ($hueco * 0.8) / $ns);

        $svg = self::abrir($ancho, $alto);
        $svg .= self::rejilla($max, $izq, $arriba, $areaAlto, $ancho);
        $i = 0;
        foreach ($series as $valores) {
            foreach ($valores as $k => $v) {
                $h = $max > 0 ? max(0, $v) / $max * $areaAlto : 0;
                $x = $izq + $k * $hueco + ($hueco - $anchoBarra * $ns) / 2 + $i * $anchoBarra;
                $svg .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" fill="%s"/>',
                    $x, $arriba + $areaAlto - $h, $anchoBarra - 1, $h, $i === 1 ? $trama : self::relleno($i));
            }
            $i++;
        }
        foreach ($etiquetas as $k => $et) {
            $svg .= sprintf('<text x="%.1f" y="%d" text-anchor="middle" class="g-eje">%s</text>',
                $izq + ($k + 0.5) * $hueco, $alto - 6, Escaper::html($et));
        }
        $svg .= self::leyenda(array_map('strval', array_keys($series)), $izq, $trama);
        return $svg . '</svg>';
    }

    /**
     * Barras horizontales (ranking). Valores negativos en rojo hacia la izquierda no se dibujan: se
     * muestran como 0 con su cifra.
     *
     * @param list<array{0: string, 1: float}> $filas etiqueta, valor
     * @param callable(float): string $formato
     */
    public static function ranking(array $filas, callable $formato, int $ancho = 680): string
    {
        $alto = 8 + 20 * max(1, count($filas));
        $izq = 170;
        $der = 92;
        $max = max(0.0, ...array_map(static fn (array $f): float => (float) $f[1], $filas ?: [['', 0.0]]));
        $svg = self::abrir($ancho, $alto);
        foreach ($filas as $k => [$et, $v]) {
            $y = 4 + $k * 20;
            $w = $max > 0 ? max(0, $v) / $max * ($ancho - $izq - $der) : 0;
            $svg .= sprintf('<text x="%d" y="%d" text-anchor="end" class="g-et">%s</text>', $izq - 6, $y + 13, Escaper::html(self::corta($et, 28)));
            $svg .= sprintf('<rect x="%d" y="%d" width="%.1f" height="14" fill="%s"/>', $izq, $y + 2, $w, $v < 0 ? self::COLORES[2] : self::COLORES[0]);
            $svg .= sprintf('<text x="%.1f" y="%d" class="g-val">%s</text>', $izq + $w + 5, $y + 13, Escaper::html($formato((float) $v)));
        }
        return $svg . '</svg>';
    }

    /** @param array<string, list<float>> $series */
    private static function maximo(array $series): float
    {
        $max = 0.0;
        foreach ($series as $valores) {
            foreach ($valores as $v) {
                $max = max($max, (float) $v);
            }
        }
        return self::redondo($max);
    }

    /** Máximo del eje redondeado hacia arriba a 1, 2 o 5 × 10ⁿ. */
    private static function redondo(float $v): float
    {
        if ($v <= 0) {
            return 0.0;
        }
        $e = 10 ** floor(log10($v));
        foreach ([1, 2, 5, 10] as $m) {
            if ($v <= $m * $e) {
                return $m * $e;
            }
        }
        return 10 * $e;
    }

    private static function abrir(int $ancho, int $alto): string
    {
        return sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" class="grafico" role="img">', $ancho, $alto)
            . '<defs><pattern id="trama1" width="5" height="5" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">'
            . '<rect width="5" height="5" fill="' . self::COLORES[1] . '"/><rect width="2" height="5" fill="#fff" opacity=".55"/></pattern>'
            . '<pattern id="trama2" width="5" height="5" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">'
            . '<rect width="5" height="5" fill="' . self::COLORES[2] . '"/><rect width="2" height="5" fill="#fff" opacity=".55"/></pattern></defs>';
    }

    private static function rejilla(float $max, int $izq, int $arriba, int $areaAlto, int $ancho): string
    {
        $out = '';
        for ($k = 0; $k <= 4; $k++) {
            $v = $max * $k / 4;
            $y = $arriba + $areaAlto - $areaAlto * $k / 4;
            $out .= sprintf('<line x1="%d" y1="%.1f" x2="%d" y2="%.1f" class="g-linea"/>', $izq, $y, $ancho - 6, $y);
            $out .= sprintf('<text x="%d" y="%.1f" text-anchor="end" class="g-eje">%s</text>', $izq - 5, $y + 3, Escaper::html(self::compacto($v)));
        }
        return $out;
    }

    /** @param list<string> $nombres */
    private static function leyenda(array $nombres, int $izq, string $trama = 'url(#trama1)'): string
    {
        $out = '';
        $x = $izq;
        foreach ($nombres as $i => $nombre) {
            $out .= sprintf('<rect x="%d" y="4" width="10" height="10" fill="%s"/><text x="%d" y="13" class="g-et">%s</text>',
                $x, $i === 1 ? $trama : self::relleno($i), $x + 14, Escaper::html($nombre));
            $x += 24 + 7 * mb_strlen($nombre);
        }
        return $out;
    }

    private static function relleno(int $i): string
    {
        return $i === 1 ? 'url(#trama1)' : self::COLORES[$i % count(self::COLORES)];
    }

    /** 1234567 → «1,2 M»; 45600 → «46 k». */
    public static function compacto(float $v): string
    {
        $a = abs($v);
        return match (true) {
            $a >= 1_000_000 => number_format($v / 1_000_000, $a >= 10_000_000 ? 0 : 1, ',', '.') . ' M',
            $a >= 1_000 => number_format($v / 1_000, 0, ',', '.') . ' k',
            default => number_format($v, 0, ',', '.'),
        };
    }

    private static function corta(string $s, int $max): string
    {
        return mb_strlen($s) > $max ? mb_substr($s, 0, $max - 1) . '…' : $s;
    }
}
