<?php
defined('APP_ENTRY') || exit;
/** Convertida de oportunidad_detalle.php (v0). Revisada a mano. */
?>
<div class="det-wrap">

    <!-- Back -->
    <a href="<?= $e($url('/oportunidades')) ?>" class="det-back">
        <i class="bi bi-arrow-left"></i> Volver a Oportunidades
    </a>

    <!-- Header -->
    <div class="det-header">
        <div>
            <div class="det-nro"><?= $e($o['nro_oferta']) ?></div>
            <h1 class="det-title">
                <?= $o['referencia']
                    ? $e($o['referencia'])
                    : '<span style="opacity:.35">Sin referencia</span>' ?>
            </h1>
            <div class="det-meta">
                <?php if ($o['status_oferta']): ?>
                <span class="det-badge"
                    style="background:<?= $e($o['status_color']) ?>1a;color:<?= $e($o['status_color']) ?>;border:1px solid <?= $e($o['status_color']) ?>33">
                    <span style="width:6px;height:6px;border-radius:50%;background:<?= $e($o['status_color']) ?>;display:inline-block;flex-shrink:0"></span>
                    <?= $e($o['status_oferta']) ?>
                </span>
                <?php endif; ?>
                <?php if ($o['cliente']): ?>
                <span class="det-meta-item">
                    <i class="bi bi-building"></i>
                    <?= $e($o['cliente']) ?>
                </span>
                <?php endif; ?>
                <?php if ($o['fecha_emision']): ?>
                <span class="det-meta-item">
                    <i class="bi bi-calendar3"></i>
                    <?= $e(date('d/m/Y', strtotime($o['fecha_emision']))) ?>
                </span>
                <?php endif; ?>
                <?php if ($o['departamento']): ?>
                <span class="det-meta-item"
                    style="background:var(--accent-glow);color:var(--accent);padding:3px 9px;border-radius:6px;font-size:11.5px;font-weight:700">
                    <?= $e($o['departamento']) ?>
                </span>
                <?php endif; ?>
            </div>
        </div>
        <div class="det-acciones">
            <a href="<?= $e($url('/oportunidades/' . (int) $o['id'] . '/imprimir')) ?>" class="btn-print" target="_blank" rel="noopener">
                <i class="bi bi-printer"></i> Imprimir
            </a>
            <?php if ($can('oportunidades.editar')): ?>
            <a href="<?= $e($url('/oportunidades/' . (int) $o['id'] . '/editar')) ?>" class="btn-edit">
                <i class="bi bi-pencil"></i> Editar
            </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Pipeline -->
    <div class="det-card">
        <div class="det-section">Estado del Proceso</div>
        <div class="pipeline">
            <?php foreach ($procesos as $p):
                $current = $p['id'] == $o['estado_proceso_id'];
                $done    = $p['orden'] < ($o['proceso_orden'] ?? 0);
                $cls     = $current ? 'current' : ($done ? 'done' : '');
            ?>
            <div class="pipeline-step">
                <div class="step-dot <?= $e($cls) ?>" style="--step-c:<?= $e($p['color']) ?>">
                    <?php if ($done): ?>
                        <i class="bi bi-check-lg"></i>
                    <?php elseif ($current): ?>
                        <i class="bi bi-record-circle" style="font-size:10px"></i>
                    <?php else: ?>
                        <?= $e($p['orden']) ?>
                    <?php endif; ?>
                </div>
                <div class="step-label <?= $e($cls) ?>">
                    <?= $e($p['nombre']) ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Montos -->
    <div class="det-card">
        <div class="det-section">Montos <span class="cell-dim" style="font-weight:600">· <?= $e($o['moneda']) ?></span></div>
        <div class="det-grid">
            <div class="det-field">
                <label>Monto Ofertado</label>
                <span class="amount" style="color:var(--accent)">
                    <?= $e($money($o['monto_ofertado'], $o['moneda'])) ?>
                </span>
            </div>
            <div class="det-field">
                <label>Monto Aprobado</label>
                <span class="amount" style="color:var(--green)">
                    <?= $e($money($o['monto_aprobado'], $o['moneda'])) ?>
                </span>
            </div>
            <div class="det-field">
                <label>Monto Rechazado</label>
                <span class="amount" style="color:var(--red)">
                    <?= $e($money($o['monto_rechazado'], $o['moneda'])) ?>
                </span>
            </div>
            <?php if ($verCostes && $mg !== null): ?>
            <div class="det-field">
                <label>Monto Coste</label>
                <span class="amount"><?= $e($money($mg['coste'], $o['moneda'])) ?></span>
            </div>
            <div class="det-field">
                <label>Precio <small class="cell-dim">(<?= \App\Domain\Crm\Margen::aceptada($o) ? 'aprobado' : 'ofertado' ?>)</small></label>
                <span class="amount"><?= $e($money($mg['precio'], $o['moneda'])) ?></span>
            </div>
            <div class="det-field">
                <label>Margen</label>
                <span class="amount" style="color:<?= ($mg['margen'] ?? 0) < 0 ? 'var(--red)' : 'var(--green)' ?>">
                    <?= $e($money($mg['margen'], $o['moneda'])) ?> · <?= $e($fmtPct($mg['pct'])) ?>
                </span>
            </div>
            <?php if ($o['moneda'] !== 'EUR'): ?>
            <div class="det-field">
                <label>Equivalente en EUR</label>
                <span class="amount cell-dim">
                    <?php if ($o['tasa_eur'] !== null): ?>
                    <?= $e($money(\App\Domain\Crm\Margen::aEur($mg['precio'], $o['moneda'], $o['tasa_eur']), 'EUR')) ?>
                    · margen <?= $e($money(\App\Domain\Crm\Margen::aEur($mg['margen'], $o['moneda'], $o['tasa_eur']), 'EUR')) ?>
                    <small>(1 € = <?= $e(number_format((float) $o['tasa_eur'], 4, ',', '.')) ?> <?= $e($o['moneda']) ?>, <?= $e(date('d/m/Y', strtotime((string) $o['tasa_fecha']))) ?>)</small>
                    <?php else: ?>
                    Sin tipo de cambio todavía
                    <?php endif; ?>
                </span>
            </div>
            <?php endif; ?>
            <?php endif; ?>
            <div class="det-field">
                <label>Centro de Coste</label>
                <span><?= $e($o['centro_coste'] ?: '—') ?></span>
            </div>
        </div>
    </div>

    <!-- Info general -->
    <div class="det-card">
        <div class="det-section">Información General</div>
        <div class="det-grid">
            <div class="det-field">
                <label>Cliente</label>
                <span><?= $e($o['cliente'] ?: '—') ?></span>
            </div>
            <div class="det-field">
                <label>Quien Oferta</label>
                <span><?= $e(trim((string) $o['quien_oferta']) ?: '—') ?></span>
            </div>
            <div class="det-field">
                <label>Comercial</label>
                <span><?= $e(trim((string) $o['comercial']) ?: '—') ?></span>
            </div>
            <div class="det-field">
                <label>País <small class="cell-dim">(del comercial)</small></label>
                <span><?= $e($o['pais'] ?: '—') ?></span>
            </div>
            <div class="det-field">
                <label>Proveedor</label>
                <span><?= $e($o['proveedor'] ?: '—') ?></span>
            </div>
            <div class="det-field">
                <label>Fecha de Emisión</label>
                <span><?= $e($o['fecha_emision'] ? date('d/m/Y', strtotime($o['fecha_emision'])) : '—') ?></span>
            </div>
            <div class="det-field">
                <label>Fecha de Vencimiento</label>
                <span style="<?= $e(\App\Domain\Crm\Margen::vencida($o) ? 'color:var(--red);font-weight:700' : '') ?>">
                    <?= $e($o['fecha_vencimiento'] ? date('d/m/Y', strtotime($o['fecha_vencimiento'])) : '—') ?>
                    <?php if (\App\Domain\Crm\Margen::vencida($o)): ?>
                    <span style="font-size:11px;margin-left:5px"><i class="bi bi-exclamation-triangle-fill"></i> Vencida</span>
                    <?php endif; ?>
                </span>
            </div>
        </div>
    </div>

    <!-- Documentos del proceso -->
    <div class="det-card">
        <div class="det-section">Documentos del Proceso</div>
        <div class="det-grid">
            <?php
            $docs = [
                'pedido_venta'   => ['Pedido de Venta',   'bi-receipt'],
                'pedido_compra'  => ['Pedido de Compra',  'bi-cart3'],
                'albaran_compra' => ['Albarán de Compra', 'bi-box-seam'],
                'albaran_venta'  => ['Albarán de Venta',  'bi-truck'],
                'factura_venta'  => ['Factura de Venta',  'bi-file-earmark-text'],
            ];
            foreach ($docs as $key => [$label, $icon]): ?>
            <div class="det-field">
                <label><i class="bi <?= $e($icon) ?>" style="margin-right:4px"></i><?= $e($label) ?></label>
                <?php if ($o[$key]): ?>
                    <span class="doc-ref"><?= $e($o[$key]) ?></span>
                <?php else: ?>
                    <span style="color:var(--text-muted)">—</span>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Observaciones -->
    <?php if ($o['observacion']): ?>
    <div class="det-card">
        <div class="det-section">Observaciones</div>
        <p style="font-size:13.5px;line-height:1.7;color:var(--text-dim)">
            <?= nl2br($e($o['observacion'])) ?>
        </p>
    </div>
    <?php endif; ?>

    <!-- Comentarios del equipo (solo se añaden) -->
    <div class="det-card" id="comentarios">
        <div class="det-section">Comentarios</div>
        <?php if ($can('oportunidades.comentar')): ?>
        <form method="POST" action="<?= $e($url('/oportunidades/' . (int) $o['id'] . '/comentarios')) ?>" class="com-form"><?= $csrfField ?>
            <label for="comentario" class="visually-hidden">Comentario</label>
            <textarea class="form-ctrl" id="comentario" name="comentario" rows="3" maxlength="<?= $e(\App\Domain\Crm\ComentarioRepository::MAX) ?>" required
                      placeholder="Cambio de estado, reunión, aviso del cliente… lo que el equipo deba saber"></textarea>
            <div class="com-acciones">
                <button type="submit" class="btn-save"><i class="bi bi-chat-left-text"></i> Añadir comentario</button>
            </div>
        </form>
        <?php endif; ?>
        <?php require __DIR__ . '/_comentarios.php'; ?>
    </div>

    <!-- ── Duración por Etapa ──────────────────────────────── -->
    <?php if (!empty($tiempos)): ?>
    <div class="det-card">
        <div class="det-section">Tiempo en cada etapa</div>
        <div style="display:flex;flex-wrap:wrap;gap:10px">
            <?php foreach ($tiempos as $t):
                $esActual = !empty($t['actual']);
                $dias = $t['dias'];
                // Color según urgencia: verde <3d, amarillo <14d, rojo ≥14d
                $color = $dias < 3 ? 'var(--green)' : ($dias < 14 ? 'var(--amber)' : 'var(--red)');
                if ($esActual) $color = 'var(--accent)';
            ?>
            <div style="background:var(--navy-soft);border:1px solid var(--border);border-radius:10px;padding:12px 16px;min-width:130px;flex:1;position:relative;overflow:hidden">
                <?php if ($esActual): ?>
                <div style="position:absolute;top:0;left:0;right:0;height:2px;background:var(--accent)"></div>
                <?php endif; ?>
                <div style="font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--text-muted);margin-bottom:6px">
                    <?= $e($t['etapa'] ?? '—') ?>
                    <?php if ($esActual): ?><span style="color:var(--accent);margin-left:4px">● activo</span><?php endif; ?>
                </div>
                <div style="font-size:22px;font-weight:800;letter-spacing:-.5px;color:<?= $e($color) ?>;line-height:1">
                    <?= $e($dias < 1 ? round($t['horas']).'h' : $dias.'d') ?>
                </div>
                <div style="font-size:11px;color:var(--text-muted);margin-top:3px">
                    <?= $e($dias < 1 ? round($t['horas']).' horas' : ($dias == 1 ? '1 día' : $dias.' días')) ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- ── Timeline / Historial ───────────────────────────── -->
    <?php if (!empty($logs)): ?>
    <div class="det-card">
        <div class="det-section" style="display:flex;justify-content:space-between;align-items:center">
            <span>Historial de actividad</span>
            <span style="font-size:11px;font-weight:600;color:var(--text-muted);text-transform:none;letter-spacing:0">
                <?= $e(count($logs)) ?> evento<?= $e(count($logs)!=1?'s':'') ?>
            </span>
        </div>
        <div class="tl-wrap">
            <?php
            $iconos = [
                'CREACION'        => ['bi-plus-circle-fill',    '#22c55e'],
                'CAMBIO_PROCESO'  => ['bi-arrow-right-circle-fill', '#4f8eff'],
                'CAMBIO_STATUS'   => ['bi-flag-fill',           '#f59e0b'],
                'CAMBIO_MONTO'    => ['bi-currency-euro',       '#06b6d4'],
                'CAMBIO_CLIENTE'  => ['bi-building',            '#a855f7'],
                'CAMBIO_PROVEEDOR'=> ['bi-truck',               '#f97316'],
                'NOTA'            => ['bi-chat-left-text-fill', '#8899bb'],
            ];
            $labels = [
                'CREACION'        => 'Oportunidad creada',
                'CAMBIO_PROCESO'  => 'Cambio de etapa',
                'CAMBIO_STATUS'   => 'Cambio de estado',
                'CAMBIO_MONTO'    => 'Cambio de monto',
                'CAMBIO_CLIENTE'  => 'Cambio de cliente',
                'CAMBIO_PROVEEDOR'=> 'Cambio de proveedor',
                'NOTA'            => 'Nota',
            ];
            $logs_desc = array_reverse($logs); // más reciente primero
            foreach ($logs_desc as $i => $entry):
                [$icon, $color] = $iconos[$entry['tipo_evento']] ?? ['bi-circle-fill','#8899bb'];
                $label = $labels[$entry['tipo_evento']] ?? $entry['tipo_evento'];
                $es_ultimo = $i === count($logs_desc)-1;
            ?>
            <div class="tl-item <?= $e($es_ultimo ? 'tl-last' : '') ?>">
                <div class="tl-dot" style="background:<?= $e($color) ?>22;color:<?= $e($color) ?>;border-color:<?= $e($color) ?>44">
                    <i class="bi <?= $e($icon) ?>"></i>
                </div>
                <div class="tl-content">
                    <div class="tl-title">
                        <?= $e($label) ?>
                        <?php if ($entry['proceso_nombre']): ?>
                        <span class="tl-badge" style="background:<?= $e($entry['proceso_color'] ?? '#4f8eff') ?>18;color:<?= $e($entry['proceso_color'] ?? '#4f8eff') ?>;border:1px solid <?= $e($entry['proceso_color'] ?? '#4f8eff') ?>33">
                            <?= $e($entry['proceso_nombre']) ?>
                        </span>
                        <?php endif; ?>
                    </div>
                    <?php if ($entry['descripcion_cambio']): ?>
                    <div class="tl-desc"><?= $e($entry['descripcion_cambio']) ?></div>
                    <?php endif; ?>
                    <?php if ($entry['nota']): ?>
                    <div class="tl-desc"><?= $e($entry['nota']) ?></div>
                    <?php endif; ?>
                    <div class="tl-time">
                        <i class="bi bi-clock" style="font-size:10px;margin-right:3px"></i>
                        <?= $e(date('d/m/Y H:i', strtotime($entry['created_at']))) ?>
                        <?php if (($entry['usuario'] ?? 'sistema') !== 'sistema'): ?>
                        · <i class="bi bi-person" style="font-size:10px"></i> <?= $e($entry['usuario']) ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php else: ?>
    <div class="det-card" style="text-align:center;padding:32px;color:var(--text-muted)">
        <i class="bi bi-clock-history" style="font-size:24px;display:block;margin-bottom:8px;opacity:.3"></i>
        <p style="font-size:13px">Aún no hay historial. Los cambios se registrarán automáticamente.</p>
    </div>
    <?php endif; ?>

    <div class="det-ts" style="margin-bottom:40px">
        <i class="bi bi-clock-history" style="margin-right:5px"></i>Última actualización:
        <?= $e($o['updated_at'] ? date('d/m/Y H:i', strtotime($o['updated_at'])) : '—') ?>
    </div>

</div>

