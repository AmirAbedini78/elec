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
<div class="<?= !empty($workspaceSection) ? 'workspace-tool-content' : 'container' ?>"<?= !empty($workspaceSection) ? '' : ' style="padding:1.5rem 0 3rem"' ?>>
  <div class="section-head">
    <h2>KiCad Project Inspector</h2>
    <p><strong>موتور EDA درون‌سورس مهندس‌یار (سازگار با KiCad)</strong> — پارس S-expression، ۲بعدی/۳بعدی، ERC/DRC، GLB. بدون VPS.
      <a href="/tools/eda-engine.php">وضعیت موتور</a></p>
  </div>
  <div class="alert alert-warn" style="width:auto">GUI دسکتاپ KiCad نیست؛ ERC/DRC رسمی یا CAM تأیید fab ادعا نمی‌شود. Gerber بومی از <a href="/tools/pcb-auto.php">PCB Auto</a>.</div>
  <?php if ($worker['enabled']): ?>
  <div class="alert alert-ok" style="width:auto">Worker پیکربندی شده — اختیاری برای ارتقا. مسیر پیش‌فرض همان موتور بومی است.</div>
  <?php endif; ?>

  <div class="panel">
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem">
      <div>
        <label class="muted small">ZIP پروژه KiCad</label>
        <input type="file" id="zipFile" accept=".zip,application/zip">
      </div>
      <div class="form-row" style="margin:0">
        <label>اتصال به پروژه (ذخیره آرتیفکت)</label>
        <select id="projectId">
          <option value="">—</option>
          <?php foreach ($projects as $p): ?>
            <option value="<?= (int)$p['id'] ?>"><?= e($p['title']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <p id="status" class="muted small" style="margin-top:.75rem"></p>
  </div>

  <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-top:1rem" class="k-grid">
    <div class="panel">
      <h3>بررسی ساختار</h3>
      <div id="checks" class="muted">—</div>
      <div id="tree" class="kicad-tree" style="margin-top:.75rem">—</div>
      <pre id="pcbStats" class="kicad-tree" style="margin-top:.75rem;white-space:pre-wrap"></pre>
    </div>
    <div class="panel">
      <h3>شماتیک (خلاصه)</h3>
      <div id="schBox" class="muted">—</div>
    </div>
  </div>

  <div class="panel" style="margin-top:1rem">
    <h3>پیش‌نمایش ۲بعدی PCB</h3>
    <div id="svg2d" style="overflow:auto;max-height:360px;border:1px solid var(--line);border-radius:10px;padding:.5rem"></div>
  </div>

  <div class="panel" style="margin-top:1rem">
    <h3>مدل سه‌بعدی تعاملی</h3>
    <div id="view3d" style="height:420px;border:1px solid var(--line);border-radius:12px;overflow:hidden"></div>
    <label class="muted small">Explode</label>
    <input type="range" id="explode" min="0" max="8" step="0.2" value="0" style="width:min(320px,100%)">
    <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.75rem">
      <button class="btn btn-primary" type="button" id="btnGlb">خروجی GLB</button>
      <button class="btn btn-secondary" type="button" id="btnPng">اسکرین‌شات PNG</button>
      <button class="btn btn-secondary" type="button" id="btnErcDrc">اجرای ERC/DRC-Lite</button>
      <button class="btn btn-secondary" type="button" id="btnDrill">Drill CSV</button>
      <button class="btn btn-secondary" type="button" id="btnMfgSvg">پیش‌نمایش ساخت SVG</button>
      <button class="btn btn-ghost" type="button" id="btnWorkerErc" <?= $worker['enabled'] ? '' : 'disabled' ?>>Worker ERC (اختیاری)</button>
    </div>
    <pre id="ercOut" class="kicad-tree" style="margin-top:1rem;white-space:pre-wrap;min-height:80px"></pre>
  </div>

  <div class="panel" style="margin-top:1rem">
    <h3>پیش‌نمایش ساخت (نه Gerber صنعتی)</h3>
    <p class="muted small">خروجی با نام «پیش‌نمایش ساخت» — ادعای RS-274X کارخانه‌ای نمی‌شود مگر exporter جداگانه و معتبر اضافه شود.</p>
    <div id="mfgSvg" style="overflow:auto;max-height:280px;border:1px solid var(--line);border-radius:10px;padding:.5rem"></div>
  </div>
</div>
<style>@media(max-width:800px){.k-grid{grid-template-columns:1fr!important}}</style>
<script type="module" data-workspace-repeat src="/assets/js/kicad.js"></script>
<?php
$toolHtml = ob_get_clean();
if (!empty($workspaceSection)) {
    echo $toolHtml;
} else {
    View::render('KiCad Inspector', $toolHtml);
}
