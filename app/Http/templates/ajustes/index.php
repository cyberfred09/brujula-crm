<?php
defined('APP_ENTRY') || exit;
/**
 * @var callable $e
 * @var callable $url
 * @var callable $can
 * @var bool $faltaConfigurar
 * @var string|null $actualizado
 */
$tarjetas = [
    ['/ajustes/empresa', 'ajustes.gestionar', 'bi-building-gear', 'Empresa', 'Nombre o razón social, datos de contacto y logo.'],
    ['/ajustes/etapas', 'catalogos.gestionar', 'bi-signpost-split', 'Etapas y estados', 'Columnas del Kanban y estados de la oferta (aceptada, rechazada…).'],
    ['/departamentos', 'catalogos.gestionar', 'bi-diagram-3', 'Departamentos', 'Áreas o líneas de negocio de las oportunidades.'],
    ['/paises', 'catalogos.gestionar', 'bi-globe2', 'Países', 'Países de clientes, proveedores y oportunidades.'],
    ['/ajustes/monedas', 'catalogos.gestionar', 'bi-currency-exchange', 'Monedas', 'Monedas que se pueden usar en las oportunidades (los totales siempre en euros).'],
    ['/usuarios', 'usuarios.gestionar', 'bi-shield-lock', 'Usuarios', 'Accesos al CRM y su rol (Lectura, Comercial, Jefe de ventas, Administrador).'],
    ['/auditoria', 'auditoria.ver', 'bi-journal-check', 'Auditoría', 'Registro inalterable de todo lo que se ha hecho en el CRM.'],
];
?>
<div class="page-header">
    <div><h1 class="page-title">Ajustes</h1><p class="page-subtitle">Configura el CRM para tu empresa</p></div>
</div>

<?php if ($actualizado !== null): ?>
<div class="msg msg-ok"><i class="bi bi-check-circle-fill me-2"></i>Base de datos actualizada: ya estás en la versión <?= $e($actualizado) ?>.</div>
<?php endif; ?>

<?php if ($faltaConfigurar): ?>
<div class="msg msg-warn setup-banner">
    <i class="bi bi-signpost-split me-2"></i>
    <span><strong>Primer paso:</strong> define las etapas del proceso y los estados de la oferta para poder trabajar con oportunidades.</span>
    <a class="btn-primary-crm" href="<?= $e($url('/ajustes/etapas')) ?>">Configurar etapas</a>
</div>
<?php endif; ?>

<div class="settings-grid">
    <?php foreach ($tarjetas as [$ruta, $permiso, $icono, $titulo, $texto]): ?>
    <?php if ($can($permiso)): ?>
    <a class="settings-card" href="<?= $e($url($ruta)) ?>">
        <i class="bi <?= $e($icono) ?>"></i>
        <span class="settings-card-title"><?= $e($titulo) ?></span>
        <span class="settings-card-text"><?= $e($texto) ?></span>
    </a>
    <?php endif; ?>
    <?php endforeach; ?>
</div>
