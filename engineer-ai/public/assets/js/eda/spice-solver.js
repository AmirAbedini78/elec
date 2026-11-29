/**
 * MohandesYar Spice-Lite — stronger than DC-only resistive.
 * Supports R, C, L, V (GND-tied), I; analyses: OP/DC, AC (freq sweep), TRAN (forward Euler).
 * Optional ngspice.wasm via ngspice-loader.js when vendored.
 * NOT full ngspice — labeled clearly.
 */

function gaussianSolve(G, I) {
  const n = I.length;
  const A = G.map((row, i) => [...row, I[i]]);
  for (let col = 0; col < n; col++) {
    let piv = col;
    for (let r = col + 1; r < n; r++) if (Math.abs(A[r][col]) > Math.abs(A[piv][col])) piv = r;
    if (Math.abs(A[piv][col]) < 1e-14) return null;
    [A[col], A[piv]] = [A[piv], A[col]];
    const div = A[col][col];
    for (let k = col; k <= n; k++) A[col][k] /= div;
    for (let r = 0; r < n; r++) {
      if (r === col) continue;
      const f = A[r][col];
      for (let k = col; k <= n; k++) A[r][k] -= f * A[col][k];
    }
  }
  return A.map((row) => row[n]);
}

function indexNodes(netlist) {
  const nodes = [...new Set((netlist.nodes || []).map(String))];
  if (!nodes.includes('0')) nodes.unshift('0');
  const unknown = nodes.filter((n) => n !== '0');
  const idx = Object.fromEntries(unknown.map((name, i) => [name, i]));
  return { nodes, unknown, idx, n: unknown.length };
}

/**
 * DC / operating-point (R + V + I; C open, L short).
 */
export function solveOp(netlist) {
  const disclaimer =
    'Spice-Lite مهندس‌یار (OP/DC) — داخل‌سورس؛ ngspice کامل نیست مگر WASM وندور شود.';
  const { unknown, idx, n } = indexNodes(netlist);
  if (n === 0) return { ok: false, error: 'گره مجهول نیست', disclaimer, engine: 'mohandesyar-spice-lite' };

  const G = Array.from({ length: n }, () => Array(n).fill(0));
  const I = Array(n).fill(0);
  const stamp = (i, j, v) => { if (i >= 0 && j >= 0) G[i][j] += v; };
  const notes = [];

  for (const el of netlist.elements || []) {
    const t = String(el.type || '').toUpperCase();
    const a = String(el.n1); const b = String(el.n2);
    const ia = a === '0' ? -1 : idx[a];
    const ib = b === '0' ? -1 : idx[b];
    if (t === 'R') {
      const r = Number(el.value);
      if (!(r > 0)) return { ok: false, error: `R نامعتبر: ${el.name || ''}`, disclaimer, engine: 'mohandesyar-spice-lite' };
      const g = 1 / r;
      stamp(ia, ia, g); stamp(ib, ib, g); stamp(ia, ib, -g); stamp(ib, ia, -g);
    } else if (t === 'C') {
      // open at DC
      notes.push({ name: el.name || 'C', note: 'open@DC' });
    } else if (t === 'L') {
      // short at DC
      if (ia >= 0 && ib < 0) {
        for (let k = 0; k < n; k++) G[ia][k] = 0;
        G[ia][ia] = 1; I[ia] = 0;
      } else if (ib >= 0 && ia < 0) {
        for (let k = 0; k < n; k++) G[ib][k] = 0;
        G[ib][ib] = 1; I[ib] = 0;
      } else if (ia >= 0 && ib >= 0) {
        // equipotential: V(a)=V(b) → row ia: 1,-1
        for (let k = 0; k < n; k++) G[ia][k] = 0;
        G[ia][ia] = 1; G[ia][ib] = -1; I[ia] = 0;
      }
      notes.push({ name: el.name || 'L', note: 'short@DC' });
    } else if (t === 'V') {
      const v = Number(el.value);
      if (b === '0' && ia >= 0) {
        for (let k = 0; k < n; k++) G[ia][k] = 0;
        G[ia][ia] = 1; I[ia] = v;
      } else if (a === '0' && ib >= 0) {
        for (let k = 0; k < n; k++) G[ib][k] = 0;
        G[ib][ib] = 1; I[ib] = -v;
      } else {
        return { ok: false, error: 'منبع V باید به GND متصل باشد (Spice-Lite)', disclaimer, engine: 'mohandesyar-spice-lite' };
      }
    } else if (t === 'I') {
      const cur = Number(el.value);
      if (ia >= 0) I[ia] -= cur;
      if (ib >= 0) I[ib] += cur;
    } else {
      return { ok: false, error: `عنصر پشتیبانی‌نشده در OP: ${t}`, disclaimer, engine: 'mohandesyar-spice-lite' };
    }
  }

  const x = gaussianSolve(G, I);
  if (!x) return { ok: false, error: 'ماتریس منفرد', disclaimer, engine: 'mohandesyar-spice-lite' };
  const voltages = { '0': 0 };
  unknown.forEach((name, i) => { voltages[name] = x[i]; });
  return { ok: true, engine: 'mohandesyar-spice-lite', analysis: 'op', disclaimer, voltages, notes };
}

