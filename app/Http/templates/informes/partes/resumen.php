<?php
defined('APP_ENTRY') || exit;
/**
 * Informe 5 — resumen ejecutivo (una hoja para dirección).
 *
 * @var callable $e
 * @var callable $money
 * @var callable $fmtPct
 * @var bool $verCostes
 * @var list<string> $meses
 * @var string $periodo
 * @var array<string, mixed> $kpi
 * @var array<string, mixed> $anterior
 * @var array<int, array{ofertado: float, ganado: float}> $mensual
 * @var array<int, array{ofertado: float, ganado: float}> $mensualAnterior
 * @var array{n: int, importe: float, vencidas: int} $abiertas
 * @var list<array<string, mixed>> $topClientes
 * @var list<array<string, mixed>> $topVendedores
 */
use App\Http\GraficoSvg;
use App\Http\InformeVista;

$eur = static fn (float $v): string => $money($v, null, 0);
[$k, $a] = [$kpi, $anterior];
$kpis = [
    ['Ofertas', (string) $k['ofertas'], (string) $a['ofertas'], InformeVista::variacion((float) $k['ofertas'], (float) $a['ofertas'])],
    ['Ofertado', $eur($k['ofertado']), $eur($a['ofertado']), InformeVista::variacion($k['ofertado'], $a['ofertado'])],
    ['Ganado', $eur($k['ganado']), $eur($a['ganado']), InformeVista::variacion($k['ganado'], $a['ganado'])],
    ['Tasa de éxito', $fmtPct($k['tasa']), $fmtPct($a['tasa']), ''],
    ['Ticket medio', $k['ticket'] === null ? '—' : $eur($k['ticket']), $a['ticket'] === null ? '—' : $eur($a['ticket']), InformeVista::variacion($k['ticket'], $a['ticket'])],
];
if ($verCostes) {
    $kpis[] = ['Beneficio bruto', $eur($k['beneficio']), $eur($a['beneficio']), InformeVista::variacion($k['beneficio'], $a['beneficio'])];
    $kpis[] = ['Margen', $fmtPct($k['margen_pct']), $fmtPct($a['margen_pct']), ''];
}
$tabla = static function (string $titulo, array $filas) use ($e, $eur): void { ?>
<table class="tabla">
    <thead><tr><th><?= $e($titulo) ?></th><th class="num">Ofertas</th><th class="num">Ganado</th></tr></thead>
    <tbody>
        <?php foreach ($filas as $r): ?>
        <tr><td class="recorta"><?= $e($r['nombre']) ?></td><td class="num"><?= $e($r['ofertas']) ?></td><td class="num"><?= $e($eur((float) $r['ganado'])) ?></td></tr>
        <?php endforeach; ?>
        <?php if ($filas === []): ?><tr><td colspan="3" class="vacio">Sin datos</td></tr><?php endif; ?>
    </tbody>
</table>
<?php };
?>
<div class="kpis kpis-comparados">
    <?php foreach ($kpis as [$titulo, $valor, $previo, $var]): ?>
    <div class="kpi">
        <span><?= $e($titulo) ?></span>
        <strong><?= $e($valor) ?></strong>
        <small><?= $e((int) $periodo - 1) ?>: <?= $e($previo) ?> <?php if ($var !== ''): ?><b class="<?= str_starts_with($var, '▲') ? 'sube' : 'baja' ?>"><?= $e($var) ?></b><?php endif; ?></small>
    </div>
    <?php endforeach; ?>
    <div class="kpi kpi-destacado">
        <span>Cartera abierta hoy</span>
        <strong><?= $e($eur($abiertas['importe'])) ?></strong>
        <small><?= $e($abiertas['n']) ?> oportunidades<?php if ($abiertas['vencidas'] > 0): ?> · <b class="baja"><?= $e($abiertas['vencidas']) ?> vencidas</b><?php endif; ?></small>
    </div>
</div>

<h2>Ganado por mes: <?= $e($periodo) ?> frente a <?= $e((int) $periodo - 1) ?></h2>
<?= GraficoSvg::barras($meses, [
    (string) $periodo => array_values(array_column($mensual, 'ganado')),
    (string) ((int) $periodo - 1) => array_values(array_column($mensualAnterior, 'ganado')),
], 680, 200) ?>

<h2>Ofertado por mes en <?= $e($periodo) ?></h2>
<?= GraficoSvg::barras($meses, ['Ofertado' => array_values(array_column($mensual, 'ofertado'))], 680, 150) ?>

<div class="dos-columnas">
    <div><h2>Principales clientes</h2><?php $tabla('Cliente', $topClientes); ?></div>
    <div><h2>Principales comerciales</h2><?php $tabla('Comercial', $topVendedores); ?></div>
</div>
<p class="nota">Ganado = importe aprobado (o el ofertado si no consta) de las oportunidades aceptadas. Cartera abierta = oportunidades en curso que no están en una etapa final, de cualquier año.</p>
