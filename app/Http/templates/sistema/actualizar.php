<?php
defined('APP_ENTRY') || exit;
/**
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 * @var string $csrfField
 * @var string $siteName
 * @var array<string, mixed>|null $empresa
 * @var string|null $logoUrl
 * @var string $version
 * @var string|null $actual
 * @var string $objetivo
 * @var list<string> $pendientes
 * @var list<string> $modificadas
 * @var string|null $error
 */
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Actualizar — <?= $e($siteName) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= $e($asset('favicon.svg')) ?>">
    <link href="<?= $e($asset('assets/css/fonts.css')) ?>" rel="stylesheet">
    <link href="<?= $e($asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>" rel="stylesheet">
    <link href="<?= $e($asset('assets/css/login.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="login-box login-box-wide">
    <div class="login-logo"><img src="<?= $e($asset('img/brujula.svg')) ?>" alt="" width="52" height="52"></div>
    <h1 class="login-title">Actualizar a <?= $e($siteName) ?> <?= $e($version) ?></h1>
    <p class="login-sub">Los archivos ya son de la versión nueva; falta poner al día la base de datos.</p>

    <?php if ($error !== null): ?>
    <div class="alert alert-error"><i class="bi bi-exclamation-triangle"></i><span><?= $e($error) ?></span></div>
    <?php endif; ?>

    <ul class="update-list">
        <li><span>Esquema actual</span><code><?= $e($actual ?? '—') ?></code></li>
        <li><span>Esquema nuevo</span><code><?= $e($objetivo) ?></code></li>
        <?php foreach ($pendientes as $p): ?>
        <li><span><i class="bi bi-arrow-right-short"></i> Pendiente</span><code><?= $e($p) ?></code></li>
        <?php endforeach; ?>
    </ul>

    <?php if ($modificadas !== []): ?>
    <div class="alert alert-error"><i class="bi bi-shield-exclamation"></i>
        <span>Estas migraciones ya aplicadas han cambiado: <?= $e(implode(', ', $modificadas)) ?>. No se puede actualizar
        hasta subir los archivos correctos.</span></div>
    <?php else: ?>
    <div class="alert alert-info"><i class="bi bi-database-down"></i>
        <span><strong>Antes, haz una copia de la base de datos</strong> (desde el panel de tu hosting, p. ej. «Exportar» en
        phpMyAdmin). Mientras tanto, el resto de usuarios verá «en mantenimiento».</span></div>
    <form method="POST" action="<?= $e($url('/actualizar')) ?>">
        <?= $csrfField ?>
        <button type="submit" class="btn-login"><i class="bi bi-arrow-repeat"></i> Actualizar la base de datos</button>
    </form>
    <?php endif; ?>

    <div class="login-footer">
        <img src="<?= $e($asset('img/brujula.svg')) ?>" alt="" width="14" height="14"> <?= $e($siteName) ?>
    </div>
</div>
</body>
</html>
