<?php
defined('APP_ENTRY') || exit;
/**
 * @var callable $e
 * @var callable $url
 * @var string $csrfField
 * @var array<string, string> $form
 * @var list<string> $errors
 * @var array{errors?: list<string>, warnings?: list<string>, info?: list<string>} $dbReport
 * @var list<string> $timezones
 */
?>
<h1>Administrador</h1>
<p class="muted">Último paso: la dirección del CRM y tu usuario de acceso.</p>

<?php if (!empty($dbReport['info']) || !empty($dbReport['warnings'])): ?>
  <div class="alert alert-ok">
    Conexión verificada.
    <ul>
      <?php foreach ($dbReport['info'] ?? [] as $info): ?><li><?= $e($info) ?></li><?php endforeach; ?>
      <?php foreach ($dbReport['warnings'] ?? [] as $warning): ?><li>⚠ <?= $e($warning) ?></li><?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<?php if ($errors !== []): ?>
  <div class="alert alert-fail" role="alert">
    <ul><?php foreach ($errors as $error): ?><li><?= $e($error) ?></li><?php endforeach; ?></ul>
  </div>
<?php endif; ?>

<form method="post" action="<?= $e($url('/install/admin')) ?>" data-busy="Instalando… (no cierres la página)">
  <?= $csrfField ?>
  <h2>Sitio</h2>
  <div class="grid">
    <div>
      <label for="site_url">URL pública</label>
      <input id="site_url" name="site_url" type="url" required value="<?= $e($form['site_url']) ?>">
    </div>
    <div>
      <label for="timezone">Zona horaria</label>
      <select id="timezone" name="timezone">
        <?php foreach ($timezones as $tz): ?>
          <option value="<?= $e($tz) ?>"<?= $tz === $form['timezone'] ? ' selected' : '' ?>><?= $e($tz) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

  <h2>Administrador <small class="muted">(rol Administrador, acceso total)</small></h2>
  <div class="grid">
    <div>
      <label for="username">Usuario de acceso <small>(3-50: letras, números, . _ -)</small></label>
      <input id="username" name="username" required pattern="[A-Za-z0-9._\-]{3,50}" maxlength="50" value="<?= $e($form['username']) ?>" autocomplete="username" spellcheck="false">
    </div>
    <div>
      <label for="nombre_completo">Nombre completo</label>
      <input id="nombre_completo" name="nombre_completo" required maxlength="150" value="<?= $e($form['nombre_completo']) ?>" autocomplete="name">
    </div>
    <div class="full">
      <label for="email">Email</label>
      <input id="email" name="email" type="email" required value="<?= $e($form['email']) ?>" autocomplete="email">
    </div>
    <div>
      <label for="password">Contraseña <small>(mín. 12 caracteres)</small></label>
      <input id="password" name="password" type="password" required minlength="12" autocomplete="new-password">
    </div>
    <div>
      <label for="password_confirm">Repite la contraseña</label>
      <input id="password_confirm" name="password_confirm" type="password" required minlength="12" autocomplete="new-password">
    </div>
  </div>

  <div class="actions">
    <a class="link" href="<?= $e($url('/install/empresa')) ?>">← Tu empresa</a>
    <button class="btn" type="submit">Instalar</button>
  </div>
</form>
