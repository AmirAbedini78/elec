/**
 * MohandesYar EDA Engine — unified in-source API (KiCad-file compatible).
 * Branding: «موتور EDA درون‌سورس مهندس‌یار (سازگار با KiCad)»
 * Honest: not the desktop KiCad GUI; browser/WASM default + optional CLI.
 */
import {
  parseSexpr,
  parseKicadPcb,
  parseKicadSch,
  parseKicadPro,
  parseKicadText,
  runErcLite,
  runDrcLite,
  runErcDrcLite,
  pcbToSvg,
  manufacturingPreviewSvg,
  drillCsv,
  schSummaryHtml,
  Pcb3DViewer,
  downloadBlob,
  downloadDataUrl,
  placeFromBom,
  applyNetlistToBoard,
  demoBoardNetlist,
  autoRouteBoard,
  collectNetPads,
  netToEdges,
  toNativeBoardJson,
  toKicadPcbSexpr,
  architectureToSvg,
} from '../native/index.js';

import { boardToGerberPackage, boardToGerberLayer, boardToExcellon, boardToGerberOutline } from './gerber-export.js';
import { solveOp, solveAc, solveTran, solveResistiveDc, demoNetlist, simulate } from './spice-solver.js';
import { probeNgspice } from './ngspice-loader.js';
import { EDA_BRAND } from './brand.js';

export { EDA_BRAND };

export async function getEngineStatus() {
  const ng = await probeNgspice();
  let cli = { available: false, message: 'وضعیت CLI از API سرور خوانده می‌شود' };
  try {
    const res = await fetch('/api/eda.php?action=status', { credentials: 'same-origin' });
    if (res.ok) {
      const j = await res.json();
      cli = j.cli || cli;
    }
  } catch {
    /* offline / not logged in */
  }
  const mode = cli.available ? 'cli-in-source' : 'browser-wasm';
  return {
    ok: true,
    brand: EDA_BRAND,
    mode,
    mode_label_fa: mode === 'cli-in-source' ? 'CLI داخل سورس' : 'مرورگر/WASM',
    browser: {
      available: true,
      modules: ['kicad-parse', 'place', 'autoroute', 'erc-drc', 'gerber', 'spice-lite', 'pcb-3d'],
    },
    ngspice_wasm: ng,
    cli,
    worker_required: false,
  };
}

/**
 * End-to-end DemoBoard pipeline: place/route → gerber package → DRC → (optional) GLB via caller.
 */
export async function runDemoPipeline(opts = {}) {
  const boardW = opts.boardW ?? 50;
  const boardH = opts.boardH ?? 40;
  const layerMode = opts.layerMode ?? 2;

  let parts = opts.parts;
  if (!parts?.length) {
    parts = [
      { refdes: 'R1 R2', value: '10k', footprint: 'Resistor_SMD:R_0603' },
      { refdes: 'C1', value: '100n', footprint: 'Capacitor_SMD:C_0603' },
      { refdes: 'D1', value: 'RED', footprint: 'LED_SMD:LED_0603_1608Metric' },
      { refdes: 'U1', part_number: 'STM32F103C8T6', footprint: 'Package_QFP:LQFP-48_7x7mm_P0.5mm' },
      { refdes: 'U2', part_number: 'AMS1117-3.3', footprint: 'Package_TO_SOT_SMD:SOT-223-3_TabPin2' },
      { refdes: 'U3', part_number: 'USBLC6', footprint: 'Package_TO_SOT_SMD:SOT-23-6' },
    ];
  }

  let board = placeFromBom(parts, { boardW, boardH, layerMode, mode: opts.placeMode || 'force' });
  applyNetlistToBoard(board, opts.netlist || demoBoardNetlist());
  board = autoRouteBoard(board, { layerMode, gridMm: opts.gridMm ?? 0.5, trackWidth: 0.25 });
  const checks = runErcDrcLite({ pcb: board });
  const gerber = boardToGerberPackage(board, { prefix: opts.prefix || 'DemoBoard' });
  const kicad = toKicadPcbSexpr(board);
  const svg = pcbToSvg(board);
  const drill = drillCsv(board);
  const sim = await simulate(demoNetlist(), { analysis: 'op', preferNgspice: false });

  return {
    ok: true,
    engine: EDA_BRAND,
    board,
    checks,
    gerber,
    kicad_pcb: kicad,
    svg,
    drill_csv: drill,
    sim,
    artifacts: {
      gerber_files: Object.keys(gerber.files || {}),
      has_drc: !!checks?.drc,
      has_glb_hook: true,
    },
  };
}

/** Zip Gerber package using vendored JSZip if present in page. */
export async function gerberPackageToZipBlob(gerberPackage, JSZipImpl) {
  const JSZip = JSZipImpl || (typeof window !== 'undefined' && window.JSZip);
  if (!JSZip) throw new Error('JSZip required — load /assets/vendor/jszip/jszip.min.js');
  const zip = new JSZip();
  for (const [name, content] of Object.entries(gerberPackage.files || {})) {
    zip.file(name, content);
  }
  return zip.generateAsync({ type: 'blob' });
}

export const MohandesYarEda = {
  brand: EDA_BRAND,
  getEngineStatus,
  runDemoPipeline,
  gerberPackageToZipBlob,
  // parse / IO
  parseSexpr,
  parseKicadPcb,
  parseKicadSch,
  parseKicadPro,
  parseKicadText,
  toNativeBoardJson,
  toKicadPcbSexpr,
  // place / route
  placeFromBom,
  applyNetlistToBoard,
  demoBoardNetlist,
  autoRouteBoard,
  collectNetPads,
  netToEdges,
  // rules
  runErcLite,
  runDrcLite,
  runErcDrcLite,
  // fab
  boardToGerberPackage,
  boardToGerberLayer,
  boardToExcellon,
  boardToGerberOutline,
  pcbToSvg,
  manufacturingPreviewSvg,
  drillCsv,
  // sim
  solveOp,
  solveAc,
  solveTran,
  solveResistiveDc,
  demoNetlist,
  simulate,
  probeNgspice,
  // 3d / viz
  Pcb3DViewer,
  downloadBlob,
  downloadDataUrl,
  schSummaryHtml,
  architectureToSvg,
};

export default MohandesYarEda;