/** Backward-compatible alias */
export function solveResistiveDc(netlist) {
  return solveOp(netlist);
}

/**
 * Small-signal AC magnitude at single frequency (Hz) — phasor nodal (complex).
 */
export function solveAc(netlist, freqHz = 1000) {
  const disclaimer = 'Spice-Lite AC — تحلیل فازور خطی R/C/L؛ نه ngspice کامل.';
  const { unknown, idx, n } = indexNodes(netlist);
  if (n === 0) return { ok: false, error: 'گره مجهول نیست', disclaimer, engine: 'mohandesyar-spice-lite' };
  const w = 2 * Math.PI * Number(freqHz);

  // complex matrix as interleaved [re,im] rows of size 2n
  const N = 2 * n;
  const G = Array.from({ length: N }, () => Array(N).fill(0));
  const I = Array(N).fill(0);

  const addY = (ia, ib, gre, gim) => {
    // Y between a-b
    const stamp = (i, j, re, im) => {
      if (i < 0 || j < 0) return;
      G[2 * i][2 * j] += re; G[2 * i][2 * j + 1] += -im;
      G[2 * i + 1][2 * j] += im; G[2 * i + 1][2 * j + 1] += re;
    };
    stamp(ia, ia, gre, gim); stamp(ib, ib, gre, gim);
    stamp(ia, ib, -gre, -gim); stamp(ib, ia, -gre, -gim);
  };

  for (const el of netlist.elements || []) {
    const t = String(el.type || '').toUpperCase();
    const a = String(el.n1); const b = String(el.n2);
    const ia = a === '0' ? -1 : idx[a];
    const ib = b === '0' ? -1 : idx[b];
    if (t === 'R') {
      const g = 1 / Number(el.value);
      addY(ia, ib, g, 0);
    } else if (t === 'C') {
      const c = Number(el.value);
      addY(ia, ib, 0, w * c);
    } else if (t === 'L') {
      const L = Number(el.value);
      if (!(L > 0)) continue;
      const xl = 1 / (w * L);
      addY(ia, ib, 0, -xl);
    } else if (t === 'V') {
      const v = Number(el.value);
      if (b === '0' && ia >= 0) {
        for (let k = 0; k < N; k++) { G[2 * ia][k] = 0; G[2 * ia + 1][k] = 0; }
        G[2 * ia][2 * ia] = 1; I[2 * ia] = v;
        G[2 * ia + 1][2 * ia + 1] = 1; I[2 * ia + 1] = 0;
      } else if (a === '0' && ib >= 0) {
        for (let k = 0; k < N; k++) { G[2 * ib][k] = 0; G[2 * ib + 1][k] = 0; }
        G[2 * ib][2 * ib] = 1; I[2 * ib] = -v;
        G[2 * ib + 1][2 * ib + 1] = 1;
      }
    } else if (t === 'I') {
      const cur = Number(el.value);
      if (ia >= 0) I[2 * ia] -= cur;
      if (ib >= 0) I[2 * ib] += cur;
    }
  }

  const x = gaussianSolve(G, I);
  if (!x) return { ok: false, error: 'ماتریس AC منفرد', disclaimer, engine: 'mohandesyar-spice-lite' };
  const voltages = { '0': { re: 0, im: 0, mag: 0, phase_deg: 0 } };
  unknown.forEach((name, i) => {
    const re = x[2 * i]; const im = x[2 * i + 1];
    const mag = Math.hypot(re, im);
    const phase_deg = (Math.atan2(im, re) * 180) / Math.PI;
    voltages[name] = { re, im, mag, phase_deg };
  });
  return { ok: true, engine: 'mohandesyar-spice-lite', analysis: 'ac', freq_hz: freqHz, disclaimer, voltages };
}

/**
 * Transient forward-Euler for RLC (simple, educational / design-path).
 */
