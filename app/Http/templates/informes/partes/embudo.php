<?php
defined('APP_ENTRY') || exit;
/**
 * Informe 6 — embudo: oportunidades del año por etapa actual del Kanban y por estado.
 *
 * @var callable $e
 * @var callable $money
 * @var callable $fmtPct
 * @var list<array<string, mixed>> $porEtapa
 * @var int $sinEtapa
 * @var list<array<string, mixed>> $porEstado
 * @var int $total
 */
use App\Http\GraficoSvg;

$eur = static fn (float $v): string => $money($v, null, 0);
$importeTotal = array_sum(array_column($porEtapa, 'importe'));
$dias = static fn (?float $d): string => $d === null ? '—' : number_format($d, 1, ',', '.') . ' d';
?>
<?php if ($total === 0): ?>
<p class="vacio">No hay oportunidades en este periodo con los filtros elegidos.</p>
<?php else: ?>
<div class="kpis">
    <div class="kpi"><span>Oportunidades</span><strong><?= $e($total) ?></strong></div>
    <div class="kpi"><span>Importe ofertado</span><strong><?= $e($eur($importeTotal)) ?></strong></div>
    <div class="kpi"><span>Etapas</span><strong><?= $e(count($porEtapa)) ?></strong></div>
</div>

<h2>Oportunidades por etapa</h2>
<?= GraficoSvg::ranking(array_map(static fn (array $r): array => [$r['nombre'], (float) $r['n']], $porEtapa), static fn (float $v): string => number_format($v, 0, ',', '.')) ?>

<h2>Importe por etapa</h2>
<?= GraficoSvg::ranking(array_map(static fn (array $r): array => [$r['nombre'], $r['importe']], $porEtapa), $eur) ?>

<h2>Detalle por etapa</h2>
<table class="tabla">
    <thead><tr><th>Etapa</th><th class="num">Oportunidades</th><th class="num">% del total</th><th class="num">Importe</th><th class="num">Días de media</th><th class="num">Máximo</th></tr></thead>
    <tbody>
        <?php foreach ($porEtapa as $r): ?>
        <tr>
            <td><?= $e($r['nombre']) ?><?= $r['es_final'] ? ' <span class="gris">(final)</span>' : '' ?></td>
            <td class="num"><?= $e($r['n']) ?></td>
            <td class="num"><?= $e($fmtPct($total > 0 ? $r['n'] / $total : null)) ?></td>
            <td class="num"><?= $e($eur($r['importe'])) ?></td>
            <td class="num"><?= $e($dias($r['dias'])) ?></td>
            <td class="num gris"><?= $e($dias($r['maximo'])) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if ($sinEtapa > 0): ?>
        <tr class="fila-resto"><td>Sin etapa</td><td class="num"><?= $e($sinEtapa) ?></td><td class="num"><?= $e($fmtPct($sinEtapa / $total)) ?></td><td colspan="3"></td></tr>
        <?php endif; ?>
    </tbody>
</table>

<h2>Por estado de la oferta</h2>
<table class="tabla">
    <thead><tr><th>Estado</th><th class="num">Oportunidades</th><th class="num">% del total</th><th class="num">Importe ofertado</th></tr></thead>
    <tbody>
        <?php foreach ($porEstado as $r): ?>
        <tr><td><?= $e($r['nombre']) ?></td><td class="num"><?= $e($r['n']) ?></td><td class="num"><?= $e($fmtPct((int) $r['n'] / $total)) ?></td><td class="num"><?= $e($eur((float) $r['importe'])) ?></td></tr>
        <?php endforeach; ?>
    </tbody>
</table>
<p class="nota">Cada oportunidad del año cuenta en su etapa actual. Días de media = tiempo que pasan las oportunidades en cada etapa según su historial.</p>
<?php endif; ?>
