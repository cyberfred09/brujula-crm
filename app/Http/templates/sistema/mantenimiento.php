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
 */
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>En mantenimiento — <?= $e($empresa['nombre'] ?? $siteName) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= $e($asset('favicon.svg')) ?>">
    <link href="<?= $e($asset('assets/css/fonts.css')) ?>" rel="stylesheet">
    <link href="<?= $e($asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>" rel="stylesheet">
    <link href="<?= $e($asset('assets/css/login.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="login-box">
    <div class="login-logo">
        <?php if ($logoUrl !== null): ?>
        <span class="login-company"><img src="<?= $e($logoUrl) ?>" alt="<?= $e($empresa['nombre'] ?? '') ?>"></span>
        <?php else: ?>
        <img src="<?= $e($asset('img/brujula.svg')) ?>" alt="" width="52" height="52">
        <?php endif; ?>
    </div>
    <h1 class="login-title">Estamos actualizando el CRM</h1>
    <p class="login-sub">Hay una versión nueva pendiente de instalar. Un administrador debe completar la
        actualización; vuelve a intentarlo en unos minutos.</p>
    <form method="POST" action="<?= $e($url('/logout')) ?>">
        <?= $csrfField ?>
        <button type="submit" class="btn-login"><i class="bi bi-box-arrow-left"></i> Cerrar sesión</button>
    </form>
    <div class="login-footer">
        <img src="<?= $e($asset('img/brujula.svg')) ?>" alt="" width="14" height="14"> <?= $e($siteName) ?>
    </div>
</div>
</body>
</html>
