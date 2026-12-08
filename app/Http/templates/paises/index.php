<?php
defined('APP_ENTRY') || exit;
/**
 * @var callable $e
 * @var callable $url
 * @var string $csrfField
 * @var list<array<string, mixed>> $paises
 * @var string $buscar
 * @var string $ok
 * @var string $err
 * @var int $nuevos
 * @var int $faltan
 * @var string $csrfField
 */
$flagColors = ['#4f8eff', '#22c55e', '#f59e0b', '#06b6d4', '#a855f7', '#f43f5e'];
?>
<div class="page-header">
    <div><h1 class="page-title">Países</h1><p class="page-subtitle"><?= count($paises) ?> países registrados</p></div>
    <?php if ($faltan > 0): ?>
    <form method="post" action="<?= $e($url('/paises/cargar-todos')) ?>">
        <?= $csrfField ?>
        <button type="submit" class="btn-ghost" title="Añade los <?= $faltan ?> países de ISO 3166-1 que aún no están; no cambia los existentes">
            <i class="bi bi-globe2"></i> Cargar todos los países del mundo (faltan <?= $faltan ?>)</button>
    </form>
    <?php endif; ?>
</div>

<?php if ($ok !== ''): ?>
<div class="msg msg-ok">
    <i class="bi bi-check-circle-fill me-2"></i>
    <?= match ($ok) {
        'created' => 'País creado.',
        'deleted' => 'País eliminado.',
        'world' => $nuevos > 0 ? "Añadidos {$nuevos} países." : 'Ya estaban todos los países.',
        default => 'País actualizado.',
    } ?>
</div>
<?php endif; ?>
<?php if ($err === 'in_use'): ?>
<div class="msg msg-err">
    <i class="bi bi-exclamation-circle-fill me-2"></i>No se puede eliminar: el país está en uso por clientes, proveedores u oportunidades.
</div>
<?php endif; ?>

<div class="filter-bar">
    <form method="GET" action="<?= $e($url('/paises')) ?>"><div class="filter-row">
        <div class="filter-group filter-search">
            <label><i class="bi bi-search"></i> Buscar</label>
            <input class="filter-input" type="text" name="buscar" placeholder="Nombre o código…" value="<?= $e($buscar) ?>">
        </div>
        <button type="submit" class="btn-filter"><i class="bi bi-funnel"></i> Filtrar</button>
        <a href="<?= $e($url('/paises')) ?>" class="btn-clear"><i class="bi bi-x-lg"></i></a>
    </div></form>
</div>

<div class="table-wrap"><div class="table-card">
<table class="crm-table" id="tblPaises">
    <thead>
        <tr>
            <th class="sortable" data-action="sort" data-args='["tblPaises",0]'>País <i class="bi bi-chevron-expand"></i></th>
            <th>Código</th>
            <th style="text-align:right">Clientes</th>
            <th style="text-align:right">Proveedores</th>
            <th style="text-align:right">Oportunidades</th>
            <th></th>
        </tr>
    </thead>
    <tbody>
    <?php if ($paises === []): ?>
    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-globe2"></i><p>No hay países registrados.</p></div></td></tr>
    <?php endif; ?>
    <?php foreach ($paises as $p):
        $col = $flagColors[ord($p['nombre'][0] ?? 'A') % count($flagColors)];
        $inUse = $p['total_clientes'] > 0 || $p['total_proveedores'] > 0 || $p['total_ops'] > 0;
    ?>
    <tr>
        <td>
            <div style="display:flex;align-items:center;gap:10px">
                <span class="avatar" style="background:<?= $e($col) ?>22;color:<?= $e($col) ?>;font-size:13px;font-weight:800"><?= $e($p['codigo']) ?></span>
                <span style="font-weight:600"><?= $e($p['nombre']) ?></span>
            </div>
        </td>
        <td><span style="font-size:12px;font-weight:700;letter-spacing:.06em;color:var(--text-dim);background:rgba(255,255,255,.05);padding:2px 8px;border-radius:5px"><?= $e($p['codigo']) ?></span></td>
        <td style="text-align:right">
            <?php if ($p['total_clientes'] > 0): ?>
            <a href="<?= $e($url('/clientes')) ?>?pais=<?= (int) $p['id'] ?>" style="color:var(--accent);font-weight:700;font-size:13px;text-decoration:none"><?= (int) $p['total_clientes'] ?></a>
            <?php else: ?><span class="cell-dim">0</span><?php endif; ?>
        </td>
        <td style="text-align:right">
            <?php if ($p['total_proveedores'] > 0): ?>
            <a href="<?= $e($url('/proveedores')) ?>?pais=<?= (int) $p['id'] ?>" style="color:var(--accent);font-weight:700;font-size:13px;text-decoration:none"><?= (int) $p['total_proveedores'] ?></a>
            <?php else: ?><span class="cell-dim">0</span><?php endif; ?>
        </td>
        <td style="text-align:right;font-weight:700;color:<?= $p['total_ops'] > 0 ? 'var(--text)' : 'var(--text-muted)' ?>"><?= (int) $p['total_ops'] ?></td>
        <td>
            <div class="row-actions">
                <a href="#" class="btn-row" title="Editar" data-action="pais-editar" data-args="<?= $e(json_encode([$p])) ?>"><i class="bi bi-pencil"></i></a>
                <?php if (!$inUse): ?>
                <button type="button" class="btn-row danger" title="Eliminar" data-action="delete"
                        data-url="<?= $e($url('/paises/' . (int) $p['id'] . '/eliminar')) ?>" data-name="<?= $e($p['nombre']) ?>"><i class="bi bi-trash"></i></button>
                <?php else: ?>
                <button type="button" class="btn-row" style="opacity:.3;cursor:not-allowed" title="En uso, no se puede eliminar" disabled><i class="bi bi-lock"></i></button>
                <?php endif; ?>
            </div>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div></div>

<!-- Modal crear/editar país -->
<div class="modal fade modal-crm" id="modalPais" tabindex="-1">
    <div class="modal-dialog modal-sm"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title"><i class="bi bi-globe2" style="color:var(--accent);margin-right:8px"></i><span id="modPaisTitle">Nuevo País</span></h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <form method="POST" action="<?= $e($url('/paises/guardar')) ?>">
            <?= $csrfField ?>
            <input type="hidden" name="id" id="pais_id">
            <div class="modal-body"><div class="row g-3">
                <div class="col-12">
                    <label class="form-label-crm" for="pais_nombre">Nombre del país *</label>
                    <input type="text" class="form-ctrl" name="nombre" id="pais_nombre" required maxlength="100" placeholder="Ej: Argentina">
                </div>
                <div class="col-12">
                    <label class="form-label-crm" for="pais_codigo">Código ISO (2 letras) *</label>
                    <input type="text" class="form-ctrl" name="codigo" id="pais_codigo" required maxlength="2" pattern="[A-Za-z]{2}" placeholder="Ej: AR" style="text-transform:uppercase" data-uppercase>
                </div>
            </div></div>
            <div class="modal-footer">
                <button type="button" class="btn-ghost" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn-primary-crm"><i class="bi bi-check-lg"></i> Guardar</button>
            </div>
        </form>
    </div></div>
</div>

<?php require __DIR__ . '/../partials/confirm-delete.php'; ?>
