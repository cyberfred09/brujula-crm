<?php
defined('APP_ENTRY') || exit;
/** Convertida de contactos.php (v0). Revisada a mano. */
?>
<div class="page-header">
    <div><h1 class="page-title">Contactos</h1><p class="page-subtitle"><?= $e(count($contactos)) ?> contactos</p></div>
    <?php if ($can('datos.importar') && $can('contactos.gestionar')): ?>
    <a class="btn-ghost" href="<?= $e($url('/importar/contactos')) ?>" title="Crear o actualizar muchos registros desde una hoja de Excel o CSV">
        <i class="bi bi-file-earmark-arrow-up"></i> Importar desde Excel</a>
    <?php endif; ?>
</div>
<?php if ($ok): ?>
<div class="msg msg-ok">
    <i class="bi bi-check-circle-fill me-2"></i><?= $ok === 'deleted' ? 'Contacto eliminado.' : 'Contacto guardado correctamente.' ?>
</div>
<?php endif; ?>
<?php if ($err === 'in_use'): ?>
<div class="msg msg-err">
    <i class="bi bi-exclamation-circle-fill me-2"></i>No se puede eliminar: el contacto está asignado a clientes o proveedores. Quítalo de ellos primero.
</div>
<?php endif; ?>

<div class="filter-bar">
    <form method="GET"><div class="filter-row">
        <div class="filter-group filter-search">
            <label><i class="bi bi-search"></i> Buscar</label>
            <input class="filter-input" type="text" name="buscar" placeholder="Nombre, email, teléfono…" value="<?= $e($f_buscar) ?>">
        </div>
        <div class="filter-group">
            <label><i class="bi bi-tag"></i> Tipo</label>
            <select class="filter-input" name="tipo">
                <option value="">Todos</option>
                <option value="cliente"   <?= $e($f_tipo==='cliente'?'selected':'') ?>>Clientes</option>
                <option value="proveedor" <?= $e($f_tipo==='proveedor'?'selected':'') ?>>Proveedores</option>
            </select>
        </div>
        <button type="submit" class="btn-filter"><i class="bi bi-funnel"></i> Filtrar</button>
        <a href="<?= $e($url('/contactos')) ?>" class="btn-clear"><i class="bi bi-x-lg"></i></a>
        <?php if ($can('datos.exportar')): ?>
        <button type="submit" class="btn-export" formaction="<?= $e($url('/exportar/contactos')) ?>" title="Descarga la lista con los filtros actuales en un fichero .xlsx">
            <i class="bi bi-file-earmark-excel"></i> Exportar a Excel
        </button>
        <?php endif; ?>
    </div></form>
</div>

<div class="table-wrap">
<div class="table-card">
<table class="crm-table" id="tblCtc">
    <thead>
        <tr>
            <th class="sortable" data-action="sort" data-args='["tblCtc",0]'>Nombre <i class="bi bi-chevron-expand"></i></th>
            <th>Email</th>
            <th>Teléfono</th>
            <th>Tipo</th>
            <th>Vinculado a</th>
            <th></th>
        </tr>
    </thead>
    <tbody>
    <?php if (empty($contactos)): ?>
    <tr><td colspan="6"><div class="empty-state"><i class="bi bi-person-lines-fill"></i><p>No hay contactos.</p></div></td></tr>
    <?php endif; ?>
    <?php
    $colors=['#4f8eff','#22c55e','#f59e0b','#06b6d4','#a855f7','#f43f5e'];
    foreach ($contactos as $ct):
        $ci=ord($ct['nombre'][0]??'A')%count($colors);
        $col=$colors[$ci];
        $vinculos=[];
        if($ct['en_clientes']>0)    $vinculos[]=$ct['en_clientes'].' cliente(s)';
        if($ct['en_proveedores']>0) $vinculos[]=$ct['en_proveedores'].' proveedor(es)';
    ?>
    <tr>
        <td>
            <div style="display:flex;align-items:center;gap:10px">
                <span class="avatar" style="background:<?= $e($col) ?>22;color:<?= $e($col) ?>;border-radius:50%">
                    <?= $e(mb_strtoupper(mb_substr($ct['nombre'],0,2))) ?>
                </span>
                <button data-action="ficha-open" data-args="<?= $e(json_encode(['ficha-ctc-' . $ct['id']])) ?>"
                    style="background:none;border:none;padding:0;font-weight:600;font-size:13.5px;color:var(--text);cursor:pointer;text-align:left;font-family:inherit;text-decoration:underline;text-underline-offset:3px;text-decoration-color:rgba(79,142,255,.4)">
                    <?= $e($ct['nombre']) ?>
                </button>
            </div>
        </td>
        <td><?php if($ct['email']): ?><a href="mailto:<?= $e($ct['email']) ?>" style="color:var(--accent);font-size:12.5px;text-decoration:none"><?= $e($ct['email']) ?></a><?php else: ?><span class="cell-dim">—</span><?php endif; ?></td>
        <td class="cell-dim"><?= $e($ct['telefono']??'—') ?></td>
        <td>
            <div style="display:flex;gap:5px;flex-wrap:wrap">
            <?php if($ct['es_cliente']): ?>
                <span style="background:rgba(79,142,255,.15);color:#4f8eff;padding:2px 9px;border-radius:20px;font-size:11px;font-weight:700">Cliente</span>
            <?php endif; ?>
            <?php if($ct['es_proveedor']): ?>
                <span style="background:rgba(245,158,11,.15);color:#f59e0b;padding:2px 9px;border-radius:20px;font-size:11px;font-weight:700">Proveedor</span>
            <?php endif; ?>
            <?php if(!$ct['es_cliente']&&!$ct['es_proveedor']): ?><span class="cell-dim" style="font-size:12px">—</span><?php endif; ?>
            </div>
        </td>
        <td class="cell-dim" style="font-size:12px"><?= $e($vinculos ? implode(', ',$vinculos) : 'Sin asignar') ?></td>
        <td>
            <div class="row-actions">
                <button class="btn-row" data-action="ficha-open" data-args="<?= $e(json_encode(['ficha-ctc-' . $ct['id']])) ?>" title="Ver ficha"><i class="bi bi-eye"></i></button>
                <?php if ($puedeGestionar): ?>
                <a href="#" class="btn-row" title="Editar" data-action="edit" data-args="<?= $e(json_encode([$ct])) ?>"><i class="bi bi-pencil"></i></a>
                <button class="btn-row danger" data-action="delete" data-url="<?= $e($url('/contactos/' . rawurlencode((string) $ct['id']) . '/eliminar')) ?>" data-name="<?= $e($ct['nombre']) ?>"><i class="bi bi-trash"></i></button>
                <?php endif; ?>
            </div>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
