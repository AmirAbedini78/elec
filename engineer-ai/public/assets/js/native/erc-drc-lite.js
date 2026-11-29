/**
 * ERC/DRC Lite — deterministic MohandesYar rules on parsed JSON.
 * NEVER claims official KiCad ERC/DRC pass/fail.
 */
function issue(severity, code, message, evidence = {}) {
  return { severity, code, message, evidence };
}

function pointInOutlineApprox(x, y, outline, bounds) {
  if (!outline || !outline.length) {
    // fallback: inside bounds with margin
    return x >= bounds.minX && x <= bounds.maxX && y >= bounds.minY && y <= bounds.maxY;
  }
  // Use bounding box of outline
  let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
  for (const o of outline) {
    if (o.type === 'line') {
      minX = Math.min(minX, o.a.x, o.b.x); maxX = Math.max(maxX, o.a.x, o.b.x);
      minY = Math.min(minY, o.a.y, o.b.y); maxY = Math.max(maxY, o.a.y, o.b.y);
    } else if (o.type === 'rect') {
      minX = Math.min(minX, o.a.x, o.b.x); maxX = Math.max(maxX, o.a.x, o.b.x);
      minY = Math.min(minY, o.a.y, o.b.y); maxY = Math.max(maxY, o.a.y, o.b.y);
    } else if (o.type === 'circle') {
      minX = Math.min(minX, o.c.x - o.r); maxX = Math.max(maxX, o.c.x + o.r);
      minY = Math.min(minY, o.c.y - o.r); maxY = Math.max(maxY, o.c.y + o.r);
    } else if (o.type === 'poly') {
      o.points.forEach((p) => { minX = Math.min(minX, p.x); maxX = Math.max(maxX, p.x); minY = Math.min(minY, p.y); maxY = Math.max(maxY, p.y); });
    }
  }
  if (!Number.isFinite(minX)) return true;
  return x >= minX && x <= maxX && y >= minY && y <= maxY;
}

function boxesOverlap(a, b) {
  return !(a.maxX < b.minX || a.minX > b.maxX || a.maxY < b.minY || a.minY > b.maxY);
}

export function runErcLite({ sch = null, pcb = null } = {}) {
  const issues = [];
  const engine = 'mohandesyar-erc-lite';
  const disclaimer = 'گزارش ERC-Lite موتور بومی مهندس‌یار است و جایگزین KiCad ERC رسمی نیست.';

  if (sch && sch.ok) {
    const refCount = {};
    for (const s of sch.symbols || []) {
      const r = s.ref;
      if (!r) {
        issues.push(issue('medium', 'ERC_MISSING_REF', 'نماد بدون Reference', { lib_id: s.lib_id }));
        continue;
      }
      refCount[r] = (refCount[r] || 0) + 1;
      if (!s.value) issues.push(issue('low', 'ERC_MISSING_VALUE', `مقدار Value برای ${r} خالی است`, { ref: r }));
      if (!s.footprint) issues.push(issue('medium', 'ERC_MISSING_FOOTPRINT', `فوت‌پرینت برای ${r} مشخص نشده`, { ref: r }));
    }
    for (const [ref, n] of Object.entries(refCount)) {
      if (n > 1) issues.push(issue('high', 'ERC_DUP_REF', `Reference تکراری: ${ref} (${n} بار)`, { ref, count: n }));
    }
  }

  if (pcb && pcb.ok) {
    const refCount = {};
    for (const f of pcb.footprints || []) {
      const r = f.ref;
      if (!r) {
        issues.push(issue('medium', 'ERC_PCB_MISSING_REF', 'فوت‌پرینت PCB بدون Reference', { lib_id: f.lib_id }));
        continue;
      }
      refCount[r] = (refCount[r] || 0) + 1;
      if (!f.value) issues.push(issue('low', 'ERC_PCB_MISSING_VALUE', `Value خالی روی PCB: ${r}`, { ref: r }));
    }
    for (const [ref, n] of Object.entries(refCount)) {
      if (n > 1) issues.push(issue('high', 'ERC_PCB_DUP_REF', `Reference تکراری روی PCB: ${ref}`, { ref, count: n }));
    }

    // nets with no tracks (heuristic single-pin nets hard without pin map — use track net frequency)
    const netUse = {};
    for (const t of pcb.tracks || []) {
      if (t.net == null) continue;
      netUse[t.net] = (netUse[t.net] || 0) + 1;
    }
    for (const n of pcb.nets || []) {
      if (n.id === '0' || n.name === '') continue;
      const uses = netUse[n.id] || 0;
      if (uses === 0 && !/^unconnected/i.test(n.name)) {
        issues.push(issue('low', 'ERC_NET_NO_COPPER', `نت بدون ترک/ویای مشاهده‌شده: ${n.name}`, { net: n }));
      }
      if (/^(?:\+?\d+v|vcc|vdd|gnd|agnd|dgnd|vbat|3v3|5v|1v8)$/i.test(n.name) || /^(VCC|GND|VBAT)/i.test(n.name)) {
        // power naming — ok, just note if unused
        if (uses === 0) issues.push(issue('medium', 'ERC_POWER_NET_UNUSED', `نت تغذیه بدون مسیر مس: ${n.name}`, { net: n }));
      }
    }
  }

  if (!sch && !pcb) {
    issues.push(issue('high', 'ERC_NO_DATA', 'داده شماتیک/PCB برای ERC-Lite موجود نیست', {}));
  }

  const summary = {
    high: issues.filter((i) => i.severity === 'high').length,
    medium: issues.filter((i) => i.severity === 'medium').length,
    low: issues.filter((i) => i.severity === 'low').length,
  };
  return { ok: true, engine, disclaimer, kind: 'erc_lite', issues, summary, kicad_official: false };
}

