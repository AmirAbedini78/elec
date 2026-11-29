/** SVG block diagram from Circuit Designer architecture JSON */
function esc(s) {
  return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

export function architectureToSvg(spec) {
  const blocks = [];
  if (Array.isArray(spec?.block_diagram_text)) {
    spec.block_diagram_text.forEach((b) => blocks.push(String(b)));
  } else if (typeof spec?.block_diagram_text === 'string' && spec.block_diagram_text.trim()) {
    blocks.push(...spec.block_diagram_text.split(/[\n,>→\-]+/).map((s) => s.trim()).filter(Boolean));
  } else if (Array.isArray(spec?.suggested_parts)) {
    blocks.push(...spec.suggested_parts.slice(0, 8).map((p) => p.role || p.part_number_hint || 'block'));
  } else if (spec?.architecture_notes) {
    blocks.push('Input', 'Core', 'Power', 'Output');
  } else {
    blocks.push('Block A', 'Block B', 'Block C');
  }
  const w = Math.max(640, blocks.length * 140);
  const h = 220;
  let x = 40;
  const parts = [`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${w} ${h}" width="100%" style="background:#0c1422">`];
  parts.push(`<text x="20" y="28" fill="#8fa0b6" font-size="14" font-family="Tahoma">نمودار بلوکی بومی مهندس‌یار</text>`);
  blocks.forEach((b, i) => {
    parts.push(`<rect x="${x}" y="70" width="120" height="64" rx="10" fill="#152033" stroke="#2bb0a6"/>`);
    parts.push(`<text x="${x + 60}" y="108" text-anchor="middle" fill="#e9eef7" font-size="13" font-family="Tahoma">${esc(b).slice(0, 18)}</text>`);
    if (i < blocks.length - 1) {
      parts.push(`<line x1="${x + 120}" y1="102" x2="${x + 140}" y2="102" stroke="#c47a3a" stroke-width="2" marker-end="url(#arrow)"/>`);
    }
    x += 140;
  });
  parts.push(`<defs><marker id="arrow" markerWidth="8" markerHeight="8" refX="6" refY="3" orient="auto"><path d="M0,0 L6,3 L0,6 Z" fill="#c47a3a"/></marker></defs>`);
  parts.push('</svg>');
  return parts.join('');
}