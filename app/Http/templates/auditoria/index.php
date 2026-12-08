<?php
defined('APP_ENTRY') || exit;
/**
 * Visor de auditoría (solo lectura).
 *
 * @var callable $e
 * @var callable $url
 * @var list<array<string, mixed>> $filas
 * @var int $total
 * @var int $pagina
 * @var int $paginas
 * @var array<string, mixed> $filtros
 * @var list<string> $entidades
 * @var list<array{id: int, username: string}> $usuarios
 * @var array{ok: bool, id?: int}|null $verificacion
 * @var array<string, mixed> $query
 */
$enlace = static fn (array $extra): string => $url('/auditoria') . '?' . http_build_query($extra + $query);
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Auditoría</h1>
        <p class="page-subtitle"><?= (int) $total ?> eventos · registro append-only con hash encadenado</p>
    </div>
    <a href="<?= $e($enlace(['verificar' => 1])) ?>" class="btn-ghost"><i class="bi bi-shield-check"></i> Verificar integridad</a>
</div>

<?php if ($verificacion !== null && $verificacion['ok']): ?>
<div class="msg msg-ok"><i class="bi bi-shield-fill-check me-2"></i>Cadena de auditoría íntegra: ningún evento ha sido alterado ni eliminado.</div>
<?php elseif ($verificacion !== null): ?>
<div class="msg msg-err"><i class="bi bi-shield-fill-exclamation me-2"></i>
    ¡Cadena ROTA en el evento #<?= (int) $verificacion['id'] ?>! El registro ha sido manipulado a partir de ese punto. Avisa al responsable de seguridad.
</div>
<?php endif; ?>

<div class="filter-bar">
    <form method="GET" action="<?= $e($url('/auditoria')) ?>"><div class="filter-row">
        <div class="filter-group">
            <label><i class="bi bi-lightning"></i> Acción</label>
            <input class="filter-input" type="text" name="accion" placeholder="p. ej. auth. o usuario." value="<?= $e($filtros['accion']) ?>">
        </div>
        <div class="filter-group">
            <label><i class="bi bi-box"></i> Entidad</label>
            <select class="filter-input" name="entidad">
                <option value="">Todas</option>
                <?php foreach ($entidades as $ent): ?>
                <option value="<?= $e($ent) ?>" <?= $ent === $filtros['entidad'] ? 'selected' : '' ?>><?= $e($ent) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-group">
            <label><i class="bi bi-person"></i> Usuario</label>
            <select class="filter-input" name="actor">
                <option value="">Todos</option>
                <?php foreach ($usuarios as $u): ?>
                <option value="<?= (int) $u['id'] ?>" <?= $filtros['actor'] === (int) $u['id'] ? 'selected' : '' ?>><?= $e($u['username']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="filter-group">
            <label><i class="bi bi-calendar"></i> Desde</label>
            <input class="filter-input" type="date" name="desde" value="<?= $e($filtros['desde'] ?? '') ?>">
        </div>
        <div class="filter-group">
            <label><i class="bi bi-calendar"></i> Hasta</label>
            <input class="filter-input" type="date" name="hasta" value="<?= $e($filtros['hasta'] ?? '') ?>">
        </div>
        <button type="submit" class="btn-filter"><i class="bi bi-funnel"></i> Filtrar</button>
        <a href="<?= $e($url('/auditoria')) ?>" class="btn-clear"><i class="bi bi-x-lg"></i></a>
    </div></form>
</div>

<div class="table-wrap"><div class="table-card">
<table class="crm-table">
    <thead>
        <tr>
            <th>#</th><th>Fecha (UTC)</th><th>Usuario</th><th>Acción</th><th>Entidad</th><th>Detalle</th><th>IP</th>
        </tr>
    </thead>
    <tbody>
    <?php if ($filas === []): ?>
    <tr><td colspan="7"><div class="empty-state"><i class="bi bi-journal-check"></i><p>No hay eventos con esos filtros.</p></div></td></tr>
    <?php endif; ?>
    <?php foreach ($filas as $f):
        $detalle = $f['diff_payload'] !== null ? json_decode((string) $f['diff_payload'], true) : null;
    ?>
    <tr>
        <td class="cell-dim"><?= (int) $f['id'] ?></td>
        <td class="cell-dim" style="white-space:nowrap"><?= $e(substr((string) $f['created_at'], 0, 19)) ?></td>
        <td><?= $f['actor_id'] === null ? '<span class="cell-dim">—</span>' : $e($f['actor_username'] ?? ('#' . $f['actor_id'])) ?></td>
        <td><code style="color:var(--accent)"><?= $e($f['action']) ?></code></td>
        <td class="cell-dim"><?= $e($f['entity_type']) ?> <?= $e($f['entity_id']) ?></td>
        <td style="max-width:420px;font-size:12px">
            <?php if (is_array($detalle)): ?>
            <?php foreach ($detalle as $campo => $valor): ?>
            <div><strong><?= $e($campo) ?>:</strong>
                <?php if (is_array($valor) && array_is_list($valor) && count($valor) === 2): ?>
                <span class="cell-dim"><?= $e(is_scalar($valor[0]) || $valor[0] === null ? (string) $valor[0] : json_encode($valor[0])) ?></span> →
                <?= $e(is_scalar($valor[1]) || $valor[1] === null ? (string) $valor[1] : json_encode($valor[1])) ?>
                <?php else: ?>
                <?= $e(is_scalar($valor) || $valor === null ? (string) $valor : json_encode($valor, JSON_UNESCAPED_UNICODE)) ?>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <?php else: ?><span class="cell-dim">—</span><?php endif; ?>
        </td>
        <td class="cell-dim" style="font-family:monospace;font-size:12px"><?= $e($f['ip_address']) ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div></div>

<?php if ($paginas > 1): ?>
<div class="flash-wrap" style="display:flex;gap:8px;align-items:center;justify-content:flex-end;padding-bottom:24px">
    <?php if ($pagina > 1): ?><a class="btn-ghost" href="<?= $e($enlace(['pagina' => $pagina - 1])) ?>">← Anteriores</a><?php endif; ?>
    <span class="cell-dim">Página <?= (int) $pagina ?> de <?= (int) $paginas ?></span>
    <?php if ($pagina < $paginas): ?><a class="btn-ghost" href="<?= $e($enlace(['pagina' => $pagina + 1])) ?>">Siguientes →</a><?php endif; ?>
</div>
<?php endif; ?>
