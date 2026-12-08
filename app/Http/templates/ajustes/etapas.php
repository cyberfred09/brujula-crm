<?php
defined('APP_ENTRY') || exit;
/**
 * @var callable $e
 * @var callable $url
 * @var string $csrfField
 * @var list<array<string, mixed>> $etapas
 * @var list<array<string, mixed>> $estados
 * @var array<string, string> $tipos
 * @var array{etapa: list<array{0: string, 1: string, 2: int}>, estado: list<array{0: string, 1: string, 2: string}>} $plantilla
 * @var string $ok
 * @var string $err
 */
$vacio = $etapas === [] && $estados === [];
$mensajes = [
    'created' => 'Creado.', 'updated' => 'Guardado.', 'deleted' => 'Eliminado.',
    'template' => 'Plantilla básica cargada. Puedes renombrar, reordenar o borrar lo que no te sirva.',
];
$tipoColor = ['en_curso' => 'var(--accent)', 'aceptada' => 'var(--green)', 'rechazada' => 'var(--red)'];

/** Tabla de una clase (etapa | estado). */
$tabla = static function (string $clase, array $filas) use ($e, $url, $tipos, $tipoColor, $csrfField): void {
    $total = count($filas);
    ?>
    <div class="table-card">
    <table class="crm-table">
        <thead>
            <tr>
                <th style="width:70px">Orden</th>
                <th>Nombre</th>
                <th><?= $clase === 'etapa' ? 'Cierre' : 'Tipo' ?></th>
                <th style="text-align:right">Oportunidades</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php if ($filas === []): ?>
        <tr><td colspan="5"><div class="empty-state"><i class="bi bi-signpost-split"></i>
            <p><?= $clase === 'etapa' ? 'Aún no hay etapas.' : 'Aún no hay estados.' ?></p></div></td></tr>
        <?php endif; ?>
        <?php foreach ($filas as $i => $f): $id = (int) $f['id']; ?>
        <tr>
            <td>
                <div class="order-btns">
                    <?php foreach (['subir' => ['bi-arrow-up', $i > 0], 'bajar' => ['bi-arrow-down', $i < $total - 1]] as $dir => [$icono, $activo]): ?>
                    <form method="POST" action="<?= $e($url("/ajustes/{$clase}/{$id}/mover")) ?>">
                        <?= $csrfField ?>
                        <input type="hidden" name="direccion" value="<?= $e($dir) ?>">
                        <button type="submit" class="btn-row" title="<?= $e(ucfirst($dir)) ?>" <?= $activo ? '' : 'disabled' ?>><i class="bi <?= $e($icono) ?>"></i></button>
                    </form>
                    <?php endforeach; ?>
                </div>
            </td>
            <td>
                <span class="stage-dot" style="background:<?= $e($f['color']) ?>"></span>
                <span style="font-weight:600"><?= $e($f['nombre']) ?></span>
            </td>
            <td>
                <?php if ($clase === 'etapa'): ?>
                    <?php if ((int) $f['es_final'] === 1): ?><span class="stage-tag" style="color:var(--green)"><i class="bi bi-flag-fill"></i> Etapa final</span><?php else: ?><span class="cell-dim">—</span><?php endif; ?>
                <?php else: ?>
                    <span class="stage-tag" style="color:<?= $e($tipoColor[$f['tipo']] ?? 'var(--text-dim)') ?>"><?= $e($tipos[$f['tipo']] ?? $f['tipo']) ?></span>
                <?php endif; ?>
            </td>
            <td style="text-align:right;font-weight:700"><?= (int) $f['total_ops'] ?></td>
            <td>
                <div class="row-actions">
                    <a href="#" class="btn-row" title="Editar" data-action="catalogo-editar" data-args="<?= $e(json_encode([$clase, $f])) ?>"><i class="bi bi-pencil"></i></a>
                    <?php if ((int) $f['total_ops'] === 0): ?>
                    <button type="button" class="btn-row danger" title="Eliminar" data-action="delete"
                            data-url="<?= $e($url("/ajustes/{$clase}/{$id}/eliminar")) ?>" data-name="<?= $e($f['nombre']) ?>"><i class="bi bi-trash"></i></button>
                    <?php else: ?>
                    <button type="button" class="btn-row" style="opacity:.3;cursor:not-allowed" title="En uso, no se puede eliminar" disabled><i class="bi bi-lock"></i></button>
                    <?php endif; ?>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php
};
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= $e($url('/ajustes')) ?>"><i class="bi bi-arrow-left"></i> Ajustes</a>
        <h1 class="page-title">Etapas y estados</h1>
        <p class="page-subtitle">Las etapas son las columnas del Kanban; los estados indican cómo va la oferta.</p>
    </div>
