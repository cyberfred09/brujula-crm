<?php
defined('APP_ENTRY') || exit;
/**
 * Layout común del CRM (antes _header.php + _footer.php).
 *
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 * @var string $csrfField
 * @var string $csrfToken
 * @var array<string, mixed> $user
 * @var string $title
 * @var string $content
 * @var list<array{label: string, path: string, icon: string, active: bool}> $nav
 * @var list<string> $pageCss
 * @var list<string> $pageJs
 * @var array{label: string, href?: string, modal?: string}|null $btnNuevo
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
    <meta name="csrf-token" content="<?= $e($csrfToken) ?>">
    <meta name="base-url" content="<?= $e(rtrim($url('/'), '/')) ?>">
    <title><?= $e($title) ?> — <?= $e($siteName) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= $e($asset('favicon.svg')) ?>">
    <link href="<?= $e($asset('assets/css/fonts.css')) ?>" rel="stylesheet">
    <link href="<?= $e($asset('assets/vendor/bootstrap/bootstrap.min.css')) ?>" rel="stylesheet">
    <link href="<?= $e($asset('assets/vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>" rel="stylesheet">
    <link href="<?= $e($asset('assets/css/crm.css')) ?>" rel="stylesheet">
    <?php foreach ($pageCss as $css): ?>
    <link href="<?= $e($asset('assets/css/' . $css)) ?>" rel="stylesheet">
    <?php endforeach; ?>
</head>
<body>
<header class="topbar">
    <a href="<?= $e($url('/')) ?>" class="topbar-brand" title="<?= $e($siteName) ?>">
        <img src="<?= $e($asset('img/brujula.svg')) ?>" alt="" width="30" height="30">
        <span class="topbar-brand-name">Brújula<span>CRM</span></span>
    </a>
    <nav class="topbar-nav">
        <?php foreach ($nav as $item): ?>
        <a href="<?= $e($url($item['path'])) ?>" class="<?= $item['active'] ? 'active' : '' ?>" title="<?= $e($item['label']) ?>">
            <i class="bi <?= $e($item['icon']) ?>"></i> <span><?= $e($item['label']) ?></span>
        </a>
        <?php endforeach; ?>
    </nav>
    <div class="topbar-actions">
        <?php if ($btnNuevo !== null): ?>
        <a href="<?= $e($btnNuevo['href'] ?? '#') ?>"
           <?php if (isset($btnNuevo['modal'])): ?>data-bs-toggle="modal" data-bs-target="<?= $e($btnNuevo['modal']) ?>"<?php endif; ?>
           <?php if (isset($btnNuevo['action'])): ?>data-action="<?= $e($btnNuevo['action']) ?>"<?php endif; ?>
           class="btn-primary-crm">
            <i class="bi bi-plus-lg"></i> <?= $e($btnNuevo['label']) ?>
        </a>
        <?php endif; ?>
        <div class="user-menu">
            <div class="user-info d-none d-sm-block">
                <div class="user-name"><?= $e($user['nombre_completo'] ?? $user['username'] ?? '') ?></div>
                <div class="user-role">
                    <?php if (($user['role_slug'] ?? '') === 'full-access'): ?><i class="bi bi-shield-fill text-role-admin"></i><?php endif; ?>
                    <?= $e($user['role_name'] ?? '') ?>
                </div>
            </div>
            <form method="POST" action="<?= $e($url('/logout')) ?>" class="d-inline">
                <?= $csrfField ?>
                <button type="submit" class="topbar-icon-btn topbar-icon-btn--danger" title="Cerrar sesión" aria-label="Cerrar sesión">
                    <i class="bi bi-box-arrow-right"></i>
                </button>
            </form>
        </div>
        <?php if ($empresa !== null): ?>
        <div class="topbar-company" title="<?= $e($empresa['nombre']) ?>">
            <?php if ($logoUrl !== null): ?>
            <img src="<?= $e($logoUrl) ?>" alt="<?= $e($empresa['nombre']) ?>">
            <?php else: ?>
            <span class="topbar-company-name"><?= $e($empresa['nombre']) ?></span>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</header>

<?php if (!empty($alertaAuditoria)): ?>
<div class="flash-wrap">
    <div class="alert alert-danger mb-0" role="alert">
        <i class="bi bi-shield-exclamation"></i>
        <strong>La verificación automática ha detectado que el registro de auditoría ha sido alterado.</strong>
        Revísalo en <a href="<?= $e($url('/auditoria')) ?>">Auditoría</a> y ejecuta <code>php console audit:verify</code>.
    </div>
</div>
<?php endif; ?>

<?php if (!empty($flash)): ?>
<div class="flash-wrap">
    <div class="alert alert-<?= $e($flash['type'] ?? 'info') ?> mb-0"><?= $e($flash['message'] ?? '') ?></div>
</div>
<?php endif; ?>

<?= $content ?>

<script src="<?= $e($asset('assets/vendor/bootstrap/bootstrap.bundle.min.js')) ?>"></script>
<script src="<?= $e($asset('assets/js/crm.js')) ?>"></script>
<?php foreach ($pageJs as $js): ?>
<script src="<?= $e($asset('assets/js/' . $js)) ?>"></script>
<?php endforeach; ?>
</body>
</html>
