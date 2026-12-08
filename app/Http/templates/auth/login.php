<?php
defined('APP_ENTRY') || exit;
/**
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 * @var string $csrfField
 * @var string $nonce
 * @var string $username
 * @var string|null $error
 * @var string $next
 * @var string $msg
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
    <title>Iniciar sesión — <?= $e($empresa['nombre'] ?? $siteName) ?></title>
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
    <h1 class="login-title"><?= $e($empresa['nombre'] ?? 'Bienvenido') ?></h1>
    <p class="login-sub">Accede a tu cuenta para continuar</p>

    <?php if ($msg === 'expirada'): ?>
    <div class="alert alert-info">
        <i class="bi bi-clock"></i>
        <span>Tu sesión ha caducado o tus permisos han cambiado. Inicia sesión de nuevo.</span>
    </div>
    <?php elseif ($msg === 'logout'): ?>
    <div class="alert alert-info">
        <i class="bi bi-check-circle"></i>
        <span>Has cerrado sesión correctamente.</span>
    </div>
    <?php endif; ?>

    <?php if ($error): ?>
    <div class="alert alert-error" role="alert">
        <i class="bi bi-exclamation-circle-fill"></i>
        <span><?= $e($error) ?></span>
    </div>
    <?php endif; ?>

    <form method="POST" action="<?= $e($url('/login')) ?>" autocomplete="off">
        <?= $csrfField ?>
        <input type="hidden" name="next" value="<?= $e($next) ?>">

        <div class="form-group">
            <label for="username">Usuario o email</label>
            <div class="input-wrap">
                <i class="bi bi-person"></i>
                <input type="text" id="username" name="username" class="form-input"
                       placeholder="Nombre de usuario o email" maxlength="255"
                       value="<?= $e($username) ?>"
                       autocomplete="username" required autofocus>
            </div>
        </div>

        <div class="form-group">
            <label for="password">Contraseña</label>
            <div class="input-wrap">
                <i class="bi bi-lock"></i>
                <input type="password" id="password" name="password" class="form-input"
                       placeholder="Tu contraseña"
                       autocomplete="current-password" required>
                <button type="button" class="toggle-pass" data-toggle-password="password" tabindex="-1" aria-label="Mostrar u ocultar la contraseña">
                    <i class="bi bi-eye"></i>
                </button>
            </div>
        </div>

        <button type="submit" class="btn-login">
            <i class="bi bi-box-arrow-in-right"></i> Iniciar sesión
        </button>
    </form>

    <div class="login-footer">
        <img src="<?= $e($asset('img/brujula.svg')) ?>" alt="" width="14" height="14">
        <?= $e($siteName) ?>
    </div>
</div>
<script src="<?= $e($asset('assets/js/login.js')) ?>"></script>
</body>
</html>
