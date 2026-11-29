import { api, downloadText } from './app.js';
import {
  parseKicadText,
  runErcDrcLite,
  pcbToSvg,
  manufacturingPreviewSvg,
  drillCsv,
  schSummaryHtml,
  Pcb3DViewer,
  downloadBlob,
  downloadDataUrl,
} from './native/index.js';

const $ = (s) => document.querySelector(s);
let parsed = { pcb: null, sch: null, pro: null, files: [] };
let viewer = null;

async function loadJsZip() {
  if (window.JSZip) return window.JSZip;
  await new Promise((resolve, reject) => {
    const s = document.createElement('script');
    s.src = '/assets/vendor/jszip/jszip.min.js';
    s.onload = resolve;
    s.onerror = reject;
    document.head.append(s);
  });
  return window.JSZip;
}

function ensureViewer() {
  const el = $('#view3d');
  if (!el) return null;
  if (!viewer) viewer = new Pcb3DViewer(el, { height: 420 });
  return viewer;
}

function renderReports() {
  if (parsed.pcb?.ok) {
    $('#svg2d').innerHTML = pcbToSvg(parsed.pcb);
    $('#mfgSvg').innerHTML = manufacturingPreviewSvg(parsed.pcb);
    const v = ensureViewer();
    v?.loadPcb(parsed.pcb);
    $('#pcbStats').textContent = JSON.stringify(parsed.pcb.stats, null, 2);
  }
  if (parsed.sch?.ok) {
    $('#schBox').innerHTML = schSummaryHtml(parsed.sch);
  }
}

$('#zipFile')?.addEventListener('change', async (e) => {
  const file = e.target.files?.[0];
  if (!file) return;
  if (!/\.zip$/i.test(file.name)) {
    alert('فقط ZIP پروژه KiCad');
    return;
  }
  $('#status').textContent = 'خواندن و پارس بومی…';
  const JSZip = await loadJsZip();
  const zip = await JSZip.loadAsync(await file.arrayBuffer());
  const entries = [];
  parsed = { pcb: null, sch: null, pro: null, files: [] };

  const names = [];
  zip.forEach((path, entry) => {
    entries.push({ name: path, dir: entry.dir, size: entry._data?.uncompressedSize || 0 });
    names.push(path);
  });

  const res = await api('/api/kicad.php', { action: 'inspect', entries });
  if (!res.ok) {
    $('#status').textContent = res.error || 'خطا';
    return;
  }
  $('#status').textContent = `پروژه: ${res.project_name} — پارس بومی در حال اجرا`;

  $('#tree').innerHTML = names.slice(0, 400).map((n) => {
    let cls = 'file';
    if (/\.kicad_(pro|sch|pcb)$/i.test(n)) cls += ' ok-file';
    return `<div class="${cls}">${n}</div>`;
  }).join('');

  $('#checks').innerHTML = `
    <ul style="margin:0;padding-right:1.1rem">
      <li>.kicad_pro: ${res.has.kicad_pro ? '✓' : '✗'}</li>
      <li>.kicad_sch: ${res.has.kicad_sch ? '✓' : '✗'}</li>
      <li>.kicad_pcb: ${res.has.kicad_pcb ? '✓' : '✗'}</li>
    </ul>
    <p class="muted small">موتور بومی مهندس‌یار (بدون KiCad CLI)</p>`;

  for (const path of names) {
    if (!/\.kicad_(pcb|sch|pro)$/i.test(path)) continue;
    const text = await zip.file(path).async('string');
    const p = parseKicadText(path, text);
    parsed.files.push({ path, parse: p });
    if (p.kind === 'kicad_pcb' && p.ok && !parsed.pcb) parsed.pcb = p;
    if (p.kind === 'kicad_sch' && p.ok && !parsed.sch) parsed.sch = p;
    if (p.kind === 'kicad_pro' && p.ok && !parsed.pro) parsed.pro = p;
  }

  renderReports();
  $('#status').textContent = `آماده — FP:${parsed.pcb?.stats?.footprints ?? 0} · SCH symbols:${parsed.sch?.stats?.symbols ?? 0}`;

  // persist artifact if project selected
  const projectId = Number($('#projectId')?.value || 0);
  if (projectId) {
    await api('/api/artifacts.php', {
      action: 'save',
      project_id: projectId,
      step_number: 6,
      artifact_type: 'kicad_parse',
      format: 'json',
      content: {
        pcb_stats: parsed.pcb?.stats || null,
        sch_stats: parsed.sch?.stats || null,
        footprints: parsed.pcb?.footprints?.slice(0, 500) || [],
        outline: parsed.pcb?.outline || [],
        bounds: parsed.pcb?.bounds || null,
        disclaimer: 'موتور بومی مهندس‌یار',
      },
    });
  }
});

$('#btnErcDrc')?.addEventListener('click', async () => {
  const report = runErcDrcLite({ pcb: parsed.pcb, sch: parsed.sch });
  $('#ercOut').textContent = JSON.stringify(report, null, 2);
  const projectId = Number($('#projectId')?.value || 0);
  if (projectId) {
    await api('/api/artifacts.php', {
      action: 'save', project_id: projectId, step_number: 7,
      artifact_type: 'erc_drc_lite', format: 'json', content: report,
    });
  }
});

$('#btnGlb')?.addEventListener('click', async () => {
  const v = ensureViewer();
  if (!v || !parsed.pcb?.ok) return alert('ابتدا PCB پارس شود');
  const blob = await v.exportGlb();
  downloadBlob(blob, 'mohandesyar-pcb.glb');
  const projectId = Number($('#projectId')?.value || 0);
  if (projectId) {
    await api('/api/artifacts.php', {
      action: 'save', project_id: projectId, step_number: 8,
      artifact_type: '3d', format: 'glb_client', content: { filename: 'mohandesyar-pcb.glb', bytes: blob.size, engine: 'mohandesyar-native' },
    });
  }
});

$('#btnPng')?.addEventListener('click', () => {
  const v = ensureViewer();
  if (!v) return;
  downloadDataUrl(v.exportPng(), 'mohandesyar-pcb.png');
});

$('#btnDrill')?.addEventListener('click', () => {
  if (!parsed.pcb?.ok) return;
  downloadText('mohandesyar-drill.csv', drillCsv(parsed.pcb));
});

$('#btnMfgSvg')?.addEventListener('click', () => {
  if (!parsed.pcb?.ok) return;
  downloadText('mohandesyar-mfg-preview.svg', manufacturingPreviewSvg(parsed.pcb), 'image/svg+xml');
});

$('#explode')?.addEventListener('input', (e) => {
  ensureViewer()?.setExplode(Number(e.target.value) || 0);
});

$('#btnWorkerErc')?.addEventListener('click', async () => {
  const r = await api('/api/kicad.php', { action: 'erc_drc', project_hint: 'optional-upgrade' });
  alert(r.disabled ? (r.error + '\n(موتور بومی ERC/DRC-Lite بدون Worker در دسترس است)') : JSON.stringify(r));
});