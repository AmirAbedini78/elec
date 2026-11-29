/**
 * Gerber RS-274X + Excellon drill exporter (MohandesYar in-source).
 * MIT-style original implementation — not a fab-house certified CAM package.
 * Produces readable RS-274X suitable for preview / proto tooling.
 */

function fmtCoord(mm, scale = 1e6) {
  // 4.6 absolute mm → integer micrometers-ish (leading zeros omitted style)
  const n = Math.round(Number(mm) * scale);
  const sign = n < 0 ? '-' : '';
  return sign + Math.abs(n).toString();
}

function gerberHeader(layerName) {
  return [
    `G04 MohandesYar EDA Engine — ${layerName}*`,
    '%FSLAX46Y46*%',
    '%MOMM*%',
    'G04 Generated in-browser; not a certified fab CAM output*',
    '%LPD*%',
  ];
}

function apertureDefs(trackWidths, padSizes) {
  const lines = [];
  const map = new Map();
  let code = 10;
  const keyOf = (shape, w, h) => `${shape}:${(+w).toFixed(4)}x${(+h).toFixed(4)}`;

  for (const w of trackWidths) {
    const k = keyOf('C', w, w);
    if (!map.has(k)) {
      map.set(k, code);
      lines.push(`%ADD${code}C,${(+w).toFixed(4)}*%`);
      code++;
    }
  }
  for (const p of padSizes) {
    const shape = p.round ? 'C' : 'R';
    const w = p.w || 0.8;
    const h = p.h || w;
    const k = keyOf(shape, w, h);
    if (!map.has(k)) {
      map.set(k, code);
      if (shape === 'C') lines.push(`%ADD${code}C,${(+w).toFixed(4)}*%`);
      else lines.push(`%ADD${code}R,${(+w).toFixed(4)}X${(+h).toFixed(4)}*%`);
      code++;
    }
  }
  return { lines, map, keyOf };
}

function collectApertureNeeds(board, layer) {
  const widths = new Set([0.25]);
  const pads = [];
  for (const t of board.tracks || []) {
    if (t.via) continue;
    if ((t.layer || 'F.Cu') !== layer) continue;
    widths.add(Number(t.width) || 0.25);
  }
  for (const fp of board.footprints || []) {
    for (const p of fp.pads || []) {
      const layers = p.layers || ['F.Cu', 'F.Paste', 'F.Mask'];
      const onLayer =
        layer === 'F.Cu' || layer === 'B.Cu'
          ? layers.some((l) => l === layer || l === '*.Cu' || /Cu/i.test(l))
          : layers.some((l) => l.includes(layer.replace('F.', '').replace('B.', '')) || l === layer);
      // Pads default to front copper for auto-placed SMD
      const use =
        layer === 'F.Cu'
          ? true
          : layer === 'B.Cu'
            ? layers.some((l) => /B\.Cu|\*\.Cu/i.test(l))
            : onLayer;
      if (layer === 'F.Cu' || (layer === 'B.Cu' && use) || /Mask|Paste/i.test(layer)) {
        pads.push({ w: p.w || 0.8, h: p.h || 0.8, round: false });
      }
    }
  }
  // vias as circular pads on both Cu
  if (layer === 'F.Cu' || layer === 'B.Cu') {
    for (const t of board.tracks || []) {
      if (t.via) pads.push({ w: t.width || 0.8, h: t.width || 0.8, round: true });
    }
  }
  return { widths: [...widths], pads };
}

/**
 * Emit one copper / mask / paste Gerber layer.
 */
export function boardToGerberLayer(board, layer = 'F.Cu') {
  const { widths, pads } = collectApertureNeeds(board, layer);
  const { lines: aper, map, keyOf } = apertureDefs(widths, pads);
  const out = [...gerberHeader(layer), ...aper];

  const flashPad = (x, y, w, h, round) => {
    const k = keyOf(round ? 'C' : 'R', w, h);
    const d = map.get(k) || 10;
    out.push(`D${d}*`);
    out.push(`X${fmtCoord(x)}Y${fmtCoord(y)}D03*`);
  };

  const drawTrack = (t) => {
    const w = Number(t.width) || 0.25;
    const k = keyOf('C', w, w);
    const d = map.get(k) || 10;
    out.push(`D${d}*`);
    out.push(`X${fmtCoord(t.start.x)}Y${fmtCoord(t.start.y)}D02*`);
    out.push(`X${fmtCoord(t.end.x)}Y${fmtCoord(t.end.y)}D01*`);
  };

  // Pads
  for (const fp of board.footprints || []) {
    for (const p of fp.pads || []) {
      if (layer === 'B.Cu') {
        const layers = p.layers || [];
        if (layers.length && !layers.some((l) => /B\.Cu|\*\.Cu/i.test(l))) continue;
      }
      if (/Mask/i.test(layer)) {
        flashPad(p.x, p.y, (p.w || 0.8) + 0.1, (p.h || 0.8) + 0.1, false);
      } else if (/Paste/i.test(layer)) {
        flashPad(p.x, p.y, (p.w || 0.8) * 0.9, (p.h || 0.8) * 0.9, false);
      } else if (layer === 'F.Cu' || layer === 'B.Cu') {
        flashPad(p.x, p.y, p.w || 0.8, p.h || 0.8, false);
      }
    }
  }

  // Tracks / vias
  if (layer === 'F.Cu' || layer === 'B.Cu') {
    for (const t of board.tracks || []) {
      if (t.via) {
        flashPad(t.start.x, t.start.y, t.width || 0.8, t.width || 0.8, true);
        continue;
      }
      if ((t.layer || 'F.Cu') !== layer) continue;
      drawTrack(t);
    }
  }

  // Edge.Cuts as zero-width draw on GKO-like comment; real outline → separate file
  out.push('M02*');
  return out.join('\n') + '\n';
}

