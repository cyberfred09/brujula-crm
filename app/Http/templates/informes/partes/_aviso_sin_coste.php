<?php
defined('APP_ENTRY') || exit;
/** Aviso común: ganadas sin coste registrado (no entran en beneficio ni costes). @var array{n: int, importe: float, lista: list<array<string, mixed>>} $sinCoste */
if ($sinCoste['n'] > 0): ?>
<div class="aviso">
    <strong><?= $e($sinCoste['n']) ?> oportunidad<?= $sinCoste['n'] === 1 ? '' : 'es' ?> ganada<?= $sinCoste['n'] === 1 ? '' : 's' ?> sin coste registrado</strong>
    (<?= $e($money($sinCoste['importe'], null, 0)) ?> de venta) no se incluye<?= $sinCoste['n'] === 1 ? '' : 'n' ?> en este informe:
    <?= $e(implode(', ', array_map(static fn (array $o): string => (string) $o['nro_oferta'], $sinCoste['lista']))) ?><?= $sinCoste['n'] > count($sinCoste['lista']) ? '…' : '' ?>.
    Registra su coste para que las cifras sean completas.
</div>
<?php endif;