export function solveTran(netlist, opts = {}) {
  const disclaimer = 'Spice-Lite TRAN (Euler) — تقریبی؛ برای دقت کارخانه‌ای از ngspice.wasm استفاده کنید.';
  const tStop = Number(opts.tStop ?? 1e-3);
  const dt = Number(opts.dt ?? tStop / 200);
  const { unknown, idx, n } = indexNodes(netlist);
  if (n === 0) return { ok: false, error: 'گره مجهول نیست', disclaimer, engine: 'mohandesyar-spice-lite' };

  // state: capacitor voltages ≈ node voltages; inductor currents
  const inductors = (netlist.elements || []).filter((e) => String(e.type).toUpperCase() === 'L');
  const iL = inductors.map(() => 0);
  const time = [];
  const series = Object.fromEntries(unknown.map((name) => [name, []]));

  let t = 0;
  let vPrev = Object.fromEntries(unknown.map((name) => [name, 0]));

  while (t <= tStop + 1e-15) {
    const G = Array.from({ length: n }, () => Array(n).fill(0));
    const I = Array(n).fill(0);
    const stamp = (i, j, v) => { if (i >= 0 && j >= 0) G[i][j] += v; };

    for (const el of netlist.elements || []) {
      const typ = String(el.type || '').toUpperCase();
      const a = String(el.n1); const b = String(el.n2);
      const ia = a === '0' ? -1 : idx[a];
      const ib = b === '0' ? -1 : idx[b];
      if (typ === 'R') {
        const g = 1 / Number(el.value);
        stamp(ia, ia, g); stamp(ib, ib, g); stamp(ia, ib, -g); stamp(ib, ia, -g);
      } else if (typ === 'C') {
        // companion: G = C/dt, Ieq = C/dt * Vprev
        const c = Number(el.value);
        const g = c / dt;
        stamp(ia, ia, g); stamp(ib, ib, g); stamp(ia, ib, -g); stamp(ib, ia, -g);
        const va = a === '0' ? 0 : (vPrev[a] || 0);
        const vb = b === '0' ? 0 : (vPrev[b] || 0);
        const ieq = g * (va - vb);
        if (ia >= 0) I[ia] += ieq;
        if (ib >= 0) I[ib] -= ieq;
      } else if (typ === 'V') {
        const v = Number(el.value);
        if (b === '0' && ia >= 0) {
          for (let k = 0; k < n; k++) G[ia][k] = 0;
          G[ia][ia] = 1; I[ia] = v;
        } else if (a === '0' && ib >= 0) {
          for (let k = 0; k < n; k++) G[ib][k] = 0;
          G[ib][ib] = 1; I[ib] = -v;
        }
      } else if (typ === 'I') {
        const cur = Number(el.value);
        if (ia >= 0) I[ia] -= cur;
        if (ib >= 0) I[ib] += cur;
      }
    }

    // inductor companion: I source + series R=L/dt approx as current injection
    inductors.forEach((el, li) => {
      const a = String(el.n1); const b = String(el.n2);
      const ia = a === '0' ? -1 : idx[a];
      const ib = b === '0' ? -1 : idx[b];
      const L = Number(el.value);
      const g = dt / L; // conductance of companion for voltage→current update after solve
      // inject previous inductor current
      if (ia >= 0) I[ia] -= iL[li];
      if (ib >= 0) I[ib] += iL[li];
      // weak stamp for numerical link
      stamp(ia, ia, g); stamp(ib, ib, g); stamp(ia, ib, -g); stamp(ib, ia, -g);
    });

    const x = gaussianSolve(G, I);
    if (!x) return { ok: false, error: `TRAN منفرد در t=${t}`, disclaimer, engine: 'mohandesyar-spice-lite' };

    time.push(t);
    unknown.forEach((name, i) => {
      vPrev[name] = x[i];
      series[name].push(x[i]);
    });

    inductors.forEach((el, li) => {
      const a = String(el.n1); const b = String(el.n2);
      const va = a === '0' ? 0 : vPrev[a];
      const vb = b === '0' ? 0 : vPrev[b];
      const L = Number(el.value);
      iL[li] += ((va - vb) * dt) / L;
    });

    t += dt;
  }

  return {
    ok: true,
    engine: 'mohandesyar-spice-lite',
    analysis: 'tran',
    disclaimer,
    time,
    voltages: series,
    dt,
    t_stop: tStop,
  };
}

export function demoNetlist() {
  return {
    nodes: ['0', 'N1', 'N2'],
    elements: [
      { type: 'V', name: 'V1', n1: 'N1', n2: '0', value: 5 },
      { type: 'R', name: 'R1', n1: 'N1', n2: 'N2', value: 1000 },
      { type: 'R', name: 'R2', n1: 'N2', n2: '0', value: 1000 },
      { type: 'C', name: 'C1', n1: 'N2', n2: '0', value: 1e-6 },
    ],
  };
}

/**
 * Unified simulate entry — prefers ngspice WASM if available, else Spice-Lite.
 */
export async function simulate(netlist, opts = {}) {
  const analysis = String(opts.analysis || 'op').toLowerCase();
  if (opts.preferNgspice !== false) {
    try {
      const { tryNgspice } = await import('./ngspice-loader.js');
      const ng = await tryNgspice(netlist, opts);
      if (ng?.ok) return ng;
    } catch {
      /* fall through */
    }
  }
  if (analysis === 'ac') return solveAc(netlist, opts.freqHz ?? 1000);
  if (analysis === 'tran') return solveTran(netlist, opts);
  return solveOp(netlist);
}