/**
 * Edge.Cuts Gerber (board outline).
 */
export function boardToGerberOutline(board) {
  const out = [...gerberHeader('Edge.Cuts'), '%ADD10C,0.1000*%', 'D10*'];
  const move = (x, y) => out.push(`X${fmtCoord(x)}Y${fmtCoord(y)}D02*`);
  const draw = (x, y) => out.push(`X${fmtCoord(x)}Y${fmtCoord(y)}D01*`);

  for (const o of board.outline || []) {
    if (o.type === 'rect' && o.a && o.b) {
      const x0 = Math.min(o.a.x, o.b.x);
      const y0 = Math.min(o.a.y, o.b.y);
      const x1 = Math.max(o.a.x, o.b.x);
      const y1 = Math.max(o.a.y, o.b.y);
      move(x0, y0); draw(x1, y0); draw(x1, y1); draw(x0, y1); draw(x0, y0);
    } else if (o.type === 'line' && o.a && o.b) {
      move(o.a.x, o.a.y); draw(o.b.x, o.b.y);
    } else if (o.type === 'poly' && o.points?.length) {
      move(o.points[0].x, o.points[0].y);
      for (let i = 1; i < o.points.length; i++) draw(o.points[i].x, o.points[i].y);
      draw(o.points[0].x, o.points[0].y);
    } else if (o.type === 'circle' && o.c) {
      // approximate circle with 32 segments
      const n = 32;
      for (let i = 0; i <= n; i++) {
        const a = (i / n) * Math.PI * 2;
        const x = o.c.x + o.r * Math.cos(a);
        const y = o.c.y + o.r * Math.sin(a);
        if (i === 0) move(x, y); else draw(x, y);
      }
    }
  }

  // fallback bounds rectangle
  if (!(board.outline || []).length && board.bounds) {
    const b = board.bounds;
    move(b.minX, b.minY); draw(b.maxX, b.minY); draw(b.maxX, b.maxY); draw(b.minX, b.maxY); draw(b.minX, b.minY);
  }

  out.push('M02*');
  return out.join('\n') + '\n';
}

/**
 * Excellon drill file (inches or mm — we use metric M71).
 */
export function boardToExcellon(board) {
  const holes = [];
  for (const t of board.tracks || []) {
    if (!t.via) continue;
    const drill = Math.max(0.2, (Number(t.width) || 0.8) * 0.5);
    holes.push({ x: t.start.x, y: t.start.y, d: drill });
  }
  for (const fp of board.footprints || []) {
    for (const p of fp.pads || []) {
      if (p.drill || (p.layers || []).some((l) => /\*\.Cu/i.test(l))) {
        holes.push({
          x: p.x,
          y: p.y,
          d: Number(p.drill) || Math.min(p.w || 0.8, p.h || 0.8) * 0.5,
        });
      }
    }
  }

  const diameters = [...new Set(holes.map((h) => (+h.d).toFixed(3)))].sort();
  const toolMap = Object.fromEntries(diameters.map((d, i) => [d, i + 1]));

  const lines = [
    'M48',
    '; MohandesYar EDA Engine Excellon',
    'METRIC,TZ',
    'M71',
  ];
  for (const d of diameters) {
    lines.push(`T${String(toolMap[d]).padStart(2, '0')}C${d}`);
  }
  lines.push('%');
  lines.push('G90');
  lines.push('G05');

  let lastTool = null;
  for (const h of holes) {
    const key = (+h.d).toFixed(3);
    const tool = toolMap[key];
    if (tool !== lastTool) {
      lines.push(`T${String(tool).padStart(2, '0')}`);
      lastTool = tool;
    }
    lines.push(`X${fmtCoord(h.x)}Y${fmtCoord(h.y)}`);
  }
  lines.push('M30');
  return { text: lines.join('\n') + '\n', hole_count: holes.length, tools: diameters.length };
}

/**
 * Full fab package as { filename: content } map — zip in UI with JSZip.
 */
export function boardToGerberPackage(board, opts = {}) {
  const prefix = opts.prefix || 'mohandesyar';
  const layers = {
    [`${prefix}-F_Cu.gbr`]: boardToGerberLayer(board, 'F.Cu'),
    [`${prefix}-B_Cu.gbr`]: boardToGerberLayer(board, 'B.Cu'),
    [`${prefix}-F_Mask.gbr`]: boardToGerberLayer(board, 'F.Mask'),
    [`${prefix}-F_Paste.gbr`]: boardToGerberLayer(board, 'F.Paste'),
    [`${prefix}-Edge_Cuts.gbr`]: boardToGerberOutline(board),
  };
  const drill = boardToExcellon(board);
  layers[`${prefix}.drl`] = drill.text;

  // job file (simple)
  layers[`${prefix}-job.gbrjob`] = JSON.stringify({
    Generator: 'MohandesYar EDA Engine',
    engine: 'mohandesyar-eda-in-source',
    disclaimer: 'Gerber درون‌سورس — جایگزین CAM رسمی KiCad/کارخانه نیست؛ برای پیش‌نمایش و پروتوتایپ.',
    layers: Object.keys(layers),
    drill_holes: drill.hole_count,
  }, null, 2);

  return {
    ok: true,
    engine: 'mohandesyar-gerber-js',
    disclaimer: 'خروجی Gerber RS-274X / Excellon بومی مهندس‌یار — تأیید صنعتی کارخانه نیست.',
    files: layers,
    stats: { files: Object.keys(layers).length, holes: drill.hole_count },
  };
}
