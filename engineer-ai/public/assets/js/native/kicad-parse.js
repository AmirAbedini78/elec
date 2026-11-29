/**
 * Native KiCad file parsers (MohandesYar) — NOT official KiCad CLI.
 */
import { parseSexpr, findAll, findOne, head, isList, numAt, atom } from './sexpr.js';

function xy(node) {
  // (at x y [angle]) or (xy x y) or (start x y)
  if (!isList(node) || node.length < 3) return null;
  return { x: numAt(node, 1), y: numAt(node, 2), rot: node.length > 3 ? numAt(node, 3) : 0 };
}

function propertyMap(nodes) {
  const props = {};
  for (const n of nodes) {
    if (head(n) === 'property' && n.length >= 3) {
      props[String(n[1])] = String(n[2]);
    }
  }
  return props;
}

export function parseKicadPro(text) {
  // .kicad_pro is JSON in modern KiCad
  try {
    const j = JSON.parse(text);
    return {
      ok: true,
      kind: 'kicad_pro',
      engine: 'mohandesyar-native',
      meta: {
        version: j.meta?.version ?? null,
        sheets: j.sheets ?? null,
        boards: j.boards ?? null,
        text_variables: j.text_variables ?? null,
      },
      raw_keys: Object.keys(j),
    };
  } catch {
    return { ok: false, error: 'kicad_pro JSON parse failed', kind: 'kicad_pro' };
  }
}

export function parseKicadPcb(text) {
  let tree;
  try { tree = parseSexpr(text); }
  catch (e) { return { ok: false, error: String(e.message || e), kind: 'kicad_pcb' }; }
  if (!isList(tree) || head(tree) !== 'kicad_pcb') {
    // sometimes file is list of forms — find kicad_pcb
    if (isList(tree) && tree.some((n) => head(n) === 'kicad_pcb')) {
      tree = tree.find((n) => head(n) === 'kicad_pcb');
    } else {
      return { ok: false, error: 'Root is not kicad_pcb', kind: 'kicad_pcb' };
    }
  }

  const footprints = [];
  for (const fp of findAll(tree, 'footprint')) {
    const libId = String(fp[1] || '');
    const at = xy(findOne(fp, 'at')) || { x: 0, y: 0, rot: 0 };
    const layer = (findOne(fp, 'layer') || [])[1] || 'F.Cu';
    const props = propertyMap(fp.filter(isList));
    let ref = props.Reference || null;
    let value = props.Value || null;
    // legacy (fp_text reference R1)
    for (const t of findAll(fp, 'fp_text')) {
      if (String(t[1]) === 'reference') ref = String(t[2] || ref || '');
      if (String(t[1]) === 'value') value = String(t[2] || value || '');
    }
    // bbox estimate from pads / lines + pad net terminals for native autoroute
    let minX = at.x, maxX = at.x, minY = at.y, maxY = at.y;
    let padCount = 0;
    const pads = [];
    for (const pad of findAll(fp, 'pad')) {
      padCount++;
      const padName = String(pad[1] ?? padCount);
      const pat = xy(findOne(pad, 'at')) || { x: 0, y: 0 };
      const size = findOne(pad, 'size');
      const sx = size ? numAt(size, 1, 1) : 1;
      const sy = size ? numAt(size, 2, 1) : 1;
      const px = at.x + pat.x;
      const py = at.y + pat.y;
      const netNode = findOne(pad, 'net');
      const netId = netNode && netNode[1] != null ? String(netNode[1]) : null;
      const netName = netNode && netNode[2] != null ? String(netNode[2]) : null;
      pads.push({
        name: padName,
        ref,
        x: px,
        y: py,
        w: sx,
        h: sy,
        net: netId,
        net_name: netName,
        layers: ((findOne(pad, 'layers') || []).slice(1) || []).map(String),
      });
      minX = Math.min(minX, px - sx / 2); maxX = Math.max(maxX, px + sx / 2);
      minY = Math.min(minY, py - sy / 2); maxY = Math.max(maxY, py + sy / 2);
    }
    if (padCount === 0) { minX -= 1; maxX += 1; minY -= 1; maxY += 1; }
    footprints.push({
      lib_id: libId,
      ref,
      value,
      at,
      layer: String(layer),
      pad_count: padCount,
      pads,
      bbox: { minX, minY, maxX, maxY, w: maxX - minX, h: maxY - minY },
      properties: props,
    });
  }

  const tracks = [];
  for (const seg of findAll(tree, 'segment')) {
    const start = xy(findOne(seg, 'start'));
    const end = xy(findOne(seg, 'end'));
    const width = numAt(findOne(seg, 'width') || ['width', 0.2], 1, 0.2);
    const layer = (findOne(seg, 'layer') || [])[1] || 'F.Cu';
    const net = (findOne(seg, 'net') || [])[1];
    if (start && end) tracks.push({ start, end, width, layer: String(layer), net: net != null ? String(net) : null });
  }
  for (const via of findAll(tree, 'via')) {
    const at = xy(findOne(via, 'at'));
    const size = numAt(findOne(via, 'size') || ['size', 0.8], 1, 0.8);
    const net = (findOne(via, 'net') || [])[1];
    if (at) tracks.push({ start: at, end: at, width: size, layer: 'via', net: net != null ? String(net) : null, via: true });
  }

  // Edge.Cuts outline
  const outline = [];
  for (const gr of [...findAll(tree, 'gr_line'), ...findAll(tree, 'gr_rect'), ...findAll(tree, 'gr_poly'), ...findAll(tree, 'gr_circle')]) {
    const layer = String((findOne(gr, 'layer') || [])[1] || '');
    if (!/Edge\.Cuts/i.test(layer)) continue;
    const h = head(gr);
    if (h === 'gr_line') {
      const a = xy(findOne(gr, 'start')); const b = xy(findOne(gr, 'end'));
      if (a && b) outline.push({ type: 'line', a, b });
    } else if (h === 'gr_rect') {
      const a = xy(findOne(gr, 'start')); const b = xy(findOne(gr, 'end'));
      if (a && b) outline.push({ type: 'rect', a, b });
    } else if (h === 'gr_circle') {
      const c = xy(findOne(gr, 'center')); const e = xy(findOne(gr, 'end'));
      if (c && e) {
        const r = Math.hypot(e.x - c.x, e.y - c.y);
        outline.push({ type: 'circle', c, r });
      }
    } else if (h === 'gr_poly') {
      const pts = findOne(gr, 'pts');
      const points = [];
      if (pts) for (const p of pts.slice(1)) if (head(p) === 'xy') points.push({ x: numAt(p, 1), y: numAt(p, 2) });
      if (points.length) outline.push({ type: 'poly', points });
    }
  }

  const nets = [];
  for (const n of tree) {
    if (isList(n) && head(n) === 'net' && n.length >= 3 && /^\d+$/.test(String(n[1]))) {
      nets.push({ id: String(n[1]), name: String(n[2]) });
    }
  }

  const zones = findAll(tree, 'zone').map((z) => ({
    net: (findOne(z, 'net') || [])[1] != null ? String((findOne(z, 'net') || [])[1]) : null,
    layer: String((findOne(z, 'layer') || [])[1] || ''),
  }));

  // board bbox
  let bx0 = Infinity, by0 = Infinity, bx1 = -Infinity, by1 = -Infinity;
  const consider = (x, y) => { bx0 = Math.min(bx0, x); by0 = Math.min(by0, y); bx1 = Math.max(bx1, x); by1 = Math.max(by1, y); };
  for (const o of outline) {
    if (o.type === 'line') { consider(o.a.x, o.a.y); consider(o.b.x, o.b.y); }
    if (o.type === 'rect') { consider(o.a.x, o.a.y); consider(o.b.x, o.b.y); }
    if (o.type === 'circle') { consider(o.c.x - o.r, o.c.y - o.r); consider(o.c.x + o.r, o.c.y + o.r); }
    if (o.type === 'poly') o.points.forEach((p) => consider(p.x, p.y));
  }
  if (!outline.length) for (const f of footprints) {
    consider(f.bbox.minX, f.bbox.minY); consider(f.bbox.maxX, f.bbox.maxY);
  }
  if (!Number.isFinite(bx0)) { bx0 = 0; by0 = 0; bx1 = 100; by1 = 80; }

  return {
    ok: true,
    kind: 'kicad_pcb',
    engine: 'mohandesyar-native',
    disclaimer: 'موتور بومی مهندس‌یار (بدون KiCad CLI)',
    footprints,
    tracks,
    outline,
    thickness: numAt(findOne(findOne(tree, 'general') || [], 'thickness') || ['thickness', 1.6], 1, 1.6),
    nets,
    zones,
    bounds: { minX: bx0, minY: by0, maxX: bx1, maxY: by1, w: bx1 - bx0, h: by1 - by0 },
    stats: {
      footprints: footprints.length,
      tracks: tracks.filter((t) => !t.via).length,
      vias: tracks.filter((t) => t.via).length,
      nets: nets.length,
      outline_segments: outline.length,
    },
  };
}

