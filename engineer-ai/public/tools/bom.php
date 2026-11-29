<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/app/Core/bootstrap.php';

use Myar\Helpers\View;

require_login();

ob_start();
?>
<div class="container" style="padding:1.5rem 0 3rem">
  <div class="section-head">
    <h2>BOM Analyzer</h2>
    <p>پارس سمت‌کلاینت (حریم خصوصی). تطبیق Exact / Normalized / Fuzzy — Fuzzy هرگز خودکار قبول نمی‌شود.</p>
  </div>

  <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:1rem" class="bom-uploads">
    <div>
      <div class="dropzone" id="bomDrop">آپلود BOM (CSV / XLSX)</div>
      <input type="file" id="bomFile" accept=".csv,.xlsx,.xls" hidden>
      <p class="muted small" id="bomMeta"></p>
    </div>
    <div>
      <div class="dropzone" id="invDrop">موجودی انبار (اختیاری)</div>
      <input type="file" id="invFile" accept=".csv,.xlsx,.xls" hidden>
      <p class="muted small" id="invMeta"></p>
    </div>
    <div>
      <div class="dropzone" id="quoteDrop">پیش‌فاکتور تأمین‌کننده (اختیاری)</div>
      <input type="file" id="quoteFile" accept=".csv,.xlsx,.xls" hidden>
      <p class="muted small" id="quoteMeta"></p>
    </div>
  </div>
  <style>@media(max-width:900px){.bom-uploads{grid-template-columns:1fr!important}}</style>

  <div class="panel" style="margin-top:1rem">
    <h3>نگاشت ستون‌ها</h3>
    <div id="mappingBox" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:.5rem 1rem"></div>
    <div style="margin-top:1rem;display:flex;gap:.5rem;flex-wrap:wrap">
      <button class="btn btn-primary" type="button" id="btnAnalyze">تحلیل</button>
      <button class="btn btn-secondary" type="button" id="btnExportCsv">خروجی CSV</button>
      <button class="btn btn-secondary" type="button" id="btnExportPrint">چاپ / Excel-friendly</button>
    </div>
  </div>

  <div class="panel" style="margin-top:1rem" id="summaryBox"></div>

  <div class="panel" style="margin-top:1rem">
    <h3>جدول وضعیت</h3>
    <div class="table-wrap">
      <table class="data" id="resultTable">
        <thead>
          <tr>
            <th>Part Number</th><th>Match</th><th>Status</th><th>Need</th><th>Avail</th><th>Shortage</th><th>Mfr≠</th><th>Fuzzy</th>
          </tr>
        </thead>
        <tbody id="resultBody"></tbody>
      </table>
    </div>
  </div>

  <div class="panel" style="margin-top:1rem" id="consentNote" hidden>
    <h3>ارسال به AI (اختیاری)</h3>
    <p class="muted small">داده‌های قطعه بدون رضایت شما به AI ارسال نمی‌شوند.</p>
    <label class="check-row"><input type="checkbox" id="consentAi"> رضایت می‌دهم خلاصه مشکلات BOM به AI ارسال شود.</label>
    <button class="btn btn-secondary btn-sm" type="button" id="btnSendAi">درخواست تحلیل AI</button>
    <pre id="aiOut" class="kicad-tree" style="margin-top:1rem;white-space:pre-wrap;font-family:var(--font)"></pre>
  </div>
</div>
<script src="/assets/vendor/xlsx/xlsx.full.min.js"></script>
<script type="module" src="/assets/js/bom.js"></script>
<?php
View::render('BOM Analyzer', ob_get_clean());
