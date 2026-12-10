<?php
defined('APP_ENTRY') || exit;
/**
 * Hoja A4 de un informe: cabecera con el logo de la empresa, cuerpo (informes/partes/<parte>.php) y pie
 * con el logo de Brújula. La barra superior solo se ve en pantalla.
 *
 * @var callable $e
 * @var callable $url
 * @var callable $asset
 * @var string $siteName
 * @var string $version
 * @var array<string, mixed>|null $empresa
 * @var string|null $logoUrl
 * @var string $tipo
 * @var string $parte
 * @var string $tituloInforme
 * @var string $periodo
 * @var string $subtitulo
 * @var bool $horizontal
 * @var list<string> $filtrosTexto
 * @var string $generadoPor
 * @var string $generadoEl
 */
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $e($tituloInforme) ?> · <?= $e($subtitulo) ?> — <?= $e($empresa['nombre'] ?? $siteName) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= $e($asset('favicon.svg')) ?>">
    <link href="<?= $e($asset('assets/css/fonts.css')) ?>" rel="stylesheet">
    <link href="<?= $e($asset('assets/css/informe-a4.css')) ?>" rel="stylesheet">
    <?php if ($horizontal): ?>
    <link href="<?= $e($asset('assets/css/informe-a4-horizontal.css')) ?>" rel="stylesheet">
    <?php endif; ?>
</head>
<body class="<?= $horizontal ? 'a4-horizontal' : 'a4-vertical' ?>">
<div class="barra-pantalla">
    <a href="<?= $e($url($volver ?? '/informes')) ?>" class="btn-barra">← <?= isset($volver) ? 'Volver' : 'Informes' ?></a>
    <span>Vista previa A4<?= $horizontal ? ' (horizontal)' : '' ?>. En el diálogo, elige «Guardar como PDF» para obtener el fichero.</span>
    <button type="button" class="btn-barra btn-imprimir" id="btn-imprimir">Imprimir / Guardar como PDF</button>
</div>

<main class="hoja">
    <header class="hoja-cabecera">
        <div class="hoja-empresa">
            <?php if ($logoUrl !== null): ?>
            <img src="<?= $e($logoUrl) ?>" alt="<?= $e($empresa['nombre'] ?? '') ?>" class="hoja-logo-empresa">
            <?php endif; ?>
            <?php if ($empresa !== null): ?>
            <div class="hoja-empresa-nombre"><?= $e($empresa['nombre']) ?></div>
            <?php endif; ?>
        </div>
        <div class="hoja-titulo">
            <h1><?= $e($tituloInforme) ?></h1>
            <div class="hoja-periodo"><?= $e($subtitulo) ?></div>
            <?php if ($filtrosTexto !== []): ?>
            <div class="hoja-filtros"><?= $e(implode(' · ', $filtrosTexto)) ?></div>
            <?php endif; ?>
        </div>
    </header>

    <section class="hoja-cuerpo">
        <?php require __DIR__ . '/partes/' . $parte . '.php'; ?>
    </section>

    <footer class="hoja-pie">
        <div class="hoja-pie-marca">
            <img src="<?= $e($asset('img/brujula.svg')) ?>" alt="" width="14" height="14">
            <span><?= $e($siteName) ?> <?= $e($version) ?></span>
        </div>
        <div>Generado el <?= $e($generadoEl) ?><?= $generadoPor !== '' ? ' por ' . $e($generadoPor) : '' ?></div>
    </footer>
</main>
<script src="<?= $e($asset('assets/js/informe.js')) ?>"></script>
</body>
</html>
