<?php
defined('APP_ENTRY') || exit;
/** Convertida de departamentos.php (v0). Revisada a mano. */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Departamentos</h1>
        <p class="page-subtitle"><?= $e(count($departamentos)) ?> departamentos</p>
    </div>
</div>

<?php if ($ok): ?>
<div style="margin:0 24px 12px;padding:10px 16px;background:rgba(34,197,94,.1);border:1px solid rgba(34,197,94,.3);border-radius:8px;font-size:13px;color:#22c55e;">
    <i class="bi bi-check-circle-fill me-2"></i>
    <?= $e($ok==='created' ? 'Departamento creado.' : ($ok==='deleted' ? 'Departamento eliminado.' : 'Departamento actualizado.')) ?>
</div>
<?php endif; ?>
<?php if ($err === 'in_use'): ?>
<div style="margin:0 24px 12px;padding:10px 16px;background:rgba(244,63,94,.1);border:1px solid rgba(244,63,94,.3);border-radius:8px;font-size:13px;color:var(--red);">
    <i class="bi bi-exclamation-circle-fill me-2"></i>No se puede eliminar: el departamento está asignado a vendedores u oportunidades.
</div>
<?php endif; ?>
<?php if ($err === 'dup_id'): ?>
<div style="margin:0 24px 12px;padding:10px 16px;background:rgba(244,63,94,.1);border:1px solid rgba(244,63,94,.3);border-radius:8px;font-size:13px;color:var(--red);">
    <i class="bi bi-exclamation-circle-fill me-2"></i>Ya existe un departamento con ese código.
</div>
<?php endif; ?>

<div class="filter-bar">
    <form method="GET"><div class="filter-row">
        <div class="filter-group filter-search">
            <label><i class="bi bi-search"></i> Buscar</label>
            <input class="filter-input" type="text" name="buscar"
                   placeholder="Código o nombre…"
                   value="<?= $e($f_buscar) ?>">
        </div>
        <button type="submit" class="btn-filter"><i class="bi bi-funnel"></i> Filtrar</button>
        <a href="<?= $e($url('/departamentos')) ?>" class="btn-clear"><i class="bi bi-x-lg"></i></a>
    </div></form>
</div>

<div class="table-wrap"><div class="table-card">
<table class="crm-table" id="tblDep">
    <thead>
        <tr>
            <th class="sortable" data-action="sort" data-args='["tblDep",0]'>Departamento <i class="bi bi-chevron-expand"></i></th>
            <th>Código</th>
            <th style="text-align:right">Miembros del equipo</th>
            <th style="text-align:right">Oportunidades</th>
            <th></th>
        </tr>
    </thead>
    <tbody>
    <?php if (empty($departamentos)): ?>
    <tr><td colspan="5"><div class="empty-state"><i class="bi bi-diagram-3"></i><p>No hay departamentos.</p></div></td></tr>
    <?php endif; ?>
    <?php
    $colors = ['#4f8eff','#22c55e','#f59e0b','#06b6d4','#a855f7','#f43f5e'];
    foreach ($departamentos as $dep):
        $ci  = ord($dep['nombre'][0] ?? 'A') % count($colors);
        $col = $colors[$ci];
        $inUse = $dep['total_vendedores'] > 0 || $dep['total_ops'] > 0;
    ?>
    <tr>
        <td>
            <div style="display:flex;align-items:center;gap:10px">
                <span class="avatar" style="background:<?= $e($col) ?>22;color:<?= $e($col) ?>;border-radius:8px;font-size:11px;font-weight:800;letter-spacing:.02em">
                    <?= $e(mb_substr($dep['id'], 0, 3)) ?>
                </span>
                <button data-action="ficha-open" data-args="<?= $e(json_encode(['ficha-dep-' . $dep['id']])) ?>"
                    style="background:none;border:none;padding:0;font-weight:600;font-size:13.5px;color:var(--text);cursor:pointer;text-align:left;font-family:inherit;text-decoration:underline;text-underline-offset:3px;text-decoration-color:rgba(79,142,255,.4)">
                    <?= $e($dep['nombre']) ?>
                </button>
            </div>
        </td>
        <td>
            <span style="font-size:12px;font-weight:800;letter-spacing:.07em;color:var(--text-dim);background:rgba(255,255,255,.05);padding:3px 9px;border-radius:5px">
                <?= $e($dep['id']) ?>
            </span>
        </td>
        <td style="text-align:right">
            <?php if ($dep['total_vendedores'] > 0): ?>
            <a href="<?= $e($url('/equipo')) ?>?dep=<?= $e(urlencode($dep['id'])) ?>"
               style="color:var(--accent);font-weight:700;font-size:13px;text-decoration:none">
                <?= $e($dep['total_vendedores']) ?> <i class="bi bi-arrow-right" style="font-size:10px"></i>
            </a>
            <?php else: ?><span class="cell-dim">0</span><?php endif; ?>
        </td>
        <td style="text-align:right;font-weight:700;color:<?= $e($dep['total_ops']>0?'var(--text)':'var(--text-muted)') ?>">
            <?= $e($dep['total_ops'] ?: 0) ?>
        </td>
        <td>
            <div class="row-actions">
                <button class="btn-row" data-action="ficha-open" data-args="<?= $e(json_encode(['ficha-dep-' . $dep['id']])) ?>" title="Ver ficha">
                    <i class="bi bi-eye"></i>
                </button>
                <a href="#" class="btn-row" title="Editar"
                   data-action="edit" data-args="<?= $e(json_encode([$dep])) ?>">
                    <i class="bi bi-pencil"></i>
                </a>
                <?php if (!$inUse): ?>
                <button class="btn-row danger"
                        data-action="delete" data-url="<?= $e($url('/departamentos/' . rawurlencode((string) $dep['id']) . '/eliminar')) ?>" data-name="<?= $e($dep['nombre']) ?>">
                    <i class="bi bi-trash"></i>
                </button>
                <?php else: ?>
                <button class="btn-row" style="opacity:.3;cursor:not-allowed" title="En uso" disabled>
                    <i class="bi bi-lock"></i>
                </button>
                <?php endif; ?>
            </div>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div></div>

