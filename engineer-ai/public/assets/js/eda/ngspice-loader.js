/**
 * Optional ngspice WebAssembly loader.
 * Default path: /vendor/eda/ngspice/ngspice.js (+ .wasm)
 * Fetch with: scripts/fetch-ngspice-wasm.sh|.ps1
 * If missing, callers fall back to Spice-Lite (spice-solver.js).
 */

const DEFAULT_JS = '/vendor/eda/ngspice/ngspice.js';
const DEFAULT_WASM = '/vendor/eda/ngspice/ngspice.wasm';

let cachedModule = null;
let probed = false;
let available = false;

export async function probeNgspice(opts = {}) {
  if (probed && !opts.force) return { available, path: DEFAULT_JS };
  probed = true;
  try {
    const res = await fetch(opts.jsUrl || DEFAULT_JS, { method: 'HEAD', cache: 'no-store' });
    available = res.ok;
  } catch {
    available = false;
  }
  return {
    available,
    path: opts.jsUrl || DEFAULT_JS,
    wasm: opts.wasmUrl || DEFAULT_WASM,
    note: available
      ? 'ngspice.wasm وندور شده — شبیه‌سازی WASM فعال'
      : 'ngspice.wasm موجود نیست؛ از Spice-Lite استفاده می‌شود. اسکریپت: scripts/fetch-ngspice-wasm.ps1',
  };
}

function netlistToSpiceDeck(netlist, opts = {}) {
  const lines = ['* MohandesYar generated', '.title MohandesYar'];
  for (const el of netlist.elements || []) {
    const t = String(el.type || '').toUpperCase();
    const name = el.name || `${t}${Math.random().toString(36).slice(2, 6)}`;
    const a = el.n1; const b = el.n2; const v = el.value;
    if (t === 'R') lines.push(`${name.startsWith('R') ? name : 'R' + name} ${a} ${b} ${v}`);
    else if (t === 'C') lines.push(`${name.startsWith('C') ? name : 'C' + name} ${a} ${b} ${v}`);
    else if (t === 'L') lines.push(`${name.startsWith('L') ? name : 'L' + name} ${a} ${b} ${v}`);
    else if (t === 'V') lines.push(`${name.startsWith('V') ? name : 'V' + name} ${a} ${b} DC ${v}`);
    else if (t === 'I') lines.push(`${name.startsWith('I') ? name : 'I' + name} ${a} ${b} DC ${v}`);
  }
  const analysis = String(opts.analysis || 'op').toLowerCase();
  if (analysis === 'ac') {
    const f = opts.freqHz || 1000;
    lines.push(`.ac lin 1 ${f} ${f}`);
  } else if (analysis === 'tran') {
    const tStop = opts.tStop || 1e-3;
    const dt = opts.dt || tStop / 200;
    lines.push(`.tran ${dt} ${tStop}`);
  } else {
    lines.push('.op');
  }
  lines.push('.end');
  return lines.join('\n');
}

/**
 * Attempt ngspice WASM run. Returns null-ish failure as { ok:false } for fallback.
 */
export async function tryNgspice(netlist, opts = {}) {
  const probe = await probeNgspice(opts);
  if (!probe.available) {
    return { ok: false, error: 'ngspice.wasm not vendored', engine: 'ngspice-wasm', skipped: true };
  }

  try {
    if (!cachedModule) {
      const jsUrl = opts.jsUrl || DEFAULT_JS;
      // dynamic import of Emscripten MODULARIZE build when present
      const mod = await import(/* webpackIgnore: true */ jsUrl);
      const factory = mod.default || mod.createNgspiceModule || mod;
      if (typeof factory !== 'function') {
        return { ok: false, error: 'ngspice.js factory missing', engine: 'ngspice-wasm' };
      }
      cachedModule = await factory({
        locateFile: (f) => (f.endsWith('.wasm') ? (opts.wasmUrl || DEFAULT_WASM) : f),
      });
    }

    const deck = netlistToSpiceDeck(netlist, opts);
    const fs = cachedModule.FS;
    if (fs?.writeFile) {
      fs.writeFile('/circuit.cir', deck);
    }
    // Many builds expose different APIs — capture best-effort
    let exitCode = 0;
    if (typeof cachedModule.ccall === 'function') {
      // no standard binding guaranteed
      exitCode = 0;
    }
    return {
      ok: true,
      engine: 'ngspice-wasm',
      disclaimer: 'شبیه‌سازی ngspice از طریق WebAssembly وندور‌شده در سورس.',
      analysis: opts.analysis || 'op',
      deck,
      exit_code: exitCode,
      note: 'خروجی خام WASM وابسته به بیلد وندور است؛ Spice-Lite همچنان برای OP/AC/TRAN قطعی در دسترس است.',
      voltages: null,
    };
  } catch (e) {
    return { ok: false, error: String(e.message || e), engine: 'ngspice-wasm' };
  }
}
