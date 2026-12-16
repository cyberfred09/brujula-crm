<?php
defined('APP_ENTRY') || exit;
/**
 * Ficha imprimible de una oportunidad (A4 vertical): datos, importes, documentos, tiempos e historial.
 *
 * @var callable $e
 * @var callable $money
 * @var callable $fmtPct
 * @var bool $verCostes
 * @var array<string, mixed> $o
 * @var array<string, mixed>|null $mg
 * @var list<array<string, mixed>> $logs
 * @var list<array<string, mixed>> $tiempos
 * @var list<array<string, mixed>> $comentarios más reciente primero
 */
use App\Domain\Crm\Margen;
use App\Http\InformeVista;

$mon = (string) $o['moneda'];
$imp = static fn (mixed $v): string => $v === null || $v === '' ? '—' : $money($v, $mon);
$campo = static fn (string $etiqueta, mixed $valor): array => [$etiqueta, $valor === null || $valor === '' ? '—' : (string) $valor];
$datos = [
    $campo('Cliente', $o['cliente'] ?? null), $campo('País (del comercial)', $o['pais'] ?? null),
    $campo('Referencia', $o['referencia'] ?? null), $campo('Departamento', $o['departamento'] ?? null),
    $campo('Emisión', InformeVista::fecha($o['fecha_emision'] ?? null)), $campo('Vencimiento', InformeVista::fecha($o['fecha_vencimiento'] ?? null)),
    $campo('Estado', $o['status_oferta'] ?? null), $campo('Etapa', $o['estado_proceso'] ?? null),
    $campo('Comercial', $o['comercial'] ?? null), $campo('Oferta preparada por', $o['quien_oferta'] ?? null),
    $campo('Proveedor', $o['proveedor'] ?? null), $campo('Centro de coste', $o['centro_coste'] ?? null),
];
$documentos = array_filter([
    'Pedido de venta' => $o['pedido_venta'] ?? null, 'Pedido de compra' => $o['pedido_compra'] ?? null,
    'Albarán de compra' => $o['albaran_compra'] ?? null, 'Albarán de venta' => $o['albaran_venta'] ?? null,
    'Factura de venta' => $o['factura_venta'] ?? null,
], static fn ($v): bool => $v !== null && $v !== '');
$maxLogs = 18;
$logsVisibles = array_slice($logs, -$maxLogs);
?>
<table class="tabla tabla-ficha">
    <tbody>
        <?php foreach (array_chunk($datos, 2) as $par): ?>
        <tr>
            <?php foreach ($par as [$et, $val]): ?>
            <th><?= $e($et) ?></th><td><?= $e($val) ?></td>
            <?php endforeach; ?>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<h2>Importes (<?= $e($mon) ?>)</h2>
<div class="kpis">
    <div class="kpi"><span>Ofertado</span><strong><?= $e($imp($o['monto_ofertado'] ?? null)) ?></strong></div>
    <div class="kpi"><span>Aprobado</span><strong><?= $e($imp($o['monto_aprobado'] ?? null)) ?></strong></div>
    <div class="kpi"><span>Rechazado</span><strong><?= $e($imp($o['monto_rechazado'] ?? null)) ?></strong></div>
    <?php if ($verCostes && $mg !== null): ?>
    <div class="kpi"><span>Coste</span><strong><?= $e($imp($mg['coste'])) ?></strong></div>
    <div class="kpi kpi-destacado"><span>Margen</span><strong class="<?= ($mg['margen'] ?? 0) < 0 ? 'negativo' : '' ?>"><?= $e($imp($mg['margen'])) ?></strong><small><?= $e($fmtPct($mg['pct'])) ?></small></div>
    <?php endif; ?>
