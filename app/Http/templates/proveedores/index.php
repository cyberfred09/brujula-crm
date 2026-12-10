<?php
defined('APP_ENTRY') || exit;
/** Convertida de proveedores.php (v0). Revisada a mano. */
?>
<div class="page-header">
    <div><h1 class="page-title">Proveedores</h1><p class="page-subtitle"><?= $e(count($proveedores)) ?> proveedores</p></div>
    <?php if ($can('datos.importar') && $can('proveedores.gestionar')): ?>
    <a class="btn-ghost" href="<?= $e($url('/importar/proveedores')) ?>" title="Crear o actualizar muchos registros desde una hoja de Excel o CSV">
        <i class="bi bi-file-earmark-arrow-up"></i> Importar desde Excel</a>
    <?php endif; ?>
</div>
<?php if($ok): ?>
<div class="msg msg-ok">
    <i class="bi bi-check-circle-fill me-2"></i>Proveedor guardado correctamente.
</div>
<?php endif; ?>

<div class="filter-bar">
    <form method="GET"><div class="filter-row">
        <div class="filter-group filter-search">
            <label><i class="bi bi-search"></i> Buscar</label>
            <input class="filter-input" type="text" name="buscar" placeholder="Nombre, NIF, email…" value="<?= $e($f_buscar) ?>">
        </div>
        <div class="filter-group">
            <label><i class="bi bi-globe"></i> País</label>
            <select class="filter-input" name="pais">
                <option value="">Todos</option>
                <?php foreach($paises as $p): ?><option value="<?= $e($p['id']) ?>" <?= $e($f_pais==$p['id']?'selected':'') ?>><?= $e($p['nombre']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn-filter"><i class="bi bi-funnel"></i> Filtrar</button>
        <a href="<?= $e($url('/proveedores')) ?>" class="btn-clear"><i class="bi bi-x-lg"></i></a>
        <?php if ($can('datos.exportar')): ?>
        <button type="submit" class="btn-export" formaction="<?= $e($url('/exportar/proveedores')) ?>" title="Descarga la lista con los filtros actuales en un fichero .xlsx">
            <i class="bi bi-file-earmark-excel"></i> Exportar a Excel
        </button>
        <?php endif; ?>
    </div></form>
</div>

<div class="table-wrap"><div class="table-card">
<table class="crm-table" id="tblProv">
    <thead>
        <tr>
            <th class="sortable" data-action="sort" data-args='["tblProv",0]'>Nombre <i class="bi bi-chevron-expand"></i></th>
            <th>País</th>
            <th>Email</th>
            <th>Teléfono</th>
            <th>Contactos</th>
            <th style="text-align:right">Oportunidades</th>
            <th></th>
        </tr>
    </thead>
    <tbody>
    <?php if(empty($proveedores)): ?>
    <tr><td colspan="7"><div class="empty-state"><i class="bi bi-truck"></i><p>No hay proveedores.</p></div></td></tr>
    <?php endif; ?>
    <?php $colors=['#4f8eff','#22c55e','#f59e0b','#06b6d4','#a855f7','#f43f5e'];
    foreach($proveedores as $pv):
        $ci=ord($pv['nombre'][0]??'A')%count($colors); $col=$colors[$ci];
        $ctcs = $ctcPorProv[$pv['id']] ?? [];
    ?>
    <tr>
        <td>
            <div style="display:flex;align-items:center;gap:10px">
                <span class="avatar" style="background:<?= $e($col) ?>22;color:<?= $e($col) ?>"><?= $e(mb_strtoupper(mb_substr($pv['nombre'],0,2))) ?></span>
                <button data-action="ficha-open" data-args="<?= $e(json_encode(['ficha-pv-' . $pv['id']])) ?>"
                    style="background:none;border:none;padding:0;font-weight:600;font-size:13.5px;color:var(--text);cursor:pointer;text-align:left;font-family:inherit;text-decoration:underline;text-underline-offset:3px;text-decoration-color:rgba(79,142,255,.4)">
                    <?= $e($pv['nombre']) ?>
                </button>
            </div>
        </td>
        <td class="cell-dim"><?= $e($pv['pais_nombre']??'—') ?></td>
        <td><?php if($pv['email']): ?><a href="mailto:<?= $e($pv['email']) ?>" style="color:var(--accent);font-size:12.5px;text-decoration:none"><?= $e($pv['email']) ?></a><?php else: ?><span class="cell-dim">—</span><?php endif; ?></td>
        <td class="cell-dim"><?= $e($pv['telefono']??'—') ?></td>
        <td>
            <?php if(!empty($ctcs)): ?>
            <div style="display:flex;flex-wrap:wrap;gap:4px">
                <?php foreach($ctcs as $ctc): ?>
                <button data-action="ficha-open" data-args="<?= $e(json_encode(['ficha-ctcpv-' . $pv['id'] . '-' . $ctc['id']])) ?>"
                    style="background:var(--accent-glow);border:1px solid rgba(79,142,255,.2);border-radius:20px;padding:2px 10px;font-size:11.5px;font-weight:600;color:var(--accent);cursor:pointer;font-family:inherit;display:flex;align-items:center;gap:4px">
                    <?php if($ctc['es_principal']): ?><i class="bi bi-star-fill" style="font-size:9px"></i><?php endif; ?>
                    <?= $e($ctc['nombre']) ?>
                </button>
                <?php endforeach; ?>
            </div>
            <?php else: ?><span class="cell-dim" style="font-size:12px">Sin contactos</span><?php endif; ?>
        </td>
        <td style="text-align:right">
            <?php if($pv['total_ops']>0): ?><span style="color:var(--accent);font-weight:700;font-size:13px"><?= $e($pv['total_ops']) ?></span>
            <?php else: ?><span class="cell-dim">0</span><?php endif; ?>
        </td>
        <td>
            <div class="row-actions">
                <button class="btn-row" data-action="ficha-open" data-args="<?= $e(json_encode(['ficha-pv-' . $pv['id']])) ?>" title="Ver ficha"><i class="bi bi-eye"></i></button>
                <?php if ($puedeGestionar): ?>
                <a href="#" class="btn-row" title="Editar" data-action="edit" data-args="<?= $e(json_encode([[
                    'id'          => $pv['id'],
                    'nombre'      => $pv['nombre'],
                    'nif'   => $pv['nif'],
                    'pais_id'     => $pv['pais_id'],
                    'direccion'   => $pv['direccion'],
                    'email'       => $pv['email'],
                    'telefono'    => $pv['telefono'],
                    'contacto_id' => $pv['contacto_id'],
                    'contactos'   => array_values($ctcs),
                ]])) ?>"><i class="bi bi-pencil"></i></a>
                <button class="btn-row danger" data-action="delete" data-url="<?= $e($url('/proveedores/' . rawurlencode((string) $pv['id']) . '/eliminar')) ?>" data-name="<?= $e($pv['nombre']) ?>"><i class="bi bi-trash"></i></button>
                <?php endif; ?>
            </div>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div></div>

