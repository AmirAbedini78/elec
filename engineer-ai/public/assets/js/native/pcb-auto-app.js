/**
 * PCB Auto Designer client — MohandesYar in-source EDA Engine (cPanel-safe).
 */
import { downloadText } from '/assets/js/app.js';
import {
  parseKicadPcb,
  placeFromBom,
  applyNetlistToBoard,
  demoBoardNetlist,
  autoRouteBoard,
  runErcDrcLite,
  pcbToSvg,
  manufacturingPreviewSvg,
  drillCsv,
  toNativeBoardJson,
  toKicadPcbSexpr,
  Pcb3DViewer,
  downloadBlob,
} from '/assets/js/native/index.js';
import {
  EDA_BRAND,
  boardToGerberPackage,
  gerberPackageToZipBlob,
  getEngineStatus,
} from '/assets/js/eda/index.js';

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
    return {
      refdes: iRef >= 0 ? c[iRef]?.trim() : '',
      part_number: iPn >= 0 ? c[iPn]?.trim() : '',
      value: iVal >= 0 ? c[iVal]?.trim() : '',
      footprint: iFp >= 0 ? c[iFp]?.trim() : '',
    };
  });
}

function setProgress(pct, label) {
  const bar = document.getElementById('progressBar');
  const txt = document.getElementById('progressLabel');
  if (bar) bar.style.width = `${Math.min(100, Math.max(0, pct))}%`;
  if (txt) txt.textContent = label || '';
}

let lastBoard = null;
let lastSvg = '';
let lastMfg = '';
let lastDrill = '';
let lastKicad = '';
let lastGerber = null;
let lastReport = null;
let viewer = null;

export async function runAutoDesign() {
  const boardW = Number(document.getElementById('boardW').value) || 50;
  const boardH = Number(document.getElementById('boardH').value) || 40;
  const layerMode = Number(document.getElementById('layerMode').value) || 2;
  const placeMode = document.getElementById('placeMode').value || 'force';
  const bomText = document.getElementById('bomText').value;
  const netText = document.getElementById('netText').value;
  const pcbFile = document.getElementById('pcbFile').files?.[0];

  setProgress(5, 'آماده‌سازی ورودی…');
  document.getElementById('out').textContent = '…';
  document.getElementById('previewSvg').innerHTML = '';
  document.getElementById('view3d').style.display = 'none';

  let board;
  let source = 'bom';

  if (pcbFile) {
    setProgress(15, 'پارس .kicad_pcb…');
    const text = await pcbFile.text();
    board = parseKicadPcb(text);
    if (!board.ok) {
      document.getElementById('out').textContent = board.error || 'پارس ناموفق';
      setProgress(0, 'خطا');
      return;
    }
    board.layer_mode = layerMode;
    // optional: override outline size if user set board dims and no outline
    if ((!board.outline || !board.outline.length) && boardW && boardH) {
      board.outline = [{ type: 'rect', a: { x: 0, y: 0 }, b: { x: boardW, y: boardH } }];
      board.bounds = { minX: 0, minY: 0, maxX: boardW, maxY: boardH, w: boardW, h: boardH };
    }
    source = 'kicad_pcb';
  } else {
    setProgress(15, 'چیدمان بومی از BOM…');
    let parts = parseBomCsv(bomText);
    if (!parts.length) {
      parts = [
        { refdes: 'R1 R2', value: '10k', footprint: 'Resistor_SMD:R_0603' },
        { refdes: 'C1', value: '100n', footprint: 'Capacitor_SMD:C_0603' },
        { refdes: 'D1', value: 'RED', footprint: 'LED_SMD:LED_0603_1608Metric' },
        { refdes: 'U1', part_number: 'STM32F103C8T6', footprint: 'Package_QFP:LQFP-48_7x7mm_P0.5mm' },
        { refdes: 'U2', part_number: 'AMS1117-3.3', footprint: 'Package_TO_SOT_SMD:SOT-223-3_TabPin2' },
        { refdes: 'U3', part_number: 'USBLC6', footprint: 'Package_TO_SOT_SMD:SOT-23-6' },
      ];
    }
    board = placeFromBom(parts, { boardW, boardH, layerMode, mode: placeMode, cols: 5, pitch: 9 });
    let netlist = null;
    if (netText.trim()) {
      try {
        netlist = JSON.parse(netText);
      } catch {
        document.getElementById('out').textContent = 'نت‌لیست JSON نامعتبر است';
        setProgress(0, 'خطا');
        return;
      }
    } else {
      netlist = demoBoardNetlist();
    }
    applyNetlistToBoard(board, netlist);
    source = 'bom+netlist';
  }

  setProgress(30, 'مسیریاب بومی مهندس‌یار…');
  board = autoRouteBoard(board, {
    layerMode,
    gridMm: 0.5,
    trackWidth: 0.25,
    onProgress: ({ done, total, net, ok }) => {
      const pct = 30 + (done / Math.max(total, 1)) * 50;
      setProgress(pct, `مسیر ${done}/${total}: ${net} ${ok ? '✓' : '✗'}`);
    },
  });

  setProgress(85, 'ERC/DRC-Lite…');
  const check = runErcDrcLite({ pcb: board, sch: null });

  setProgress(90, 'Gerber RS-274X / Excellon…');
  lastGerber = boardToGerberPackage(board, { prefix: 'mohandesyar' });

  setProgress(94, 'SVG / ساخت…');
  lastSvg = pcbToSvg(board);
  lastMfg = manufacturingPreviewSvg(board);
  lastDrill = drillCsv(board);
  lastKicad = toKicadPcbSexpr(board);
  lastBoard = board;
  const eng = await getEngineStatus().catch(() => ({ mode_label_fa: 'مرورگر/WASM' }));
  lastReport = {
    engine: EDA_BRAND,
    mode: eng.mode_label_fa || eng.mode,
    source,
    route: board.route_report,
    erc_drc: check,
    gerber: { files: Object.keys(lastGerber.files || {}), stats: lastGerber.stats, disclaimer: lastGerber.disclaimer },
    stats: board.stats,
    disclaimer: board.disclaimer,
  };

  document.getElementById('previewSvg').innerHTML = lastSvg;
  document.getElementById('out').textContent = JSON.stringify(lastReport, null, 2);
  const allIssues = [...(check.drc?.issues || []), ...(check.erc?.issues || []), ...(check.issues || [])];
  document.getElementById('issuesBox').innerHTML = allIssues
    .slice(0, 40)
    .map((i) => `<li><span class="status-pill status-${i.severity === 'high' ? 'err' : 'ok'}">${i.severity}</span> ${i.code}: ${i.message}</li>`)
    .join('') || '<li class="muted">موردی ثبت نشد</li>';

  setProgress(100, `تمام — مسیر موفق ${board.route_report?.routed ?? 0}/${board.route_report?.total ?? 0} · Gerber ${lastGerber.stats?.files ?? 0} فایل`);
}