</div>
<?php if ($mon !== 'EUR'): ?>
<p class="nota">
    <?php if (($o['tasa_eur'] ?? null) !== null): ?>
    Tipo de cambio guardado: 1 € = <?= $e(number_format((float) $o['tasa_eur'], 4, ',', '.')) ?> <?= $e($mon) ?><?= ($o['tasa_fecha'] ?? null) ? ' (' . $e(InformeVista::fecha($o['tasa_fecha'])) . ')' : '' ?><?php
    $precio = Margen::precio($o);
    if ($precio !== null): ?> · Equivale a <?= $e($money(Margen::aEur($precio, $mon, $o['tasa_eur']), 'EUR')) ?><?php endif; ?>.
    <?php else: ?>Sin tipo de cambio guardado: no suma en los totales en EUR.<?php endif; ?>
</p>
<?php endif; ?>

<?php if ($documentos !== []): ?>
<h2>Documentos</h2>
<p class="lista-compacta"><?= implode(' · ', array_map(static fn (string $k, string $v): string => $e($k) . ': <strong>' . $e($v) . '</strong>', array_keys($documentos), $documentos)) ?></p>
<?php endif; ?>

<?php if (trim((string) ($o['observacion'] ?? '')) !== ''): ?>
<h2>Observaciones</h2>
<p class="observacion"><?= nl2br($e($o['observacion'])) ?></p>
<?php endif; ?>

<?php if ($tiempos !== []): ?>
<h2>Tiempo en cada etapa</h2>
<p class="lista-compacta"><?= implode(' → ', array_map(static fn (array $t): string => $e($t['etapa'] ?? '—') . ' <strong>' . $e(number_format((float) $t['dias'], 1, ',', '.')) . ' d</strong>' . (!empty($t['actual']) ? ' <span class="gris">(actual)</span>' : ''), $tiempos)) ?></p>
<?php endif; ?>

<?php $maxCom = 12; ?>
<h2>Comentarios<?= count($comentarios) > $maxCom ? ' (últimos ' . $e($maxCom) . ' de ' . $e(count($comentarios)) . ')' : '' ?></h2>
<?php if ($comentarios === []): ?>
<p class="vacio">Sin comentarios.</p>
<?php else: ?>
<table class="tabla">
    <thead><tr><th>Fecha</th><th>Usuario</th><th>Comentario</th></tr></thead>
    <tbody>
        <?php foreach (array_slice($comentarios, 0, $maxCom) as $c): ?>
        <tr>
            <td class="sin-salto"><?= $e(date('d/m/Y H:i', (int) strtotime((string) $c['created_at']))) ?></td>
            <td><?= $e($c['usuario']) ?></td>
            <td><?= nl2br($e($c['texto'])) ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<h2>Historial<?= count($logs) > $maxLogs ? ' (últimos ' . $e($maxLogs) . ' de ' . $e(count($logs)) . ')' : '' ?></h2>
<?php if ($logs === []): ?>
<p class="vacio">Sin cambios registrados.</p>
<?php else: ?>
<table class="tabla">
    <thead><tr><th>Fecha</th><th>Usuario</th><th>Cambio</th></tr></thead>
    <tbody>
        <?php foreach ($logsVisibles as $l):
            $texto = $l['descripcion_cambio'] ?? null;
            if ($texto === null || $texto === '') {
                $texto = match ((string) $l['tipo_evento']) {
                    'CREACION' => 'Creada' . (!empty($l['proceso_nombre']) ? ' en ' . $l['proceso_nombre'] : ''),
                    'CAMBIO_PROCESO' => 'Etapa: ' . ($l['proceso_nombre'] ?? '—'),
                    default => str_replace('_', ' ', ucfirst(strtolower((string) $l['tipo_evento']))) . (!empty($l['campo']) ? ': ' . $l['campo'] : ''),
                };
            } ?>
        <tr>
            <td class="sin-salto"><?= $e(date('d/m/Y H:i', (int) strtotime((string) $l['created_at']))) ?></td>
            <td><?= $e($l['usuario'] ?? '—') ?></td>
            <td><?= $e($texto) ?><?= !empty($l['nota']) ? ' <span class="gris">— ' . $e($l['nota']) . '</span>' : '' ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
