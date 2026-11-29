<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/app/Core/bootstrap.php';

use Myar\Helpers\View;
use Myar\Services\Eda\EdaEngineStatus;

require_login();
$status = EdaEngineStatus::snapshot();

ob_start();
?>
<div class="container" style="padding:1.5rem 0 3rem">
  <div class="section-head">
    <h2>موتور EDA درون‌سورس</h2>
    <p><?= e($status['brand']['fa']) ?> — <?= e($status['brand']['honest']) ?></p>
  </div>

  <div class="alert alert-ok" style="width:auto">
    <strong>وضعیت فعال:</strong>
    <span class="status-pill status-exact"><?= e($status['mode_label_fa']) ?></span>
    — بدون نیاز به VPS؛ روی cPanel با PHP+Apache کار می‌کند.
  </div>

  <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem" class="dash-cards">
    <div class="panel">
      <h3 style="margin-top:0">مرورگر / WASM</h3>
      <p class="muted small">پیش‌فرض همهٔ هاست‌های اشتراکی</p>
      <ul style="margin:0;padding-right:1.1rem;color:var(--muted)">
        <?php foreach ($status['browser']['features'] as $f): ?>
          <li class="mono small"><?= e($f) ?></li>
        <?php endforeach; ?>
      </ul>
      <p class="small" style="margin-top:1rem">مسیر: <code>/assets/js/eda/</code></p>
    </div>
    <div class="panel">
      <h3 style="margin-top:0">CLI داخل سورس</h3>
      <p><?= e($status['cli']['message']) ?></p>
      <p class="mono small">binary: <?= e((string)($status['cli']['binary'] ?? '—')) ?></p>
      <p class="muted small">fetch: <code>scripts/fetch-eda-binaries.ps1</code></p>
      <?php if (!empty($status['cli']['available'])): ?>
        <button class="btn btn-secondary btn-sm" type="button" id="btnCliVer">نسخه CLI</button>
      <?php endif; ?>
    </div>
  </div>

  <div class="panel" style="margin-top:1rem">
    <h3 style="margin-top:0">ngspice WASM</h3>
    <p>
      <?php if (!empty($status['ngspice_wasm']['vendored'])): ?>
        <span class="status-pill status-ok">وندور شده</span>
      <?php else: ?>
        <span class="status-pill status-err">وندور نشده</span>
        — Spice-Lite (OP/AC/TRAN) فعال است. برای ngspice کامل:
        <code>scripts/fetch-ngspice-wasm.ps1</code>
      <?php endif; ?>
    </p>
  </div>

  <div class="panel" style="margin-top:1rem">
    <h3 style="margin-top:0">ابزارهای متصل</h3>
    <ul style="margin:0;padding-right:1.1rem">
      <li><a href="/tools/pcb-auto.php">PCB Auto Designer</a> — Place+Route+Gerber</li>
      <li><a href="/tools/kicad.php">KiCad Inspector</a> — پارس S-expr + ۳بعدی</li>
      <li><a href="/tools/design-path.php">مسیر طراحی</a> — گام شبیه‌سازی Spice-Lite</li>
      <li><a href="/tools/circuit.php">Circuit Designer</a> — DC/AC درون‌سورس</li>
    </ul>
  </div>

  <div class="panel" style="margin-top:1rem">
    <h3 style="margin-top:0">گزارش وضعیت (JSON)</h3>
    <pre id="out" class="kicad-tree" style="white-space:pre-wrap;font-family:var(--font);min-height:120px"><?= e(json_encode($status, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) ?></pre>
  </div>
</div>
<script type="module">
import { api } from '/assets/js/app.js';
import { getEngineStatus, EDA_BRAND } from '/assets/js/eda/index.js';

const live = await getEngineStatus();
document.getElementById('out').textContent = JSON.stringify({ server: <?= json_encode($status, JSON_UNESCAPED_UNICODE) ?>, browser: live, brand: EDA_BRAND }, null, 2);

const btn = document.getElementById('btnCliVer');
if (btn) {
  btn.onclick = async () => {
    const r = await api('/api/eda.php', { action: 'cli_version' });
    document.getElementById('out').textContent = JSON.stringify(r, null, 2);
  };
}
</script>
<?php
View::render('موتور EDA', ob_get_clean());
