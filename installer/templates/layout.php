<?php
defined('APP_ENTRY') || exit;
/**
 * @var callable $e
 * @var string $content HTML ya renderizado
 * @var string $nonce
 * @var int $step
 * @var string $title
 * @var string $version
 * @var string $productName
 */
$steps = [1 => 'Requisitos', 2 => 'Base de datos', 3 => 'Tu empresa', 4 => 'Administrador', 5 => 'Listo'];
$icon = 'data:image/svg+xml;base64,' . base64_encode((string) @file_get_contents(dirname(__DIR__, 2) . '/public/img/brujula.svg'));
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $e($title) ?> · Instalación de <?= $e($productName) ?></title>
<link rel="icon" href="<?= $e($icon) ?>">
<style nonce="<?= $e($nonce) ?>">
:root{
  --bg:#0b1120;--card:#111827;--line:#1f2937;--line-2:#334155;--text:#e5e7eb;--muted:#94a3b8;
  --accent:#38bdf8;--accent-ink:#082f49;--ok:#22c55e;--warn:#f59e0b;--fail:#ef4444;
  --radius:10px;--font:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;--mono:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;
}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--text);font:15px/1.55 var(--font);padding:2rem 1rem 3rem}
.wizard{max-width:46rem;margin:0 auto}
.brand{display:flex;align-items:center;gap:.65rem;font-weight:800;font-size:1.35rem;color:#fff;letter-spacing:-.01em}
.brand img{width:38px;height:38px}
.brand span{color:var(--accent);font-weight:700;letter-spacing:.14em;font-size:.72rem;text-transform:uppercase}
.steps{display:flex;gap:.5rem;list-style:none;padding:0;margin:1.25rem 0 1.5rem;flex-wrap:wrap}
.steps li{flex:1 1 7rem;display:flex;align-items:center;gap:.5rem;color:var(--muted);font-size:.85rem;padding:.5rem .65rem;border:1px solid var(--line);border-radius:var(--radius)}
.steps .n{display:inline-grid;place-items:center;width:1.5rem;height:1.5rem;border-radius:50%;background:var(--line);font-size:.75rem;font-weight:700;flex:none}
.steps .done{color:var(--text)}.steps .done .n{background:var(--ok);color:#052e16}
.steps .current{color:#fff;border-color:var(--accent)}.steps .current .n{background:var(--accent);color:var(--accent-ink)}
.card{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);padding:1.75rem}
h1{font-size:1.35rem;margin:0 0 .35rem}h2{font-size:.8rem;text-transform:uppercase;letter-spacing:.08em;color:var(--muted);margin:1.75rem 0 .6rem}
p{margin:.4rem 0 1rem}.muted{color:var(--muted)}
table{width:100%;border-collapse:collapse;font-size:.9rem}
td{padding:.45rem .25rem;border-bottom:1px solid var(--line);vertical-align:top}
td:first-child{font-family:var(--mono);font-size:.82rem;white-space:nowrap;padding-right:1rem}
.badge{display:inline-block;min-width:3.4rem;text-align:center;font-size:.72rem;font-weight:700;padding:.15rem .45rem;border-radius:5px;margin-right:.5rem}
.b-ok{background:#052e16;color:var(--ok)}.b-warn{background:#451a03;color:var(--warn)}.b-fail{background:#450a0a;color:var(--fail)}
.alert{border-radius:var(--radius);padding:.8rem 1rem;margin:0 0 1.25rem;border:1px solid}
.alert ul{margin:.25rem 0 0;padding-left:1.1rem}
.alert-fail{background:#2a0b0b;border-color:#7f1d1d;color:#fecaca}
.alert-warn{background:#2a1705;border-color:#78350f;color:#fde68a}
.alert-info{background:#082032;border-color:#0c4a6e;color:#bae6fd}
.alert-ok{background:#052e16;border-color:#14532d;color:#bbf7d0}
form{margin:0}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:1rem}
.grid .full{grid-column:1/-1}
@media (max-width:560px){.grid{grid-template-columns:1fr}}
label{display:block;font-size:.85rem;font-weight:600;margin-bottom:.3rem}
label small{font-weight:400;color:var(--muted)}
input,select,textarea{width:100%;background:#0b1120;color:var(--text);border:1px solid var(--line-2);border-radius:8px;padding:.6rem .7rem;font:inherit}
textarea{resize:vertical}
input[type=file]{padding:.45rem;cursor:pointer}
input[type=checkbox]{width:auto;margin-right:.4rem}
.check{display:flex;align-items:center;font-weight:400;margin-top:.5rem}
.small{font-size:.8rem;margin:.4rem 0 0}
.logo-row{display:flex;gap:1.25rem;align-items:flex-start;flex-wrap:wrap}
.logo-preview{width:200px;height:96px;flex:none;display:grid;place-items:center;background:#fff;border-radius:10px;padding:10px}
.logo-preview img{max-width:100%;max-height:100%;object-fit:contain}
.logo-preview.is-empty{background:#0b1120;border:1px dashed var(--line-2);color:var(--muted);font-size:.82rem}
.logo-input{flex:1;min-width:14rem}
input:focus,select:focus,textarea:focus{outline:2px solid var(--accent);outline-offset:1px;border-color:transparent}
input[readonly]{color:var(--muted)}
.key{font-family:var(--mono);letter-spacing:.08em}
code,.path{font-family:var(--mono);font-size:.82rem;background:#0b1120;border:1px solid var(--line);border-radius:6px;padding:.1rem .35rem;word-break:break-all}
pre{background:#0b1120;border:1px solid var(--line);border-radius:8px;padding:.75rem;overflow-x:auto;font:.82rem/1.5 var(--mono)}
.actions{display:flex;justify-content:space-between;align-items:center;gap:1rem;margin-top:1.5rem;flex-wrap:wrap}
.btn{display:inline-block;background:var(--accent);color:var(--accent-ink);font-weight:700;border:0;border-radius:8px;padding:.7rem 1.3rem;font:inherit;font-weight:700;cursor:pointer;text-decoration:none}
.btn:disabled{opacity:.55;cursor:wait}
.link{color:var(--accent)}
footer{color:var(--muted);font-size:.78rem;text-align:center;margin-top:1.5rem}
</style>
</head>
<body>
<main class="wizard">
  <header>
    <div class="brand"><img src="<?= $e($icon) ?>" alt=""><?= $e($productName) ?><span>Instalación</span></div>
    <ol class="steps" aria-label="Progreso de la instalación">
      <?php foreach ($steps as $n => $label): ?>
        <li class="<?= $n < $step ? 'done' : ($n === $step ? 'current' : '') ?>"<?= $n === $step ? ' aria-current="step"' : '' ?>>
          <span class="n"><?= $n < $step ? '✓' : $n ?></span><?= $e($label) ?>
        </li>
      <?php endforeach; ?>
    </ol>
  </header>
  <section class="card">
    <?= $content ?>
  </section>
  <footer><?= $e($productName) ?> <?= $e($version) ?> · Software libre (AGPL-3.0)</footer>
</main>
<script nonce="<?= $e($nonce) ?>">
document.querySelectorAll('form[data-busy]').forEach(function (form) {
  form.addEventListener('submit', function () {
    var button = form.querySelector('button[type=submit]');
    if (button) { button.disabled = true; button.textContent = form.getAttribute('data-busy'); }
  });
});
</script>
</body>
</html>
