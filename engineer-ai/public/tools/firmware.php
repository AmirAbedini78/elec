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
    <h2>Firmware AI</h2>
    <p>توضیح کد، پیشنهاد بهبود، و رمزگشایی لاگ برای ESP-IDF / STM32 / GCC. بدون اجرای کامپایلر روی هاست اشتراکی.</p>
  </div>
  <?php if (!$worker['enabled']): ?>
  <div class="worker-banner"><span>⚙</span><div>بیلد واقعی فقط با Worker — <?= e($worker['message']) ?></div></div>
  <?php endif; ?>
  <div class="panel">
    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:1rem">
      <div class="form-row" style="margin:0"><label>پلتفرم</label>
        <select id="platform"><option value="esp-idf">ESP-IDF</option><option value="stm32">STM32</option><option value="gcc">GCC</option><option value="generic">Generic</option></select>
      </div>
      <div class="form-row" style="margin:0"><label>حالت</label>
        <select id="mode"><option value="explain">توضیح</option><option value="suggest">پیشنهاد</option><option value="decode_log">رمزگشایی لاگ</option><option value="review">بازبینی</option></select>
      </div>
      <div class="form-row" style="margin:0"><label>آپلود .c/.h/.log</label>
        <input type="file" id="src" accept=".c,.h,.cpp,.hpp,.log,.txt,.md">
      </div>
    </div>
    <div class="form-row" style="margin-top:1rem"><label>کد / لاگ</label>
      <textarea id="content" style="min-height:220px;font-family:var(--mono);font-size:.85rem" placeholder="کد یا لاگ را بچسبانید…"></textarea>
    </div>
    <label class="check-row"><input type="checkbox" id="consent"> رضایت ارسال به AI</label>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
      <button class="btn btn-primary" type="button" id="btnGo">تحلیل</button>
      <button class="btn btn-secondary" type="button" id="btnBuild" <?= $worker['enabled'] ? '' : 'disabled' ?>>درخواست بیلد Worker</button>
    </div>
    <pre id="out" class="kicad-tree" style="margin-top:1rem;white-space:pre-wrap;font-family:var(--font);min-height:140px"></pre>
  </div>
</div>
<script type="module">
import { api } from '/assets/js/app.js';
document.getElementById('src').addEventListener('change', async (e) => {
  const f = e.target.files?.[0];
  if (!f) return;
  document.getElementById('content').value = await f.text();
});
document.getElementById('btnGo').addEventListener('click', async () => {
  if (!document.getElementById('consent').checked) return alert('رضایت لازم است');
  document.getElementById('out').textContent = '…';
  const res = await api('/api/firmware.php', {
    action: 'analyze',
    mode: document.getElementById('mode').value,
    platform: document.getElementById('platform').value,
    content: document.getElementById('content').value,
    consent: true,
  });
  document.getElementById('out').textContent = res.ok ? (res.text + (res.build ? '\n\n---\n' + JSON.stringify(res.build) : '')) : (res.error || 'خطا');
});
document.getElementById('btnBuild').addEventListener('click', async () => {
  const res = await api('/api/firmware.php', { action: 'build', payload: { platform: document.getElementById('platform').value } });
  alert(res.disabled ? res.error : JSON.stringify(res));
});
</script>
<?php
View::render('Firmware AI', ob_get_clean());