<?php
defined('APP_ENTRY') || exit;
/**
 * Informe 3 — costes de lo ganado: por mes, proveedor y departamento; peso sobre la venta.
 *
 * @var callable $e
 * @var callable $money
 * @var callable $fmtPct
 * @var list<string> $meses
 * @var array{n: int, coste: float, venta: float} $total
 * @var array<int, array{coste: float, venta: float}> $mensual
 * @var list<array<string, mixed>> $porProveedor
 * @var list<array<string, mixed>> $porDepartamento
 * @var array{n: int, importe: float, lista: list<array<string, mixed>>} $sinCoste
 */
use App\Http\GraficoSvg;

$eur = static fn (float $v): string => $money($v, null, 0);
$tabla = static function (string $titulo, array $filas) use ($e, $eur, $fmtPct, $total): void { ?>
<table class="tabla">
    <thead><tr><th><?= $e($titulo) ?></th><th class="num">Ops.</th><th class="num">Coste</th><th class="num">% del coste</th><th class="num">Coste / venta</th></tr></thead>
    <tbody>
        <?php foreach ($filas as $r): ?>
        <tr<?= isset($r['resto']) ? ' class="fila-resto"' : '' ?>>
            <td class="recorta"><?= $e($r['etiqueta']) ?></td><td class="num"><?= $e($r['n']) ?></td>
            <td class="num"><?= $e($eur((float) $r['coste'])) ?></td>
            <td class="num"><?= $e($fmtPct($total['coste'] > 0 ? $r['coste'] / $total['coste'] : null)) ?></td>
            <td class="num"><?= $e($fmtPct($r['venta'] > 0 ? $r['coste'] / $r['venta'] : null)) ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php };
?>
<div class="kpis">
    <div class="kpi kpi-destacado"><span>Coste total</span><strong><?= $e($eur($total['coste'])) ?></strong></div>
    <div class="kpi"><span>Venta asociada</span><strong><?= $e($eur($total['venta'])) ?></strong></div>
    <div class="kpi"><span>Coste / venta</span><strong><?= $e($fmtPct($total['venta'] > 0 ? $total['coste'] / $total['venta'] : null)) ?></strong></div>
    <div class="kpi"><span>Oportunidades</span><strong><?= $e($total['n']) ?></strong></div>
</div>
<?php require __DIR__ . '/_aviso_sin_coste.php'; ?>

<?php if ($total['n'] === 0): ?>
<p class="vacio">No hay oportunidades ganadas con coste registrado en este periodo.</p>
<?php else: ?>
<h2>Coste y venta por mes</h2>
<?= GraficoSvg::barras($meses, [
    'Coste' => array_values(array_column($mensual, 'coste')),
    'Venta' => array_values(array_column($mensual, 'venta')),
], 680, 180) ?>

<div class="dos-columnas">
    <div>
        <h2>Por proveedor</h2>
        <?php $tabla('Proveedor', $porProveedor); ?>
    </div>
    <div>
        <h2>Por departamento</h2>
        <?php $tabla('Departamento', $porDepartamento); ?>
    </div>
</div>
<p class="nota">Coste de las oportunidades ganadas con coste registrado, en EUR al tipo de cambio guardado en cada una.</p>
<?php endif; ?>
