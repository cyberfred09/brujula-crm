<?php
defined('APP_ENTRY') || exit;
/** Convertida de usuarios.php (v0). Revisada a mano. */
?>
<div class="page-header">
    <div><h1 class="page-title">Usuarios</h1><p class="page-subtitle"><?= $e(count($usuarios)) ?> usuarios registrados</p></div>
</div>

<?php if ($ok): ?>
<div class="msg msg-ok">
    <i class="bi bi-check-circle-fill me-2"></i>
    <?= $e($ok==='created'?'Usuario creado correctamente.':($ok==='updated'?'Usuario actualizado.':($ok==='deleted'?'Usuario eliminado.':'Contraseña cambiada.'))) ?>
</div>
<?php endif; ?>
<?php if ($err): ?>
<div class="msg msg-err">
    <i class="bi bi-exclamation-circle-fill me-2"></i>
    <?= $e($errores[$err] ?? 'No se pudo completar la operación.') ?>
</div>
<?php endif; ?>

<div class="filter-bar">
    <form method="GET"><div class="filter-row">
        <div class="filter-group filter-search">
            <label><i class="bi bi-search"></i> Buscar</label>
            <input class="filter-input" type="text" name="buscar" placeholder="Nombre, usuario, email…" value="<?= $e($f_buscar) ?>">
        </div>
        <button type="submit" class="btn-filter"><i class="bi bi-funnel"></i> Filtrar</button>
        <a href="<?= $e($url('/usuarios')) ?>" class="btn-clear"><i class="bi bi-x-lg"></i></a>
    </div></form>
</div>

<div class="table-wrap"><div class="table-card">
<table class="crm-table" id="tblUsr">
    <thead>
        <tr>
            <th class="sortable" data-action="sort" data-args='["tblUsr",0]'>Nombre <i class="bi bi-chevron-expand"></i></th>
            <th>Usuario</th>
            <th>Email</th>
            <th>Teléfono</th>
            <th>Rol</th>
            <th>Alcance del rol</th>
            <th>Último acceso</th>
            <th>Estado</th>
            <th></th>
        </tr>
    </thead>
    <tbody>
    <?php if(empty($usuarios)): ?>
    <tr><td colspan="9"><div class="empty-state"><i class="bi bi-people"></i><p>No hay usuarios.</p></div></td></tr>
    <?php endif; ?>
    <?php $colors=['#4f8eff','#22c55e','#f59e0b','#06b6d4','#a855f7','#f43f5e'];
    $usuario_actual = $user;
    foreach($usuarios as $u):
        $ci=ord($u['nombre_completo'][0]??'A')%count($colors); $col=$colors[$ci];
        $es_admin = ($u['role_slug'] ?? '') === 'full-access';
        $es_yo    = $u['id'] == $usuario_actual['id'];
    ?>
    <tr>
        <td>
            <div style="display:flex;align-items:center;gap:10px">
                <span class="avatar" style="background:<?= $e($col) ?>22;color:<?= $e($col) ?>;border-radius:50%">
                    <?= $e(mb_strtoupper(mb_substr($u['nombre_completo'],0,2))) ?>
                </span>
                <div>
                    <div style="font-weight:600"><?= $e($u['nombre_completo']) ?></div>
                    <?php if($u['vendedor_nombre']): ?>
                    <div style="font-size:11.5px;color:var(--text-muted)"><?= $e(trim($u['vendedor_nombre'].' '.$u['vendedor_apellidos'])) ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </td>
        <td style="font-family:monospace;font-size:12.5px;color:var(--accent)"><?= $e($u['username']) ?></td>
        <td class="cell-dim" style="font-size:12.5px"><?= $e($u['email']) ?></td>
        <td class="cell-dim"><?= $e($u['telefono']??'—') ?></td>
        <td>
            <?php if ($u['role_name'] === null): ?>
            <span style="background:rgba(245,158,11,.1);color:var(--amber);padding:3px 10px;border-radius:20px;font-size:11.5px;font-weight:700">Sin rol</span>
            <?php else: ?>
            <span style="background:<?= $es_admin ? 'rgba(244,63,94,.12)' : 'var(--accent-glow)' ?>;color:<?= $es_admin ? 'var(--red)' : 'var(--accent)' ?>;padding:3px 10px;border-radius:20px;font-size:11.5px;font-weight:700">
                <i class="bi <?= $es_admin ? 'bi-shield-fill' : 'bi-person' ?> me-1"></i><?= $e($u['role_name']) ?>
            </span>
            <?php endif; ?>
        </td>
        <td style="font-size:12px;color:var(--text-muted);max-width:260px"><?= $e($u['role_description'] ?? '—') ?></td>
        <td class="cell-dim" style="font-size:12px">
            <?= $e($u['ultimo_acceso'] ? date('d/m/Y H:i',strtotime($u['ultimo_acceso'])) : 'Nunca') ?>
        </td>
        <td>
            <?php if(!$u['activo']): ?>
            <span style="background:rgba(244,63,94,.1);color:var(--red);border-radius:20px;padding:2px 9px;font-size:11.5px;font-weight:700">Inactivo</span>
            <?php else: ?>
            <span style="background:rgba(34,197,94,.1);color:#22c55e;border-radius:20px;padding:2px 9px;font-size:11.5px;font-weight:700">Activo</span>
            <?php endif; ?>
        </td>
        <td>
            <div class="row-actions">
                <a href="#" class="btn-row" title="Editar" data-action="edit" data-args="<?= $e(json_encode([$u])) ?>"><i class="bi bi-pencil"></i></a>
                <a href="#" class="btn-row" title="Cambiar contraseña" data-action="pass" data-args="<?= $e(json_encode([$u['id'], $u['nombre_completo'], $url('/usuarios/' . (int) $u['id'] . '/password')])) ?>"><i class="bi bi-key"></i></a>
                <?php if(!$es_yo): ?>
                <button class="btn-row danger" data-action="delete" data-url="<?= $e($url('/usuarios/' . rawurlencode((string) $u['id']) . '/eliminar')) ?>" data-name="<?= $e($u['nombre_completo']) ?>"><i class="bi bi-trash"></i></button>
                <?php else: ?>
                <button class="btn-row" style="opacity:.2;cursor:default" disabled title="No puedes eliminarte a ti mismo"><i class="bi bi-lock"></i></button>
                <?php endif; ?>
            </div>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div></div>

