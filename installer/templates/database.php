<?php
defined('APP_ENTRY') || exit;
/**
 * @var callable $e
 * @var callable $url
 * @var string $csrfField
 * @var array<string, mixed> $form
 * @var list<string> $errors
 * @var array{errors: list<string>, warnings: list<string>, info: list<string>}|null $report
 */
?>
<h1>Base de datos</h1>
<p class="muted">
  El CRM usa <strong>MariaDB 10.4+ / MySQL 8+</strong>. Usa un usuario dedicado con privilegios
  <strong>solo sobre su base de datos</strong> (ver <code>database/crear_usuario_app.sql</code>), nunca <code>root</code>.
  Si la base de datos ya contiene un CRM anterior a la v1, se conservan sus datos y se actualiza.
</p>

<?php if ($errors !== []): ?>
  <div class="alert alert-fail" role="alert">
    No se puede continuar:
    <ul><?php foreach ($errors as $error): ?><li><?= $e($error) ?></li><?php endforeach; ?></ul>
  </div>
<?php endif; ?>
<?php if (!empty($report['warnings'])): ?>
  <div class="alert alert-warn">
    <ul><?php foreach ($report['warnings'] as $warning): ?><li><?= $e($warning) ?></li><?php endforeach; ?></ul>
  </div>
<?php endif; ?>

<form method="post" action="<?= $e($url('/install/database')) ?>" data-busy="Comprobando conexión…" autocomplete="off">
  <?= $csrfField ?>
  <div class="grid">
    <div>
      <label for="driver">Motor</label>
      <select id="driver" disabled><option>MariaDB / MySQL</option></select>
    </div>
    <div>
      <label for="port">Puerto</label>
      <input id="port" name="port" type="number" min="1" max="65535" required value="<?= $e($form['port'] ?? 3306) ?>">
    </div>
    <div class="full">
      <label for="host">Servidor <small>(normalmente 127.0.0.1 o localhost)</small></label>
      <input id="host" name="host" required value="<?= $e($form['host'] ?? '') ?>" spellcheck="false">
    </div>
    <div>
      <label for="database">Base de datos</label>
      <input id="database" name="database" required value="<?= $e($form['database'] ?? '') ?>" spellcheck="false">
    </div>
    <div>
      <label for="username">Usuario</label>
      <input id="username" name="username" required value="<?= $e($form['username'] ?? '') ?>" spellcheck="false">
    </div>
    <div class="full">
      <label for="password">Contraseña</label>
      <input id="password" name="password" type="password" autocomplete="new-password">
    </div>
  </div>
  <div class="actions">
    <a class="link" href="<?= $e($url('/install')) ?>">← Requisitos</a>
    <button class="btn" type="submit">Probar conexión y continuar</button>
  </div>
</form>
