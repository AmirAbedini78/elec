/**
 * MohandesYar S-expression tokenizer/parser (KiCad-style).
 * Pure browser ES module — no Node/npm.
 */
export function tokenize(src) {
  const s = String(src);
  const tokens = [];
  let i = 0;
  while (i < s.length) {
    const c = s[i];
    if (c === '(' || c === ')') { tokens.push(c); i++; continue; }
    if (/\s/.test(c)) { i++; continue; }
    if (c === '"') {
      i++;
      let str = '';
      while (i < s.length) {
        if (s[i] === '\\' && i + 1 < s.length) { str += s[i + 1]; i += 2; continue; }
        if (s[i] === '"') { i++; break; }
        str += s[i++];
      }
      tokens.push({ type: 'string', value: str });
      continue;
    }
    let atom = '';
    while (i < s.length && !/[\s()]/.test(s[i])) atom += s[i++];
    if (atom) tokens.push({ type: 'atom', value: atom });
  }
  return tokens;
}

export function parseSexpr(src) {
  const tokens = tokenize(src);
  let idx = 0;
  function read() {
    if (idx >= tokens.length) throw new Error('Unexpected end of S-expr');
    const t = tokens[idx++];
    if (t === '(') {
      const list = [];
      while (idx < tokens.length && tokens[idx] !== ')') list.push(read());
      if (tokens[idx] !== ')') throw new Error('Unclosed list');
      idx++;
      return list;
    }
    if (t === ')') throw new Error('Unexpected )');
    return t.type === 'string' ? t.value : t.value;
  }
  const trees = [];
  while (idx < tokens.length) trees.push(read());
  return trees.length === 1 ? trees[0] : trees;
}

export function atom(node) {
  return typeof node === 'string' ? node : null;
}

export function isList(node) {
  return Array.isArray(node);
}

export function head(node) {
  return isList(node) && node.length ? atom(node[0]) || (typeof node[0] === 'string' ? node[0] : null) : null;
}

export function findAll(node, name) {
  const out = [];
  function walk(n) {
    if (!isList(n)) return;
    if (head(n) === name) out.push(n);
    for (let i = 1; i < n.length; i++) walk(n[i]);
  }
  walk(node);
  return out;
}

export function findOne(node, name) {
  const all = findAll(node, name);
  return all[0] || null;
}

export function numAt(list, i, fallback = 0) {
  if (!isList(list) || list[i] == null) return fallback;
  const v = parseFloat(list[i]);
  return Number.isFinite(v) ? v : fallback;
}