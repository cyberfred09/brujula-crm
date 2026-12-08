<?php
defined('APP_ENTRY') || exit;
/**
 * Informe 1 — comparativa de vendedores (A4 horizontal).
 *
 * @var callable $e
 * @var callable $money
 * @var callable $fmtPct
 * @var bool $verCostes
 * @var list<array<string, mixed>> $filas
 */
use App\Http\GraficoSvg;

$maxFilas = 16;
$suma = static function (array $filas): array {
    $t = ['ofertas' => 0, 'ofertado' => 0.0, 'ganadas' => 0, 'ganado' => 0.0, 'perdidas' => 0, 'perdido' => 0.0, 'beneficio' => 0.0, 'venta_con_coste' => 0.0];
    foreach ($filas as $f) {
        foreach ($t as $k => $_) {
            $t[$k] += $f[$k];
        }
    }
    $t['tasa'] = $t['ofertas'] > 0 ? $t['ganadas'] / $t['ofertas'] : null;
    $t['ticket'] = $t['ganadas'] > 0 ? $t['ganado'] / $t['ganadas'] : null;
    $t['margen_pct'] = $t['venta_con_coste'] > 0 ? $t['beneficio'] / $t['venta_con_coste'] : null;
    return $t;
};
$total = $suma($filas);
$visibles = $filas;
if (count($filas) > $maxFilas) {
    $resto = array_slice($filas, $maxFilas - 1);
    $visibles = [...array_slice($filas, 0, $maxFilas - 1), ['nombre' => 'Resto (' . count($resto) . ')', 'resto' => true] + $suma($resto)];
}
$eur = static fn (float $v): string => $money($v, null, 0);
?>
<?php if ($filas === []): ?>
<p class="vacio">No hay oportunidades en este periodo con los filtros elegidos.</p>
<?php else: ?>
<div class="kpis">
    <div class="kpi"><span>Ofertas</span><strong><?= $e($total['ofertas']) ?></strong></div>
    <div class="kpi"><span>Ofertado</span><strong><?= $e($eur($total['ofertado'])) ?></strong></div>
    <div class="kpi"><span>Ganado</span><strong><?= $e($eur($total['ganado'])) ?></strong></div>
    <div class="kpi"><span>Tasa de éxito</span><strong><?= $e($fmtPct($total['tasa'])) ?></strong></div>
    <div class="kpi"><span>Ticket medio</span><strong><?= $total['ticket'] === null ? '—' : $e($eur($total['ticket'])) ?></strong></div>
    <?php if ($verCostes): ?>
    <div class="kpi"><span>Beneficio bruto</span><strong><?= $e($eur($total['beneficio'])) ?></strong></div>
    <?php endif; ?>
</div>

<div class="dos-columnas">
    <div>
        <h2>Importe ganado por comercial</h2>
        <?= GraficoSvg::ranking(array_map(static fn (array $f): array => [$f['nombre'], $f['ganado']], array_slice($filas, 0, 10)), $eur, 520) ?>
    </div>
    <div>
        <h2>Tasa de éxito por comercial</h2>
        <?= GraficoSvg::ranking(array_map(static fn (array $f): array => [$f['nombre'], 100 * (float) ($f['tasa'] ?? 0)], array_slice($filas, 0, 10)),
            static fn (float $v): string => number_format($v, 1, ',', '.') . ' %', 520) ?>
    </div>
</div>

<h2>Detalle</h2>
<table class="tabla">
    <thead>
        <tr>
            <th>Comercial</th><th class="num">Ofertas</th><th class="num">Ofertado</th><th class="num">Ganadas</th><th class="num">Ganado</th>
            <th class="num">Perdidas</th><th class="num">Perdido</th><th class="num">Éxito</th><th class="num">Ticket medio</th>
            <?php if ($verCostes): ?><th class="num">Beneficio</th><th class="num">Margen</th><?php endif; ?>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($visibles as $f): ?>
        <tr<?= isset($f['resto']) ? ' class="fila-resto"' : '' ?>>
            <td><?= $e($f['nombre']) ?></td>
            <td class="num"><?= $e($f['ofertas']) ?></td>
            <td class="num"><?= $e($eur($f['ofertado'])) ?></td>
            <td class="num"><?= $e($f['ganadas']) ?></td>
            <td class="num"><?= $e($eur($f['ganado'])) ?></td>
            <td class="num"><?= $e($f['perdidas']) ?></td>
            <td class="num"><?= $e($eur($f['perdido'])) ?></td>
            <td class="num"><?= $e($fmtPct($f['tasa'])) ?></td>
            <td class="num"><?= $f['ticket'] === null ? '—' : $e($eur($f['ticket'])) ?></td>
            <?php if ($verCostes): ?>
            <td class="num<?= $f['beneficio'] < 0 ? ' negativo' : '' ?>"><?= $e($eur($f['beneficio'])) ?></td>
            <td class="num"><?= $e($fmtPct($f['margen_pct'])) ?></td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
    </tbody>
    <tfoot>
        <tr>
            <td>Total</td>
            <td class="num"><?= $e($total['ofertas']) ?></td>
            <td class="num"><?= $e($eur($total['ofertado'])) ?></td>
            <td class="num"><?= $e($total['ganadas']) ?></td>
            <td class="num"><?= $e($eur($total['ganado'])) ?></td>
            <td class="num"><?= $e($total['perdidas']) ?></td>
            <td class="num"><?= $e($eur($total['perdido'])) ?></td>
            <td class="num"><?= $e($fmtPct($total['tasa'])) ?></td>
            <td class="num"><?= $total['ticket'] === null ? '—' : $e($eur($total['ticket'])) ?></td>
            <?php if ($verCostes): ?>
            <td class="num"><?= $e($eur($total['beneficio'])) ?></td>
            <td class="num"><?= $e($fmtPct($total['margen_pct'])) ?></td>
            <?php endif; ?>
        </tr>
    </tfoot>
</table>
<p class="nota">Ganado = importe aprobado (o el ofertado si no consta) de las oportunidades con estado «aceptada». Éxito = ganadas / ofertas.
<?php if ($verCostes): ?>Beneficio y margen, solo de las ganadas con coste registrado.<?php endif; ?></p>
<?php endif; ?>
