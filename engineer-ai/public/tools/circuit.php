<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/app/Core/bootstrap.php';
use Myar\Helpers\View;
use Myar\Models\Project;
use Myar\Services\Engineering\EngineeringWorkerClient;
require_login();
$worker = EngineeringWorkerClient::status();
$projects = Project::listForUser(current_user_id());
ob_start();
?>
<div class="container" style="padding:1.5rem 0 3rem">
  <div class="section-head">
    <h2>Circuit Designer</h2>
    <p>جریان هدایت‌شده + شبیه‌سازی درون‌سورس (Spice-Lite / ngspice WASM اختیاری). Worker فقط ارتقای کارخانه‌ای اختیاری است.</p>
  </div>
  <div class="alert alert-ok" style="width:auto">
    موتور EDA درون‌سورس: OP / AC / TRAN برای RLC در مرورگر —
    <a href="/tools/eda-engine.php">وضعیت موتور</a>.
    <?php if (!$worker['enabled']): ?>Worker کارخانه‌ای اختیاری است و لازم نیست.<?php endif; ?>
  </div>
  <div class="panel">
    <div class="form-row"><label>پروژه</label>
      <select id="projectId">
        <option value="">—</option>
        <?php foreach ($projects as $p): ?>
          <option value="<?= (int)$p['id'] ?>"><?= e($p['title']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-row"><label>عنوان طراحی</label><input id="title" placeholder="مثلاً درایور موتور براش‌لس ۱۲ ولت"></div>
    <div class="form-row"><label>هدف</label><textarea id="goal" placeholder="کارکرد، محدودیت‌ها، محیط…"></textarea></div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem">
      <div class="form-row"><label>تغذیه</label><input id="supply" placeholder="12V / 3.3V"></div>
      <div class="form-row"><label>اینترفیس‌ها</label><input id="interfaces" placeholder="UART, CAN, USB…"></div>
    </div>
    <div class="form-row"><label>محدودیت‌ها</label><input id="constraints" placeholder="ابعاد، هزینه، دما…"></div>
    <div class="form-row"><label>راهنمای قطعات (از Component Finder / BOM)</label><textarea id="hints" placeholder="لیست PN یا نکات…"></textarea></div>
    <label class="check-row"><input type="checkbox" id="consent"> رضایت ارسال به AI</label>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
      <button class="btn btn-primary" type="button" id="btnSpec">تولید مشخصات JSON</button>
      <button class="btn btn-secondary" type="button" id="btnSim" <?= $worker['enabled'] ? '' : 'disabled' ?> title="اختیاری">NGSpice Worker</button>
      <button class="btn btn-secondary" type="button" id="btnSch" <?= $worker['enabled'] ? '' : 'disabled' ?> title="اختیاری">شماتیک Worker</button>
      <button class="btn btn-ghost" type="button" id="btnDl">دانلود JSON</button>
      <button class="btn btn-ghost" type="button" id="btnSvg">دانلود نمودار بلوکی SVG</button>
      <button class="btn btn-primary" type="button" id="btnDc">Spice-Lite OP</button>
      <button class="btn btn-secondary btn-sm" type="button" id="btnAc">Spice-Lite AC</button>
      <button class="btn btn-secondary btn-sm" type="button" id="btnTran">Spice-Lite TRAN</button>
    </div>
    <div id="archSvg" style="margin-top:1rem"></div>
    <pre id="out" class="kicad-tree" style="margin-top:1rem;white-space:pre-wrap;font-family:var(--font);min-height:160px"></pre>
  </div>
</div>
<script type="module">
import { api, downloadText } from '/assets/js/app.js';
import { architectureToSvg } from '/assets/js/native/index.js';
import { solveOp, solveAc, solveTran, demoNetlist } from '/assets/js/eda/index.js';
let lastSpec = null;
document.getElementById('btnSpec').addEventListener('click', async () => {
  if (!document.getElementById('consent').checked) return alert('رضایت لازم است');
  document.getElementById('out').textContent = '…';
  const res = await api('/api/circuit.php', {
    action: 'spec',
    consent: true,
    project_id: document.getElementById('projectId').value || null,
    component_hints: document.getElementById('hints').value,
    requirements: {
      title: document.getElementById('title').value,
      goal: document.getElementById('goal').value,
      supply: document.getElementById('supply').value,
      interfaces: document.getElementById('interfaces').value,
      constraints: document.getElementById('constraints').value,
    },
  });
  lastSpec = res.spec_json || res.json || null;
  document.getElementById('out').textContent = res.ok ? JSON.stringify(lastSpec || res, null, 2) : (res.error || 'خطا');
  if (res.ok && lastSpec) { document.getElementById('archSvg').innerHTML = architectureToSvg(lastSpec); }
});
document.getElementById('btnDl').addEventListener('click', () => {
  if (!lastSpec) return alert('ابتدا مشخصات بسازید');
  downloadText('circuit-spec.json', JSON.stringify(lastSpec, null, 2), 'application/json');
});
document.getElementById('btnSim').addEventListener('click', async () => {
  const res = await api('/api/circuit.php', { action: 'simulate', payload: { spec: lastSpec }, project_id: document.getElementById('projectId').value || null });
  alert(res.disabled ? res.error : JSON.stringify(res));
});
document.getElementById('btnSch').addEventListener('click', async () => {
  const res = await api('/api/circuit.php', { action: 'schematic', payload: { spec: lastSpec }, project_id: document.getElementById('projectId').value || null });
  alert(res.disabled ? res.error : JSON.stringify(res));
});

document.getElementById('btnSvg')?.addEventListener('click', () => {
  if (!lastSpec) return alert('ابتدا مشخصات');
  const svg = architectureToSvg(lastSpec);
  document.getElementById('archSvg').innerHTML = svg;
  downloadText('block-diagram.svg', svg, 'image/svg+xml');
});
document.getElementById('btnDc')?.addEventListener('click', () => {
  document.getElementById('out').textContent = JSON.stringify(solveOp(demoNetlist()), null, 2);
});
document.getElementById('btnAc')?.addEventListener('click', () => {
  document.getElementById('out').textContent = JSON.stringify(solveAc(demoNetlist(), 1000), null, 2);
});
document.getElementById('btnTran')?.addEventListener('click', () => {
  document.getElementById('out').textContent = JSON.stringify(solveTran(demoNetlist(), { tStop: 2e-3, dt: 1e-5 }), null, 2);
});
</script>
<?php
View::render('Circuit Designer', ob_get_clean());