/**
 * 2D SVG PCB preview + manufacturing-style preview (native).
 */
function esc(s) {
  return String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

export function pcbToSvg(pcb, opts = {}) {
  if (!pcb?.ok) return '<svg xmlns="http://www.w3.org/2000/svg"><text x="10" y="20">No PCB</text></svg>';
  const pad = opts.padding ?? 5;
  const b = pcb.bounds;
  const w = Math.max(b.w, 1) + pad * 2;
  const h = Math.max(b.h, 1) + pad * 2;
  const tx = (x) => x - b.minX + pad;
  const ty = (y) => y - b.minY + pad;
  const parts = [];
  const visible = (layer) => opts.layers?.[layer] !== false;
  parts.push(`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${w} ${h}" width="100%" style="background:#0a101a">`);
  parts.push(`<title>${esc(pcb.disclaimer || 'MohandesYar PCB preview')}</title>`);

  // outline
  for (const o of pcb.outline || []) {
    if (o.type === 'line') parts.push(`<line x1="${tx(o.a.x)}" y1="${ty(o.a.y)}" x2="${tx(o.b.x)}" y2="${ty(o.b.y)}" stroke="#2bb0a6" stroke-width="0.3" fill="none"/>`);
    if (o.type === 'rect') {
      const x = tx(Math.min(o.a.x, o.b.x)); const y = ty(Math.min(o.a.y, o.b.y));
      parts.push(`<rect x="${x}" y="${y}" width="${Math.abs(o.b.x - o.a.x)}" height="${Math.abs(o.b.y - o.a.y)}" fill="none" stroke="#2bb0a6" stroke-width="0.3"/>`);
    }
    if (o.type === 'circle') parts.push(`<circle cx="${tx(o.c.x)}" cy="${ty(o.c.y)}" r="${o.r}" fill="none" stroke="#2bb0a6" stroke-width="0.3"/>`);
    if (o.type === 'poly' && o.points?.length) {
      const pts = o.points.map((p) => `${tx(p.x)},${ty(p.y)}`).join(' ');
      parts.push(`<polygon points="${pts}" fill="rgba(43,176,166,0.08)" stroke="#2bb0a6" stroke-width="0.3"/>`);
    }
  }

  // tracks
  for (const t of pcb.tracks || []) {
    if (!visible(t.via ? 'via' : t.layer)) continue;
    if (t.via) {
      parts.push(`<circle cx="${tx(t.start.x)}" cy="${ty(t.start.y)}" r="${Math.max(t.width / 2, 0.2)}" fill="#c47a3a"/>`);
    } else {
      const color = t.layer === 'B.Cu' ? '#74a6f7' : '#e7a34f';
      parts.push(`<line x1="${tx(t.start.x)}" y1="${ty(t.start.y)}" x2="${tx(t.end.x)}" y2="${ty(t.end.y)}" stroke="${color}" stroke-width="${Math.max(t.width, 0.1)}" stroke-linecap="round"/>`);
    }
  }

  // footprints
  for (const f of pcb.footprints || []) {
    if (!visible('components')) break;
    const x = tx(f.bbox.minX); const y = ty(f.bbox.minY);
    const selected = opts.selected === f.ref;
    parts.push(`<g data-part="${esc(f.ref || '')}"><rect x="${x}" y="${y}" width="${Math.max(f.bbox.w, 0.4)}" height="${Math.max(f.bbox.h, 0.4)}" fill="rgba(100,140,220,0.2)" stroke="${selected ? '#91f2dc' : '#9bb6f0'}" stroke-width="${selected ? 0.4 : 0.15}"/>`);
    for (const p of f.pads || []) {
      const width = Math.max(p.w || 0.5, 0.15);
      const height = Math.max(p.h || 0.5, 0.15);
      parts.push(`<rect x="${tx(p.x) - width / 2}" y="${ty(p.y) - height / 2}" width="${width}" height="${height}" rx="0.08" fill="#cbd8e2"/>`);
    }
    if (f.ref) parts.push(`<text x="${tx(f.at.x)}" y="${ty(f.at.y)}" font-size="0.9" fill="#e9eef7" text-anchor="middle" font-family="monospace">${esc(f.ref)}</text>`);
    parts.push('</g>');
  }

  parts.push('</svg>');
  return parts.join('');
}

export function manufacturingPreviewSvg(pcb) {
  // copper + outline simplified
  const svg = pcbToSvg(pcb, { padding: 4 });
  return svg.replace('background:#0a101a', 'background:#1a1208').replace(/#c47a3a/g, '#d4a017');
}

export function drillCsv(pcb) {
  const rows = [['ref', 'x_mm', 'y_mm', 'type']];
  for (const f of pcb.footprints || []) {
    rows.push([f.ref || '', f.at.x.toFixed(4), f.at.y.toFixed(4), 'footprint_origin']);
  }
  for (const t of pcb.tracks || []) {
    if (t.via) rows.push(['VIA', t.start.x.toFixed(4), t.start.y.toFixed(4), 'via']);
  }
  return rows.map((r) => r.join(',')).join('\n');
}

export function schSummaryHtml(sch) {
  if (!sch?.ok) return '<p class="muted">شماتیک پارس نشد</p>';
  const rows = (sch.symbols || []).map((s) =>
    `<tr><td class="mono">${esc(s.ref || '')}</td><td>${esc(s.value || '')}</td><td class="mono">${esc(s.footprint || '')}</td><td class="mono">${esc(s.lib_id || '')}</td></tr>`
  ).join('');
  return `<div class="table-wrap"><table class="data"><thead><tr><th>Ref</th><th>Value</th><th>Footprint</th><th>Lib</th></tr></thead><tbody>${rows}</tbody></table></div>
    <p class="muted small">سیم‌ها: ${sch.wires} · اتصالات: ${sch.junctions} · برچسب‌ها: ${(sch.labels || []).length + (sch.global_labels || []).length}</p>`;
}