<!-- ── Modal crear/editar usuario ────────────────────────── -->
<div class="modal fade modal-crm" id="modalUsuario" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modUsrTitle"><i class="bi bi-person-plus" style="color:var(--accent);margin-right:8px"></i>Nuevo Usuario</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="<?= $e($url('/usuarios/guardar')) ?>" id="formUsuario"><?= $csrfField ?>
                <input type="hidden" name="id" id="usr_id">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12"><div class="form-section">Datos de la cuenta</div></div>
                        <div class="col-md-6">
                            <label class="form-label-crm">Nombre completo *</label>
                            <input type="text" class="form-ctrl" name="nombre_completo" id="usr_nombre" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label-crm">Nombre de usuario *</label>
                            <input type="text" class="form-ctrl" name="username" id="usr_username" required
                                   autocomplete="off" placeholder="Sin espacios ni caracteres especiales">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label-crm">Email *</label>
                            <input type="email" class="form-ctrl" name="email" id="usr_email" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label-crm">Teléfono</label>
                            <input type="text" class="form-ctrl" name="telefono" id="usr_tel">
                        </div>
                        <div class="col-md-6" id="passGroup">
                            <label class="form-label-crm">Contraseña *</label>
                            <div style="position:relative">
                                <input type="password" class="form-ctrl" name="password" id="usr_pass"
                                       placeholder="Mínimo 12 caracteres" minlength="12" autocomplete="new-password"
                                       style="padding-right:40px">
                                <button type="button" data-toggle-password="usr_pass" aria-label="Mostrar u ocultar la contraseña"
                                    style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--text-muted);cursor:pointer;font-size:14px">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label-crm">Vinculado con vendedor</label>
                            <select class="form-ctrl" name="vendedor_id" id="usr_vendedor">
                                <option value="">Sin vinculación</option>
                                <?php foreach($vendedores as $v): ?>
                                <option value="<?= $e($v['id']) ?>"><?= $e($v['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12"><div class="form-section">Rol y estado</div></div>
                        <div class="col-md-6">
                            <label class="form-label-crm">Rol *</label>
                            <select class="form-ctrl" name="role_id" id="usr_rol" required>
                                <?php foreach ($roles as $r): ?>
                                <option value="<?= (int) $r['id'] ?>" title="<?= $e($r['description']) ?>"><?= $e($r['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6" style="display:flex;align-items:flex-end;padding-bottom:2px">
                            <label class="crm-check">
                                <input type="checkbox" name="activo" id="usr_activo" value="1" checked>
                                <span class="crm-check-box"><i class="bi bi-check-lg"></i></span>
                                <span class="crm-check-label">Cuenta activa</span>
                            </label>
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

<!-- ── Modal cambiar contraseña ──────────────────────────── -->
<div class="modal fade modal-crm" id="modalPass" tabindex="-1">
    <div class="modal-dialog modal-sm"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title"><i class="bi bi-key" style="color:var(--accent);margin-right:8px"></i>Cambiar contraseña</h5>
            <button class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <form method="POST" action="" id="formPass"><?= $csrfField ?>
            <div class="modal-body">
                <p style="font-size:13px;color:var(--text-dim);margin-bottom:14px">Usuario: <strong id="pass_nombre" style="color:var(--text)"></strong></p>
                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label-crm">Nueva contraseña *</label>
                        <input type="password" class="form-ctrl" name="nueva_pass" required minlength="12" placeholder="Mínimo 12 caracteres" minlength="12">
                    </div>
                    <div class="col-12">
                        <label class="form-label-crm">Confirmar contraseña *</label>
                        <input type="password" class="form-ctrl" name="confirmar_pass" required minlength="12" placeholder="Repite la contraseña">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-ghost" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn-primary-crm"><i class="bi bi-check-lg"></i> Cambiar</button>
            </div>
        </form>
    </div></div>
</div>

<!-- ── Modal confirmar eliminar ──────────────────────────── -->
<?php require __DIR__ . '/../partials/confirm-delete.php'; ?>

