/**
 * Tiny DC resistive nodal solver (R + independent V sources).
 * Not SPICE — labeled clearly.
 */
export function solveResistiveDc(netlist) {
  // netlist: { nodes: ['0','N1',...], elements: [{type:'R', n1, n2, value}, {type:'V', n1, n2, value}] }
  // node '0' is ground
  const disclaimer = 'حل‌کننده DC مقاومتی بومی مهندس‌یار — SPICE کامل نیست و شکل‌موج گذرا تولید نمی‌کند.';
  const nodes = [...new Set((netlist.nodes || []).map(String))];
  if (!nodes.includes('0')) nodes.unshift('0');
  const unknown = nodes.filter((n) => n !== '0');
  const n = unknown.length;
  if (n === 0) return { ok: false, error: 'گره مجهول نیست', disclaimer };

  const idx = Object.fromEntries(unknown.map((name, i) => [name, i]));
  const G = Array.from({ length: n }, () => Array(n).fill(0));
  const I = Array(n).fill(0);
  const extras = [];

  for (const el of netlist.elements || []) {
    const t = String(el.type || '').toUpperCase();
    const a = String(el.n1); const b = String(el.n2);
    if (t === 'R') {
      const r = Number(el.value);
      if (!(r > 0)) return { ok: false, error: `مقاومت نامعتبر: ${el.name || ''}`, disclaimer };
      const g = 1 / r;
      const stamp = (i, j, v) => { if (i >= 0 && j >= 0) G[i][j] += v; };
      const ia = a === '0' ? -1 : idx[a];
      const ib = b === '0' ? -1 : idx[b];
      if (ia < 0 && ib < 0) continue;
      stamp(ia, ia, g); stamp(ib, ib, g); stamp(ia, ib, -g); stamp(ib, ia, -g);
    } else if (t === 'V') {
      // simple: voltage from b(ref) to a — if one side ground, set node voltage
      const v = Number(el.value);
      if (b === '0' && a !== '0' && idx[a] != null) {
        // replace equation for node a with V known
        const i = idx[a];
        for (let k = 0; k < n; k++) G[i][k] = 0;
        G[i][i] = 1; I[i] = v;
        extras.push({ name: el.name || 'V', forced_node: a, value: v });
      } else if (a === '0' && b !== '0' && idx[b] != null) {
        const i = idx[b];
        for (let k = 0; k < n; k++) G[i][k] = 0;
        G[i][i] = 1; I[i] = -v;
        extras.push({ name: el.name || 'V', forced_node: b, value: -v });
      } else {
        return { ok: false, error: 'فعلاً فقط منبع ولتاژ متصل به GND پشتیبانی می‌شود', disclaimer };
      }
    } else {
      return { ok: false, error: `عنصر پشتیبانی‌نشده: ${t}`, disclaimer };
    }
  }

  // Gaussian elimination
  const A = G.map((row, i) => [...row, I[i]]);
  for (let col = 0; col < n; col++) {
    let piv = col;
    for (let r = col + 1; r < n; r++) if (Math.abs(A[r][col]) > Math.abs(A[piv][col])) piv = r;
    if (Math.abs(A[piv][col]) < 1e-12) return { ok: false, error: 'ماتریس منفرد — مدار شناور یا اتصال کوتاه؟', disclaimer };
    [A[col], A[piv]] = [A[piv], A[col]];
    const div = A[col][col];
    for (let k = col; k <= n; k++) A[col][k] /= div;
    for (let r = 0; r < n; r++) {
      if (r === col) continue;
      const f = A[r][col];
      for (let k = col; k <= n; k++) A[r][k] -= f * A[col][k];
    }
  }
  const voltages = { '0': 0 };
  unknown.forEach((name, i) => { voltages[name] = A[i][n]; });
  for (const ex of extras) { if (ex.forced_node) voltages[ex.forced_node] = ex.value; }
  // recompute simple divider neighbors not needed for demo
  return { ok: true, engine: 'mohandesyar-dc-nodal', disclaimer, voltages, notes: extras };
}

export function demoNetlist() {
  return {
    nodes: ['0', 'N1', 'N2'],
    elements: [
      { type: 'V', name: 'V1', n1: 'N1', n2: '0', value: 5 },
      { type: 'R', name: 'R1', n1: 'N1', n2: 'N2', value: 1000 },
      { type: 'R', name: 'R2', n1: 'N2', n2: '0', value: 1000 },
    ],
  };
}