</div>

<?php if (isset($mensajes[$ok])): ?>
<div class="msg msg-ok"><i class="bi bi-check-circle-fill me-2"></i><?= $e($mensajes[$ok]) ?></div>
<?php endif; ?>
<?php if ($err === 'in_use'): ?>
<div class="msg msg-err"><i class="bi bi-exclamation-circle-fill me-2"></i>No se puede eliminar: hay oportunidades que lo usan.</div>
<?php elseif ($err === 'not_empty'): ?>
<div class="msg msg-err"><i class="bi bi-exclamation-circle-fill me-2"></i>La plantilla solo se puede cargar cuando no hay ninguna etapa ni ningún estado.</div>
<?php endif; ?>

<?php if ($vacio): ?>
<div class="setup-card">
    <div>
        <h2><i class="bi bi-signpost-split"></i> Define tu proceso de ventas</h2>
        <p>Crea tus propias etapas y estados con los botones de cada sección, o empieza con una plantilla básica que podrás modificar:</p>
        <p class="cell-dim">
            <strong>Etapas:</strong> <?= $e(implode(' → ', array_column($plantilla['etapa'], 0))) ?><br>
            <strong>Estados:</strong> <?= $e(implode(', ', array_column($plantilla['estado'], 0))) ?>
        </p>
    </div>
    <form method="POST" action="<?= $e($url('/ajustes/etapas/plantilla')) ?>">
        <?= $csrfField ?>
        <button type="submit" class="btn-primary-crm"><i class="bi bi-magic"></i> Usar la plantilla básica</button>
    </form>
</div>
<?php endif; ?>

<div class="settings-section">
    <div class="settings-section-head">
        <div>
            <h2>Etapas del proceso</h2>
            <p class="cell-dim">Marca como <strong>etapa final</strong> la de cierre: sus oportunidades no aparecen como vencidas y cierran el ciclo de ventas.</p>
        </div>
        <button type="button" class="btn-primary-crm" data-action="catalogo-nuevo" data-args='["etapa"]'><i class="bi bi-plus-lg"></i> Nueva etapa</button>
    </div>
    <?php $tabla('etapa', $etapas); ?>
</div>

<div class="settings-section">
    <div class="settings-section-head">
        <div>
            <h2>Estados de la oferta</h2>
            <p class="cell-dim">El <strong>tipo</strong> da significado al estado: las ofertas <em>aceptadas</em> cuentan como éxito y su precio es el importe aprobado.</p>
        </div>
        <button type="button" class="btn-primary-crm" data-action="catalogo-nuevo" data-args='["estado"]'><i class="bi bi-plus-lg"></i> Nuevo estado</button>
    </div>
    <?php $tabla('estado', $estados); ?>
</div>

<!-- Modal crear/editar etapa o estado -->
<div class="modal fade modal-crm" id="modalCatalogo" tabindex="-1">
    <div class="modal-dialog modal-sm"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title"><i class="bi bi-signpost-split" style="color:var(--accent);margin-right:8px"></i><span id="catTitle">Nueva etapa</span></h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <form method="POST" id="catForm" data-url-etapa="<?= $e($url('/ajustes/etapa/guardar')) ?>" data-url-estado="<?= $e($url('/ajustes/estado/guardar')) ?>">
            <?= $csrfField ?>
            <input type="hidden" name="id" id="cat_id">
            <div class="modal-body"><div class="row g-3">
                <div class="col-12">
                    <label class="form-label-crm" for="cat_nombre">Nombre *</label>
                    <input type="text" class="form-ctrl" name="nombre" id="cat_nombre" required maxlength="100">
                </div>
                <div class="col-12">
                    <label class="form-label-crm" for="cat_color">Color</label>
                    <input type="color" class="form-ctrl form-color" name="color" id="cat_color" value="#4f8eff">
                </div>
                <div class="col-12" id="cat_final_wrap">
                    <label class="crm-check-label"><input type="checkbox" name="es_final" id="cat_final" value="1"> Etapa final (cierre del ciclo)</label>
                </div>
                <div class="col-12" id="cat_tipo_wrap">
                    <label class="form-label-crm" for="cat_tipo">Tipo *</label>
                    <select class="form-ctrl" name="tipo" id="cat_tipo">
                        <?php foreach ($tipos as $valor => $etiqueta): ?>
                        <option value="<?= $e($valor) ?>"><?= $e($etiqueta) ?></option>
                        <?php endforeach; ?>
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
