<?php
defined('APP_ENTRY') || exit;
/**
 * @var callable $e
 * @var callable $url
 * @var string $csrfField
 * @var array<string, list<array{label: string, status: string, detail: string}>> $groups
 * @var bool $blocked
 * @var string|null $error
 * @var bool $keyOk
 * @var string $keyPath
 */
$labels = ['ok' => 'OK', 'warn' => 'AVISO', 'fail' => 'ERROR'];
?>
<h1>Bienvenido a Brújula CRM</h1>
<p class="muted">Comprobamos que el servidor cumple los requisitos y que ningún archivo interno es accesible desde Internet.</p>

<?php if ($error !== null): ?>
  <div class="alert alert-fail" role="alert"><?= $e($error) ?></div>
<?php endif; ?>

<?php if ($blocked): ?>
  <div class="alert alert-fail" role="alert">
    Hay requisitos sin cumplir (marcados como <strong>ERROR</strong>). Corrígelos y recarga esta página.
  </div>
<?php endif; ?>

<?php foreach ($groups as $group => $items): ?>
  <h2><?= $e($group) ?></h2>
  <table>
    <?php foreach ($items as $item): ?>
      <tr>
        <td><?= $e($item['label']) ?></td>
        <td><span class="badge b-<?= $e($item['status']) ?>"><?= $e($labels[$item['status']]) ?></span><?= $e($item['detail']) ?></td>
      </tr>
    <?php endforeach; ?>
  </table>
<?php endforeach; ?>

<?php if ($keyOk): ?>
  <div class="actions">
    <span class="muted">Clave verificada.</span>
    <a class="btn" href="<?= $e($url('/install/database')) ?>">Continuar →</a>
  </div>
<?php elseif (!$blocked): ?>
  <h2>Clave de instalación</h2>
  <p>
    Para demostrar que tienes acceso al servidor, se ha generado una clave en
    <span class="path"><?= $e($keyPath) ?></span>.
    Consúltala por SSH o SFTP, por ejemplo:
  </p>
  <pre>cat storage/install.key   # desde la carpeta de la aplicación</pre>
  <form method="post" action="<?= $e($url('/install')) ?>" data-busy="Verificando…" autocomplete="off">
    <?= $csrfField ?>
    <label for="install_key">Clave</label>
    <input class="key" id="install_key" name="install_key" required placeholder="xxxxxx-xxxxxx-xxxxxx-xxxxxx" spellcheck="false" autofocus>
    <div class="actions">
      <span class="muted">Se elimina automáticamente al terminar la instalación.</span>
      <button class="btn" type="submit">Verificar y continuar</button>
    </div>
  </form>
<?php endif; ?>