export function runDrcLite(pcb) {
  const issues = [];
  const engine = 'mohandesyar-drc-lite';
  const disclaimer = 'گزارش DRC-Lite موتور بومی مهندس‌یار است و جایگزین KiCad DRC رسمی نیست.';
  if (!pcb || !pcb.ok) {
    return { ok: true, engine, disclaimer, kind: 'drc_lite', issues: [issue('high', 'DRC_NO_PCB', 'PCB پارس‌شده موجود نیست', {})], summary: { high: 1, medium: 0, low: 0 }, kicad_official: false };
  }

  const fps = pcb.footprints || [];
  const outline = pcb.outline || [];
  const bounds = pcb.bounds;

  for (const f of fps) {
    const cx = (f.bbox.minX + f.bbox.maxX) / 2;
    const cy = (f.bbox.minY + f.bbox.maxY) / 2;
    if (!pointInOutlineApprox(cx, cy, outline, bounds)) {
      issues.push(issue('high', 'DRC_OUTSIDE_BOARD', `فوت‌پرینت خارج از محدوده برد: ${f.ref || f.lib_id}`, { ref: f.ref, at: f.at }));
    }
  }

  for (let i = 0; i < fps.length; i++) {
    for (let j = i + 1; j < fps.length; j++) {
      if (boxesOverlap(fps[i].bbox, fps[j].bbox)) {
        issues.push(issue('medium', 'DRC_FP_OVERLAP', `تداخل تقریبی جعبه فوت‌پرینت: ${fps[i].ref || '?'} و ${fps[j].ref || '?'}`, {
          a: fps[i].ref, b: fps[j].ref,
        }));
      }
    }
  }

  const rules = {
    min_track_width: 0.1,
    min_clearance: 0.15,
    min_annular_ring: 0.1,
    min_via_drill: 0.2,
    courtyard_margin: 0.2,
  };

  for (const t of pcb.tracks || []) {
    if (t.via) {
      const viaSize = Number(t.width) || 0.8;
      const drill = Math.max(0.2, viaSize * 0.5);
      const ring = (viaSize - drill) / 2;
      if (drill < rules.min_via_drill) {
        issues.push(issue('medium', 'DRC_VIA_DRILL', `قطر دریل ویا کم: ${drill.toFixed(3)} mm`, { via: t }));
      }
      if (ring < rules.min_annular_ring) {
        issues.push(issue('medium', 'DRC_ANNULAR_RING', `حلقهٔ حلقوی ویا کم: ${ring.toFixed(3)} mm (حداقل ${rules.min_annular_ring})`, { via: t, ring }));
      }
      continue;
    }
    const len = Math.hypot(t.end.x - t.start.x, t.end.y - t.start.y);
    if (len > 0 && len < 0.05) {
      issues.push(issue('low', 'DRC_SHORT_TRACK', `ترک بسیار کوتاه (${len.toFixed(3)} mm)`, { track: t }));
    }
    if (t.width > 0 && t.width < rules.min_track_width) {
      issues.push(issue('medium', 'DRC_THIN_TRACK', `عرض ترک کمتر از حداقل (${rules.min_track_width} mm): ${t.width} mm`, { track: t }));
    }
  }

  // Track-to-track clearance (different nets) — segment AABB heuristic
  const segs = (pcb.tracks || []).filter((t) => !t.via && t.start && t.end);
  for (let i = 0; i < segs.length; i++) {
    for (let j = i + 1; j < segs.length; j++) {
      const a = segs[i]; const b = segs[j];
      if (a.net != null && b.net != null && String(a.net) === String(b.net)) continue;
      if ((a.layer || 'F.Cu') !== (b.layer || 'F.Cu')) continue;
      const ax0 = Math.min(a.start.x, a.end.x) - (a.width || 0.25) / 2;
      const ay0 = Math.min(a.start.y, a.end.y) - (a.width || 0.25) / 2;
      const ax1 = Math.max(a.start.x, a.end.x) + (a.width || 0.25) / 2;
      const ay1 = Math.max(a.start.y, a.end.y) + (a.width || 0.25) / 2;
      const bx0 = Math.min(b.start.x, b.end.x) - (b.width || 0.25) / 2;
      const by0 = Math.min(b.start.y, b.end.y) - (b.width || 0.25) / 2;
      const bx1 = Math.max(b.start.x, b.end.x) + (b.width || 0.25) / 2;
      const by1 = Math.max(b.start.y, b.end.y) + (b.width || 0.25) / 2;
      const gapX = Math.max(0, Math.max(ax0, bx0) === ax0 ? bx0 - ax1 : ax0 - bx1);
      const gapY = Math.max(0, Math.max(ay0, by0) === ay0 ? by0 - ay1 : ay0 - by1);
      const overlap = !(ax1 + rules.min_clearance < bx0 || bx1 + rules.min_clearance < ax0
        || ay1 + rules.min_clearance < by0 || by1 + rules.min_clearance < ay0);
      if (overlap && gapX < rules.min_clearance && gapY < rules.min_clearance) {
        issues.push(issue('high', 'DRC_CLEARANCE', `فاصلهٔ تقریبی ترک‌ها کمتر از ${rules.min_clearance} mm`, {
          net_a: a.net, net_b: b.net, layer: a.layer,
        }));
        if (issues.filter((x) => x.code === 'DRC_CLEARANCE').length > 40) break;
      }
    }
    if (issues.filter((x) => x.code === 'DRC_CLEARANCE').length > 40) break;
  }

  // Courtyard / keep-out: expand footprint bbox by margin and re-check overlaps
  for (let i = 0; i < fps.length; i++) {
    for (let j = i + 1; j < fps.length; j++) {
      const m = rules.courtyard_margin;
      const A = {
        minX: fps[i].bbox.minX - m, maxX: fps[i].bbox.maxX + m,
        minY: fps[i].bbox.minY - m, maxY: fps[i].bbox.maxY + m,
      };
      const B = {
        minX: fps[j].bbox.minX - m, maxX: fps[j].bbox.maxX + m,
        minY: fps[j].bbox.minY - m, maxY: fps[j].bbox.maxY + m,
      };
      if (boxesOverlap(A, B) && !boxesOverlap(fps[i].bbox, fps[j].bbox)) {
        issues.push(issue('low', 'DRC_COURTYARD', `نزدیکی حیاط فوت‌پرینت: ${fps[i].ref || '?'} / ${fps[j].ref || '?'}`, {
          a: fps[i].ref, b: fps[j].ref, margin: m,
        }));
      }
    }
  }

  // silk/ref collision heuristic: refs with nearly same position
  for (let i = 0; i < fps.length; i++) {
    for (let j = i + 1; j < fps.length; j++) {
      const d = Math.hypot(fps[i].at.x - fps[j].at.x, fps[i].at.y - fps[j].at.y);
      if (d < 0.8 && fps[i].ref && fps[j].ref) {
        issues.push(issue('low', 'DRC_REF_CLOSE', `Referenceهای خیلی نزدیک: ${fps[i].ref} / ${fps[j].ref}`, { dist: d }));
      }
    }
  }

  if (!outline.length) {
    issues.push(issue('medium', 'DRC_NO_EDGE_CUTS', 'لایه Edge.Cuts / outline تشخیص داده نشد', {}));
  }

  const summary = {
    high: issues.filter((i) => i.severity === 'high').length,
    medium: issues.filter((i) => i.severity === 'medium').length,
    low: issues.filter((i) => i.severity === 'low').length,
  };
  return {
    ok: true,
    engine,
    disclaimer,
    kind: 'drc_lite',
    issues,
    summary,
    rules: {
      min_track_width: 0.1,
      min_clearance: 0.15,
      min_annular_ring: 0.1,
      min_via_drill: 0.2,
      courtyard_margin: 0.2,
    },
    kicad_official: false,
  };
}

export function runErcDrcLite(parsed) {
  const erc = runErcLite({ sch: parsed.sch || null, pcb: parsed.pcb || null });
  const drc = runDrcLite(parsed.pcb || null);
  return {
    ok: true,
    engine: 'mohandesyar-native',
    disclaimer: 'ERC/DRC-Lite بومی — نه KiCad رسمی.',
    kicad_official: false,
    erc,
    drc,
  };
}