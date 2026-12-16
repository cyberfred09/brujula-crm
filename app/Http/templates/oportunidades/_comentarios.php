<?php
defined('APP_ENTRY') || exit;
/**
 * Histórico de comentarios de una oportunidad (más reciente primero), compartido por la ficha y la edición.
 *
 * @var callable $e
 * @var list<array<string, mixed>> $comentarios
 */
?>
<?php if ($comentarios === []): ?>
<p class="com-vacio">Aún no hay comentarios.</p>
<?php else: ?>
<ul class="com-lista">
    <?php foreach ($comentarios as $c): ?>
    <li class="com-item">
        <div class="com-meta">
            <i class="bi bi-clock"></i> <?= $e(date('d/m/Y H:i', (int) strtotime((string) $c['created_at']))) ?>
            · <i class="bi bi-person"></i> <?= $e($c['usuario']) ?>
        </div>
        <div class="com-texto"><?= nl2br($e($c['texto'])) ?></div>
    </li>
    <?php endforeach; ?>
</ul>
<?php endif; ?>