<!-- ── FICHAS DE CONSULTA ──────────────────────────────────── -->
<?php foreach($proveedores as $pv):
    $ci=ord($pv['nombre'][0]??'A')%count($colors); $col=$colors[$ci];
    $ctcs = $ctcPorProv[$pv['id']] ?? [];
?>
<!-- Ficha del proveedor -->
<div class="ficha-overlay" id="ficha-pv-<?= $e($pv['id']) ?>">
    <div class="ficha-panel">
        <div class="ficha-header">
            <div style="display:flex;align-items:center;gap:12px">
                <span class="ficha-avatar" style="background:<?= $e($col) ?>22;color:<?= $e($col) ?>"><?= $e(mb_strtoupper(mb_substr($pv['nombre'],0,2))) ?></span>
                <div>
                    <div class="ficha-name"><?= $e($pv['nombre']) ?></div>
                    <div class="ficha-meta">
                        <?php if($pv['pais_nombre']): ?><span><i class="bi bi-globe" style="margin-right:4px"></i><?= $e($pv['pais_nombre']) ?></span><?php endif; ?>
                    </div>
                </div>
            </div>
            <button class="ficha-close" data-action="ficha-close" data-args="<?= $e(json_encode(['ficha-pv-' . $pv['id']])) ?>"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="ficha-body">
            <div class="ficha-section">Información de contacto</div>
            <div class="ficha-grid">
                <?php if(!empty($pv['nif'])): ?><div class="ficha-field"><label>NIF/CIF</label><span><?= $e($pv['nif']) ?></span></div><?php endif; ?>
                <div class="ficha-field"><label>Email</label><?php if($pv['email']): ?><a href="mailto:<?= $e($pv['email']) ?>"><?= $e($pv['email']) ?></a><?php else: ?><span style="color:var(--text-muted)">—</span><?php endif; ?></div>
                <div class="ficha-field"><label>Teléfono</label><?php if($pv['telefono']): ?><a href="tel:<?= $e($pv['telefono']) ?>"><?= $e($pv['telefono']) ?></a><?php else: ?><span style="color:var(--text-muted)">—</span><?php endif; ?></div>
                <?php if($pv['direccion']): ?>
                <div class="ficha-field" style="grid-column:1/-1"><label>Dirección</label><span><?= $e($pv['direccion']) ?></span></div>
                <?php endif; ?>
            </div>

            <?php if(!empty($ctcs)): ?>
            <div class="ficha-section">Contactos asignados</div>
            <div style="display:flex;flex-direction:column;gap:10px">
                <?php foreach($ctcs as $ctc): ?>
                <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;background:var(--navy-soft);border-radius:9px;padding:10px 14px">
                    <div>
                        <div style="font-weight:700;font-size:13.5px;display:flex;align-items:center;gap:6px">
                            <?php if($ctc['es_principal']): ?><i class="bi bi-star-fill" style="color:var(--amber);font-size:10px"></i><?php endif; ?>
                            <?= $e($ctc['nombre']) ?>
                            <?php if($ctc['es_principal']): ?><span style="font-size:10.5px;color:var(--text-muted);font-weight:500">principal</span><?php endif; ?>
                        </div>
                        <?php if($ctc['email']): ?><div style="font-size:12px;color:var(--text-dim);margin-top:2px"><?= $e($ctc['email']) ?></div><?php endif; ?>
                        <?php if($ctc['telefono']): ?><div style="font-size:12px;color:var(--text-dim)"><?= $e($ctc['telefono']) ?></div><?php endif; ?>
                    </div>
                    <button class="ficha-contact-link" data-action="ficha-switch" data-args="<?= $e(json_encode(['ficha-pv-' . $pv['id'], 'ficha-ctcpv-' . $pv['id'] . '-' . $ctc['id']])) ?>">
                        <i class="bi bi-person-vcard"></i> Ver ficha
                    </button>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <?php if($pv['total_ops']>0): ?>
            <div class="ficha-section">Actividad</div>
            <div class="ficha-field"><label>Oportunidades</label><span style="font-weight:700;color:var(--accent)"><?= $e($pv['total_ops']) ?></span></div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Fichas individuales de contactos asignados -->
