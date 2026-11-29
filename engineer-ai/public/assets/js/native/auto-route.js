/**
 * مسیریاب بومی مهندس‌یار — نه Freerouting/KiCad
 * Deterministic grid A* / maze router for 2-terminal connections.
 * Multi-pin nets → star from first pad, then sequential route.
 * Fallback: Manhattan L/Z when maze fails (always produces copper for demos).
 */

const F_CU = 'F.Cu';
const B_CU = 'B.Cu';

function key(x, y, layer) {
  return `${x},${y},${layer}`;
}

function heuristic(ax, ay, bx, by) {
  return Math.abs(ax - bx) + Math.abs(ay - by);
}

function clamp(v, lo, hi) {
  return Math.min(Math.max(v, lo), hi);
}

/**
 * Collect pad terminals grouped by net id/name from a board.
 */
export function collectNetPads(board) {
  const byNet = new Map();
  for (const fp of board.footprints || []) {
    for (const p of fp.pads || []) {
      const nid = p.net != null && p.net !== '0' ? String(p.net) : null;
      const nname = p.net_name || null;
      if (!nid && !nname) continue;
      if (nname && /^(unconnected|no_connect)/i.test(nname)) continue;
      const k = nid || nname;
      if (!byNet.has(k)) byNet.set(k, { id: nid, name: nname || `N$${nid}`, pads: [] });
      byNet.get(k).pads.push({
        ref: p.ref || fp.ref,
        name: p.name,
        x: p.x,
        y: p.y,
        w: p.w || 0.6,
        h: p.h || 0.6,
      });
    }
  }
  return [...byNet.values()].filter((n) => n.pads.length >= 2);
}

/**
 * Multi-pin → star edges from pads[0] to each other pad (deterministic order).
 */
export function netToEdges(net) {
  const pads = [...net.pads].sort((a, b) =>
    (a.ref || '').localeCompare(b.ref || '') || String(a.name).localeCompare(String(b.name))
  );
  const hub = pads[0];
  const edges = [];
  for (let i = 1; i < pads.length; i++) {
    edges.push({ netId: net.id, netName: net.name, a: hub, b: pads[i] });
  }
  return edges;
}

/**
 * Soft keep-out: only the inner portion of each footprint body (leaves corridors).
 */
function buildObstacleGrid(board, grid, clearanceCells) {
  const { cols, rows, originX, originY, cell } = grid;
  const blocked = new Uint8Array(cols * rows);
  const markBox = (minX, minY, maxX, maxY) => {
    const x0 = clamp(Math.floor((minX - originX) / cell) - clearanceCells, 0, cols - 1);
    const y0 = clamp(Math.floor((minY - originY) / cell) - clearanceCells, 0, rows - 1);
    const x1 = clamp(Math.ceil((maxX - originX) / cell) + clearanceCells, 0, cols - 1);
    const y1 = clamp(Math.ceil((maxY - originY) / cell) + clearanceCells, 0, rows - 1);
    for (let y = y0; y <= y1; y++) {
      for (let x = x0; x <= x1; x++) blocked[y * cols + x] = 1;
    }
  };
  for (const fp of board.footprints || []) {
    const b = fp.bbox;
    if (!b) continue;
    const insetX = Math.max((b.w || 0) * 0.28, 0.4);
    const insetY = Math.max((b.h || 0) * 0.28, 0.4);
    markBox(b.minX + insetX, b.minY + insetY, b.maxX - insetX, b.maxY - insetY);
  }
  return blocked;
}

function cellOf(x, y, grid) {
  return {
    cx: clamp(Math.round((x - grid.originX) / grid.cell), 0, grid.cols - 1),
    cy: clamp(Math.round((y - grid.originY) / grid.cell), 0, grid.rows - 1),
  };
}

function worldOf(cx, cy, grid) {
  return {
    x: grid.originX + cx * grid.cell,
    y: grid.originY + cy * grid.cell,
  };
}

function withPadHoles(blocked, start, goal, grid, radius = 2) {
  const copy = new Uint8Array(blocked);
  const punch = (c, r) => {
    for (let dy = -r; dy <= r; dy++) {
      for (let dx = -r; dx <= r; dx++) {
        const x = c.cx + dx;
        const y = c.cy + dy;
        if (x >= 0 && y >= 0 && x < grid.cols && y < grid.rows) copy[y * grid.cols + x] = 0;
      }
    }
  };
  punch(start, radius);
  punch(goal, radius);
  return copy;
}

