<?php
defined('APP_ENTRY') || exit;
/**
 * Selección de informe A4 y filtros. Cada informe se abre en una pestaña nueva lista para imprimir.
 *
 * @var callable $e
 * @var callable $url
 * @var array<string, array{titulo: string, descripcion: string}> $informes
 * @var list<int> $anios
 * @var list<array<string, mixed>> $comerciales
 * @var list<array<string, mixed>> $deptos
 * @var bool $verTodas
 */
$iconos = [
    'resumen' => 'bi-clipboard-data', 'vendedores' => 'bi-person-badge', 'beneficio' => 'bi-graph-up-arrow', 'costes' => 'bi-receipt',
    'departamentos' => 'bi-diagram-3', 'embudo' => 'bi-funnel', 'seguimiento' => 'bi-alarm', 'clientes' => 'bi-building',
    'resultados' => 'bi-trophy', 'paises' => 'bi-globe2',
];
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><i class="bi bi-printer"></i> Informes</h1>
        <p class="page-subtitle">Cada informe ocupa una hoja A4 con el logo de tu empresa. Ábrelo y pulsa «Imprimir» o «Guardar como PDF».</p>
    </div>
</div>

<form class="informes-filtros" method="get" action="<?= $e($url('/informes/vendedores')) ?>" target="_blank" id="form-informe">
    <div class="informes-filtros-campos">
        <label>Año
            <select name="anio" class="form-select form-select-sm">
                <?php foreach ($anios as $a): ?>
                <option value="<?= $e($a) ?>"><?= $e($a) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php if ($verTodas): ?>
        <label>Comercial
            <select name="comercial" class="form-select form-select-sm">
                <option value="">Todo el equipo</option>
                <?php foreach ($comerciales as $c): ?>
                <option value="<?= $e($c['id']) ?>"><?= $e(trim((string) $c['nombre_completo'])) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php endif; ?>
        <label>Departamento
            <select name="dep" class="form-select form-select-sm">
                <option value="">Todos</option>
                <?php foreach ($deptos as $d): ?>
                <option value="<?= $e($d['id']) ?>"><?= $e($d['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>
    <?php if ($informes === []): ?>
    <p class="text-muted">Tu rol no tiene acceso a ningún informe.</p>
    <?php endif; ?>
    <div class="informes-grid">
        <?php foreach ($informes as $tipo => $inf): ?>
        <button type="submit" class="informe-card" formaction="<?= $e($url('/informes/' . $tipo)) ?>">
            <i class="bi <?= $e($iconos[$tipo] ?? 'bi-file-earmark-text') ?>"></i>
            <strong><?= $e($inf['titulo']) ?></strong>
            <span><?= $e($inf['descripcion']) ?></span>
        </button>
        <?php endforeach; ?>
    </div>
    <?php if ($verTodas): ?>
    <p class="informes-nota"><i class="bi bi-info-circle"></i> En «Por vendedor», si eliges un comercial se genera su hoja individual; con «Todo el equipo», la comparativa.</p>
    <?php endif; ?>
</form>
