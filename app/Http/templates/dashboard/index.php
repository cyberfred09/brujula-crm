<?php
defined('APP_ENTRY') || exit;
/** Convertida de dashboard.php (v0). Revisada a mano. */
?>
<!-- Page header -->
<div class="page-header">
    <div>
        <h1 class="page-title">Dashboard</h1>
        <p class="page-subtitle">Año <?= $e($f_anio) ?> · <?= $e(number_format($kpi['total'])) ?> oportunidades</p>
    </div>
    <?php if ($enRiesgo > 0): ?>
    <div class="risk-badge">
        <i class="bi bi-exclamation-triangle-fill"></i>
        <?= $e($enRiesgo) ?> oportunidad<?= $e($enRiesgo!=1?'es':'') ?> vencida<?= $e($enRiesgo!=1?'s':'') ?>
    </div>
    <?php endif; ?>
</div>

<!-- Filtros -->
<div class="dash-filters">
    <form method="GET">
        <div class="filter-row">
            <div class="filter-group">
                <label><i class="bi bi-calendar3"></i> Año</label>
                <select class="filter-input" name="anio">
                    <?php foreach($anios as $a): ?>
                    <option value="<?= $e($a['anio']) ?>" <?= $e($f_anio==$a['anio']?'selected':'') ?>><?= $e($a['anio']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label><i class="bi bi-person"></i> Comercial</label>
                <select class="filter-input" name="comercial">
                    <option value="">Todos</option>
                    <?php foreach($comerciales as $v): ?>
                    <option value="<?= $e($v['id']) ?>" <?= $e($f_comercial==$v['id']?'selected':'') ?>><?= $e($v['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label><i class="bi bi-diagram-3"></i> Departamento</label>
                <select class="filter-input" name="dep">
                    <option value="">Todos</option>
                    <?php foreach($deptos as $d): ?>
                    <option value="<?= $e($d['id']) ?>" <?= $e($f_dep==$d['id']?'selected':'') ?>><?= $e($d['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn-filter"><i class="bi bi-funnel"></i> Aplicar</button>
            <a href="<?= $e($url('/dashboard')) ?>" class="btn-clear"><i class="bi bi-x-lg"></i></a>
        </div>
    </form>
</div>

<div class="dash-wrap">

    <!-- ── KPIs ──────────────────────────────────────────────── -->
    <div class="kpi-row">
        <div class="kpi-card" style="--kpi-c:#4f8eff">
            <div class="kpi-label">Total Oportunidades</div>
            <div class="kpi-value"><?= $e(number_format($kpi['total'])) ?></div>
            <div class="kpi-sub"><?= $e($kpi['en_curso']) ?> en curso</div>
        </div>
        <div class="kpi-card" style="--kpi-c:#06b6d4">
            <div class="kpi-label">Monto Ofertado</div>
            <div class="kpi-value">€<?= $e(number_format($kpi['ofertado'],0,',','.')) ?></div>
            <div class="kpi-sub">Pipeline total</div>
        </div>
        <div class="kpi-card" style="--kpi-c:#22c55e">
            <div class="kpi-label">Monto Aprobado</div>
            <div class="kpi-value">€<?= $e(number_format($kpi['aprobado'],0,',','.')) ?></div>
            <div class="kpi-sub"><?= $e($kpi['aceptadas']) ?> ofertas ganadas</div>
        </div>
        <div class="kpi-card" style="--kpi-c:#f43f5e">
            <div class="kpi-label">Monto Rechazado</div>
            <div class="kpi-value">€<?= $e(number_format($kpi['rechazado'],0,',','.')) ?></div>
            <div class="kpi-sub"><?= $e($kpi['rechazadas_count']) ?> ofertas perdidas</div>
        </div>
        <div class="kpi-card" style="--kpi-c:#f59e0b">
            <div class="kpi-label">Tasa de Éxito</div>
            <div class="kpi-value"><?= $e($kpi['tasa_exito'] ?? 0) ?>%</div>
            <div class="kpi-sub">Aceptadas / Total</div>
        </div>
        <?php
        $conversion = $kpi['ofertado'] > 0
            ? round(100 * $kpi['aprobado'] / $kpi['ofertado'], 1) : 0;
        ?>
        <div class="kpi-card" style="--kpi-c:#a855f7">
            <div class="kpi-label">Conversión €</div>
            <div class="kpi-value"><?= $e($conversion) ?>%</div>
            <div class="kpi-sub">Aprobado / Ofertado</div>
        </div>
    </div>

    <!-- ── Evolución mensual + Status ──────────────────────── -->
    <div class="chart-grid chart-grid-3" style="margin-bottom:18px">
        <div class="chart-card">
            <div class="chart-title">
                Evolución mensual
                <span><?= $e($f_anio) ?></span>
            </div>
            <div class="chart-container" style="height:260px">
                <canvas id="chartMensual"></canvas>
            </div>
        </div>
        <div class="chart-card">
            <div class="chart-title">Estado de Ofertas</div>
            <div class="chart-container" style="height:200px;display:flex;align-items:center;justify-content:center">
                <canvas id="chartStatus"></canvas>
            </div>
            <div class="status-legend">
                <?php foreach($statusData as $s): ?>
                <div class="legend-item">
                    <span class="legend-dot" style="background:<?= $e($s['color']) ?>"></span>
                    <span style="flex:1"><?= $e($s['nombre']) ?></span>
                    <span style="font-weight:700"><?= $e($s['total']) ?></span>
                    <span style="color:var(--text-muted);margin-left:8px;font-size:11.5px">€<?= $e(number_format($s['monto'],0,',','.')) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- ── Pipeline por etapa + Tiempo en etapa ──────────────── -->
    <div class="chart-grid chart-grid-2" style="margin-bottom:18px">
        <div class="chart-card">
            <div class="chart-title">Pipeline por Etapa del Proceso</div>
            <div class="chart-container" style="height:240px">
                <canvas id="chartProceso"></canvas>
            </div>
        </div>
        <div class="chart-card">
            <div class="chart-title">
                Tiempo Promedio por Etapa
                <span>días</span>
            </div>
            <?php if (!empty($tiempoEtapa)):
                $maxDias = (float) max(array_column($tiempoEtapa, 'dias_promedio')) ?: 1;
                $etapaColors = ['#4f8eff','#8b5cf6','#06b6d4','#f59e0b','#f97316','#ec4899','#22c55e'];
            ?>
            <div style="padding-top:6px">
                <?php foreach($tiempoEtapa as $i => $et):
                    $pct = round($et['dias_promedio'] / $maxDias * 100);
                    $c   = $etapaColors[$i % count($etapaColors)];
                    $alert = $et['dias_promedio'] >= 14;
                ?>
                <div class="etapa-row">
                    <div class="etapa-name"><?= $e($et['etapa_nombre']) ?></div>
                    <div class="etapa-bar-wrap">
                        <div class="etapa-bar" style="width:<?= $e($pct) ?>%;background:<?= $e($alert?'var(--red)':$c) ?>"></div>
                    </div>
                    <div class="etapa-dias" style="color:<?= $e($alert?'var(--red)':'var(--text)') ?>">
                        <?= $e($et['dias_promedio']) ?>d
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div style="text-align:center;padding:40px 0;color:var(--text-muted)">
                <i class="bi bi-hourglass" style="font-size:28px;display:block;margin-bottom:10px;opacity:.3"></i>
                <p style="font-size:13px">Los datos de tiempo aparecerán<br>conforme se registren movimientos.</p>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ── Ranking Clientes + Comerciales ───────────────────── -->
    <div class="chart-grid chart-grid-2">
        <!-- Top Clientes -->
        <div class="chart-card">
            <div class="chart-title">Top Clientes <span>por monto aprobado</span></div>
            <?php if (!empty($topCli)):
                $maxCli = (float) max(array_column($topCli,'aprobado')) ?: 1;
            ?>
            <table class="rank-table">
                <thead><tr>
                    <th>Cliente</th>
                    <th>Ops.</th>
                    <th>Aprobado</th>
                    <th>Tasa</th>
                </tr></thead>
                <tbody>
                <?php foreach($topCli as $i => $cl): ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:flex-start">
                            <span class="rank-num"><?= $e($i+1) ?></span>
                            <div>
                                <div style="font-weight:600;font-size:12.5px"><?= $e(mb_strimwidth($cl['cliente'],0,28,'…')) ?></div>
                                <div class="rank-bar-wrap">
                                    <div class="rank-bar" style="width:<?= $e(round($cl['aprobado']/$maxCli*100)) ?>%"></div>
                                </div>
                            </div>
                        </div>
                    </td>
                    <td style="font-size:12.5px;color:var(--text-dim)"><?= $e($cl['total_ops']) ?></td>
                    <td style="font-weight:700;font-size:12.5px;white-space:nowrap">€<?= $e(number_format($cl['aprobado'],0,',','.')) ?></td>
                    <td>
                        <?php $tc=floatval($cl['tasa']); ?>
                        <span style="font-size:12px;font-weight:700;color:<?= $e($tc>=50?'var(--green)':($tc>=25?'var(--amber)':'var(--red)')) ?>">
                            <?= $e($tc) ?>%
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="empty-state"><i class="bi bi-building"></i><p>Sin datos</p></div>
            <?php endif; ?>
        </div>

        <!-- Top Comerciales -->
        <div class="chart-card">
            <div class="chart-title">Equipo Comercial <span>por monto aprobado</span></div>
            <?php if (!empty($topVend)):
                $maxVend = (float) max(array_column($topVend,'aprobado')) ?: 1;
            ?>
            <table class="rank-table">
                <thead><tr>
                    <th>Comercial</th>
                    <th>Ops.</th>
                    <th>Aprobado</th>
                    <th>Tasa</th>
                </tr></thead>
                <tbody>
                <?php foreach($topVend as $i => $v): ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:flex-start">
                            <span class="rank-num"><?= $e($i+1) ?></span>
                            <div>
                                <div style="font-weight:600;font-size:12.5px"><?= $e($v['comercial']) ?></div>
                                <div class="rank-bar-wrap">
                                    <div class="rank-bar" style="width:<?= $e($maxVend>0?round($v['aprobado']/$maxVend*100):0) ?>%;background:#a855f7"></div>
                                </div>
                            </div>
                        </div>
                    </td>
                    <td style="font-size:12.5px;color:var(--text-dim)"><?= $e($v['total_ops']) ?></td>
                    <td style="font-weight:700;font-size:12.5px;white-space:nowrap">€<?= $e(number_format($v['aprobado'],0,',','.')) ?></td>
                    <td>
                        <?php $tv=floatval($v['tasa']); ?>
                        <span style="font-size:12px;font-weight:700;color:<?= $e($tv>=50?'var(--green)':($tv>=25?'var(--amber)':'var(--red)')) ?>">
                            <?= $e($tv) ?>%
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <div class="empty-state"><i class="bi bi-people"></i><p>Sin datos</p></div>
            <?php endif; ?>
        </div>
    </div>

</div><!-- /dash-wrap -->

<?php if ($margenes !== null) { require __DIR__ . '/margenes.php'; } ?>

<?= $json('dashboard-charts', $charts) ?>