function astar(start, goal, blocked, grid, layers, viaCost, occupied) {
  const { cols, rows } = grid;
  const layerCount = layers;
  const N = cols * rows * layerCount;
  const gScore = new Float64Array(N);
  gScore.fill(Infinity);
  const came = new Int32Array(N);
  came.fill(-1);
  const cameVia = new Uint8Array(N);

  const idx = (x, y, L) => (y * cols + x) * layerCount + L;

  if (start.cx === goal.cx && start.cy === goal.cy) {
    return [{ cx: start.cx, cy: start.cy, layer: 0, via: false }];
  }

  const startI = idx(start.cx, start.cy, 0);
  gScore[startI] = 0;
  const open = [startI];
  const inOpen = new Uint8Array(N);
  inOpen[startI] = 1;
  const dirs = [[1, 0], [-1, 0], [0, 1], [0, -1]];
  let pops = 0;
  const maxPops = cols * rows * layerCount * 6;

  while (open.length && pops < maxPops) {
    pops++;
    let best = 0;
    let bestF = Infinity;
    for (let oi = 0; oi < open.length; oi++) {
      const i = open[oi];
      const cellI = Math.floor(i / layerCount);
      const cx = cellI % cols;
      const cy = Math.floor(cellI / cols);
      const f = gScore[i] + heuristic(cx, cy, goal.cx, goal.cy);
      if (f < bestF) { bestF = f; best = oi; }
    }
    const cur = open.splice(best, 1)[0];
    inOpen[cur] = 0;
    const curL = cur % layerCount;
    const cellI = Math.floor(cur / layerCount);
    const cx = cellI % cols;
    const cy = Math.floor(cellI / cols);

    if (cx === goal.cx && cy === goal.cy) {
      const path = [];
      let i = cur;
      while (i >= 0) {
        const L = i % layerCount;
        const ci = Math.floor(i / layerCount);
        path.push({ cx: ci % cols, cy: Math.floor(ci / cols), layer: L, via: cameVia[i] === 1 });
        i = came[i];
      }
      path.reverse();
      return path;
    }

    for (const [dx, dy] of dirs) {
      const nx = cx + dx;
      const ny = cy + dy;
      if (nx < 0 || ny < 0 || nx >= cols || ny >= rows) continue;
      const bi = ny * cols + nx;
      const isGoal = nx === goal.cx && ny === goal.cy;
      const isStart = nx === start.cx && ny === start.cy;
      if (!isGoal && !isStart && blocked[bi]) continue;
      const occKey = key(nx, ny, curL);
      if (!isGoal && !isStart && occupied.has(occKey)) continue;

      const ni = idx(nx, ny, curL);
      const tent = gScore[cur] + 1;
      if (tent < gScore[ni]) {
        came[ni] = cur;
        cameVia[ni] = 0;
        gScore[ni] = tent;
        if (!inOpen[ni]) { open.push(ni); inOpen[ni] = 1; }
      }
    }

    if (layerCount === 2) {
      const otherL = curL === 0 ? 1 : 0;
      const ni = idx(cx, cy, otherL);
      const tent = gScore[cur] + viaCost;
      const occKey = key(cx, cy, otherL);
      const isGoal = cx === goal.cx && cy === goal.cy;
      if ((isGoal || !occupied.has(occKey)) && tent < gScore[ni]) {
        came[ni] = cur;
        cameVia[ni] = 1;
        gScore[ni] = tent;
        if (!inOpen[ni]) { open.push(ni); inOpen[ni] = 1; }
      }
    }
  }
  return null;
}

/**
 * Guaranteed Manhattan L (and optional Z) path — ignores soft obstacles.
 * Prefers free cells when possible; still emits copper if crowded.
 */
function manhattanFallback(start, goal, occupied, layers) {
  const path = [{ cx: start.cx, cy: start.cy, layer: 0, via: false }];
  let x = start.cx;
  let y = start.cy;
  const preferLayer = (cx, cy) => {
    if (layers === 1) return 0;
    if (!occupied.has(key(cx, cy, 0))) return 0;
    if (!occupied.has(key(cx, cy, 1))) return 1;
    return 0;
  };
  let layer = 0;
  // horizontal then vertical
  while (x !== goal.cx) {
    x += x < goal.cx ? 1 : -1;
    const L = preferLayer(x, y);
    if (L !== layer && layers === 2) {
      path.push({ cx: x, cy: y, layer: L, via: true });
      layer = L;
    } else {
      path.push({ cx: x, cy: y, layer, via: false });
    }
  }
  while (y !== goal.cy) {
    y += y < goal.cy ? 1 : -1;
    const L = preferLayer(x, y);
    if (L !== layer && layers === 2) {
      path.push({ cx: x, cy: y, layer: L, via: true });
      layer = L;
    } else {
      path.push({ cx: x, cy: y, layer, via: false });
    }
  }
  return path;
}

