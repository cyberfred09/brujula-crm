<?php
defined('APP_ENTRY') || exit;
/**
 * Informe 9 — ganadas frente a perdidas, por mes, comercial y departamento (A4 horizontal).
 *
 * @var callable $e
 * @var callable $money
 * @var callable $fmtPct
 * @var list<string> $meses
 * @var array<string, mixed> $total
 * @var array<int, array{ganado: float, perdido: float}> $mensual
 * @var list<array<string, mixed>> $porComercial
 * @var list<array<string, mixed>> $porDepartamento
 */
use App\Http\GraficoSvg;
use App\Http\InformeVista;

$eur = static fn (float $v): string => $money($v, null, 0);
$tabla = static function (string $titulo, array $filas) use ($e, $eur, $fmtPct): void {
    $filas = InformeVista::topConResto($filas, 10, ['ganadas', 'ganado', 'perdidas', 'perdido', 'rechazado']);
    ?>
<table class="tabla">
    <thead><tr><th><?= $e($titulo) ?></th><th class="num">Ganadas</th><th class="num">Ganado</th><th class="num">Perdidas</th><th class="num">Perdido</th><th class="num">Éxito</th><th class="num">Rechazado</th></tr></thead>
    <tbody>
        <?php foreach ($filas as $r):
            $cerradas = $r['ganadas'] + $r['perdidas']; ?>
        <tr<?= isset($r['resto']) ? ' class="fila-resto"' : '' ?>>
            <td class="recorta"><?= $e($r['nombre']) ?></td>
            <td class="num"><?= $e($r['ganadas']) ?></td><td class="num"><?= $e($eur((float) $r['ganado'])) ?></td>
            <td class="num"><?= $e($r['perdidas']) ?></td><td class="num"><?= $e($eur((float) $r['perdido'])) ?></td>
            <td class="num"><?= $e($fmtPct($cerradas > 0 ? $r['ganadas'] / $cerradas : null)) ?></td>
            <td class="num gris"><?= $e($eur((float) $r['rechazado'])) ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php };
?>
<div class="kpis">
    <div class="kpi"><span>Ganadas</span><strong><?= $e($total['ganadas']) ?></strong><small><?= $e($eur($total['ganado'])) ?></small></div>
    <div class="kpi"><span>Perdidas</span><strong><?= $e($total['perdidas']) ?></strong><small><?= $e($eur($total['perdido'])) ?></small></div>
    <div class="kpi kpi-destacado"><span>Éxito sobre cerradas</span><strong><?= $e($fmtPct($total['exito'])) ?></strong></div>
    <div class="kpi"><span>Importe rechazado</span><strong><?= $e($eur($total['rechazado'])) ?></strong></div>
</div>

<?php if ($total['ganadas'] + $total['perdidas'] === 0): ?>
<p class="vacio">No hay oportunidades ganadas ni perdidas en este periodo con los filtros elegidos.</p>
<?php else: ?>
<h2>Ganado y perdido por mes</h2>
<?= GraficoSvg::barras($meses, [
    'Ganado' => array_values(array_column($mensual, 'ganado')),
    'Perdido' => array_values(array_column($mensual, 'perdido')),
], 1000, 170, GraficoSvg::SEGUNDA_ROJA) ?>

<div class="dos-columnas">
    <div><h2>Por comercial</h2><?php $tabla('Comercial', $porComercial); ?></div>
    <div><h2>Por departamento</h2><?php $tabla('Departamento', $porDepartamento); ?></div>
</div>
<?php endif; ?>
<p class="nota">Éxito sobre cerradas = ganadas / (ganadas + perdidas); las que siguen en curso no cuentan. Perdido = importe ofertado de las rechazadas. Rechazado = importe registrado como rechazado en cada oportunidad (también rechazos parciales).</p>
