<?php
defined('APP_ENTRY') || exit;
/**
 * @var callable $e
 * @var callable $url
 * @var string $csrfField
 * @var list<array{codigo: string, nombre: string, simbolo: string, decimales: int, activa: bool, oportunidades: int}> $monedas
 * @var array<string, string> $disponibles código => nombre
 * @var int $total
 * @var string $base
 * @var string $ok
 * @var int $nuevas
 */
$mensajes = [
    'added' => 'Moneda añadida.',
    'enabled' => 'Moneda activada.',
    'disabled' => 'Moneda desactivada: ya no se ofrece en oportunidades nuevas (las existentes la conservan).',
    'world' => $nuevas > 0 ? "Añadidas {$nuevas} monedas." : 'Ya estaban todas las monedas.',
];
$activas = count(array_filter($monedas, static fn (array $m): bool => $m['activa']));
?>
<div class="page-header">
    <div>
        <a class="cell-dim" href="<?= $e($url('/ajustes')) ?>">Ajustes</a>
        <h1 class="page-title">Monedas</h1>
        <p class="page-subtitle"><?= $activas ?> activas de <?= count($monedas) ?>. Cada oportunidad se registra en su moneda;
            los totales, márgenes y el dashboard se calculan en euros con el tipo de cambio del día.</p>
    </div>
    <?php if ($disponibles !== []): ?>
    <form method="POST" action="<?= $e($url('/ajustes/monedas/cargar-todas')) ?>">
        <?= $csrfField ?>
        <button type="submit" class="btn-ghost" title="Añade las monedas ISO 4217 que aún no están; no reactiva las desactivadas">
            <i class="bi bi-currency-exchange"></i> Cargar todas las monedas del mundo (faltan <?= count($disponibles) ?>)</button>
    </form>
    <?php endif; ?>
</div>

<?php if (isset($mensajes[$ok])): ?>
<div class="msg msg-ok"><i class="bi bi-check-circle-fill me-2"></i><?= $e($mensajes[$ok]) ?></div>
<?php endif; ?>

<?php if ($disponibles !== []): ?>
<form method="POST" action="<?= $e($url('/ajustes/monedas/anadir')) ?>" class="filter-bar">
    <?= $csrfField ?>
    <div class="filter-group" style="flex:1;min-width:260px">
        <label for="codigo">Añadir una moneda</label>
        <select id="codigo" name="codigo" class="form-ctrl" required>
            <option value="">Elige una de las <?= count($disponibles) ?> disponibles…</option>
            <?php foreach ($disponibles as $codigo => $nombre): ?>
            <option value="<?= $e($codigo) ?>"><?= $e($nombre) ?> (<?= $e($codigo) ?>)</option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn-filter"><i class="bi bi-plus-lg"></i> Añadir</button>
</form>
<?php endif; ?>

<div class="table-card">
<table class="crm-table">
    <thead>
        <tr>
            <th>Moneda</th>
            <th>Código</th>
            <th>Formato</th>
            <th style="text-align:right">Oportunidades</th>
            <th>Estado</th>
            <th></th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($monedas as $m): ?>
    <tr<?= $m['activa'] ? '' : ' class="cell-dim"' ?>>
        <td style="font-weight:600"><?= $e($m['nombre']) ?></td>
        <td><code><?= $e($m['codigo']) ?></code></td>
        <td><?= $e(\App\Domain\Crm\Monedas::formatear(1234.5, $m['codigo'])) ?></td>
        <td style="text-align:right"><?= $m['oportunidades'] ?></td>
        <td>
            <?php if ($m['codigo'] === $base): ?>
                <span class="stage-tag" style="color:var(--accent)"><i class="bi bi-star-fill"></i> Moneda base</span>
            <?php elseif ($m['activa']): ?>
                <span class="stage-tag" style="color:var(--green)">Activa</span>
            <?php else: ?>
                <span class="stage-tag">Desactivada</span>
            <?php endif; ?>
        </td>
        <td style="text-align:right">
            <?php if ($m['codigo'] !== $base): ?>
            <form method="POST" action="<?= $e($url('/ajustes/monedas/' . $m['codigo'] . '/estado')) ?>">
                <?= $csrfField ?>
                <input type="hidden" name="activa" value="<?= $m['activa'] ? '0' : '1' ?>">
                <button type="submit" class="btn-ghost"><?= $m['activa'] ? 'Desactivar' : 'Activar' ?></button>
            </form>
            <?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<p class="cell-dim small" style="margin-top:12px">Lista de <?= $total ?> monedas ISO 4217 con tipo de cambio disponible
    (Banco Central Europeo y ExchangeRate-API). Una moneda desactivada no se ofrece en oportunidades nuevas, pero las
    oportunidades que ya la usan la conservan.</p>