<?php foreach($ctcs as $ctc):
    $cci=ord($ctc['nombre'][0]??'A')%count($colors); $ccol=$colors[$cci];
?>
<div class="ficha-overlay" id="ficha-ctcpv-<?= $e($pv['id']) ?>-<?= $e($ctc['id']) ?>">
    <div class="ficha-panel" style="max-width:420px">
        <div class="ficha-header">
            <div style="display:flex;align-items:center;gap:12px">
                <span class="ficha-avatar" style="background:<?= $e($ccol) ?>22;color:<?= $e($ccol) ?>;border-radius:50%"><?= $e(mb_strtoupper(mb_substr($ctc['nombre'],0,2))) ?></span>
                <div>
                    <div class="ficha-name"><?= $e($ctc['nombre']) ?></div>
                    <div style="font-size:12px;color:var(--text-dim);margin-top:2px">
                        Contacto <?= $e($ctc['es_principal']?'principal':'asignado') ?>
                        <?php if($ctc['es_principal']): ?><i class="bi bi-star-fill" style="color:var(--amber);margin-left:4px;font-size:10px"></i><?php endif; ?>
                    </div>
                </div>
            </div>
            <button class="ficha-close" data-action="ficha-close" data-args="<?= $e(json_encode(['ficha-ctcpv-' . $pv['id'] . '-' . $ctc['id']])) ?>"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="ficha-body">
            <div class="ficha-section">Datos de contacto</div>
            <div class="ficha-grid">
                <div class="ficha-field"><label>Email</label><?php if($ctc['email']): ?><a href="mailto:<?= $e($ctc['email']) ?>"><?= $e($ctc['email']) ?></a><?php else: ?><span style="color:var(--text-muted)">—</span><?php endif; ?></div>
                <div class="ficha-field"><label>Teléfono</label><?php if($ctc['telefono']): ?><a href="tel:<?= $e($ctc['telefono']) ?>"><?= $e($ctc['telefono']) ?></a><?php else: ?><span style="color:var(--text-muted)">—</span><?php endif; ?></div>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>