<!-- Fichas de consulta -->
<?php foreach ($departamentos as $dep):
    $ci  = ord($dep['nombre'][0] ?? 'A') % count($colors);
    $col = $colors[$ci];
?>
<div class="ficha-overlay" id="ficha-dep-<?= $e($dep['id']) ?>">
    <div class="ficha-panel" style="max-width:420px">
        <div class="ficha-header">
            <div style="display:flex;align-items:center;gap:12px">
                <span class="ficha-avatar" style="background:<?= $e($col) ?>22;color:<?= $e($col) ?>;border-radius:10px;font-size:14px;font-weight:800">
                    <?= $e($dep['id']) ?>
                </span>
                <div>
                    <div class="ficha-name"><?= $e($dep['nombre']) ?></div>
                    <div style="font-size:12px;color:var(--text-dim);margin-top:2px">Código: <?= $e($dep['id']) ?></div>
                </div>
            </div>
            <button class="ficha-close" data-action="ficha-close" data-args="<?= $e(json_encode(['ficha-dep-' . $dep['id']])) ?>">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>
        <div class="ficha-body">
            <div class="ficha-section">Actividad</div>
            <div class="ficha-grid">
                <div class="ficha-field">
                    <label>Miembros del equipo</label>
                    <?php if ($dep['total_vendedores'] > 0): ?>
                    <span><a href="<?= $e($url('/equipo')) ?>?dep=<?= $e(urlencode($dep['id'])) ?>"
                             style="color:var(--accent);font-weight:700;text-decoration:none">
                        <?= $e($dep['total_vendedores']) ?> miembro(s) <i class="bi bi-arrow-right" style="font-size:11px"></i>
                    </a></span>
                    <?php else: ?>
                    <span style="color:var(--text-muted)">Sin miembros asignados</span>
                    <?php endif; ?>
                </div>
                <div class="ficha-field">
                    <label>Oportunidades</label>
                    <span style="font-weight:700;color:<?= $e($dep['total_ops']>0?'var(--accent)':'var(--text-muted)') ?>">
                        <?= $e($dep['total_ops'] ?: '0') ?>
                    </span>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!-- Modal crear / editar departamento -->
<div class="modal fade modal-crm" id="modalDep" tabindex="-1">
    <div class="modal-dialog modal-dialog-scrollable" style="max-width:480px">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modDepTitle">
                    <i class="bi bi-diagram-3" style="color:var(--accent);margin-right:8px"></i>Nuevo Departamento
                </h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="formDep" method="POST" action="<?= $e($url('/departamentos/guardar')) ?>"><?= $csrfField ?>
                    <input type="hidden" name="id_original" id="dep_id_original">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label-crm">Código del Departamento *</label>
                            <input type="text" class="form-ctrl" name="id_dep" id="dep_id"
                                   required maxlength="5" placeholder="Ej: EVE, SW, ESE…"
                                   style="text-transform:uppercase;letter-spacing:.06em;font-weight:700">
                            <div style="font-size:11.5px;color:var(--text-muted);margin-top:5px">
                                Máximo 5 caracteres. En nuevos departamentos este código no se puede cambiar después.
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label-crm">Nombre del Departamento *</label>
                            <input type="text" class="form-ctrl" name="departamento" id="dep_nombre"
                                   required placeholder="Ej: Ventas España">
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-ghost" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" form="formDep" class="btn-primary-crm">
                    <i class="bi bi-check-lg"></i> Guardar
                </button>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../partials/confirm-delete.php'; ?>

