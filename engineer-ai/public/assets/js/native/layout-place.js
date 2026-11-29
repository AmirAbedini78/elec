/**
 * Native initial placement from BOM refs — NOT factory KiCad autoplace.
 * Supports grid + simple force separation and board size / layer mode.
 */

function packageSize(pkg) {
  const s = String(pkg || '').toLowerCase();
  if (/lqfp|qfp|48/.test(s)) return { w: 10, h: 10, pads: 48 };
  if (/sot-223|sot223/.test(s)) return { w: 7, h: 6, pads: 4 };
  if (/sot-23-6|sot23-6/.test(s)) return { w: 3.5, h: 3, pads: 6 };
  if (/sot-23|sot23/.test(s)) return { w: 3.2, h: 2.5, pads: 3 };
  if (/usb_c|usb-c|receptacle/.test(s)) return { w: 9, h: 8, pads: 16 };
  if (/pinheader|header|2x05/.test(s)) return { w: 12, h: 5, pads: 10 };
  if (/crystal|3215/.test(s)) return { w: 3.5, h: 2, pads: 2 };
  if (/led|0603|0805|resistor|capacitor|r_|c_/.test(s)) return { w: 2.2, h: 1.4, pads: 2 };
  if (/switch|push|b3f/.test(s)) return { w: 6, h: 6, pads: 4 };
  if (/testpoint|pad/.test(s)) return { w: 2, h: 2, pads: 1 };
  return { w: 4, h: 3, pads: 2 };
}

function makeFootprint(p, ref, x, y, layer) {
  const pkg = p.footprint || p.package || 'Package:Unknown';
  const sz = packageSize(pkg);
  const halfW = sz.w / 2;
  const halfH = sz.h / 2;
  const pads = [];
  // synthetic 2-terminal pads along X for passive-like packages; multi-pad ring for ICs
  if (sz.pads <= 2) {
    pads.push({ name: '1', ref, x: x - halfW * 0.55, y, w: 0.8, h: 0.9, net: null, net_name: null });
    pads.push({ name: '2', ref, x: x + halfW * 0.55, y, w: 0.8, h: 0.9, net: null, net_name: null });
  } else {
    const n = Math.min(sz.pads, 48);
    for (let i = 0; i < n; i++) {
      const ang = (Math.PI * 2 * i) / n - Math.PI / 2;
      pads.push({
        name: String(i + 1),
        ref,
        x: x + Math.cos(ang) * halfW * 0.85,
        y: y + Math.sin(ang) * halfH * 0.85,
        w: 0.5,
        h: 0.5,
        net: null,
        net_name: null,
      });
    }
  }
  return {
    lib_id: pkg,
    ref,
    value: p.value || p.part_number || '',
    at: { x, y, rot: 0 },
    layer: layer || 'F.Cu',
    pad_count: pads.length,
    pads,
    bbox: { minX: x - halfW, minY: y - halfH, maxX: x + halfW, maxY: y + halfH, w: sz.w, h: sz.h },
    properties: {},
  };
}

function separateOverlaps(footprints, boardW, boardH, iters = 40) {
  const margin = 1.2;
  for (let iter = 0; iter < iters; iter++) {
    for (let i = 0; i < footprints.length; i++) {
      for (let j = i + 1; j < footprints.length; j++) {
        const a = footprints[i];
        const b = footprints[j];
        const overlapX = Math.min(a.bbox.maxX, b.bbox.maxX) - Math.max(a.bbox.minX, b.bbox.minX) + margin;
        const overlapY = Math.min(a.bbox.maxY, b.bbox.maxY) - Math.max(a.bbox.minY, b.bbox.minY) + margin;
        if (overlapX <= 0 || overlapY <= 0) continue;
        const push = overlapX < overlapY ? { x: overlapX / 2 + 0.1, y: 0 } : { x: 0, y: overlapY / 2 + 0.1 };
        const dx = a.at.x <= b.at.x ? -push.x : push.x;
        const dy = a.at.y <= b.at.y ? -push.y : push.y;
        shiftFp(a, dx, dy, boardW, boardH);
        shiftFp(b, -dx, -dy, boardW, boardH);
      }
    }
  }
}

function shiftFp(fp, dx, dy, boardW, boardH) {
  const nx = Math.min(Math.max(fp.at.x + dx, fp.bbox.w / 2 + 1), boardW - fp.bbox.w / 2 - 1);
  const ny = Math.min(Math.max(fp.at.y + dy, fp.bbox.h / 2 + 1), boardH - fp.bbox.h / 2 - 1);
  const ox = nx - fp.at.x;
  const oy = ny - fp.at.y;
  fp.at.x = nx;
  fp.at.y = ny;
  fp.bbox.minX += ox; fp.bbox.maxX += ox;
  fp.bbox.minY += oy; fp.bbox.maxY += oy;
  for (const p of fp.pads || []) {
    p.x += ox;
    p.y += oy;
  }
}

