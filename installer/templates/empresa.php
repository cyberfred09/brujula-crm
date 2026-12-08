<?php
defined('APP_ENTRY') || exit;
/**
 * @var callable $e
 * @var callable $url
 * @var string $csrfField
 * @var array<string, ?string> $form
 * @var list<string> $errors
 * @var string|null $logoPreview data: URI del logo ya subido
 * @var int $maxBytes
 */
?>
<h1>Tu empresa</h1>
<p class="muted">
  Estos datos identifican a tu empresa en el CRM. El logo aparecerá arriba a la derecha en todas las páginas.
  Podrás cambiarlos cuando quieras en <strong>Ajustes → Empresa</strong>.
</p>

<?php if ($errors !== []): ?>
  <div class="alert alert-fail" role="alert">
    <ul><?php foreach ($errors as $error): ?><li><?= $e($error) ?></li><?php endforeach; ?></ul>
  </div>
<?php endif; ?>

<form method="post" action="<?= $e($url('/install/empresa')) ?>" enctype="multipart/form-data" data-busy="Guardando…">
  <?= $csrfField ?>
  <input type="hidden" name="MAX_FILE_SIZE" value="<?= $e($maxBytes) ?>">
  <div class="grid">
    <div class="full">
      <label for="nombre">Nombre de la empresa o razón social</label>
      <input id="nombre" name="nombre" required maxlength="150" value="<?= $e($form['nombre'] ?? '') ?>" autocomplete="organization" autofocus>
    </div>
    <div>
      <label for="telefono">Teléfono de contacto <small>(opcional)</small></label>
      <input id="telefono" name="telefono" type="tel" maxlength="50" value="<?= $e($form['telefono'] ?? '') ?>" autocomplete="tel">
    </div>
    <div>
      <label for="email">Email <small>(opcional)</small></label>
      <input id="email" name="email" type="email" maxlength="255" value="<?= $e($form['email'] ?? '') ?>" autocomplete="email">
    </div>
    <div class="full">
      <label for="web">Web <small>(opcional)</small></label>
      <input id="web" name="web" maxlength="255" placeholder="https://miempresa.com" value="<?= $e($form['web'] ?? '') ?>" autocomplete="url" spellcheck="false">
    </div>
    <div class="full">
      <label for="direccion">Dirección <small>(opcional)</small></label>
      <textarea id="direccion" name="direccion" rows="2" maxlength="500" autocomplete="street-address"><?= $e($form['direccion'] ?? '') ?></textarea>
    </div>
  </div>

  <h2>Logo <small class="muted">(opcional)</small></h2>
  <div class="logo-row">
    <div class="logo-preview<?= $logoPreview === null ? ' is-empty' : '' ?>" id="logo-preview">
      <?php if ($logoPreview !== null): ?>
        <img src="<?= $e($logoPreview) ?>" alt="Logo de la empresa">
      <?php else: ?>
        <span>Sin logo</span>
      <?php endif; ?>
    </div>
    <div class="logo-input">
      <label for="logo"><?= $logoPreview === null ? 'Sube tu logo' : 'Cambiar el logo' ?></label>
      <input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp,image/gif">
      <p class="muted small">PNG, JPG, WebP o GIF de hasta 2 MB. Mejor horizontal y con fondo transparente;
        se ajusta automáticamente a la barra superior.</p>
      <?php if ($logoPreview !== null): ?>
        <label class="check"><input type="checkbox" name="quitar_logo" value="1"> Quitar el logo</label>
      <?php endif; ?>
    </div>
  </div>

  <h2>Países y monedas</h2>
  <label class="check"><input type="checkbox" name="paises" value="1"<?= ($form['paises'] ?? true) ? ' checked' : '' ?>>
    Cargar todos los países del mundo (249, ISO 3166-1, en español)</label>
  <label class="check"><input type="checkbox" name="monedas" value="1"<?= ($form['monedas'] ?? true) ? ' checked' : '' ?>>
    Cargar todas las monedas del mundo (153, ISO 4217, con tipo de cambio diario)</label>
  <p class="muted small">Los países se usan en clientes y proveedores; las monedas, en las oportunidades (los totales
    siempre se calculan en euros). Si no los cargas ahora, podrás añadirlos uno a uno o todos de una vez desde Ajustes.</p>

  <div class="actions">
    <a class="link" href="<?= $e($url('/install/database')) ?>">← Base de datos</a>
    <button class="btn" type="submit">Continuar →</button>
  </div>
</form>
