<?php
defined('APP_ENTRY') || exit;

use App\Domain\Datos\ResultadoImportacion as R;

/**
 * @var string $entidad
 * @var array<string, mixed> $cfg
 * @var array<string, string> $resumen columna => título
 * @var string $token
 * @var string $fichero
 * @var string $modo
 * @var R $r
 * @var list<array<string, mixed>> $filas
 * @var int $ocultas
 * @var bool $puedeActualizar
 */
$etiquetas = [R::NUEVA => ['Nueva', 'ok'], R::ACTUALIZA => ['Actualiza', 'info'], R::OMITIDA => ['Omitida', 'dim'], R::ERROR => ['Error', 'err']];
$base = '/importar/' . $entidad . '/' . $token;
$conErrores = $r->cuenta(R::ERROR);
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Revisar importación</h1>
        <p class="page-subtitle"><i class="bi bi-file-earmark-spreadsheet"></i> <?= $e($fichero) ?> · nada se ha guardado todavía</p>
    </div>
    <a class="btn-ghost" href="<?= $e($url('/importar/' . $entidad)) ?>"><i class="bi bi-arrow-left"></i> Subir otro fichero</a>
</div>

<?php foreach ($r->errores as $err): ?>
<div class="msg msg-err imp-msg" role="alert"><i class="bi bi-exclamation-triangle me-1"></i><?= $e($err) ?></div>
<?php endforeach; ?>
<?php foreach ($r->avisos as $aviso): ?>
<div class="msg msg-warn imp-msg"><i class="bi bi-info-circle me-1"></i><?= $e($aviso) ?></div>
<?php endforeach; ?>

<?php if ($r->errores === []): ?>
<div class="kpi-grid imp-kpis">
    <div class="kpi-card" style="--kpi-color:#22c55e"><div class="kpi-label">Nuevas</div><div class="kpi-value"><?= $e($r->cuenta(R::NUEVA)) ?></div><div class="kpi-sub">se crearán</div></div>
    <div class="kpi-card" style="--kpi-color:#4f8eff"><div class="kpi-label">Actualizan</div><div class="kpi-value"><?= $e($r->cuenta(R::ACTUALIZA)) ?></div><div class="kpi-sub">ya existen</div></div>
    <div class="kpi-card" style="--kpi-color:#64748b"><div class="kpi-label">Omitidas</div><div class="kpi-value"><?= $e($r->cuenta(R::OMITIDA)) ?></div><div class="kpi-sub">ya existen, no se tocan</div></div>
    <div class="kpi-card" style="--kpi-color:#f43f5e"><div class="kpi-label">Con errores</div><div class="kpi-value"><?= $e($conErrores) ?></div><div class="kpi-sub">hay que corregirlas</div></div>
</div>

<div class="table-card imp-acciones">
    <?php if ($conErrores > 0): ?>
    <p><strong>No se puede importar:</strong> <?= $e($conErrores) ?> <?= $conErrores === 1 ? 'fila tiene' : 'filas tienen' ?> errores.
        Corrígelas en tu hoja y vuelve a subirla, o descarga solo esas filas con el motivo.</p>
    <a class="btn-export" href="<?= $e($url($base . '/errores?modo=' . rawurlencode($modo))) ?>"><i class="bi bi-file-earmark-excel"></i> Descargar filas con errores</a>
    <?php elseif ($r->importable()): ?>
    <form method="POST" action="<?= $e($url($base . '/confirmar')) ?>">
        <?= $csrfField ?>
        <input type="hidden" name="modo" value="<?= $e($modo) ?>">
        <button type="submit" class="btn-primary-crm"><i class="bi bi-cloud-arrow-up"></i>
            Importar <?= $e($r->cuenta(R::NUEVA) + $r->cuenta(R::ACTUALIZA)) ?> <?= $e(mb_strtolower($cfg['titulo'])) ?></button>
    </form>
    <?php else: ?>
    <p>No hay nada que importar: todas las filas ya existen.</p>
    <?php endif; ?>
    <?php if ($puedeActualizar && $r->cuenta(R::OMITIDA) + $r->cuenta(R::ACTUALIZA) > 0): ?>
    <a class="btn-ghost" href="<?= $e($url($base . '?modo=' . ($modo === 'actualizar' ? 'omitir' : 'actualizar'))) ?>">
        <?= $modo === 'actualizar' ? 'Prefiero omitir las que ya existen' : 'Prefiero actualizar las que ya existen' ?></a>
    <?php endif; ?>
</div>

<div class="table-card">
    <table class="crm-table imp-tabla">
        <thead><tr><th>Fila</th><th>Resultado</th><th><?= $e($cfg['identificador']) ?></th><?php foreach ($resumen as $t): ?><th><?= $e($t) ?></th><?php endforeach; ?><th>Detalle</th></tr></thead>
        <tbody>
        <?php foreach ($filas as $f): [$txt, $cls] = $etiquetas[$f['estado']]; ?>
            <tr class="imp-<?= $e($cls) ?>">
                <td><?= $e($f['fila']) ?></td>
                <td><span class="imp-badge imp-badge-<?= $e($cls) ?>"><?= $e($txt) ?></span></td>
                <td><?= $e($f['nro'] ?? '—') ?></td>
                <?php foreach (array_keys($resumen) as $k): ?><td class="imp-ref"><?= $e($f['resumen'][$k] ?? '—') ?></td><?php endforeach; ?>
                <td>
                    <?php foreach ($f['errores'] as $m): ?><div class="imp-e"><?= $e($m) ?></div><?php endforeach; ?>
                    <?php foreach ($f['notas'] as $m): ?><div class="imp-n"><?= $e($m) ?></div><?php endforeach; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php if ($ocultas > 0): ?>
    <p class="imp-nota imp-mas">… y <?= $e(number_format($ocultas, 0, ',', '.')) ?> filas más sin errores.</p>
    <?php endif; ?>
</div>
<?php endif; ?>
