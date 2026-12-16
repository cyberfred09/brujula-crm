<?php
defined('APP_ENTRY') || exit;
/** Convertida de oportunidad_editar.php (v0). Revisada a mano. */
?>
<div class="edit-wrap">

    <a href="<?= $e($url('/oportunidades/' . (int) $id)) ?>" class="edit-back">
        <i class="bi bi-arrow-left"></i> Volver al detalle
    </a>

    <div class="edit-header">
        <div>
            <div class="edit-nro"><?= $e($o['nro_oferta']) ?></div>
            <h1 class="edit-title">Editar Oportunidad</h1>
        </div>
        <div style="display:flex;gap:8px">
            <a href="<?= $e($url('/oportunidades/' . (int) $id)) ?>" class="btn-cancel">
                <i class="bi bi-x-lg"></i> Cancelar
            </a>
            <button form="formEditar" type="submit" class="btn-save">
                <i class="bi bi-check-lg"></i> Guardar cambios
            </button>
        </div>
    </div>

    <form id="formEditar" method="POST" action="<?= $e($url('/oportunidades/' . (int) $id)) ?>"><?= $csrfField ?>
        <input type="hidden" name="id" value="<?= $e($id) ?>">

        <!-- Identificación -->
        <div class="edit-card">
            <div class="edit-section">Identificación</div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label-crm">Nro. de Oferta *</label>
                    <input type="text" class="form-ctrl" name="nro_oferta"
                           value="<?= $e($o['nro_oferta']) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label-crm">Fecha de Emisión *</label>
                    <input type="date" class="form-ctrl" name="fecha_emision" required
                           value="<?= $e($o['fecha_emision']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label-crm">Fecha de Vencimiento *</label>
                    <input type="date" class="form-ctrl" name="fecha_vencimiento" required
                           value="<?= $e($o['fecha_vencimiento']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label-crm">Departamento</label>
                    <select class="form-ctrl" name="departamento_id">
                        <option value="">Seleccionar…</option>
                        <?php foreach ($deptos as $d): ?>
                        <option value="<?= $e($d['id']) ?>" <?= $e($o['departamento_id']==$d['id']?'selected':'') ?>>
                            <?= $e($d['nombre']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-8">
                    <label class="form-label-crm">Referencia / Descripción *</label>
                    <input type="text" class="form-ctrl" name="referencia" required
                           value="<?= $e($o['referencia'] ?? '') ?>"
                           placeholder="Descripción del producto o proyecto">
                </div>
            </div>
        </div>

        <!-- Cliente & Equipo -->
        <div class="edit-card">
            <div class="edit-section">Cliente & Equipo</div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label-crm">Cliente *</label>
                    <select class="form-ctrl" name="cliente_id" required>
                        <option value="">Seleccionar…</option>
                        <?php foreach ($clientes as $cl): ?>
                        <option value="<?= $e($cl['id']) ?>" <?= $e($o['cliente_id']==$cl['id']?'selected':'') ?>>
                            <?= $e($cl['nombre']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label-crm">Quien Oferta</label>
                    <select class="form-ctrl" name="quien_oferta_id">
                        <option value="">Seleccionar…</option>
                        <?php foreach ($comerciales as $v): ?>
                        <option value="<?= $e($v['id']) ?>" <?= $e($o['quien_oferta_id']==$v['id']?'selected':'') ?>>
                            <?= $e($v['nombre']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label-crm">Comercial *</label>
                    <select class="form-ctrl" name="comercial_id" required data-pais-destino="#op_pais">
                        <option value="">Seleccionar…</option>
                        <?php foreach ($comerciales as $v): ?>
                        <option value="<?= $e($v['id']) ?>" data-pais="<?= $e($v['pais'] ?? '') ?>" <?= $e($o['comercial_id']==$v['id']?'selected':'') ?>>
                            <?= $e($v['nombre']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label-crm" for="op_pais">País <small class="cell-dim">(del comercial)</small></label>
                    <input type="text" class="form-ctrl" id="op_pais" value="<?= $e($o['pais'] ?? '') ?>" placeholder="Sin país" readonly tabindex="-1">
                </div>
            </div>
        </div>

        <!-- Montos -->
        <div class="edit-card">
            <div class="edit-section">Montos</div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label-crm" for="op_moneda">Moneda</label>
                    <select class="form-ctrl" name="moneda" id="op_moneda">
                        <?php foreach ($monedas as $codigo => [$nombreMoneda]): ?>
                        <option value="<?= $e($codigo) ?>" <?= $codigo === $o['moneda'] ? 'selected' : '' ?>><?= $e($codigo . ' — ' . $nombreMoneda) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($verCostes): ?>
                <div class="col-md-4">
                    <label class="form-label-crm">Monto Coste</label>
                    <input type="number" step="0.01" min="0" class="form-ctrl" name="monto_coste"
                           value="<?= $e($o['monto_coste']) ?>" placeholder="0.00">
                </div>
                <?php endif; ?>
                <div class="col-md-4">
                    <label class="form-label-crm">Monto Ofertado</label>
                    <input type="number" step="0.01" class="form-ctrl" name="monto_ofertado"
                           value="<?= $e($o['monto_ofertado']) ?>" placeholder="0.00">
                </div>
                <div class="col-md-4">
                    <label class="form-label-crm">Monto Aprobado</label>
                    <input type="number" step="0.01" class="form-ctrl" name="monto_aprobado"
                           value="<?= $e($o['monto_aprobado']) ?>" placeholder="0.00">
                </div>
                <div class="col-md-4">
                    <label class="form-label-crm">Monto Rechazado</label>
                    <input type="number" step="0.01" class="form-ctrl" name="monto_rechazado"
                           value="<?= $e($o['monto_rechazado']) ?>" placeholder="0.00">
                </div>
                <div class="col-md-4">
                    <label class="form-label-crm">Centro de Coste</label>
                    <input type="text" class="form-ctrl" name="centro_coste"
                           value="<?= $e($o['centro_coste'] ?? '') ?>"
                           placeholder="Ej: 25/038">
                </div>
            </div>
        </div>

        <!-- Estado del Proceso -->
        <div class="edit-card">
            <div class="edit-section">Estado del Proceso</div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label-crm">Estado Oferta</label>
                    <select class="form-ctrl" name="status_oferta_id">
                        <option value="">Seleccionar…</option>
                        <?php foreach ($statuses as $s): ?>
                        <option value="<?= $e($s['id']) ?>" <?= $e($o['status_oferta_id']==$s['id']?'selected':'') ?>>
                            <?= $e($s['nombre']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label-crm">Estado Proceso</label>
                    <select class="form-ctrl" name="estado_proceso_id">
                        <option value="">Seleccionar…</option>
                        <?php foreach ($procesos as $p): ?>
                        <option value="<?= $e($p['id']) ?>" <?= $e($o['estado_proceso_id']==$p['id']?'selected':'') ?>>
                            <?= $e($p['nombre']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label-crm">Proveedor</label>
                    <select class="form-ctrl" name="proveedor_id">
                        <option value="">Sin proveedor</option>
                        <?php foreach ($proveedores as $pv): ?>
                        <option value="<?= $e($pv['id']) ?>" <?= $e($o['proveedor_id']==$pv['id']?'selected':'') ?>>
                            <?= $e($pv['nombre']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <!-- Documentos -->
        <div class="edit-card">
            <div class="edit-section">Documentos del Proceso</div>
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label-crm"><i class="bi bi-receipt me-1"></i>Pedido de Venta</label>
                    <input type="text" class="form-ctrl" name="pedido_venta"
                           value="<?= $e($o['pedido_venta'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label-crm"><i class="bi bi-cart3 me-1"></i>Pedido de Compra</label>
                    <input type="text" class="form-ctrl" name="pedido_compra"
                           value="<?= $e($o['pedido_compra'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label-crm"><i class="bi bi-box-seam me-1"></i>Albarán de Compra</label>
                    <input type="text" class="form-ctrl" name="albaran_compra"
                           value="<?= $e($o['albaran_compra'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label-crm"><i class="bi bi-truck me-1"></i>Albarán de Venta</label>
                    <input type="text" class="form-ctrl" name="albaran_venta"
                           value="<?= $e($o['albaran_venta'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label-crm"><i class="bi bi-file-earmark-text me-1"></i>Factura de Venta</label>
                    <input type="text" class="form-ctrl" name="factura_venta"
                           value="<?= $e($o['factura_venta'] ?? '') ?>">
                </div>
                <div class="col-12">
                    <label class="form-label-crm">Observaciones</label>
                    <textarea class="form-ctrl" name="observacion" rows="4"><?= $e($o['observacion'] ?? '') ?></textarea>
                </div>
            </div>
        </div>

        <!-- Comentarios: el nuevo se añade al histórico al guardar -->
        <div class="edit-card" id="comentarios">
            <div class="edit-section">Comentarios</div>
            <?php if ($can('oportunidades.comentar')): ?>
            <label class="form-label-crm" for="comentario">Comentario <small class="cell-dim">(opcional: se añade al histórico al guardar)</small></label>
            <textarea class="form-ctrl" id="comentario" name="comentario" rows="3" maxlength="<?= $e(\App\Domain\Crm\ComentarioRepository::MAX) ?>"
                      placeholder="Cambio de estado, reunión, aviso del cliente… lo que el equipo deba saber"></textarea>
            <?php endif; ?>
            <div class="com-historico">
                <?php require __DIR__ . '/_comentarios.php'; ?>
            </div>
        </div>

        <!-- Botones inferiores (duplicados para comodidad) -->
        <div class="edit-actions">
            <a href="<?= $e($url('/oportunidades/' . (int) $id)) ?>" class="btn-cancel">
                <i class="bi bi-x-lg"></i> Cancelar
            </a>
            <button type="submit" class="btn-save">
                <i class="bi bi-check-lg"></i> Guardar cambios
            </button>
        </div>

    </form>
</div>

