<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/app/Core/bootstrap.php';
use Myar\Helpers\View;
use Myar\Models\Project;
use Myar\Services\DesignPath\DesignPathService;
use Myar\Services\Engineering\EngineeringWorkerClient;
require_login();
$worker = EngineeringWorkerClient::status();
$projects = Project::listForUser(current_user_id());
$steps = DesignPathService::stepsMeta();
ob_start();
?>
<div class="<?= !empty($workspaceSection) ? 'workspace-tool-content' : 'container' ?>"<?= !empty($workspaceSection) ? '' : ' style="padding:1.5rem 0 3rem"' ?>>
  <div class="section-head">
    <h2>مسیر طراحی — موتور بومی روی cPanel</h2>
    <p>هر ۸ گام بدون Worker قابل تکمیل است: JSON/Markdown، SVG، BOM، نت‌لیست، DC مقاومتی، <a href="<?= !empty($workspaceSection) ? '/dashboard.php?tab=pcb' : '/tools/pcb-auto.php' ?>">PCB Auto Designer بومی</a>، ERC/DRC-Lite، GLB. Worker فقط ارتقای آینده است.</p>
  </div>
  <div class="alert alert-warn" style="width:auto">موتور بومی مهندس‌یار جایگزین KiCad CLI / SPICE کامل / Gerber صنعتی نیست — خروجی‌ها با برچسب صادقانه ارائه می‌شوند.</div>
  <?php if ($worker['enabled']): ?>
  <div class="alert alert-ok" style="width:auto">Worker فعال است (اختیاری).</div>
  <?php endif; ?>

  <div class="panel" style="margin-bottom:1rem">
    <div class="form-row"><label>پروژه</label>
      <select id="projectId">
        <option value="">انتخاب کنید</option>
        <?php foreach ($projects as $p): ?>
          <option value="<?= (int)$p['id'] ?>"><?= e($p['title']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <label class="check-row"><input type="checkbox" id="consent"> رضایت AI برای گام‌های ۱–۳</label>
    <div class="form-row"><label>ورودی متن / BOM CSV (برای چیدمان)</label>
      <textarea id="inputText" placeholder="نیازمندی یا ردیف‌های BOM…"></textarea>
    </div>
    <div class="form-row"><label>آپلود .kicad_pcb (گام ۶/۷/۸)</label>
      <input type="file" id="pcbFile" accept=".kicad_pcb,.txt">
    </div>
  </div>

  <div class="tool-grid" style="margin-bottom:1rem">
    <?php foreach ($steps as $s): ?>
      <div class="tool-card">
        <span class="badge badge-live">گام <?= (int)$s['step'] ?><?= !empty($s['native']) || empty($s['requires_worker']) ? ' · بومی' : '' ?></span>
        <h3><?= e($s['title']) ?></h3>
        <button class="btn btn-sm btn-primary btn-run" type="button" data-step="<?= (int)$s['step'] ?>">اجرا</button>
        <span class="trace"></span>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="panel">
    <div id="previewSvg" style="margin-bottom:1rem"></div>
    <div id="view3dmini" style="height:320px;display:none;border:1px solid var(--line);border-radius:12px;margin-bottom:1rem"></div>
    <pre id="out" class="kicad-tree" style="white-space:pre-wrap;font-family:var(--font);min-height:120px"></pre>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-top:.75rem">
      <button class="btn btn-secondary btn-sm" type="button" id="btnDlJson">دانلود JSON</button>
      <button class="btn btn-secondary btn-sm" type="button" id="btnDlSvg">دانلود SVG</button>
      <button class="btn btn-secondary btn-sm" type="button" id="btnDlGlb">دانلود GLB</button>
    </div>
  </div>

  <div class="panel" style="margin-top:1rem">
    <h3>تأیید مهندس + خروجی</h3>
    <div class="form-row"><label>یادداشت</label><input id="reviewNote"></div>
    <div style="display:flex;gap:.5rem;flex-wrap:wrap">
      <button class="btn btn-primary" type="button" id="btnApprove">تأیید</button>
      <button class="btn btn-secondary" type="button" id="btnReject">رد</button>
      <button class="btn btn-ghost" type="button" id="btnExports">پنل خروجی</button>
    </div>
    <div id="exportPanel" style="margin-top:1rem;display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:.75rem"></div>
  </div>
</div>
<script type="module">
import { api, downloadText } from '/assets/js/app.js';
import {
  parseKicadPcb, runErcDrcLite, pcbToSvg, manufacturingPreviewSvg, drillCsv,
  placeFromBom, applyNetlistToBoard, demoBoardNetlist, autoRouteBoard,
  architectureToSvg,
  Pcb3DViewer, downloadBlob,
} from '/assets/js/native/index.js';
import { solveOp, solveAc, demoNetlist, boardToGerberPackage } from '/assets/js/eda/index.js';

let lastJson = null, lastSvg = '', lastPcb = null, viewer = null, lastGlbBlob = null;

function pid() {
  const v = document.getElementById('projectId').value;
  if (!v) { alert('پروژه را انتخاب کنید'); return null; }
  return Number(v);
}
async function saveArt(step, type, format, content) {
  const project_id = pid(); if (!project_id) return;
  return api('/api/artifacts.php', { action: 'save', project_id, step_number: step, artifact_type: type, format, content });
}
function show(obj) {
  lastJson = obj;
  document.getElementById('out').textContent = typeof obj === 'string' ? obj : JSON.stringify(obj, null, 2);
}
function parseBomCsv(text) {
  const lines = text.trim().split(/\r?\n/).filter(Boolean);
  if (lines.length < 2) return [];
  const hdr = lines[0].split(',').map((h) => h.trim().toLowerCase());
  const idx = (names) => hdr.findIndex((h) => names.some((n) => h.includes(n)));
  const iRef = idx(['ref', 'designator']);
  const iPn = idx(['part', 'mpn', 'pn']);
  const iVal = idx(['value']);
  const iFp = idx(['footprint', 'package']);
  return lines.slice(1).map((l) => {
    const c = l.split(',');
    return { refdes: iRef >= 0 ? c[iRef] : '', part_number: iPn >= 0 ? c[iPn] : '', value: iVal >= 0 ? c[iVal] : '', footprint: iFp >= 0 ? c[iFp] : '' };
  });
}

document.querySelectorAll('.btn-run').forEach((btn) => {
  btn.addEventListener('click', async () => {
    const step = Number(btn.dataset.step);
    const project_id = pid(); if (!project_id) return;
    const text = document.getElementById('inputText').value;
    document.getElementById('out').textContent = '…';
    document.getElementById('previewSvg').innerHTML = '';
    document.getElementById('view3dmini').style.display = 'none';

    if (step <= 3) {
      if (!document.getElementById('consent').checked) return alert('رضایت AI لازم است');
      const res = await api('/api/design_path.php', {
        action: 'run_local', project_id, step, consent: true,
        input: step === 1 ? { text } : { title: 'Design', goal: text, text },
      });
      const spec = res.json || res.artifact?.content || res;
      show(spec);
      if (step === 2 || step === 3) {
        lastSvg = architectureToSvg(spec);
        document.getElementById('previewSvg').innerHTML = lastSvg;
        await saveArt(step, step === 2 ? 'architecture' : 'parts', 'json', spec);
        if (lastSvg) await saveArt(step, 'architecture_svg', 'svg', { svg: lastSvg });
      } else {
        await saveArt(1, 'requirements', 'json', spec);
      }
      return;
    }

    if (step === 4) {
      // schematic summary: from pasted kicad sch text or netlist JSON stub from AI-less structure
      const netlist = {
        engine: 'mohandesyar-native',
        disclaimer: 'نت‌لیست/خلاصه بومی — فایل .kicad_sch رسمی جعل نمی‌شود',
        source: 'user_text',
        lines: text.split(/\n/).slice(0, 200),
        suggested_nets: ['GND', 'VCC', 'N$1'],
      };
      show(netlist);
      lastSvg = architectureToSvg({ block_diagram_text: 'MCU>Power>IO>Connector' });
      document.getElementById('previewSvg').innerHTML = lastSvg;
      await saveArt(4, 'schematic_summary', 'json', netlist);
      return;
    }

    if (step === 5) {
      const nl = demoNetlist();
      const sol = solveOp(nl);
      const ac = solveAc(nl, 1000);
      show({ engine: 'mohandesyar-spice-lite', netlist: nl, op: sol, ac });
      await saveArt(5, 'simulation_spice_lite', 'json', { netlist: nl, op: sol, ac });
      return;
    }

    if (step === 6) {
      const file = document.getElementById('pcbFile').files?.[0];
      let pcb;
      if (file) {
        pcb = parseKicadPcb(await file.text());
        // re-route with native autorouter (keeps placement, replaces tracks)
        if (pcb.ok) {
          pcb = autoRouteBoard(pcb, {
            layerMode: 2,
            onProgress: ({ done, total, net }) => {
              document.getElementById('out').textContent = `مسیریاب بومی ${done}/${total}: ${net}`;
            },
          });
        }
      } else {
        const parts = parseBomCsv(text);
        pcb = placeFromBom(parts.length ? parts : [
          { refdes: 'R1 R2', value: '10k', footprint: 'Resistor_SMD:R_0603' },
          { refdes: 'C1', value: '100n', footprint: 'Capacitor_SMD:C_0603' },
          { refdes: 'D1', value: 'RED', footprint: 'LED_SMD:LED_0603_1608Metric' },
          { refdes: 'U1', part_number: 'MCU', footprint: 'Package_QFP:LQFP-48_7x7mm_P0.5mm' },
          { refdes: 'U2', part_number: 'LDO', footprint: 'Package_TO_SOT_SMD:SOT-223-3_TabPin2' },
          { refdes: 'U3', part_number: 'ESD', footprint: 'Package_TO_SOT_SMD:SOT-23-6' },
        ], { boardW: 50, boardH: 40, layerMode: 2, mode: 'force' });
        applyNetlistToBoard(pcb, demoBoardNetlist());
        pcb = autoRouteBoard(pcb, {
          layerMode: 2,
          onProgress: ({ done, total, net }) => {
            document.getElementById('out').textContent = `مسیریاب بومی ${done}/${total}: ${net}`;
          },
        });
      }
      lastPcb = pcb;
      show({
        disclaimer: pcb.disclaimer,
        engine: pcb.engine,
        stats: pcb.stats,
        route_report: pcb.route_report,
        footprints: pcb.footprints?.slice(0, 20),
        tip: 'ابزار کامل: /tools/pcb-auto.php',
      });
      lastSvg = pcbToSvg(pcb);
      document.getElementById('previewSvg').innerHTML = lastSvg;
      const gerber = boardToGerberPackage(pcb, { prefix: 'DesignPath' });
      await saveArt(6, 'pcb', 'json', pcb);
      await saveArt(6, 'pcb_auto', 'json', { stats: pcb.stats, route_report: pcb.route_report, disclaimer: pcb.disclaimer });
      await saveArt(6, 'mfg_svg', 'svg', { svg: manufacturingPreviewSvg(lastPcb) });
      await saveArt(6, 'drill_csv', 'csv', { csv: drillCsv(lastPcb) });
      await saveArt(6, 'gerber_manifest', 'json', { files: Object.keys(gerber.files), stats: gerber.stats, disclaimer: gerber.disclaimer });
      return;
    }

    if (step === 7) {
      if (!lastPcb) {
        const file = document.getElementById('pcbFile').files?.[0];
        if (file) lastPcb = parseKicadPcb(await file.text());
      }
      const report = runErcDrcLite({ pcb: lastPcb, sch: null });
      show(report);
      await saveArt(7, 'erc_drc_lite', 'json', report);
      return;
    }

    if (step === 8) {
      if (!lastPcb?.ok) return alert('ابتدا گام ۶ را اجرا کنید یا PCB آپلود کنید');
      const box = document.getElementById('view3dmini');
      box.style.display = 'block';
      if (!viewer) viewer = new Pcb3DViewer(box, { height: 320 });
      viewer.loadPcb(lastPcb);
      lastGlbBlob = await viewer.exportGlb();
      show({ ok: true, engine: 'mohandesyar-native', file: 'mohandesyar-pcb.glb', bytes: lastGlbBlob.size, disclaimer: 'مدل تقریبی بومی' });
      await saveArt(8, '3d', 'glb_client', { filename: 'mohandesyar-pcb.glb', bytes: lastGlbBlob.size });
      return;
    }
  });
});

document.getElementById('btnDlJson').onclick = () => { if (lastJson) downloadText('artifact.json', JSON.stringify(lastJson, null, 2), 'application/json'); };
document.getElementById('btnDlSvg').onclick = () => { if (lastSvg) downloadText('preview.svg', lastSvg, 'image/svg+xml'); };
document.getElementById('btnDlGlb').onclick = () => { if (lastGlbBlob) downloadBlob(lastGlbBlob, 'mohandesyar-pcb.glb'); else alert('ابتدا گام ۸'); };

async function review(approved) {
  const project_id = pid(); if (!project_id) return;
  const res = await api('/api/design_path.php', { action: 'human_review', project_id, approved, note: document.getElementById('reviewNote').value });
  alert(res.ok ? (approved ? 'تأیید شد' : 'رد شد') : (res.error || 'خطا'));
}
document.getElementById('btnApprove').onclick = () => review(true);
document.getElementById('btnReject').onclick = () => review(false);
document.getElementById('btnExports').onclick = async () => {
  const project_id = pid(); if (!project_id) return;
  const res = await api('/api/design_path.php', { action: 'exports', project_id });
  const box = document.getElementById('exportPanel');
  if (!res.ok) { box.textContent = res.error; return; }
  box.innerHTML = Object.entries(res.exports || {}).map(([k, v]) =>
    `<button type="button" class="btn ${v.active ? 'btn-primary' : 'is-disabled'}" ${v.active ? '' : 'disabled'}>${v.label}</button>`
  ).join('') + `<p class="muted small" style="grid-column:1/-1">${res.note || ''}</p>`;
};
</script>
<?php
$toolHtml = ob_get_clean();
if (!empty($workspaceSection)) {
    echo $toolHtml;
} else {
    View::render('مسیر طراحی', $toolHtml);
}
