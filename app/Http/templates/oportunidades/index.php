<?php
defined('APP_ENTRY') || exit;
/** Convertida de oportunidades.php (v0). Revisada a mano. */
?>
<!-- KPIs -->
<div class="page-header">
    <div>
        <h1 class="page-title">Oportunidades</h1>
        <p class="page-subtitle"><?= $e($countTotal) ?> registros encontrados</p>
    </div>
    <?php if ($can('datos.importar') && $can('oportunidades.crear')): ?>
    <a class="btn-ghost" href="<?= $e($url('/importar/oportunidades')) ?>" title="Crear muchas oportunidades desde una hoja de Excel o CSV">
        <i class="bi bi-file-earmark-arrow-up"></i> Importar desde Excel</a>
    <?php endif; ?>
</div>

<?php if ($procesos === [] || $statuses === []): ?>
<div class="msg msg-warn setup-banner">
    <i class="bi bi-signpost-split me-2"></i>
    <?php if ($can('catalogos.gestionar')): ?>
    <span><strong>Primer paso:</strong> define las etapas de tu proceso de ventas y los estados de la oferta
        (o carga la plantilla básica con un clic). Son las columnas del Kanban.</span>
    <a class="btn-primary-crm" href="<?= $e($url('/ajustes/etapas')) ?>">Configurar etapas</a>
    <?php else: ?>
    <span>El CRM aún no tiene etapas ni estados de oferta. Pide a un administrador que los configure en <strong>Ajustes</strong>.</span>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="kpi-grid">
    <div class="kpi-card" style="--kpi-color:#4f8eff">
        <div class="kpi-label">Total</div>
        <div class="kpi-value"><?= $e($countTotal) ?></div>
        <div class="kpi-sub">Oportunidades</div>
    </div>
    <div class="kpi-card" style="--kpi-color:#06b6d4">
        <div class="kpi-label">Ofertado</div>
        <div class="kpi-value"><?= $e($money($totalOfertado, 'EUR', 0)) ?></div>
        <div class="kpi-sub">Valor total pipeline (equiv. EUR)</div>
    </div>
    <div class="kpi-card" style="--kpi-color:#22c55e">
        <div class="kpi-label">Aprobado</div>
        <div class="kpi-value"><?= $e($money($totalAprobado, 'EUR', 0)) ?></div>
        <div class="kpi-sub">Negocios ganados</div>
    </div>
    <div class="kpi-card" style="--kpi-color:#f43f5e">
        <div class="kpi-label">Rechazado</div>
        <div class="kpi-value"><?= $e($money($totalRechazado, 'EUR', 0)) ?></div>
        <div class="kpi-sub">Negocios perdidos</div>
    </div>
    <div class="kpi-card" style="--kpi-color:#f59e0b">
        <div class="kpi-label">Tasa de Éxito</div>
        <div class="kpi-value"><?= $e($tasaExito) ?>%</div>
        <div class="kpi-sub"><?= $e($countAceptadas) ?> de <?= $e($countTotal) ?> aceptadas</div>
    </div>
    <?php if ($verCostes): $mgTotal = $totales['precio'] - $totales['coste']; ?>
    <div class="kpi-card" style="--kpi-color:#a855f7">
        <div class="kpi-label">Coste</div>
        <div class="kpi-value"><?= $e($money($totales['coste'], 'EUR', 0)) ?></div>
        <div class="kpi-sub"><?= (int) $totales['conCoste'] ?> oportunidades con coste</div>
    </div>
    <div class="kpi-card" style="--kpi-color:<?= $mgTotal < 0 ? '#f43f5e' : '#22c55e' ?>">
        <div class="kpi-label">Margen</div>
        <div class="kpi-value"><?= $e($money($mgTotal, 'EUR', 0)) ?></div>
        <div class="kpi-sub"><?= $e($fmtPct(\App\Domain\Crm\Margen::pctPonderado($totales['coste'], $totales['precio']))) ?> ponderado</div>
    </div>
    <?php endif; ?>
</div>
<?php if ($totales['sinTasa'] > 0): ?>
<div class="msg msg-warn"><i class="bi bi-exclamation-triangle me-2"></i><?= (int) $totales['sinTasa'] ?> oportunidad(es) en otra moneda sin tipo de cambio: no se incluyen en los totales en EUR.</div>
<?php endif; ?>