<?php endforeach; ?>

<!-- ── MODAL CREAR/EDITAR PROVEEDOR ───────────────────────── -->
<div class="modal fade modal-crm" id="modalProveedor" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modPvTitle"><i class="bi bi-truck" style="color:var(--accent);margin-right:8px"></i>Nuevo Proveedor</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="<?= $e($url('/proveedores/guardar')) ?>"><?= $csrfField ?>
                <input type="hidden" name="id" id="pv_id">
                <input type="hidden" name="contacto_principal_id" id="pv_principal_id">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12"><div class="form-section">Datos del Proveedor</div></div>
                        <div class="col-md-5"><label class="form-label-crm">Nombre *</label><input type="text" class="form-ctrl" name="nombre" id="pv_nombre" required maxlength="255"></div>
                        <div class="col-md-3"><label class="form-label-crm">NIF/CIF</label><input type="text" class="form-ctrl" name="nif" id="pv_nif" maxlength="40" autocomplete="off"></div>
                        <div class="col-md-4">
                            <label class="form-label-crm">País</label>
                            <select class="form-ctrl" name="pais_id" id="pv_pais">
                                <option value="">Seleccionar…</option>
                                <?php foreach($paises as $p): ?><option value="<?= $e($p['id']) ?>"><?= $e($p['nombre']) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12"><label class="form-label-crm">Dirección</label><input type="text" class="form-ctrl" name="direccion" id="pv_dir"></div>

                        <div class="col-12"><div class="form-section">Información de contacto</div></div>
                        <div class="col-md-6"><label class="form-label-crm">Email directo</label><input type="email" class="form-ctrl" name="email" id="pv_email"></div>
                        <div class="col-md-6"><label class="form-label-crm">Teléfono directo</label><input type="text" class="form-ctrl" name="telefono" id="pv_tel"></div>

                        <div class="col-12"><div class="form-section">Contactos asignados</div></div>
                        <div class="col-12">
                            <label class="form-label-crm">Buscar y añadir contacto</label>
                            <div class="contact-selector">
                                <input type="text" class="contact-selector-input" id="pv_ctc_search" placeholder="Escriba para buscar contactos de tipo proveedor…" autocomplete="off">
                            </div>
                            <div id="pv_ctc_chips" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:10px;min-height:10px"></div>
                            <div id="pv_ctc_hiddens"></div>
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

<?= $json('contactos-seleccionables', $contactosSeleccionables) ?>
