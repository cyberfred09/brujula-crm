<?php
defined('APP_ENTRY') || exit;
/** @var array<string, array<string, mixed>> $entidades las que el usuario puede importar, en orden */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Importar desde Excel</h1>
        <p class="page-subtitle">Si empiezas de cero, sigue este orden: cada paso usa los datos del anterior</p>
    </div>
</div>

<ol class="imp-orden">
<?php foreach ($entidades as $clave => $ent): ?>
    <li class="table-card">
        <a href="<?= $e($url('/importar/' . $clave)) ?>">
            <i class="bi <?= $e($ent['icono']) ?>"></i>
            <span><strong><?= $e($ent['titulo']) ?></strong><small><?= $e($ent['desc']) ?></small></span>
            <i class="bi bi-chevron-right imp-flecha"></i>
        </a>
    </li>
<?php endforeach; ?>
</ol>
