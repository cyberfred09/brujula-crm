<?php
defined('APP_ENTRY') || exit;
/**
 * Informe 2 — beneficio bruto (venta − coste de las ganadas con coste registrado).
 *
 * @var callable $e
 * @var callable $money
 * @var callable $fmtPct
 * @var list<string> $meses
 * @var array{n: int, venta: float, coste: float, beneficio: float} $total
 * @var array<int, array{venta: float, coste: float, beneficio: float}> $mensual
 * @var list<array<string, mixed>> $top
 * @var list<array<string, mixed>> $negativas
 * @var array{n: int, importe: float, lista: list<array<string, mixed>>} $sinCoste
 */
use App\Http\GraficoSvg;

$eur = static fn (float $v): string => $money($v, null, 0);
$margen = $total['venta'] > 0 ? $total['beneficio'] / $total['venta'] : null;
$tabla = static function (array $filas) use ($e, $eur): void { ?>
<table class="tabla">
    <thead><tr><th>Nº oferta</th><th>Cliente</th><th>Referencia</th><th class="num">Venta</th><th class="num">Coste</th><th class="num">Beneficio</th><th class="num">Margen</th></tr></thead>
    <tbody>
        <?php foreach ($filas as $o):
            $venta = (float) $o['venta'];
            $ben = (float) $o['beneficio']; ?>
        <tr>
            <td><?= $e($o['nro_oferta']) ?></td><td class="recorta"><?= $e($o['cliente'] ?? '—') ?></td><td class="recorta"><?= $e($o['referencia'] ?? '') ?></td>
            <td class="num"><?= $e($eur($venta)) ?></td><td class="num"><?= $e($eur((float) $o['coste'])) ?></td>
            <td class="num<?= $ben < 0 ? ' negativo' : '' ?>"><?= $e($eur($ben)) ?></td>
            <td class="num"><?= $venta > 0 ? $e(number_format($ben / $venta * 100, 1, ',', '.') . ' %') : '—' ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php };
?>
<div class="kpis">
    <div class="kpi"><span>Venta (ganadas con coste)</span><strong><?= $e($eur($total['venta'])) ?></strong></div>
    <div class="kpi"><span>Coste</span><strong><?= $e($eur($total['coste'])) ?></strong></div>
    <div class="kpi kpi-destacado"><span>Beneficio bruto</span><strong class="<?= $total['beneficio'] < 0 ? 'negativo' : '' ?>"><?= $e($eur($total['beneficio'])) ?></strong></div>
    <div class="kpi"><span>Margen</span><strong><?= $e($fmtPct($margen)) ?></strong></div>
    <div class="kpi"><span>Oportunidades</span><strong><?= $e($total['n']) ?></strong></div>
</div>
<?php require __DIR__ . '/_aviso_sin_coste.php'; ?>

<?php if ($total['n'] === 0): ?>
<p class="vacio">No hay oportunidades ganadas con coste registrado en este periodo.</p>
<?php else: ?>
<h2>Venta y beneficio por mes</h2>
<?= GraficoSvg::barras($meses, [
    'Venta' => array_values(array_column($mensual, 'venta')),
    'Beneficio' => array_values(array_column($mensual, 'beneficio')),
], 680, 190) ?>

<h2>Las <?= $e(count($top)) ?> de más beneficio</h2>
<?php $tabla($top); ?>

<h2>Con margen negativo</h2>
<?php if ($negativas === []): ?>
<p class="vacio">Ninguna. Todas las oportunidades ganadas tienen beneficio.</p>
<?php else: $tabla($negativas); endif; ?>
<?php endif; ?>
