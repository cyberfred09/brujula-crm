<?php
defined('APP_ENTRY') || exit;
/**
 * @var callable $e
 * @var callable $url
 * @var string $csrfField
 * @var array<string, mixed> $form
 * @var list<string> $errores
 * @var string $ok
 * @var string|null $logoUrl logo guardado actualmente
 * @var int $maxBytes
 */
?>
<div class="page-header">
    <div>
        <a class="back-link" href="<?= $e($url('/ajustes')) ?>"><i class="bi bi-arrow-left"></i> Ajustes</a>
        <h1 class="page-title">Empresa</h1>
        <p class="page-subtitle">Identifica a tu empresa en el CRM. El logo aparece arriba a la derecha en todas las páginas y en la pantalla de acceso.</p>
    </div>
</div>

<?php if ($ok === 'saved'): ?>
<div class="msg msg-ok"><i class="bi bi-check-circle-fill me-2"></i>Datos de la empresa guardados.</div>
<?php endif; ?>
<?php if ($errores !== []): ?>
<div class="msg msg-err" role="alert">
    <i class="bi bi-exclamation-circle-fill me-2"></i><?= $e(implode(' ', $errores)) ?>
</div>
<?php endif; ?>

<div class="settings-form">
    <form method="POST" action="<?= $e($url('/ajustes/empresa')) ?>" enctype="multipart/form-data" class="table-card settings-panel">
        <?= $csrfField ?>
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= $e($maxBytes) ?>">
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label-crm" for="emp_nombre">Nombre de la empresa o razón social *</label>
                <input class="form-ctrl" id="emp_nombre" name="nombre" required maxlength="150" value="<?= $e($form['nombre'] ?? '') ?>" autocomplete="organization">
            </div>
            <div class="col-md-6">
                <label class="form-label-crm" for="emp_telefono">Teléfono de contacto</label>
                <input class="form-ctrl" id="emp_telefono" name="telefono" type="tel" maxlength="50" value="<?= $e($form['telefono'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label-crm" for="emp_email">Email</label>
                <input class="form-ctrl" id="emp_email" name="email" type="email" maxlength="255" value="<?= $e($form['email'] ?? '') ?>">
            </div>
            <div class="col-12">
                <label class="form-label-crm" for="emp_web">Web</label>
                <input class="form-ctrl" id="emp_web" name="web" maxlength="255" placeholder="https://miempresa.com" value="<?= $e($form['web'] ?? '') ?>">
            </div>
            <div class="col-12">
                <label class="form-label-crm" for="emp_direccion">Dirección</label>
                <textarea class="form-ctrl" id="emp_direccion" name="direccion" rows="2" maxlength="500"><?= $e($form['direccion'] ?? '') ?></textarea>
            </div>

            <div class="col-12">
                <label class="form-label-crm" for="emp_logo">Logo</label>
                <div class="logo-field">
                    <div class="logo-field-preview">
                        <?php if ($logoUrl !== null): ?>
                        <img src="<?= $e($logoUrl) ?>" alt="Logo actual">
                        <?php else: ?>
                        <span>Sin logo</span>
                        <?php endif; ?>
                    </div>
                    <div class="logo-field-input">
                        <input class="form-ctrl" id="emp_logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp,image/gif">
                        <small class="cell-dim">PNG, JPG, WebP o GIF de hasta 2 MB. Mejor horizontal y con fondo transparente.</small>
                        <?php if ($logoUrl !== null): ?>
                        <label class="crm-check-label"><input type="checkbox" name="quitar_logo" value="1"> Quitar el logo</label>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="settings-actions">
            <a class="btn-ghost" href="<?= $e($url('/ajustes')) ?>">Cancelar</a>
            <button type="submit" class="btn-primary-crm"><i class="bi bi-check-lg"></i> Guardar</button>
        </div>
    </form>
</div>
