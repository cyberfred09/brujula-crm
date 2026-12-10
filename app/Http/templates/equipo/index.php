<?php
defined('APP_ENTRY') || exit;
/** Convertida de vendedores.php (v0). Revisada a mano. */
?>
<div class="page-header">
    <div><h1 class="page-title">Equipo</h1><p class="page-subtitle"><?= $e(count($vendedores)) ?> miembros</p></div>
    <?php if ($can('datos.importar') && $can('equipo.gestionar')): ?>
    <a class="btn-ghost" href="<?= $e($url('/importar/equipo')) ?>" title="Crear o actualizar muchos registros desde una hoja de Excel o CSV">
        <i class="bi bi-file-earmark-arrow-up"></i> Importar desde Excel</a>
    <?php endif; ?>
</div>
<?php if($ok): ?>
<div style="margin:0 24px 12px;padding:10px 16px;background:rgba(34,197,94,.1);border:1px solid rgba(34,197,94,.3);border-radius:8px;font-size:13px;color:#22c55e;">
    <i class="bi bi-check-circle-fill me-2"></i>Miembro guardado correctamente.
</div>
<?php endif; ?>

<div class="filter-bar">
    <form method="GET"><div class="filter-row">
        <div class="filter-group filter-search">
            <label><i class="bi bi-search"></i> Buscar</label>
            <input class="filter-input" type="text" name="buscar" placeholder="Nombre o email…" value="<?= $e($f_buscar) ?>">
        </div>
        <div class="filter-group">
            <label><i class="bi bi-diagram-3"></i> Departamento</label>
            <select class="filter-input" name="dep">
                <option value="">Todos</option>
                <?php foreach($deptos as $d): ?><option value="<?= $e($d['id']) ?>" <?= $e($f_dep==$d['id']?'selected':'') ?>><?= $e($d['nombre']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn-filter"><i class="bi bi-funnel"></i> Filtrar</button>
        <a href="<?= $e($url('/equipo')) ?>" class="btn-clear"><i class="bi bi-x-lg"></i></a>
        <?php if ($can('datos.exportar')): ?>
        <button type="submit" class="btn-export" formaction="<?= $e($url('/exportar/equipo')) ?>" title="Descarga la lista con los filtros actuales en un fichero .xlsx">
            <i class="bi bi-file-earmark-excel"></i> Exportar a Excel
        </button>
        <?php endif; ?>
    </div></form>
</div>

<div class="table-wrap"><div class="table-card">
<table class="crm-table" id="tblTeam">
    <thead>
        <tr>
            <th class="sortable" data-action="sort" data-args='["tblTeam",0]'>Nombre <i class="bi bi-chevron-expand"></i></th>
            <th>Departamento</th>
            <th>País</th>
            <th>Email</th>
            <th style="text-align:right">Ops. Ofertadas</th>
            <th style="text-align:right">Ops. Comercial</th>
            <th style="text-align:right">Total Aprobado</th>
            <th></th>
        </tr>
    </thead>
    <tbody>
    <?php if(empty($vendedores)): ?>
    <tr><td colspan="8"><div class="empty-state"><i class="bi bi-people"></i><p>No hay miembros del equipo.</p></div></td></tr>
    <?php endif; ?>
    <?php $colors=['#4f8eff','#22c55e','#f59e0b','#06b6d4','#a855f7','#f43f5e'];
    foreach($vendedores as $v):
        $ci=ord($v['nombre'][0]??'A')%count($colors); $col=$colors[$ci];
        $fullname=trim($v['nombre'].' '.($v['apellidos']??''));
        $initials=mb_strtoupper(mb_substr($v['nombre'],0,1).mb_substr($v['apellidos']??'',0,1));
    ?>
    <tr>
        <td>
            <div style="display:flex;align-items:center;gap:10px">
                <span class="avatar" style="background:<?= $e($col) ?>22;color:<?= $e($col) ?>;border-radius:50%"><?= $e($initials) ?></span>
                <button data-action="ficha-open" data-args="<?= $e(json_encode(['ficha-vd-' . $v['id']])) ?>"
                    style="background:none;border:none;padding:0;font-weight:600;font-size:13.5px;color:var(--text);cursor:pointer;text-align:left;font-family:inherit;text-decoration:underline;text-underline-offset:3px;text-decoration-color:rgba(79,142,255,.4)">
                    <?= $e($fullname) ?>
                </button>
            </div>
        </td>
        <td><?php if($v['dep_nombre']): ?><span style="background:var(--accent-glow);color:var(--accent);padding:3px 9px;border-radius:6px;font-size:11.5px;font-weight:700"><?= $e($v['dep_nombre']) ?></span><?php else: ?><span class="cell-dim">—</span><?php endif; ?></td>
        <td class="cell-dim"><?= $e($v['pais_nombre']??'—') ?></td>
        <td><?php if($v['email']): ?><a href="mailto:<?= $e($v['email']) ?>" style="color:var(--accent);font-size:12.5px;text-decoration:none"><?= $e($v['email']) ?></a><?php else: ?><span class="cell-dim">—</span><?php endif; ?></td>
        <td style="text-align:right;font-weight:700"><?= $e($v['ops_ofertadas']?:0) ?></td>
        <td style="text-align:right;font-weight:700"><?= $e($v['ops_comercial']?:0) ?></td>
        <td style="text-align:right;font-weight:700;color:var(--green)"><?= $e($v['total_aprobado']?'€'.number_format($v['total_aprobado'],0,',','.'):'—') ?></td>
        <td>
            <div class="row-actions">
                <button class="btn-row" data-action="ficha-open" data-args="<?= $e(json_encode(['ficha-vd-' . $v['id']])) ?>" title="Ver ficha"><i class="bi bi-eye"></i></button>
                <?php if ($puedeGestionar): ?>
                <a href="#" class="btn-row" title="Editar" data-action="edit" data-args="<?= $e(json_encode([$v])) ?>"><i class="bi bi-pencil"></i></a>
                <button class="btn-row danger" data-action="delete" data-url="<?= $e($url('/equipo/' . rawurlencode((string) $v['id']) . '/eliminar')) ?>" data-name="<?= $e($fullname) ?>"><i class="bi bi-trash"></i></button>
                <?php endif; ?>
            </div>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div></div>

<?php foreach($vendedores as $v):
    $ci=ord($v['nombre'][0]??'A')%count($colors); $col=$colors[$ci];
    $fullname=trim($v['nombre'].' '.($v['apellidos']??''));
    $initials=mb_strtoupper(mb_substr($v['nombre'],0,1).mb_substr($v['apellidos']??'',0,1));
?>
<div class="ficha-overlay" id="ficha-vd-<?= $e($v['id']) ?>">
    <div class="ficha-panel">
        <div class="ficha-header">
            <div style="display:flex;align-items:center;gap:12px">
                <span class="ficha-avatar" style="background:<?= $e($col) ?>22;color:<?= $e($col) ?>;border-radius:50%"><?= $e($initials) ?></span>
                <div>
                    <div class="ficha-name"><?= $e($fullname) ?></div>
                    <div class="ficha-meta">
                        <?php if($v['dep_nombre']): ?><span style="background:var(--accent-glow);color:var(--accent);padding:2px 9px;border-radius:20px;font-size:11.5px;font-weight:700"><?= $e($v['dep_nombre']) ?></span><?php endif; ?>
                        <?php if($v['pais_nombre']): ?><span><?= $e($v['pais_nombre']) ?></span><?php endif; ?>
                    </div>
                </div>
            </div>
            <button class="ficha-close" data-action="ficha-close" data-args="<?= $e(json_encode(['ficha-vd-' . $v['id']])) ?>"><i class="bi bi-x-lg"></i></button>
        </div>
        <div class="ficha-body">
            <div class="ficha-section">Datos de contacto</div>
            <div class="ficha-grid">
                <div class="ficha-field">
                    <label>Email</label>
                    <?php if($v['email']): ?><a href="mailto:<?= $e($v['email']) ?>"><?= $e($v['email']) ?></a><?php else: ?><span style="color:var(--text-muted)">—</span><?php endif; ?>
                </div>
            </div>
            <div class="ficha-section">Actividad</div>
            <div class="ficha-grid">
                <div class="ficha-field"><label>Ops. Ofertadas</label><span style="font-weight:700"><?= $e($v['ops_ofertadas']?:0) ?></span></div>
                <div class="ficha-field"><label>Ops. Comercial</label><span style="font-weight:700"><?= $e($v['ops_comercial']?:0) ?></span></div>
                <div class="ficha-field"><label>Total Aprobado</label><span style="font-weight:700;color:var(--green)"><?= $e($v['total_aprobado']?'€'.number_format($v['total_aprobado'],0,',','.'):'—') ?></span></div>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>

<!-- Modal crear/editar -->
<div class="modal fade modal-crm" id="modalVendedor" tabindex="-1">
    <div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title" id="modVdTitle"><i class="bi bi-person-plus" style="color:var(--accent);margin-right:8px"></i>Nuevo Miembro</h5>
            <button class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <form method="POST" action="<?= $e($url('/equipo/guardar')) ?>"><?= $csrfField ?>
            <input type="hidden" name="id" id="vd_id">
            <div class="modal-body"><div class="row g-3">
                <div class="col-md-6"><label class="form-label-crm">Nombre *</label><input type="text" class="form-ctrl" name="nombre" id="vd_nombre" required maxlength="100"></div>
                <div class="col-md-6"><label class="form-label-crm">Apellidos</label><input type="text" class="form-ctrl" name="apellidos" id="vd_apellidos" maxlength="100"></div>
                <div class="col-12"><label class="form-label-crm">Email</label><input type="email" class="form-ctrl" name="email" id="vd_email"></div>
                <div class="col-md-6">
                    <label class="form-label-crm">Departamento</label>
                    <select class="form-ctrl" name="departamento_id" id="vd_dep">
                        <option value="">Seleccionar…</option>
                        <?php foreach($deptos as $d): ?><option value="<?= $e($d['id']) ?>"><?= $e($d['nombre']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label-crm">País</label>
                    <select class="form-ctrl" name="pais_id" id="vd_pais">
                        <option value="">Seleccionar…</option>
                        <?php foreach($paises as $p): ?><option value="<?= $e($p['id']) ?>"><?= $e($p['nombre']) ?></option><?php endforeach; ?>
                    </select>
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

