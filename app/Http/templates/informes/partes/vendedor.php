<?php
defined('APP_ENTRY') || exit;
/**
 * Informe 1 — hoja individual de un comercial (A4 vertical), comparada con el año anterior.
 *
 * @var callable $e
 * @var callable $money
 * @var callable $fmtPct
 * @var bool $verCostes
 * @var list<string> $meses
 * @var array{vendedor: array<string, mixed>, kpi: array<string, mixed>, anterior: array<string, mixed>, mensual: array<int, array<string, float>>, top: list<array<string, mixed>>, abiertas: list<array<string, mixed>>} $hoja
 */
use App\Http\GraficoSvg;

$eur = static fn (float $v): string => $money($v, null, 0);
[$k, $a] = [$hoja['kpi'], $hoja['anterior']];
$variacion = static function (?float $actual, ?float $previo): string {
    if ($actual === null || $previo === null || $previo == 0.0) {
        return '';
    }
    $d = ($actual - $previo) / abs($previo) * 100;
    return ($d >= 0 ? '▲ +' : '▼ ') . number_format($d, 0, ',', '.') . ' %';
};
$kpis = [
    ['Ofertas', (string) $k['ofertas'], (string) $a['ofertas'], $variacion((float) $k['ofertas'], (float) $a['ofertas'])],
    ['Ofertado', $eur($k['ofertado']), $eur($a['ofertado']), $variacion($k['ofertado'], $a['ofertado'])],
    ['Ganado', $eur($k['ganado']), $eur($a['ganado']), $variacion($k['ganado'], $a['ganado'])],
    ['Tasa de éxito', $fmtPct($k['tasa']), $fmtPct($a['tasa']), ''],
    ['Ticket medio', $k['ticket'] === null ? '—' : $eur($k['ticket']), $a['ticket'] === null ? '—' : $eur($a['ticket']), $variacion($k['ticket'], $a['ticket'])],
];
if ($verCostes) {
    $kpis[] = ['Beneficio bruto', $eur($k['beneficio']), $eur($a['beneficio']), $variacion($k['beneficio'], $a['beneficio'])];
}
?>
<div class="kpis kpis-comparados">
    <?php foreach ($kpis as [$titulo, $valor, $previo, $var]): ?>
    <div class="kpi">
        <span><?= $e($titulo) ?></span>
        <strong><?= $e($valor) ?></strong>
        <small>Año anterior: <?= $e($previo) ?> <?php if ($var !== ''): ?><b class="<?= str_starts_with($var, '▲') ? 'sube' : 'baja' ?>"><?= $e($var) ?></b><?php endif; ?></small>
    </div>
    <?php endforeach; ?>
</div>

<h2>Ofertado y ganado por mes</h2>
<?= GraficoSvg::barras($meses, [
    'Ofertado' => array_values(array_column($hoja['mensual'], 'ofertado')),
    'Ganado' => array_values(array_column($hoja['mensual'], 'ganado')),
]) ?>

<h2>Principales oportunidades ganadas</h2>
<?php if ($hoja['top'] === []): ?>
<p class="vacio">Sin oportunidades ganadas en el periodo.</p>
<?php else: ?>
<table class="tabla">
    <thead><tr><th>Nº oferta</th><th>Cliente</th><th>Referencia</th><th>Emisión</th><th class="num">Importe</th></tr></thead>
    <tbody>
        <?php foreach ($hoja['top'] as $o): ?>
        <tr>
            <td><?= $e($o['nro_oferta']) ?></td><td><?= $e($o['cliente'] ?? '—') ?></td><td class="recorta"><?= $e($o['referencia'] ?? '') ?></td>
            <td><?= $e($o['fecha_emision'] ? date('d/m/Y', strtotime((string) $o['fecha_emision'])) : '—') ?></td>
            <td class="num"><?= $e($eur((float) $o['importe'])) ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<h2>Oportunidades abiertas (mayor importe)</h2>
<?php if ($hoja['abiertas'] === []): ?>
<p class="vacio">Sin oportunidades abiertas.</p>
<?php else: ?>
<table class="tabla">
    <thead><tr><th>Nº oferta</th><th>Cliente</th><th>Etapa</th><th>Vence</th><th class="num">Ofertado</th></tr></thead>
    <tbody>
        <?php foreach ($hoja['abiertas'] as $o):
            $vencida = $o['fecha_vencimiento'] !== null && $o['fecha_vencimiento'] < date('Y-m-d'); ?>
        <tr>
            <td><?= $e($o['nro_oferta']) ?></td><td><?= $e($o['cliente'] ?? '—') ?></td><td><?= $e($o['etapa'] ?? '—') ?></td>
            <td class="<?= $vencida ? 'negativo' : '' ?>"><?= $e($o['fecha_vencimiento'] ? date('d/m/Y', strtotime((string) $o['fecha_vencimiento'])) : '—') ?><?= $vencida ? ' (vencida)' : '' ?></td>
            <td class="num"><?= $e($eur((float) $o['importe'])) ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