<!-- Filters -->
<div class="filter-bar">
    <form method="GET">
        <div class="filter-row">
            <div class="filter-group filter-search">
                <label><i class="bi bi-search"></i> Buscar</label>
                <input class="filter-input" type="text" name="buscar" placeholder="Nro. oferta, referencia, cliente…" value="<?= $e($f_buscar) ?>">
            </div>
            <div class="filter-group">
                <label><i class="bi bi-building"></i> Cliente</label>
                <select class="filter-input" name="cliente">
                    <option value="">Todos los clientes</option>
                    <?php foreach ($clientes as $cl): ?>
                    <option value="<?= $e($cl['id']) ?>" <?= $e($f_cliente==$cl['id']?'selected':'') ?>>
                        <?= $e(mb_strimwidth($cl['nombre'],0,30,'…')) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label><i class="bi bi-person"></i> Comercial</label>
                <select class="filter-input" name="comercial">
                    <option value="">Todos</option>
                    <?php foreach ($comerciales as $v): ?>
                    <option value="<?= $e($v['id']) ?>" <?= $e($f_comercial==$v['id']?'selected':'') ?>><?= $e($v['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label><i class="bi bi-flag"></i> Estado oferta</label>
                <select class="filter-input" name="status">
                    <option value="">Todos</option>
                    <?php foreach ($statuses as $s): ?>
                    <option value="<?= $e($s['id']) ?>" <?= $e($f_status==$s['id']?'selected':'') ?>><?= $e($s['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label><i class="bi bi-arrow-repeat"></i> Proceso</label>
                <select class="filter-input" name="proceso">
                    <option value="">Todos</option>
                    <?php foreach ($procesos as $p): ?>
                    <option value="<?= $e($p['id']) ?>" <?= $e($f_proceso==$p['id']?'selected':'') ?>><?= $e($p['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label><i class="bi bi-calendar"></i> Desde</label>
                <input class="filter-input" type="month" name="mes_ini" value="<?= $e($f_mes_ini) ?>">
            </div>
            <div class="filter-group">
                <label><i class="bi bi-calendar"></i> Hasta</label>
                <input class="filter-input" type="month" name="mes_fin" value="<?= $e($f_mes_fin) ?>">
            </div>
            <button type="submit" class="btn-filter"><i class="bi bi-funnel"></i> Filtrar</button>
            <a href="<?= $e($url('/oportunidades')) ?>" class="btn-clear"><i class="bi bi-x-lg"></i></a>
            <?php if ($can('datos.exportar')): ?>
            <button type="submit" class="btn-export" formaction="<?= $e($url('/exportar/oportunidades')) ?>" title="Descarga la lista con los filtros actuales en un fichero .xlsx">
                <i class="bi bi-file-earmark-excel"></i> Exportar a Excel
            </button>
            <?php endif; ?>
            <div class="view-toggle" style="margin-left:auto">
                <button type="button" class="view-btn active" id="btn-kanban" data-action="set-view" data-args='["kanban"]'>
                    <i class="bi bi-kanban"></i> Kanban
                </button>
                <button type="button" class="view-btn" id="btn-list" data-action="set-view" data-args='["list"]'>
                    <i class="bi bi-list-ul"></i> Lista
                </button>
            </div>
        </div>
    </form>
</div>

<!-- KANBAN -->
<div id="kanban-view" class="kanban-wrap">
    <div class="kanban-board" id="kanbanBoard">
        <?php foreach ($kanbanData as $col): ?>
        <div class="kanban-col" id="col-<?= $e($col['id']) ?>"
             data-estado-id="<?= $e($col['id']) ?>">
            <div class="kanban-col-head" style="--col-color:<?= $e($col['color']) ?>">
                <span style="width:7px;height:7px;border-radius:50%;background:<?= $e($col['color']) ?>;flex-shrink:0;display:inline-block"></span>
                <span class="col-name"><?= $e($col['nombre']) ?></span>
                <span class="col-badge"><?= $e(count($col['items'])) ?></span>
            </div>
            <div class="kanban-col-body">
                <?php if (empty($col['items'])): ?>
                <div class="kanban-empty"><i class="bi bi-inbox" style="font-size:20px;display:block;margin-bottom:5px;opacity:.3"></i>Sin oportunidades</div>
                <?php endif; ?>
                <?php foreach ($col['items'] as $op): ?>
                <div class="k-card"
                     draggable="true"
                     id="card-<?= $e($op['id']) ?>"
                     data-id="<?= $e($op['id']) ?>"
                     data-href="<?= $e($url('/oportunidades/' . (int) $op['id'])) ?>">
                    <div class="k-ref"><?= $e($op['nro_oferta']) ?></div>
                    <div class="k-title">
                        <?php if ($op['referencia']): ?><?= $e($op['referencia']) ?><?php else: ?><em style="opacity:.4">Sin referencia</em><?php endif; ?>
                    </div>
                    <div class="k-client">
                        <i class="bi bi-building" style="font-size:10px"></i>
                        <?= $e(mb_strimwidth($op['cliente_nombre']??'—',0,34,'…')) ?>
                    </div>
                    <div class="k-footer">
                        <span class="k-amount" style="color:<?= $e($op['monto_aprobado'] ? '#22c55e' : ($op['monto_rechazado'] ? '#f43f5e' : 'var(--text)')) ?>">
                            <?= $e($money(\App\Domain\Crm\Margen::precio($op), $op['moneda'], 0)) ?>
                        </span>
                        <?php if ($verCostes && $op['mg']['margen'] !== null): ?>
                        <span class="k-margin <?= $op['mg']['margen'] < 0 ? 'neg' : '' ?>" title="Margen <?= $e($money($op['mg']['margen'], $op['moneda'])) ?>"><?= $e($fmtPct($op['mg']['pct'])) ?></span>
                        <?php endif; ?>
                        <span class="k-status" style="color:<?= $e($op['status_color']??'var(--text-dim)') ?>">
                            <span style="width:5px;height:5px;border-radius:50%;background:<?= $e($op['status_color']??'var(--text-dim)') ?>;display:inline-block"></span>
                            <?= $e(str_replace('Oferta ','',$op['status_nombre']??'—')) ?>
                        </span>
                    </div>
                    <?php if (\App\Domain\Crm\Margen::vencida($op)): ?>
                    <div class="k-vencida"><i class="bi bi-exclamation-triangle-fill"></i> Vencida</div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>

<!-- LIST -->
<div id="list-view" class="table-wrap" style="display:none">
    <div class="table-card">
        <table class="crm-table" id="mainTable">
            <thead>
                <tr>
                    <th class="sortable" data-action="sort" data-args='["mainTable",0]'>Nro. Oferta <i class="bi bi-chevron-expand"></i></th>
                    <th class="sortable" data-action="sort" data-args='["mainTable",1]'>Fecha <i class="bi bi-chevron-expand"></i></th>
                    <th>Referencia</th>
                    <th>Cliente</th>
                    <th class="sortable" data-action="sort" data-args='["mainTable",4]' style="text-align:right">Ofertado <i class="bi bi-chevron-expand"></i></th>
                    <th class="sortable" data-action="sort" data-args='["mainTable",5]' style="text-align:right">Aprobado <i class="bi bi-chevron-expand"></i></th>
                    <?php if ($verCostes): ?>
                    <th style="text-align:right">Coste</th>
                    <th style="text-align:right">Margen</th>
                    <th style="text-align:right">Margen %</th>
                    <?php endif; ?>
                    <th>Comercial</th>
                    <th>Estado</th>
                    <th>Proceso</th>
                    <th>Vencimiento</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($oportunidades as $op): ?>
                <tr>
                    <td><span class="cell-id"><?= $e($op['nro_oferta']) ?></span></td>
                    <td class="cell-dim"><?= $e($op['fecha_emision'] ? date('d/m/Y',strtotime($op['fecha_emision'])) : '—') ?></td>
                    <td class="cell-trunc" title="<?= $e($op['referencia']??'') ?>"><?php if ($op['referencia']): ?><?= $e($op['referencia']) ?><?php else: ?><span class="cell-dim">—</span><?php endif; ?></td>
                    <td class="cell-trunc cell-dim" title="<?= $e($op['cliente_nombre']??'') ?>"><?= $e($op['cliente_nombre']??'—') ?></td>
                    <td class="cell-amount"><?= $e($money($op['monto_ofertado'], $op['moneda'])) ?></td>
                    <td class="cell-amount" style="color:<?= $op['monto_aprobado'] ? 'var(--green)' : 'var(--text-dim)' ?>"><?= $e($money($op['monto_aprobado'], $op['moneda'])) ?></td>
                    <?php if ($verCostes): ?>
                    <td class="cell-amount cell-dim"><?= $e($money($op['mg']['coste'], $op['moneda'])) ?></td>
                    <td class="cell-amount" style="color:<?= ($op['mg']['margen'] ?? 0) < 0 ? 'var(--red)' : 'var(--green)' ?>"><?= $e($money($op['mg']['margen'], $op['moneda'])) ?></td>
                    <td class="cell-amount" style="color:<?= ($op['mg']['pct'] ?? 0) < 0 ? 'var(--red)' : 'var(--text)' ?>"><?= $e($fmtPct($op['mg']['pct'])) ?></td>
                    <?php endif; ?>
                    <td class="cell-dim" style="font-size:12.5px"><?= $e($op['comercial_nombre']??'—') ?></td>
                    <td>
                        <?php if ($op['status_nombre']): ?>
                        <span class="badge-pill" style="color:<?= $e($op['status_color']) ?>;background:<?= $e($op['status_color']) ?>18;border:1px solid <?= $e($op['status_color']) ?>33">
                            <span class="badge-dot" style="background:<?= $e($op['status_color']) ?>"></span>
                            <?= $e($op['status_nombre']) ?>
                        </span>
                        <?php else: echo '—'; endif; ?>
                    </td>
                    <td>
                        <?php if ($op['proceso_nombre']): ?>
                        <span style="font-size:11.5px;font-weight:700;color:<?= $e($op['proceso_color']) ?>;padding:3px 9px;border-radius:5px;background:<?= $e($op['proceso_color']) ?>18;border-left:2px solid <?= $e($op['proceso_color']) ?>">
                            <?= $e($op['proceso_nombre']) ?>
                        </span>
                        <?php else: echo '—'; endif; ?>
                    </td>
                    <td class="cell-dim" style="<?= $e(\App\Domain\Crm\Margen::vencida($op)?'color:var(--red)':'') ?>"><?= $e($op['fecha_vencimiento'] ? date('d/m/Y',strtotime($op['fecha_vencimiento'])) : '—') ?></td>
                    <td>
                        <div class="row-actions">
                            <a href="<?= $e($url('/oportunidades/' . (int) $op['id'])) ?>" class="btn-row" title="Ver"><i class="bi bi-eye"></i></a>
                            <?php if ($can('oportunidades.editar')): ?>
                            <a href="<?= $e($url('/oportunidades/' . (int) $op['id'] . '/editar')) ?>" class="btn-row" title="Editar"><i class="bi bi-pencil"></i></a>
                            <?php endif; ?>
                            <?php if ($can('oportunidades.eliminar')): ?>
                            <button class="btn-row danger" data-action="delete" data-url="<?= $e($url('/oportunidades/' . rawurlencode((string) $op['id']) . '/eliminar')) ?>" data-name="<?= $e($op['nro_oferta']) ?>"><i class="bi bi-trash"></i></button>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($oportunidades)): ?>
                <tr><td colspan="<?= $verCostes ? 14 : 11 ?>"><div class="empty-state"><i class="bi bi-inbox"></i><p>No hay oportunidades para los filtros seleccionados.</p></div></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Nueva Oportunidad -->
<div class="modal fade modal-crm" id="modalOp" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-plus-circle" style="color:var(--accent);margin-right:8px"></i>Nueva Oportunidad</h5>
                <button class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" style="overflow-y:auto;max-height:calc(100vh - 210px)">
                <form id="formNuevaOp" method="POST" action="<?= $e($url('/oportunidades')) ?>"><?= $csrfField ?>
                    <div class="row g-3">
                        <div class="col-12"><div class="form-section">Identificación</div></div>
                        <div class="col-md-4">
                            <label class="form-label-crm">Nro. de Oferta *</label>
                            <input type="text" class="form-ctrl" name="nro_oferta" required placeholder="Ej: 1/EV25/350">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-crm">Fecha de Emisión *</label>
                            <input type="date" class="form-ctrl" name="fecha_emision" required value="<?= $e(date('Y-m-d')) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-crm">Fecha de Vencimiento *</label>
                            <input type="date" class="form-ctrl" name="fecha_vencimiento" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-crm">Departamento</label>
                            <select class="form-ctrl" name="departamento_id">
                                <option value="">Seleccionar…</option>
                                <?php foreach ($deptos_list as $d): ?>
                                <option value="<?= $e($d['id']) ?>"><?= $e($d['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label-crm">Referencia / Descripción *</label>
                            <input type="text" class="form-ctrl" name="referencia" required placeholder="Descripción del producto o proyecto">
                        </div>

                        <div class="col-12"><div class="form-section">Cliente & Equipo</div></div>
                        <div class="col-md-6">
                            <label class="form-label-crm">Cliente *</label>
                            <select class="form-ctrl" name="cliente_id" required>
                                <option value="">Seleccionar…</option>
                                <?php foreach ($clientes as $cl): ?>
                                <option value="<?= $e($cl['id']) ?>"><?= $e($cl['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-crm">Quien Oferta</label>
                            <select class="form-ctrl" name="quien_oferta_id">
                                <option value="">Seleccionar…</option>
                                <?php foreach ($comerciales as $v): ?>
                                <option value="<?= $e($v['id']) ?>"><?= $e($v['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-crm">Comercial *</label>
                            <select class="form-ctrl" name="comercial_id" required data-pais-destino="#op_pais_nuevo">
                                <option value="">Seleccionar…</option>
                                <?php foreach ($comerciales as $v): ?>
                                <option value="<?= $e($v['id']) ?>" data-pais="<?= $e($v['pais'] ?? '') ?>"><?= $e($v['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-crm" for="op_pais_nuevo">País <small class="cell-dim">(del comercial)</small></label>
                            <input type="text" class="form-ctrl" id="op_pais_nuevo" placeholder="Según el comercial" readonly tabindex="-1">
                        </div>

                        <div class="col-12"><div class="form-section">Montos</div></div>
                        <div class="col-md-4">
                            <label class="form-label-crm" for="op_moneda">Moneda</label>
                            <select class="form-ctrl" name="moneda" id="op_moneda">
                                <?php foreach ($monedas as $codigo => [$nombreMoneda]): ?>
                                <option value="<?= $e($codigo) ?>" <?= $codigo === 'EUR' ? 'selected' : '' ?>><?= $e($codigo . ' — ' . $nombreMoneda) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($verCostes): ?>
                        <div class="col-md-4">
                            <label class="form-label-crm">Monto Coste</label>
                            <input type="number" step="0.01" min="0" class="form-ctrl" name="monto_coste" placeholder="0.00">
                        </div>
                        <?php endif; ?>
                        <div class="col-md-4">
                            <label class="form-label-crm">Monto Ofertado</label>
                            <input type="number" step="0.01" class="form-ctrl" name="monto_ofertado" placeholder="0.00">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-crm">Monto Aprobado</label>
                            <input type="number" step="0.01" class="form-ctrl" name="monto_aprobado" placeholder="0.00">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-crm">Monto Rechazado</label>
                            <input type="number" step="0.01" class="form-ctrl" name="monto_rechazado" placeholder="0.00">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-crm">Centro de Coste</label>
                            <input type="text" class="form-ctrl" name="centro_coste" placeholder="Ej: 25/038">
                        </div>

                        <div class="col-12"><div class="form-section">Estado del Proceso</div></div>
                        <div class="col-md-4">
                            <label class="form-label-crm">Estado Oferta</label>
                            <select class="form-ctrl" name="status_oferta_id">
                                <option value="">Seleccionar…</option>
                                <?php foreach ($statuses as $s): ?>
                                <option value="<?= $e($s['id']) ?>"><?= $e($s['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-crm">Estado Proceso</label>
                            <select class="form-ctrl" name="estado_proceso_id">
                                <option value="">Seleccionar…</option>
                                <?php foreach ($procesos as $p): ?>
                                <option value="<?= $e($p['id']) ?>"><?= $e($p['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label-crm">Proveedor</label>
                            <select class="form-ctrl" name="proveedor_id">
                                <option value="">Sin proveedor</option>
                                <?php foreach ($prov_list as $pv): ?>
                                <option value="<?= $e($pv['id']) ?>"><?= $e($pv['nombre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12"><div class="form-section">Documentos</div></div>
                        <div class="col-md-3">
                            <label class="form-label-crm">Pedido de Venta</label>
                            <input type="text" class="form-ctrl" name="pedido_venta">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-crm">Pedido de Compra</label>
                            <input type="text" class="form-ctrl" name="pedido_compra">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-crm">Albarán de Compra</label>
                            <input type="text" class="form-ctrl" name="albaran_compra">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-crm">Albarán de Venta</label>
                            <input type="text" class="form-ctrl" name="albaran_venta">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label-crm">Factura de Venta</label>
                            <input type="text" class="form-ctrl" name="factura_venta">
                        </div>
                        <div class="col-12">
                            <label class="form-label-crm">Observaciones</label>
                            <textarea class="form-ctrl" name="observacion" rows="3"></textarea>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-ghost" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" form="formNuevaOp" class="btn-primary-crm"><i class="bi bi-check-lg"></i> Guardar Oportunidad</button>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../partials/confirm-delete.php'; ?>


<?= $json('vista-inicial', $vistaInicial) ?>
<?= $json('puede-mover', $can('oportunidades.editar')) ?>
