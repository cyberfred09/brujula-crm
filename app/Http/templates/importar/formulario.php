<?php
defined('APP_ENTRY') || exit;
/**
 * @var string $entidad
 * @var array<string, mixed> $cfg
 * @var list<array{titulo: string, obligatoria: bool, ayuda: string}> $columnas
 * @var bool $puedeActualizar
 * @var bool $soloSuyas
 * @var ?string $error
 * @var ?array{creadas: int, actualizadas: int, omitidas: int} $hecho
 * @var int $maxFilas
 */
$base = '/importar/' . $entidad;
$que = mb_strtolower($cfg['titulo']);
$porUna = ['oportunidades' => 'una oportunidad', 'clientes' => 'un cliente', 'proveedores' => 'un proveedor', 'contactos' => 'un contacto', 'equipo' => 'un comercial'][$entidad];
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Importar <?= $e($que) ?></h1>
        <p class="page-subtitle">Crea o actualiza muchos registros de una vez desde una hoja de Excel o un CSV</p>
    </div>
    <div class="imp-cab-acciones">
        <a class="btn-ghost" href="<?= $e($url('/importar')) ?>"><i class="bi bi-list-ol"></i> Qué importar y en qué orden</a>
        <a class="btn-ghost" href="<?= $e($url($cfg['lista'])) ?>"><i class="bi bi-arrow-left"></i> Volver a <?= $e($que) ?></a>
    </div>
</div>

<?php if ($hecho !== null): ?>
<div class="msg msg-ok imp-msg" role="status">
    <i class="bi bi-check-circle me-1"></i>
    Importación terminada: <strong><?= $e($hecho['creadas']) ?></strong> creados,
    <strong><?= $e($hecho['actualizadas']) ?></strong> actualizados y <?= $e($hecho['omitidas']) ?> omitidos.
    <a href="<?= $e($url($cfg['lista'])) ?>">Ver <?= $e($que) ?></a>
</div>
<?php endif; ?>
<?php if ($error !== null): ?>
<div class="msg msg-err imp-msg" role="alert"><i class="bi bi-exclamation-triangle me-1"></i><?= $e($error) ?></div>
<?php endif; ?>

<div class="imp-pasos">
    <section class="table-card imp-paso">
        <h2 class="imp-h"><span class="imp-num">1</span> Descarga la plantilla</h2>
        <p>Una fila por registro (<?= $e($porUna) ?>) debajo de los títulos. <?= $e($cfg['desc']) ?></p>
        <a class="btn-export" href="<?= $e($url($base . '/plantilla')) ?>"><i class="bi bi-file-earmark-excel"></i> Descargar plantilla .xlsx</a>
        <p class="imp-nota">También sirve un fichero <strong>exportado</strong> desde la lista de <?= $e($que) ?>: edítalo y vuelve a importarlo.</p>
    </section>

    <section class="table-card imp-paso">
        <h2 class="imp-h"><span class="imp-num">2</span> Sube el fichero</h2>
        <form method="POST" action="<?= $e($url($base)) ?>" enctype="multipart/form-data">
            <?= $csrfField ?>
            <label class="form-label-crm" for="imp_fichero">Fichero .xlsx o .csv (máximo 5 MB y <?= $e(number_format($maxFilas, 0, ',', '.')) ?> filas)</label>
            <input class="form-ctrl" id="imp_fichero" name="fichero" type="file" required
                   accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv">
            <fieldset class="imp-modo">
                <legend class="form-label-crm">Si un registro ya existe en el CRM</legend>
                <label><input type="radio" name="modo" value="omitir" checked> Omitir esa fila (no cambia nada)</label>
                <?php if ($puedeActualizar): ?>
                <label><input type="radio" name="modo" value="actualizar"> Actualizarlo con los datos de la hoja (las celdas vacías no borran nada)</label>
                <?php endif; ?>
            </fieldset>
            <button type="submit" class="btn-primary-crm"><i class="bi bi-eye"></i> Revisar antes de importar</button>
            <p class="imp-nota">Nada se guarda hasta que revises la vista previa y confirmes. Si alguna fila tiene un error, no se importa ninguna.</p>
        </form>
    </section>
</div>

<section class="table-card imp-columnas">
    <h2 class="imp-h">Columnas</h2>
    <?php if ($soloSuyas): ?>
    <p class="imp-nota">Solo puedes importar oportunidades en las que figures como comercial o como quien prepara la oferta.</p>
    <?php endif; ?>
    <table class="crm-table">
        <thead><tr><th>Columna</th><th>Obligatoria</th><th>Cómo rellenarla</th></tr></thead>
        <tbody>
        <?php foreach ($columnas as $c): ?>
            <tr>
                <td><strong><?= $e($c['titulo']) ?></strong></td>
                <td><?= $c['obligatoria'] ? '<span class="imp-ob">Sí</span>' : 'No' ?></td>
                <td><?= $e($c['ayuda']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
