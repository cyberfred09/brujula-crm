<?php
defined('APP_ENTRY') || exit;
/**
 * Informe 10 — por país (el del comercial de cada oportunidad) y exposición por moneda.
 *
 * @var callable $e
 * @var callable $money
 * @var callable $fmtPct
 * @var bool $verCostes
 * @var list<array<string, mixed>> $porPais
 * @var list<array<string, mixed>> $porMoneda
 */
use App\Domain\Crm\Monedas;
use App\Http\GraficoSvg;
use App\Http\InformeVista;

$eur = static fn (float $v): string => $money($v, null, 0);
$visibles = InformeVista::topConResto($porPais, 14, ['ofertas', 'ofertado', 'ganadas', 'ganado', 'perdidas', 'perdido', 'beneficio', 'venta_con_coste']);
$totalGanado = array_sum(array_column($porPais, 'ganado'));
?>
<?php if ($porPais === []): ?>
<p class="vacio">No hay oportunidades en este periodo con los filtros elegidos.</p>
<?php else: ?>
<div class="kpis">
    <div class="kpi"><span>Países</span><strong><?= $e(count($porPais)) ?></strong></div>
    <div class="kpi"><span>Monedas</span><strong><?= $e(count($porMoneda)) ?></strong></div>
    <div class="kpi"><span>Ganado</span><strong><?= $e($eur($totalGanado)) ?></strong></div>
</div>

<h2>Ganado por país del comercial</h2>
<?= GraficoSvg::ranking(array_map(static fn (array $r): array => [$r['nombre'], $r['ganado']], array_slice($porPais, 0, 8)), $eur) ?>

<h2>Detalle por país</h2>
<table class="tabla">
    <thead><tr><th>País</th><th class="num">Ofertas</th><th class="num">Ofertado</th><th class="num">Ganado</th><th class="num">% del ganado</th><th class="num">Éxito</th>
        <?php if ($verCostes): ?><th class="num">Margen</th><?php endif; ?></tr></thead>
    <tbody>
        <?php foreach ($visibles as $r): ?>
        <tr<?= isset($r['resto']) ? ' class="fila-resto"' : '' ?>>
            <td><?= $e($r['nombre']) ?></td><td class="num"><?= $e($r['ofertas']) ?></td><td class="num"><?= $e($eur((float) $r['ofertado'])) ?></td>
            <td class="num"><?= $e($eur((float) $r['ganado'])) ?></td><td class="num"><?= $e($fmtPct($totalGanado > 0 ? $r['ganado'] / $totalGanado : null)) ?></td>
            <td class="num"><?= $e($fmtPct($r['tasa'])) ?></td>
            <?php if ($verCostes): ?><td class="num"><?= $e($fmtPct($r['margen_pct'])) ?></td><?php endif; ?>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<h2>Exposición por moneda</h2>
<table class="tabla">
    <thead><tr><th>Moneda</th><th class="num">Ofertas</th><th class="num">Ofertado (en su moneda)</th><th class="num">Ganado (en su moneda)</th><th class="num">Ganado en EUR</th><th class="num">Tipo medio</th></tr></thead>
    <tbody>
        <?php foreach ($porMoneda as $m):
            $cod = (string) $m['moneda']; ?>
        <tr>
            <td><?= $e($cod) ?> <span class="gris"><?= $e(Monedas::info($cod)[0]) ?></span></td>
            <td class="num"><?= $e($m['ofertas']) ?></td>
            <td class="num"><?= $e($money((float) $m['ofertado_orig'], $cod, 0)) ?></td>
            <td class="num"><?= $e($money((float) $m['ganado_orig'], $cod, 0)) ?></td>
            <td class="num"><?= $e($eur((float) $m['ganado_eur'])) ?><?= (int) $m['sin_tasa'] > 0 ? ' *' : '' ?></td>
            <td class="num gris"><?= $cod === 'EUR' || $m['tasa_media'] === null ? '—' : $e('1 € = ' . number_format((float) $m['tasa_media'], 4, ',', '.') . ' ' . $cod) ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<p class="nota">País = país del comercial de cada oportunidad (Equipo comercial). Importes en EUR al tipo de cambio guardado en cada oportunidad.
<?php if (array_sum(array_map(static fn (array $m): int => (int) $m['sin_tasa'], $porMoneda)) > 0): ?> * Hay oportunidades sin tipo de cambio guardado: no suman en EUR.<?php endif; ?></p>
<?php endif; ?>
