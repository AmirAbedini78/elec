/**
 * Emit native board JSON + KiCad PCB S-expression subset (expanded for in-source EDA).
 * Valid-enough for re-import of footprints / tracks / vias / outline — not full fab package.
 * Pair with assets/js/eda/gerber-export.js for RS-274X / Excellon.
 */

function escAtom(s) {
  const t = String(s ?? '');
  if (/[\s()"]/.test(t) || t === '') return `"${t.replace(/\\/g, '\\\\').replace(/"/g, '\\"')}"`;
  return t;
}

function uuid(n) {
  const h = (n >>> 0).toString(16).padStart(8, '0');
  return `${h}-${h.slice(0, 4)}-${h.slice(0, 4)}-${h.slice(0, 4)}-${h}00000001`;
}

/**
 * Serialize board to native MohandesYar JSON (downloadable).
 */
export function toNativeBoardJson(board) {
  return {
    format: 'mohandesyar-native-board',
    version: 1,
    engine: board.engine || 'mohandesyar-native',
    disclaimer: board.disclaimer || 'موتور بومی مهندس‌یار',
    layer_mode: board.layer_mode ?? 2,
    footprints: board.footprints || [],
    tracks: board.tracks || [],
    outline: board.outline || [],
    nets: board.nets || [],
    bounds: board.bounds || null,
    stats: board.stats || null,
    route_report: board.route_report || null,
  };
}

/**
 * Minimal .kicad_pcb (KiCad 7-ish) with footprints as simple pads, segments, vias, Edge.Cuts.
 */
export function toKicadPcbSexpr(board) {
  const nets = board.nets?.length
    ? board.nets
    : [{ id: '0', name: '' }];
  // ensure net 0
  if (!nets.some((n) => String(n.id) === '0')) nets.unshift({ id: '0', name: '' });

  const lines = [];
  lines.push('(kicad_pcb (version 20221018) (generator "mohandesyar-native") (generator_version "1.0")');
  lines.push('  (general (thickness 1.6) (legacy_teardrops no))');
  lines.push('  (paper "A4")');
  lines.push('  (title_block (title "MohandesYar Auto Designer") (date "") (rev "native"))');
  lines.push('  (layers');
  lines.push('    (0 "F.Cu" signal)');
  if ((board.layer_mode ?? 2) === 2) lines.push('    (31 "B.Cu" signal)');
  lines.push('    (44 "Edge.Cuts" user)');
  lines.push('  )');
  lines.push('  (setup (pad_to_mask_clearance 0) (pcbplotparams))');

  for (const n of nets) {
    lines.push(`  (net ${Number(n.id) || 0} ${escAtom(n.name || '')})`);
  }

  // outline
  for (const o of board.outline || []) {
    if (o.type === 'rect' && o.a && o.b) {
      lines.push(`  (gr_rect (start ${o.a.x} ${o.a.y}) (end ${o.b.x} ${o.b.y})`);
      lines.push('    (stroke (width 0.1) (type default)) (fill none) (layer "Edge.Cuts"))');
    } else if (o.type === 'line' && o.a && o.b) {
      lines.push(`  (gr_line (start ${o.a.x} ${o.a.y}) (end ${o.b.x} ${o.b.y}) (stroke (width 0.1) (type default)) (layer "Edge.Cuts"))`);
    }
  }

  let ui = 1;
  for (const fp of board.footprints || []) {
    const lib = fp.lib_id || 'Package:Unknown';
    const at = fp.at || { x: 0, y: 0, rot: 0 };
    lines.push(`  (footprint ${escAtom(lib)} (layer "F.Cu")`);
    lines.push(`    (uuid ${uuid(ui++)})`);
    lines.push(`    (at ${at.x} ${at.y} ${at.rot || 0})`);
    if (fp.ref) {
      lines.push(`    (property "Reference" ${escAtom(fp.ref)} (at 0 -1.5 0) (layer "F.SilkS") (uuid ${uuid(ui++)}))`);
    }
    if (fp.value) {
      lines.push(`    (property "Value" ${escAtom(fp.value)} (at 0 1.5 0) (layer "F.Fab") (uuid ${uuid(ui++)}))`);
    }
    for (const p of fp.pads || []) {
      const relX = (p.x - at.x).toFixed(4);
      const relY = (p.y - at.y).toFixed(4);
      const netPart = p.net != null && p.net !== '0'
        ? ` (net ${Number(p.net) || 0} ${escAtom(p.net_name || '')})`
        : '';
      lines.push(`    (pad ${escAtom(p.name)} smd rect (at ${relX} ${relY}) (size ${p.w || 0.8} ${p.h || 0.8}) (layers "F.Cu" "F.Paste" "F.Mask")${netPart} (uuid ${uuid(ui++)}))`);
    }
    lines.push('  )');
  }

  for (const t of board.tracks || []) {
    if (t.via) {
      lines.push(`  (via (at ${t.start.x} ${t.start.y}) (size ${t.width || 0.8}) (drill 0.4) (layers "F.Cu" "B.Cu")${t.net != null ? ` (net ${Number(t.net) || 0})` : ''} (uuid ${uuid(ui++)}))`);
    } else if (t.start && t.end) {
      const layer = t.layer === 'B.Cu' ? 'B.Cu' : 'F.Cu';
      lines.push(`  (segment (start ${t.start.x} ${t.start.y}) (end ${t.end.x} ${t.end.y}) (width ${t.width || 0.25}) (layer "${layer}")${t.net != null ? ` (net ${Number(t.net) || 0})` : ''} (uuid ${uuid(ui++)}))`);
    }
  }

  lines.push(')');
  return lines.join('\n') + '\n';
}
