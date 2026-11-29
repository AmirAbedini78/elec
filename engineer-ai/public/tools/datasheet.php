<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/app/Core/bootstrap.php';

use Myar\Helpers\View;
use Myar\Services\AI\AiOrchestrator;

require_login();
$providers = AiOrchestrator::providersAvailable();

ob_start();
?>
<div class="container" style="padding:1.5rem 0 3rem">
  <div class="section-head">
    <h2>Datasheet AI</h2>
    <p>استخراج متن با PDF.js در مرورگر. پرسش‌وپاسخ فارسی با ارجاع صفحه. کلیدهای API فقط روی سرور.</p>
  </div>

  <div id="aiStatus" class="<?= $providers ? 'muted small' : 'alert alert-warn' ?>" style="width:auto">
    <?= $providers
      ? 'ارائه‌دهندگان فعال: ' . e(implode('، ', array_column($providers, 'label')))
      : 'هیچ کلید AI تنظیم نشده. از config.local.php مقادیر GROK_API_KEY / GEMINI_API_KEY را وارد کنید.' ?>
  </div>

  <div class="panel" style="margin-top:1rem">
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem" class="ds-grid">
      <div>
        <label class="muted small">دیتاشیت A</label>
        <input type="file" id="pdfA" accept="application/pdf,.pdf">
        <div id="metaA" class="muted small" style="margin-top:.5rem"></div>
      </div>
      <div>
        <label class="muted small">دیتاشیت B (برای مقایسه)</label>
        <input type="file" id="pdfB" accept="application/pdf,.pdf">
        <div id="metaB" class="muted small" style="margin-top:.5rem"></div>
      </div>
    </div>
    <style>@media(max-width:700px){.ds-grid{grid-template-columns:1fr!important}}</style>

    <div class="form-row" style="margin-top:1rem;max-width:280px">
      <label>ارائه‌دهنده AI (فقط یکی — بدون dual-send)</label>
      <select id="provider">
        <option value="auto">پیش‌فرض سرور</option>
      </select>
    </div>

    <label class="check-row">
      <input type="checkbox" id="consentDs"> رضایت می‌دهم متن استخراج‌شده برای این درخواست به AI ارسال شود.
    </label>

    <div class="form-row">
      <label>سوال فارسی</label>
      <textarea id="question" placeholder="مثلاً: محدوده ولتاژ تغذیه و جریان مصرف را با شماره صفحه بگو."></textarea>
    </div>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
      <button class="btn btn-primary" type="button" id="btnAsk">پرسش</button>
      <button class="btn btn-secondary" type="button" id="btnExtract">استخراج مشخصات (JSON)</button>
      <button class="btn btn-secondary" type="button" id="btnCompare">مقایسه A و B</button>
    </div>
    <pre id="out" class="kicad-tree" style="margin-top:1rem;white-space:pre-wrap;font-family:var(--font);min-height:120px"></pre>
  </div>

  <div class="panel" style="margin-top:1rem">
    <h3>جستجوی متنی محلی (بدون AI)</h3>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
      <input id="searchQ" placeholder="عبارت…" style="flex:1;min-width:180px;padding:.7rem;border-radius:10px;border:1px solid var(--line);background:#0c1422;color:var(--text);font:inherit">
      <button class="btn btn-secondary" type="button" id="btnSearch">جستجو</button>
    </div>
    <div id="searchOut" class="kicad-tree" style="margin-top:.75rem"></div>
  </div>
</div>
<script type="module" src="/assets/js/datasheet.js"></script>
<?php
View::render('Datasheet AI', ob_get_clean());
