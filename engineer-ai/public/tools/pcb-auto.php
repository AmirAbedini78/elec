<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/app/Core/bootstrap.php';

use Myar\Helpers\View;
use Myar\Models\Project;

require_login();
$projects = Project::listForUser(current_user_id());

ob_start();
?>
<div class="<?= !empty($workspaceSection) ? 'workspace-tool-content' : 'container' ?>"<?= !empty($workspaceSection) ? '' : ' style="padding:1.5rem 0 3rem"' ?>>
  <div class="section-head">
    <h2>PCB Auto Designer</h2>
    <p>موتور EDA درون‌سورس مهندس‌یار (سازگار با KiCad) — Place + Route + Gerber/Excellon + ERC/DRC در مرورگر. مناسب cPanel اشتراکی؛ بدون VPS.</p>
  </div>

  <div class="alert alert-warn" style="width:auto">
    <strong>موتور EDA درون‌سورس مهندس‌یار (سازگار با KiCad) — نه GUI دسکتاپ KiCad / Freerouting.</strong>
    فایل‌سازگار (.kicad_pcb) + مسیریاب maze/A* + Gerber RS-274X/Excellon بومی. جایگزین CAM تأیید صنعتی یا DRC رسمی KiCad نیست.
    وضعیت موتور: <a href="/tools/eda-engine.php">صفحه Engine</a>.
  </div>

  <div class="panel" style="margin-bottom:1rem">
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:.75rem">
      <div class="form-row" style="margin:0"><label>عرض برد (mm)</label><input id="boardW" type="number" value="50" min="10" max="300"></div>
      <div class="form-row" style="margin:0"><label>ارتفاع برد (mm)</label><input id="boardH" type="number" value="40" min="10" max="300"></div>
      <div class="form-row" style="margin:0"><label>لایه</label>
        <select id="layerMode"><option value="2">۲ لایه</option><option value="1">۱ لایه</option></select>
      </div>
      <div class="form-row" style="margin:0"><label>چیدمان</label>
        <select id="placeMode"><option value="force">force-simple</option><option value="grid">grid</option></select>
      </div>
    </div>
    <div class="form-row" style="margin-top:1rem"><label>پروژه (اختیاری — ذخیرهٔ آرتیفکت در مسیر طراحی گام ۶)</label>
      <select id="projectId">
        <option value="">— بدون ذخیره —</option>
        <?php foreach ($projects as $p): ?>
          <option value="<?= (int)$p['id'] ?>"><?= e($p['title']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-row"><label>BOM CSV</label>
      <textarea id="bomText" rows="6" placeholder="Part Number,...,RefDes,...,Footprint&#10;… یا خالی بگذارید تا نمونه DemoBoard استفاده شود"></textarea>
    </div>
    <div class="form-row"><label>نت‌لیست JSON (اختیاری — اگر خالی باشد نمونه DemoBoard)</label>
      <textarea id="netText" rows="5" placeholder='{"nets":[{"name":"GND","pads":["C1.2","D1.2"]}]}'></textarea>
    </div>
    <div class="form-row"><label>یا آپلود .kicad_pcb (چیدمان موجود + pad/net برای مسیریابی مجدد)</label>
      <input type="file" id="pcbFile" accept=".kicad_pcb,.txt">
    </div>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
      <button class="btn btn-primary" type="button" id="btnRun">اجرای Place + Route</button>
      <button class="btn btn-secondary btn-sm" type="button" id="btnDemoNet">بارگذاری نت‌لیست Demo</button>
      <button class="btn btn-ghost btn-sm" type="button" id="btnLoadBomDemo">BOM نمونه از سرور</button>
      <a class="btn btn-ghost btn-sm" href="<?= !empty($workspaceSection) ? '/dashboard.php?tab=design' : '/tools/design-path.php' ?>">مسیر طراحی (گام ۶)</a>
    </div>
    <div style="margin-top:1rem">
      <div class="muted small" id="progressLabel">آماده</div>
      <div style="height:8px;background:var(--line-soft);border-radius:999px;overflow:hidden;margin-top:.35rem">
        <div id="progressBar" style="height:100%;width:0;background:linear-gradient(90deg,#2bb0a6,#c47a3a);transition:width .2s"></div>
      </div>
    </div>
  </div>

  <div class="panel" style="margin-bottom:1rem">
    <h3 style="margin-top:0">پیش‌نمایش ۲بعدی</h3>
    <div id="previewSvg" style="min-height:180px;background:#0a101a;border-radius:12px;padding:.5rem"></div>
    <div id="view3d" style="height:360px;display:none;margin-top:1rem;border:1px solid var(--line);border-radius:12px"></div>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-top:1rem">
      <button class="btn btn-secondary btn-sm" type="button" id="btnJson">JSON بومی</button>
      <button class="btn btn-secondary btn-sm" type="button" id="btnSvg">SVG</button>
      <button class="btn btn-secondary btn-sm" type="button" id="btnMfg">ساخت SVG</button>
      <button class="btn btn-secondary btn-sm" type="button" id="btnDrill">Drill CSV</button>
      <button class="btn btn-secondary btn-sm" type="button" id="btnKicad">.kicad_pcb</button>
      <button class="btn btn-primary btn-sm" type="button" id="btnGerber">Gerber ZIP</button>
      <button class="btn btn-secondary btn-sm" type="button" id="btn3d">۳بعدی</button>
      <button class="btn btn-secondary btn-sm" type="button" id="btnGlb">GLB</button>
      <button class="btn btn-primary btn-sm" type="button" id="btnSaveArt">ذخیره در گام ۶ مسیر طراحی</button>
    </div>
  </div>

  <div class="panel">
    <h3 style="margin-top:0">گزارش مسیر + ERC/DRC-Lite</h3>
    <ul id="issuesBox" style="margin:0 0 1rem;padding-right:1.1rem"></ul>
    <pre id="out" class="kicad-tree" style="white-space:pre-wrap;font-family:var(--font);min-height:100px"></pre>
  </div>
</div>
<script type="module">
import { api } from '/assets/js/app.js';
import {
  runAutoDesign, show3d, downloadNativeJson, downloadSvg, downloadMfg,
  downloadDrill, downloadKicad, downloadGlb, downloadGerberZip, loadDemoNetlist, getLastBoard, getLastGerber,
} from '/assets/js/native/pcb-auto-app.js';
import { toNativeBoardJson, manufacturingPreviewSvg, drillCsv, pcbToSvg } from '/assets/js/native/index.js';

document.getElementById('btnRun').onclick = () => runAutoDesign();
document.getElementById('btnDemoNet').onclick = () => loadDemoNetlist();
document.getElementById('btnJson').onclick = () => downloadNativeJson();
document.getElementById('btnSvg').onclick = () => downloadSvg();
document.getElementById('btnMfg').onclick = () => downloadMfg();
document.getElementById('btnDrill').onclick = () => downloadDrill();
document.getElementById('btnKicad').onclick = () => downloadKicad();
document.getElementById('btnGerber').onclick = () => downloadGerberZip();
document.getElementById('btn3d').onclick = () => show3d();
document.getElementById('btnGlb').onclick = () => downloadGlb();

document.getElementById('btnLoadBomDemo').onclick = async () => {
  try {
    const res = await fetch('/assets/demo/bom_demo.csv');
    if (!res.ok) throw new Error('missing');
    document.getElementById('bomText').value = await res.text();
  } catch {
    // fallback inline DemoBoard-ish BOM
    document.getElementById('bomText').value =
`Part Number,Manufacturer,RefDes,Description,Qty,Package,Value,Footprint
RC0603FR-0710KL,Yageo,R1 R2,10k,2,0603,10k,Resistor_SMD:R_0603
C0603C104K5RACTU,KEMET,C1,100nF,1,0603,100nF,Capacitor_SMD:C_0603
LED0603-RED,Kingbright,D1,LED,1,0603,,LED_SMD:LED_0603_1608Metric
STM32F103C8T6,ST,U1,MCU,1,LQFP-48,,Package_QFP:LQFP-48_7x7mm_P0.5mm
AMS1117-3.3,AMS,U2,LDO,1,SOT-223,,Package_TO_SOT_SMD:SOT-223-3_TabPin2
USBLC6-2SC6,ST,U3,ESD,1,SOT-23-6,,Package_TO_SOT_SMD:SOT-23-6`;
  }
  loadDemoNetlist();
};

document.getElementById('btnSaveArt').onclick = async () => {
  const board = getLastBoard();
  if (!board?.ok) return alert('ابتدا Place+Route را اجرا کنید');
  const v = document.getElementById('projectId').value;
  if (!v) return alert('پروژه را انتخاب کنید');
  const project_id = Number(v);
  const payload = toNativeBoardJson(board);
  const r1 = await api('/api/artifacts.php', {
    action: 'save', project_id, step_number: 6, artifact_type: 'pcb_auto', format: 'json', content: payload,
  });
  await api('/api/artifacts.php', {
    action: 'save', project_id, step_number: 6, artifact_type: 'mfg_svg', format: 'svg',
    content: { svg: manufacturingPreviewSvg(board) },
  });
  await api('/api/artifacts.php', {
    action: 'save', project_id, step_number: 6, artifact_type: 'drill_csv', format: 'csv',
    content: { csv: drillCsv(board) },
  });
  await api('/api/artifacts.php', {
    action: 'save', project_id, step_number: 6, artifact_type: 'pcb_preview_svg', format: 'svg',
    content: { svg: pcbToSvg(board) },
  });
  const gerber = getLastGerber();
  if (gerber?.files) {
    await api('/api/artifacts.php', {
      action: 'save', project_id, step_number: 6, artifact_type: 'gerber_manifest', format: 'json',
      content: { files: Object.keys(gerber.files), stats: gerber.stats, disclaimer: gerber.disclaimer },
    });
  }
  alert(r1.ok ? 'آرتیفکت‌ها در گام ۶ ذخیره شد (شامل Gerber manifest)' : (r1.error || 'خطا در ذخیره'));
};
</script>
<?php
$toolHtml = ob_get_clean();
if (!empty($workspaceSection)) {
    echo $toolHtml;
} else {
    View::render('PCB Auto Designer', $toolHtml);
}