export function parseKicadSch(text) {
  let tree;
  try { tree = parseSexpr(text); }
  catch (e) { return { ok: false, error: String(e.message || e), kind: 'kicad_sch' }; }
  if (!isList(tree) || head(tree) !== 'kicad_sch') {
    if (isList(tree) && tree.some((n) => head(n) === 'kicad_sch')) tree = tree.find((n) => head(n) === 'kicad_sch');
    else return { ok: false, error: 'Root is not kicad_sch', kind: 'kicad_sch' };
  }

  const symbols = [];
  for (const sym of findAll(tree, 'symbol')) {
    // skip lib_symbols definitions that nest differently — instance symbols have (lib_id ...)
    const libIdNode = findOne(sym, 'lib_id');
    if (!libIdNode) continue;
    const libId = String(libIdNode[1] || '');
    const at = xy(findOne(sym, 'at')) || { x: 0, y: 0, rot: 0 };
    const props = propertyMap(sym.filter(isList));
    let ref = props.Reference || null;
    let value = props.Value || null;
    let footprint = props.Footprint || null;
    symbols.push({ lib_id: libId, ref, value, footprint, at, properties: props });
  }

  const wires = findAll(tree, 'wire').length;
  const labels = findAll(tree, 'label').map((l) => String(l[1] || ''));
  const globalLabels = findAll(tree, 'global_label').map((l) => String(l[1] || ''));
  const junctions = findAll(tree, 'junction').length;

  // pin counts heuristic: from symbol instances we don't have pins easily without lib — use unique refs
  const refs = symbols.map((s) => s.ref).filter(Boolean);

  return {
    ok: true,
    kind: 'kicad_sch',
    engine: 'mohandesyar-native',
    disclaimer: 'موتور بومی مهندس‌یار (بدون KiCad CLI)',
    symbols,
    wires,
    junctions,
    labels,
    global_labels: globalLabels,
    refs,
    stats: { symbols: symbols.length, wires, junctions, labels: labels.length + globalLabels.length },
  };
}

export function parseKicadText(filename, text) {
  const lower = filename.toLowerCase();
  if (lower.endsWith('.kicad_pcb')) return parseKicadPcb(text);
  if (lower.endsWith('.kicad_sch')) return parseKicadSch(text);
  if (lower.endsWith('.kicad_pro')) return parseKicadPro(text);
  return { ok: false, error: 'Unsupported KiCad extension', filename };
}
