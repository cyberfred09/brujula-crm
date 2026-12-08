<?php
defined('APP_ENTRY') || exit;
/**
 * Dashboard · Costes y márgenes (v1.1). Importes en EUR (tipo de cambio congelado de cada oportunidad).
 * Solo se incluye si el usuario tiene oportunidades.ver_costes.
 *
 * @var callable $e
 * @var callable $url
 * @var callable $money
 * @var callable $fmtPct
 * @var callable $json
 * @var array<string, mixed> $margenes
 * @var int $f_anio
 * @var int $f_comercial
 * @var string $f_dep
 * @var string $f_agrupar
 */
use App\Domain\Crm\Margen;

$m = $margenes;
$tot = $m['total'] ?? [];
$precioT = (float) ($tot['precio'] ?? 0);
$costeT = (float) ($tot['coste'] ?? 0);
$margenT = (float) ($tot['margen'] ?? 0);
$pctT = Margen::pctPonderado($costeT, $precioT);
$fila = static function (array $r) use ($e, $money, $fmtPct): string {
    $pctR = Margen::pctPonderado((float) $r['coste'], (float) $r['precio']);
    $neg = (float) $r['margen'] < 0;
    return '<td style="text-align:right">' . (int) $r['n'] . '</td>'
        . '<td style="text-align:right">' . $e($money($r['precio'], 'EUR', 0)) . '</td>'
        . '<td style="text-align:right" class="cell-dim">' . $e($money($r['coste'], 'EUR', 0)) . '</td>'
        . '<td style="text-align:right;font-weight:700;color:' . ($neg ? 'var(--red)' : 'var(--green)') . '">' . $e($money($r['margen'], 'EUR', 0)) . '</td>'
        . '<td style="text-align:right;color:' . (($pctR ?? 0) < 0 ? 'var(--red)' : 'var(--text)') . '">' . $e($fmtPct($pctR)) . '</td>';
};
$tabla = static function (string $titulo, string $col, array $filas, string $vacio) use ($e, $fila): void {
    echo '<div class="chart-card mb-3"><div class="chart-title">' . $e($titulo) . '</div>';
    if ($filas === []) {
        echo '<p class="cell-dim" style="font-size:13px">' . $e($vacio) . '</p></div>';
        return;
    }
    echo '<div class="table-responsive"><table class="rank-table"><thead><tr><th>' . $e($col) . '</th>'
        . '<th style="text-align:right">Ops.</th><th style="text-align:right">Precio</th><th style="text-align:right">Coste</th>'
        . '<th style="text-align:right">Margen</th><th style="text-align:right">Margen %</th></tr></thead><tbody>';
    foreach ($filas as $r) {
        echo '<tr><td>' . $e($r['etiqueta'] ?? '—') . '</td>' . $fila($r) . '</tr>';
    }
    echo '</tbody></table></div></div>';
};
$periodos = ['mes' => 'Mes', 'trimestre' => 'Trimestre', 'anio' => 'Año'];
?>
<div class="dash-wrap" id="margenes">
    <div class="page-header" style="padding-left:0;padding-right:0">
        <div>
            <h2 class="page-title" style="font-size:20px">Costes y márgenes</h2>
            <p class="page-subtitle">Importes en EUR · Precio = aprobado si la oferta está aceptada; si no, ofertado · Margen % ponderado = 1 − Σcoste / Σprecio</p>
        </div>
    </div>

    <?php if ($m['sinCoste'] > 0 || $m['sinTasa'] > 0): ?>
    <div class="msg msg-warn" style="margin-left:0;margin-right:0">
        <i class="bi bi-info-circle me-2"></i>
        <?php if ($m['sinCoste'] > 0): ?><?= (int) $m['sinCoste'] ?> oportunidad(es) sin coste no entran en los márgenes. <?php endif; ?>
        <?php if ($m['sinTasa'] > 0): ?><?= (int) $m['sinTasa'] ?> en otra moneda sin tipo de cambio (ejecuta <code>php console tipos:actualizar</code>).<?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="kpi-grid" style="padding-left:0;padding-right:0">
        <div class="kpi-card" style="--kpi-color:#06b6d4">
            <div class="kpi-label">Precio (con coste)</div>
            <div class="kpi-value"><?= $e($money($precioT, 'EUR', 0)) ?></div>
            <div class="kpi-sub"><?= (int) ($tot['n'] ?? 0) ?> oportunidades</div>
        </div>
        <div class="kpi-card" style="--kpi-color:#a855f7">
            <div class="kpi-label">Coste total</div>
            <div class="kpi-value"><?= $e($money($costeT, 'EUR', 0)) ?></div>
            <div class="kpi-sub">Compañía completa</div>
        </div>
        <div class="kpi-card" style="--kpi-color:<?= $margenT < 0 ? '#f43f5e' : '#22c55e' ?>">
            <div class="kpi-label">Margen total</div>
            <div class="kpi-value"><?= $e($money($margenT, 'EUR', 0)) ?></div>
            <div class="kpi-sub">Ganancia (precio − coste)</div>
        </div>
        <div class="kpi-card" style="--kpi-color:#f59e0b">
            <div class="kpi-label">Margen %</div>
            <div class="kpi-value"><?= $e($fmtPct($pctT)) ?></div>
            <div class="kpi-sub">Ponderado</div>
        </div>
    </div>

    <div class="chart-card mb-3">
        <div class="chart-title" style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
            <span>Margen por periodo</span>
            <form method="GET" action="<?= $e($url('/dashboard')) ?>#margenes" style="display:flex;gap:6px;align-items:center">
                <input type="hidden" name="anio" value="<?= (int) $f_anio ?>">
                <?php if ($f_comercial): ?><input type="hidden" name="comercial" value="<?= (int) $f_comercial ?>"><?php endif; ?>
                <?php if ($f_dep !== ''): ?><input type="hidden" name="dep" value="<?= $e($f_dep) ?>"><?php endif; ?>
                <?php foreach ($periodos as $clave => $etiqueta): ?>
                <button type="submit" name="agrupar" value="<?= $e($clave) ?>" class="view-btn <?= $f_agrupar === $clave ? 'active' : '' ?>"><?= $e($etiqueta) ?></button>
                <?php endforeach; ?>
            </form>
        </div>
        <?php if ($m['porPeriodo'] !== []): ?>
        <div style="height:260px"><canvas id="chartMargenPeriodo"></canvas></div>
        <?php else: ?>
        <p class="cell-dim" style="font-size:13px">Sin oportunidades con coste en el periodo.</p>
        <?php endif; ?>
    </div>

    <div class="row g-3">
        <div class="col-lg-6"><?php $tabla('Por vendedor (comercial)', 'Vendedor', $m['porVendedor'], 'Sin datos.'); ?></div>
        <div class="col-lg-6"><?php $tabla('Por departamento', 'Departamento', $m['porDepartamento'], 'Sin datos.'); ?></div>
        <div class="col-lg-6"><?php $tabla('Por periodo', $periodos[$f_agrupar], $m['porPeriodo'], 'Sin datos.'); ?></div>
        <div class="col-lg-6"><?php $tabla('Por pedido de venta', 'Pedido', $m['porPedido'], 'Ninguna oportunidad con coste tiene pedido de venta.'); ?></div>
    </div>

    <div class="chart-card mb-3">
        <div class="chart-title">Por oportunidad (las 15 de mayor margen)</div>
        <?php if ($m['porOportunidad'] === []): ?>
        <p class="cell-dim" style="font-size:13px">Sin oportunidades con coste.</p>
        <?php else: ?>
        <div class="table-responsive"><table class="rank-table">
            <thead><tr><th>Oferta</th><th>Cliente</th><th style="text-align:right">Precio</th><th style="text-align:right">Coste</th>
                <th style="text-align:right">Margen (EUR)</th><th style="text-align:right">Margen %</th></tr></thead>
            <tbody>
            <?php foreach ($m['porOportunidad'] as $r):
                $pctR = Margen::pctPonderado((float) $r['coste'], (float) $r['precio']); ?>
            <tr>
                <td><a href="<?= $e($url('/oportunidades/' . (int) $r['id'])) ?>" class="cell-id"><?= $e($r['nro_oferta']) ?></a>
                    <div class="cell-dim" style="font-size:11.5px"><?= $e(mb_strimwidth((string) ($r['referencia'] ?? ''), 0, 40, '…')) ?></div></td>
                <td class="cell-dim"><?= $e($r['cliente'] ?? '—') ?></td>
                <td style="text-align:right"><?= $e($money($r['precio_orig'], $r['moneda'])) ?></td>
                <td style="text-align:right" class="cell-dim"><?= $e($money($r['coste_orig'], $r['moneda'])) ?></td>
                <td style="text-align:right;font-weight:700;color:<?= (float) $r['margen'] < 0 ? 'var(--red)' : 'var(--green)' ?>"><?= $e($money($r['margen'], 'EUR', 0)) ?></td>
                <td style="text-align:right"><?= $e($fmtPct($pctR)) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div>
    <p class="cell-dim" style="font-size:11.5px">Tipos de cambio: Banco Central Europeo y <a href="https://www.exchangerate-api.com" rel="noopener noreferrer" target="_blank">ExchangeRate-API</a>; se congela el del día en que se registra cada oportunidad.</p>
</div>

<?= $json('dashboard-margenes', [
    'labels' => array_column($m['porPeriodo'], 'etiqueta'),
    'precio' => array_map(static fn ($v) => round((float) $v, 2), array_column($m['porPeriodo'], 'precio')),
    'coste' => array_map(static fn ($v) => round((float) $v, 2), array_column($m['porPeriodo'], 'coste')),
    'margen' => array_map(static fn ($v) => round((float) $v, 2), array_column($m['porPeriodo'], 'margen')),
]) ?>