/**
 * @param {Array} parts BOM-like rows
 * @param {object} opts pitch, cols, boardW, boardH, layerMode (1|2), mode ('grid'|'force')
 */
export function placeFromBom(parts, opts = {}) {
  const pitch = opts.pitch ?? 8;
  const cols = opts.cols ?? 6;
  const startX = opts.startX ?? 8;
  const startY = opts.startY ?? 8;
  const boardW = opts.boardW ?? opts.width ?? null;
  const boardH = opts.boardH ?? opts.height ?? null;
  const layerMode = Number(opts.layerMode ?? opts.layers ?? 2) === 1 ? 1 : 2;
  const mode = opts.mode || 'force';

  const footprints = [];
  const list = (parts || []).filter((p) => p.refdes || p.ref || p.part_number);
  list.forEach((p, i) => {
    const col = i % cols;
    const row = Math.floor(i / cols);
    const refs = String(p.refdes || p.ref || `U${i + 1}`).split(/[\s,]+/).filter(Boolean);
    refs.forEach((ref, j) => {
      const x = startX + (col + j * 0.12) * pitch;
      const y = startY + row * pitch;
      footprints.push(makeFootprint(p, ref, x, y, 'F.Cu'));
    });
  });

  let maxX = boardW;
  let maxY = boardH;
  if (!maxX || !maxY) {
    maxX = startX + cols * pitch + 12;
    maxY = startY + (Math.ceil(Math.max(list.length, 1) / cols) + 1) * pitch + 12;
  }
  if (mode === 'force' || mode === 'force-simple') {
    separateOverlaps(footprints, maxX, maxY);
  }

  return {
    ok: true,
    kind: 'kicad_pcb',
    engine: 'mohandesyar-native-placement',
    disclaimer: 'چیدمان اولیه بومی — مسیریابی کارخانه‌ای / Auto-route KiCad نیست.',
    layer_mode: layerMode,
    footprints,
    tracks: [],
    outline: [{ type: 'rect', a: { x: 0, y: 0 }, b: { x: maxX, y: maxY } }],
    nets: [],
    zones: [],
    bounds: { minX: 0, minY: 0, maxX, maxY, w: maxX, h: maxY },
    stats: { footprints: footprints.length, tracks: 0, vias: 0, nets: 0, outline_segments: 1 },
  };
}

/**
 * Attach net terminals from a netlist onto placed footprints (pad name match).
 * netlist: { nets: [{ name, id?, pads: ["R1.1","R1.2"] }] }
 */
export function applyNetlistToBoard(board, netlist) {
  if (!board?.ok || !netlist?.nets) return board;
  const byRef = {};
  for (const fp of board.footprints || []) {
    if (fp.ref) byRef[fp.ref] = fp;
  }
  const nets = [{ id: '0', name: '' }];
  let nid = 1;
  for (const n of netlist.nets) {
    const id = String(n.id ?? nid++);
    const name = String(n.name || `N$${id}`);
    nets.push({ id, name });
    for (const term of n.pads || n.pins || []) {
      const m = String(term).match(/^([A-Za-z]+\d*)[\.\/\-:](.+)$/);
      if (!m) continue;
      const fp = byRef[m[1]];
      if (!fp) continue;
      if (!fp.pads) fp.pads = [];
      let pad = fp.pads.find((p) => String(p.name) === String(m[2]));
      if (!pad) {
        // synthesize missing pad at footprint edge for netlist-driven routing
        const ang = (Number(m[2]) || 1) * 0.4;
        pad = {
          name: String(m[2]),
          ref: fp.ref,
          x: fp.at.x + Math.cos(ang) * (fp.bbox.w / 2) * 0.9,
          y: fp.at.y + Math.sin(ang) * (fp.bbox.h / 2) * 0.9,
          w: 0.5,
          h: 0.5,
          net: null,
          net_name: null,
        };
        fp.pads.push(pad);
        fp.pad_count = fp.pads.length;
      }
      pad.net = id;
      pad.net_name = name;
    }
  }
  board.nets = nets;
  board.stats = { ...board.stats, nets: nets.length };
  return board;
}

/**
 * Build a minimal demo netlist matching DemoBoard-ish BOM refs.
 */
export function demoBoardNetlist() {
  return {
    engine: 'mohandesyar-native',
    disclaimer: 'نت‌لیست نمونه بومی برای PCB Auto Designer',
    nets: [
      { name: 'GND', pads: ['C1.2', 'D1.2', 'U2.1', 'U1.1', 'U1.36'] },
      { name: 'VCC', pads: ['R1.1', 'U2.3'] },
      { name: '3V3', pads: ['C1.1', 'U2.2', 'U2.4', 'U1.8'] },
      { name: 'N$1', pads: ['R1.2', 'R2.1'] },
      { name: 'LED', pads: ['R2.2', 'D1.1', 'U1.24'] },
      { name: 'USB_DP', pads: ['U1.12', 'U3.1'] },
      { name: 'USB_DM', pads: ['U1.13', 'U3.2'] },
    ],
  };
}