</div>

<?php foreach ($contactos as $ct):
    $ci=ord($ct['nombre'][0]??'A')%count($colors); $col=$colors[$ci];
    $vinculos=[];
    if($ct['en_clientes']>0)    $vinculos[]=$ct['en_clientes'].' cliente(s)';
    if($ct['en_proveedores']>0) $vinculos[]=$ct['en_proveedores'].' proveedor(es)';
?>
<div class="ficha-overlay" id="ficha-ctc-<?= $e($ct['id']) ?>">
    <div class="ficha-panel">
        <div class="ficha-header">
            <div style="display:flex;align-items:center;gap:12px">
                <span class="ficha-avatar" style="background:<?= $e($col) ?>22;color:<?= $e($col) ?>"><?= $e(mb_strtoupper(mb_substr($ct['nombre'],0,2))) ?></span>
                <div>
                    <div class="ficha-name"><?= $e($ct['nombre']) ?></div>
                    <div style="display:flex;gap:6px;margin-top:5px">
                        <?php if($ct['es_cliente']): ?><span class="ficha-tag" style="background:rgba(79,142,255,.15);color:#4f8eff">Cliente</span><?php endif; ?>
                        <?php if($ct['es_proveedor']): ?><span class="ficha-tag" style="background:rgba(245,158,11,.15);color:#f59e0b">Proveedor</span><?php endif; ?>
                    </div>
                </div>
            </div>
            <button class="ficha-close" data-action="ficha-close" data-args="<?= $e(json_encode(['ficha-ctc-' . $ct['id']])) ?>"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="ficha-body">
            <div class="ficha-section">Datos de contacto</div>
            <div class="ficha-grid">
                <div class="ficha-field">
                    <label>Email</label>
                    <?php if($ct['email']): ?><a href="mailto:<?= $e($ct['email']) ?>"><?= $e($ct['email']) ?></a><?php else: ?><span style="color:var(--text-muted)">—</span><?php endif; ?>
                </div>
                <div class="ficha-field">
                    <label>Teléfono</label>
                    <?php if($ct['telefono']): ?><a href="tel:<?= $e($ct['telefono']) ?>"><?= $e($ct['telefono']) ?></a><?php else: ?><span style="color:var(--text-muted)">—</span><?php endif; ?>
                </div>
            </div>
            <?php if ($vinculos): ?>
            <div class="ficha-section">Asignaciones</div>
            <div class="ficha-field"><span><?= $e(implode(' · ', $vinculos)) ?></span></div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!-- Modal crear/editar -->
<div class="modal fade modal-crm" id="modalContacto" tabindex="-1">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modCtcTitle"><i class="bi bi-person-plus" style="color:var(--accent);margin-right:8px"></i>Nuevo Contacto</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="<?= $e($url('/contactos/guardar')) ?>"><?= $csrfField ?>
                <input type="hidden" name="id" id="ctc_id">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label-crm">Nombre completo *</label>
                            <input type="text" class="form-ctrl" name="nombre" id="ctc_nombre" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label-crm">Email</label>
                            <input type="email" class="form-ctrl" name="email" id="ctc_email">
                        </div>
                        <div class="col-12">
                            <label class="form-label-crm">Teléfono</label>
                            <input type="text" class="form-ctrl" name="telefono" id="ctc_tel">
                        </div>
                        <div class="col-12">
                            <label class="form-label-crm" style="margin-bottom:10px">Clasificación</label>
                            <div style="display:flex;gap:24px;flex-wrap:wrap">
                                <label class="crm-check">
                                    <input type="checkbox" name="es_cliente" id="ctc_es_cliente" value="1">
                                    <span class="crm-check-box"><i class="bi bi-check-lg"></i></span>
                                    <span class="crm-check-label">Es Cliente</span>
                                </label>
                                <label class="crm-check">
                                    <input type="checkbox" name="es_proveedor" id="ctc_es_proveedor" value="1">
                                    <span class="crm-check-box"><i class="bi bi-check-lg"></i></span>
                                    <span class="crm-check-label">Es Proveedor</span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-ghost" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn-primary-crm"><i class="bi bi-check-lg"></i> Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../partials/confirm-delete.php'; ?>

