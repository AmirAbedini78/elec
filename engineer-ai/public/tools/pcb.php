<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/app/Core/bootstrap.php';
use Myar\Helpers\View;
use Myar\Services\Engineering\EngineeringWorkerClient;
require_login();
$worker = EngineeringWorkerClient::status();
ob_start();
?>
<div class="container" style="padding:1.5rem 0 3rem">
  <div class="section-head">
    <h2>PCB Reviewer (مشورتی)</h2>
    <p>چک‌لیست ریسک طراحی با AI. این ابزار ERC/DRC نیست و ادعای اجرای قوانین الکتریکی نمی‌کند.</p>
  </div>
  <div class="alert alert-warn" style="width:auto"><?= e(\Myar\Services\PCB\PcbReviewer::disclaimer()) ?></div>
  <?php if (!$worker['enabled']): ?>
  <div class="worker-banner"><span>⚙</span><div><?= e($worker['message']) ?></div></div>
  <?php endif; ?>
  <div class="panel">
    <div class="form-row"><label>توضیح طراحی / نگرانی‌ها</label>
      <textarea id="desc" placeholder="مثلاً: برد ۴ لایه با ESP32، آنتن PCB، رگولاتور ۳٫۳ ولت، موتور استپر…"></textarea>
    </div>
    <div class="form-row"><label>نام فایل‌های مرتبط (هر خط یکی)</label>
      <textarea id="files" placeholder="main.kicad_pcb&#10;power.kicad_sch"></textarea>
    </div>
    <div class="form-row"><label>اسکرین‌شات PCB (اختیاری)</label>
      <input type="file" id="img" accept="image/png,image/jpeg,image/webp">
    </div>
    <label class="check-row"><input type="checkbox" id="consent"> رضایت ارسال به AI</label>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
      <button class="btn btn-primary" type="button" id="btnReview">بررسی مشورتی</button>
      <button class="btn btn-secondary" type="button" id="btnErc" <?= $worker['enabled'] ? '' : 'disabled' ?>>درخواست ERC/DRC از Worker</button>
    </div>
    <pre id="out" class="kicad-tree" style="margin-top:1rem;white-space:pre-wrap;font-family:var(--font);min-height:140px"></pre>
  </div>
</div>
<script type="module">
import { api } from '/assets/js/app.js';
let imageDataUrl = null;
document.getElementById('img').addEventListener('change', async (e) => {
  const f = e.target.files?.[0];
  if (!f) { imageDataUrl = null; return; }
  if (f.size > 2_000_000) { alert('تصویر حداکثر ۲ مگابایت برای ارسال متنی'); return; }
  const buf = await f.arrayBuffer();
  const b64 = btoa(String.fromCharCode(...new Uint8Array(buf)));
  imageDataUrl = `data:${f.type};base64,${b64}`;
});
document.getElementById('btnReview').addEventListener('click', async () => {
  if (!document.getElementById('consent').checked) return alert('رضایت لازم است');
  const file_names = document.getElementById('files').value.split(/\n+/).map(s => s.trim()).filter(Boolean);
  document.getElementById('out').textContent = '…';
  const res = await api('/api/pcb.php', {
    action: 'review',
    description: document.getElementById('desc').value,
    file_names,
    image_data_url: imageDataUrl,
    consent: true,
  });
  document.getElementById('out').textContent = res.ok
    ? JSON.stringify(res.json || { text: res.text, disclaimer: res.disclaimer, erc_drc: res.erc_drc }, null, 2)
    : (res.error || 'خطا');
});
document.getElementById('btnErc').addEventListener('click', async () => {
  const res = await api('/api/pcb.php', { action: 'erc_drc', payload: {} });
  alert(res.disabled ? res.error : JSON.stringify(res));
});
</script>
<?php
View::render('PCB Reviewer', ob_get_clean());