function pathToTracks(path, grid, netId, width) {
  const tracks = [];
  if (!path || path.length < 1) return tracks;
  if (path.length === 1) {
    const p = worldOf(path[0].cx, path[0].cy, grid);
    tracks.push({
      start: p, end: { x: p.x + 0.01, y: p.y },
      width, layer: F_CU, net: netId != null ? String(netId) : null,
    });
    return tracks;
  }
  for (let i = 1; i < path.length; i++) {
    const prev = path[i - 1];
    const cur = path[i];
    const a = worldOf(prev.cx, prev.cy, grid);
    const b = worldOf(cur.cx, cur.cy, grid);
    if (cur.via || prev.layer !== cur.layer) {
      tracks.push({
        start: { x: a.x, y: a.y },
        end: { x: a.x, y: a.y },
        width: Math.max(width * 2.2, 0.6),
        layer: 'via',
        net: netId != null ? String(netId) : null,
        via: true,
      });
    }
    if (prev.cx !== cur.cx || prev.cy !== cur.cy) {
      tracks.push({
        start: a,
        end: b,
        width,
        layer: (cur.layer === 1 ? B_CU : F_CU),
        net: netId != null ? String(netId) : null,
      });
    }
  }
  return tracks;
}

function markOccupied(occupied, path) {
  for (const p of path) {
    occupied.add(key(p.cx, p.cy, p.layer));
  }
}

/**
 * Route a board in-place (adds tracks). Progress callback: ({done, total, net, ok, method}).
 */
export function autoRouteBoard(board, opts = {}) {
  const layers = Number(opts.layerMode ?? board.layer_mode ?? 2) === 1 ? 1 : 2;
  const cell = opts.gridMm ?? 0.5;
  const trackWidth = opts.trackWidth ?? 0.25;
  const viaCost = opts.viaCost ?? 8;
  const clearanceCells = opts.clearanceCells ?? 0;
  const onProgress = typeof opts.onProgress === 'function' ? opts.onProgress : null;
  const allowFallback = opts.allowFallback !== false;

  const b = board.bounds || { minX: 0, minY: 0, maxX: 100, maxY: 80, w: 100, h: 80 };
  const pad = 0.5;
  const originX = (b.minX ?? 0) + pad;
  const originY = (b.minY ?? 0) + pad;
  const width = Math.max(b.w || ((b.maxX ?? 100) - (b.minX ?? 0)), 10) - pad * 2;
  const height = Math.max(b.h || ((b.maxY ?? 80) - (b.minY ?? 0)), 10) - pad * 2;
  const cols = Math.max(8, Math.ceil(width / cell));
  const rows = Math.max(8, Math.ceil(height / cell));
  const grid = { cols, rows, originX, originY, cell };

  const blocked = buildObstacleGrid(board, grid, clearanceCells);
  const nets = collectNetPads(board);
  const edges = [];
  for (const n of nets) edges.push(...netToEdges(n));
  edges.sort((e1, e2) => {
    const d1 = Math.abs(e1.a.x - e1.b.x) + Math.abs(e1.a.y - e1.b.y);
    const d2 = Math.abs(e2.a.x - e2.b.x) + Math.abs(e2.a.y - e2.b.y);
    if (d1 !== d2) return d1 - d2;
    return String(e1.netName).localeCompare(String(e2.netName));
  });

  const tracks = [];
  const occupied = new Set();
  const report = {
    routed: 0,
    failed: 0,
    maze: 0,
    fallback: 0,
    total: edges.length,
    failures: [],
    engine: 'mohandesyar-native-autorouter',
    label: 'مسیریاب بومی مهندس‌یار — نه Freerouting/KiCad',
  };

  for (let i = 0; i < edges.length; i++) {
    const e = edges[i];
    const start = cellOf(e.a.x, e.a.y, grid);
    const goal = cellOf(e.b.x, e.b.y, grid);
    const mask = withPadHoles(blocked, start, goal, grid, 3);
    let path = astar(start, goal, mask, grid, layers, viaCost, occupied);
    let method = 'maze';
    if (!path && allowFallback) {
      path = manhattanFallback(start, goal, occupied, layers);
      method = 'manhattan-fallback';
    }
    if (path) {
      const segs = pathToTracks(path, grid, e.netId, trackWidth);
      tracks.push(...segs);
      markOccupied(occupied, path);
      report.routed++;
      if (method === 'maze') report.maze++;
      else report.fallback++;
      if (onProgress) onProgress({ done: i + 1, total: edges.length, net: e.netName, ok: true, method });
    } else {
      report.failed++;
      report.failures.push({ net: e.netName, a: `${e.a.ref}.${e.a.name}`, b: `${e.b.ref}.${e.b.name}` });
      if (onProgress) onProgress({ done: i + 1, total: edges.length, net: e.netName, ok: false, method: null });
    }
  }

  const keepOld = opts.replaceTracks === false;
  const allTracks = keepOld ? [...(board.tracks || []), ...tracks] : tracks;
  return {
    ...board,
    ok: true,
    engine: 'mohandesyar-native-autoroute',
    disclaimer: 'مسیریاب بومی مهندس‌یار — نه Freerouting/KiCad. خروجی آموزشی/MVP است نه مسیریابی کارخانه‌ای.',
    layer_mode: layers,
    tracks: allTracks,
    stats: {
      ...(board.stats || {}),
      tracks: allTracks.filter((t) => !t.via).length,
      vias: allTracks.filter((t) => t.via).length,
      nets: (board.nets || []).length,
    },
    route_report: report,
  };
}
