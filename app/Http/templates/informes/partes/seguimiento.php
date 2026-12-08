<?php
defined('APP_ENTRY') || exit;
/**
 * Informe 7 — seguimiento: ofertas abiertas vencidas y por vencer, a fecha de hoy.
 *
 * @var callable $e
 * @var callable $money
 * @var array{n: int, importe: float, filas: list<array<string, mixed>>} $vencidas
 * @var array{n: int, importe: float, filas: list<array<string, mixed>>} $porVencer
 * @var list<array<string, mixed>> $porComercial
 * @var int $dias
 */
use App\Http\InformeVista;

$eur = static fn (float $v): string => $money($v, null, 0);
$tabla = static function (array $bloque, bool $vencida) use ($e, $eur): void { ?>
<table class="tabla">
    <thead><tr><th>Nº oferta</th><th>Cliente</th><th>Comercial</th><th>Etapa</th><th>Vence</th><th class="num"><?= $vencida ? 'Días vencida' : 'Faltan' ?></th><th class="num">Ofertado</th></tr></thead>
    <tbody>
        <?php foreach ($bloque['filas'] as $o): $d = (int) $o['dias']; ?>
        <tr>
            <td><?= $e($o['nro_oferta']) ?></td><td class="recorta"><?= $e($o['cliente'] ?? '—') ?></td><td class="recorta"><?= $e($o['comercial'] ?? '—') ?></td>
            <td><?= $e($o['etapa'] ?? '—') ?></td><td><?= $e(InformeVista::fecha($o['fecha_vencimiento'])) ?></td>
            <td class="num<?= $vencida ? ' negativo' : '' ?>"><?= $e($vencida ? -$d : $d) ?> d</td>
            <td class="num"><?= $e($eur((float) $o['importe'])) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if ($bloque['n'] > count($bloque['filas'])): ?>
        <tr class="fila-resto"><td colspan="7">… y <?= $e($bloque['n'] - count($bloque['filas'])) ?> más</td></tr>
        <?php endif; ?>
    </tbody>
</table>
<?php };
?>
<div class="kpis">
    <div class="kpi kpi-destacado"><span>Vencidas sin cerrar</span><strong class="<?= $vencidas['n'] > 0 ? 'negativo' : '' ?>"><?= $e($vencidas['n']) ?></strong><small><?= $e($eur($vencidas['importe'])) ?></small></div>
    <div class="kpi"><span>Vencen en <?= $e($dias) ?> días</span><strong><?= $e($porVencer['n']) ?></strong><small><?= $e($eur($porVencer['importe'])) ?></small></div>
</div>

<?php if ($vencidas['n'] === 0 && $porVencer['n'] === 0): ?>
<p class="vacio">Ninguna oferta abierta vencida ni con vencimiento en los próximos <?= $e($dias) ?> días.</p>
<?php else: ?>
<?php if (count($porComercial) > 1): ?>
<h2>Por comercial</h2>
<table class="tabla">
    <thead><tr><th>Comercial</th><th class="num">Vencidas</th><th class="num">Por vencer</th><th class="num">Importe</th></tr></thead>
    <tbody>
        <?php foreach ($porComercial as $r): ?>
        <tr><td><?= $e($r['comercial']) ?></td><td class="num<?= (int) $r['vencidas'] > 0 ? ' negativo' : '' ?>"><?= $e((int) $r['vencidas']) ?></td><td class="num"><?= $e((int) $r['por_vencer']) ?></td><td class="num"><?= $e($eur((float) $r['importe'])) ?></td></tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<h2>Vencidas sin cerrar (las más antiguas primero)</h2>
<?php if ($vencidas['n'] === 0): ?><p class="vacio">Ninguna.</p><?php else: $tabla($vencidas, true); endif; ?>

<h2>Vencen en los próximos <?= $e($dias) ?> días</h2>
<?php if ($porVencer['n'] === 0): ?><p class="vacio">Ninguna.</p><?php else: $tabla($porVencer, false); endif; ?>
<?php endif; ?>
<p class="nota">Ofertas en curso que no están en una etapa final, de cualquier año. Para cerrarlas, cambia su estado o muévelas a la etapa final en el Kanban.</p>
