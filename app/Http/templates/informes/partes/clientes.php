<?php
defined('APP_ENTRY') || exit;
/**
 * Informe 8 — por cliente: principales clientes, concentración y clientes sin actividad.
 *
 * @var callable $e
 * @var callable $money
 * @var callable $fmtPct
 * @var bool $verCostes
 * @var list<array<string, mixed>> $filas
 * @var float $totalGanado
 * @var float|null $concentracion
 * @var int $conVentas
 * @var list<array<string, mixed>> $inactivos
 */
use App\Http\GraficoSvg;
use App\Http\InformeVista;

$eur = static fn (float $v): string => $money($v, null, 0);
$visibles = InformeVista::topConResto($filas, 15, ['ofertas', 'ofertado', 'ganadas', 'ganado', 'perdidas', 'perdido', 'beneficio', 'venta_con_coste']);
$maxInactivos = 12;
?>
<div class="kpis">
    <div class="kpi"><span>Clientes con ofertas</span><strong><?= $e(count($filas)) ?></strong></div>
    <div class="kpi"><span>Clientes con ventas</span><strong><?= $e($conVentas) ?></strong></div>
    <div class="kpi"><span>Ganado</span><strong><?= $e($eur($totalGanado)) ?></strong></div>
    <div class="kpi kpi-destacado"><span>Peso de los 5 primeros</span><strong><?= $e($fmtPct($concentracion)) ?></strong></div>
</div>

<?php if ($filas === []): ?>
<p class="vacio">No hay oportunidades en este periodo con los filtros elegidos.</p>
<?php else: ?>
<h2>Los 10 clientes con más importe ganado</h2>
<?= GraficoSvg::ranking(array_map(static fn (array $r): array => [$r['nombre'], $r['ganado']], array_slice($filas, 0, 10)), $eur) ?>

<h2>Detalle</h2>
<table class="tabla">
    <thead><tr><th>Cliente</th><th class="num">Ofertas</th><th class="num">Ganadas</th><th class="num">Ganado</th><th class="num">% del ganado</th><th class="num">Éxito</th>
        <?php if ($verCostes): ?><th class="num">Beneficio</th><th class="num">Margen</th><?php endif; ?></tr></thead>
    <tbody>
        <?php foreach ($visibles as $r): ?>
        <tr<?= isset($r['resto']) ? ' class="fila-resto"' : '' ?>>
            <td class="recorta"><?= $e($r['nombre']) ?></td><td class="num"><?= $e($r['ofertas']) ?></td><td class="num"><?= $e($r['ganadas']) ?></td>
            <td class="num"><?= $e($eur((float) $r['ganado'])) ?></td><td class="num"><?= $e($fmtPct($totalGanado > 0 ? $r['ganado'] / $totalGanado : null)) ?></td>
            <td class="num"><?= $e($fmtPct($r['tasa'])) ?></td>
            <?php if ($verCostes): ?>
            <td class="num<?= $r['beneficio'] < 0 ? ' negativo' : '' ?>"><?= $e($eur((float) $r['beneficio'])) ?></td><td class="num"><?= $e($fmtPct($r['margen_pct'])) ?></td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<h2>Clientes activos sin ofertas en los últimos 12 meses (<?= $e(count($inactivos)) ?>)</h2>
<?php if ($inactivos === []): ?>
<p class="vacio">Ninguno: todos los clientes activos han tenido ofertas en el último año.</p>
<?php else: ?>
<p class="lista-compacta">
    <?= implode(' · ', array_map(static fn (array $c): string => $e($c['nombre']) . ' <span class="gris">(' . ($c['ultima'] === null ? 'nunca' : $e(InformeVista::fecha($c['ultima']))) . ')</span>', array_slice($inactivos, 0, $maxInactivos))) ?>
    <?php if (count($inactivos) > $maxInactivos): ?> · <span class="gris">y <?= $e(count($inactivos) - $maxInactivos) ?> más</span><?php endif; ?>
</p>
<?php endif; ?>
<p class="nota">Peso de los 5 primeros = parte del importe ganado que viene de los cinco clientes principales (cuanto más alto, más depende el negocio de pocos clientes). Entre paréntesis, la fecha de su última oferta.</p>