export async function show3d() {
  if (!lastBoard?.ok) return alert('ابتدا اجرا کنید');
  const box = document.getElementById('view3d');
  box.style.display = 'block';
  if (!viewer) viewer = new Pcb3DViewer(box, { height: 360 });
  viewer.loadPcb(lastBoard);
}

export function downloadNativeJson() {
  if (!lastBoard) return alert('ابتدا اجرا کنید');
  downloadText('mohandesyar-board.json', JSON.stringify(toNativeBoardJson(lastBoard), null, 2), 'application/json');
}
export function downloadSvg() {
  if (!lastSvg) return alert('ابتدا اجرا کنید');
  downloadText('pcb-preview.svg', lastSvg, 'image/svg+xml');
}
export function downloadMfg() {
  if (!lastMfg) return alert('ابتدا اجرا کنید');
  downloadText('mfg-preview.svg', lastMfg, 'image/svg+xml');
}
export function downloadDrill() {
  if (!lastDrill) return alert('ابتدا اجرا کنید');
  downloadText('drill.csv', lastDrill, 'text/csv;charset=utf-8');
}
export function downloadKicad() {
  if (!lastKicad) return alert('ابتدا اجرا کنید');
  downloadText('mohandesyar-auto.kicad_pcb', lastKicad, 'text/plain;charset=utf-8');
}
export async function downloadGlb() {
  if (!lastBoard?.ok) return alert('ابتدا اجرا کنید');
  const box = document.getElementById('view3d');
  box.style.display = 'block';
  if (!viewer) viewer = new Pcb3DViewer(box, { height: 360 });
  viewer.loadPcb(lastBoard);
  const blob = await viewer.exportGlb();
  downloadBlob(blob, 'mohandesyar-pcb.glb');
}

export function loadDemoNetlist() {
  document.getElementById('netText').value = JSON.stringify(demoBoardNetlist(), null, 2);
}

export function getLastBoard() {
  return lastBoard;
}

export async function downloadGerberZip() {
  if (!lastGerber?.files) return alert('ابتدا Place+Route را اجرا کنید');
  try {
    // JSZip global from /assets/vendor/jszip/jszip.min.js
    if (!window.JSZip) {
      await new Promise((resolve, reject) => {
        const s = document.createElement('script');
        s.src = '/assets/vendor/jszip/jszip.min.js';
        s.onload = resolve;
        s.onerror = reject;
        document.head.appendChild(s);
      });
    }
    const blob = await gerberPackageToZipBlob(lastGerber, window.JSZip);
    downloadBlob(blob, 'mohandesyar-gerber.zip');
  } catch (e) {
    alert('Gerber zip ناموفق: ' + (e.message || e));
  }
}

export function getLastGerber() {
  return lastGerber;
}
