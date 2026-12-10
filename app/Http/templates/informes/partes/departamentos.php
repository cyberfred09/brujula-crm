<?php
defined('APP_ENTRY') || exit;
/**
 * Informe 4 — por departamento, frente al año anterior (A4 horizontal).
 *
 * @var callable $e
 * @var callable $money
 * @var callable $fmtPct
 * @var bool $verCostes
 * @var string $periodo
 * @var list<array{nombre: string, actual: array<string, mixed>|null, anterior: array<string, mixed>|null}> $filas
 */
use App\Http\GraficoSvg;

$eur = static fn (float $v): string => $money($v, null, 0);
$anterior = (int) $periodo - 1;
$var = static function (?array $a, ?array $b, string $k): string {
    $x = (float) ($a[$k] ?? 0);
    $y = (float) ($b[$k] ?? 0);
    if ($y == 0.0) {
        return $x > 0 ? 'nuevo' : '—';
    }
    $d = ($x - $y) / abs($y) * 100;
    return ($d >= 0 ? '+' : '') . number_format($d, 0, ',', '.') . ' %';
};
$conActual = array_values(array_filter($filas, static fn (array $f): bool => $f['actual'] !== null));
?>
<?php if ($filas === []): ?>
<p class="vacio">No hay oportunidades en <?= $e($periodo) ?> ni en <?= $e($anterior) ?> con los filtros elegidos.</p>
<?php else: ?>
<div class="dos-columnas">
    <div>
        <h2>Ganado por departamento en <?= $e($periodo) ?></h2>
        <?= GraficoSvg::ranking(array_map(static fn (array $f): array => [$f['nombre'], (float) $f['actual']['ganado']], array_slice($conActual, 0, 10)), $eur, 520) ?>
    </div>
    <div>
        <h2>Ofertado por departamento en <?= $e($periodo) ?></h2>
        <?= GraficoSvg::ranking(array_map(static fn (array $f): array => [$f['nombre'], (float) $f['actual']['ofertado']], array_slice($conActual, 0, 10)), $eur, 520) ?>
    </div>
</div>

<h2>Comparación con <?= $e($anterior) ?></h2>
<table class="tabla">
    <thead>
        <tr>
            <th rowspan="2">Departamento</th>
            <th colspan="3" class="grupo">Ofertas</th><th colspan="3" class="grupo">Ganado</th><th colspan="2" class="grupo">Éxito</th>
            <?php if ($verCostes): ?><th colspan="2" class="grupo">Margen</th><?php endif; ?>
        </tr>
        <tr>
            <th class="num"><?= $e($periodo) ?></th><th class="num"><?= $e($anterior) ?></th><th class="num">Var.</th>
            <th class="num"><?= $e($periodo) ?></th><th class="num"><?= $e($anterior) ?></th><th class="num">Var.</th>
            <th class="num"><?= $e($periodo) ?></th><th class="num"><?= $e($anterior) ?></th>
            <?php if ($verCostes): ?><th class="num"><?= $e($periodo) ?></th><th class="num"><?= $e($anterior) ?></th><?php endif; ?>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($filas as $f): [$a, $b] = [$f['actual'], $f['anterior']]; ?>
        <tr>
            <td><?= $e($f['nombre']) ?></td>
            <td class="num"><?= $e($a['ofertas'] ?? 0) ?></td><td class="num gris"><?= $e($b['ofertas'] ?? 0) ?></td><td class="num"><?= $e($var($a, $b, 'ofertas')) ?></td>
            <td class="num"><?= $e($eur((float) ($a['ganado'] ?? 0))) ?></td><td class="num gris"><?= $e($eur((float) ($b['ganado'] ?? 0))) ?></td><td class="num"><?= $e($var($a, $b, 'ganado')) ?></td>
            <td class="num"><?= $e($fmtPct($a['tasa'] ?? null)) ?></td><td class="num gris"><?= $e($fmtPct($b['tasa'] ?? null)) ?></td>
            <?php if ($verCostes): ?>
            <td class="num"><?= $e($fmtPct($a['margen_pct'] ?? null)) ?></td><td class="num gris"><?= $e($fmtPct($b['margen_pct'] ?? null)) ?></td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<p class="nota">Var. = variación frente a <?= $e($anterior) ?>. Éxito = ganadas / ofertas.<?php if ($verCostes): ?> Margen = beneficio bruto / venta de las ganadas con coste registrado.<?php endif; ?></p>
<?php endif; ?>
