/**
 * Interactive 3D PCB viewer + GLB/PNG export (Three.js vendored).
 * Label: موتور بومی مهندس‌یار — نه رندر رسمی KiCad.
 */
import * as THREE from '/assets/vendor/three/three.module.min.js';
import { OrbitControls } from '/assets/vendor/three/OrbitControls.js';
import { GLTFExporter } from '/assets/vendor/three/GLTFExporter.js';

function substrateGeometry(outline, cx, cy, w, h, thickness) {
  const shape = new THREE.Shape();
  const boundary = outline?.length === 1 ? outline[0] : null;
  let points;
  if (boundary?.type === 'rect') {
    const { a, b } = boundary;
    points = [a, { x: b.x, y: a.y }, b, { x: a.x, y: b.y }];
  } else if (boundary?.type === 'poly') {
    points = boundary.points;
  } else if (boundary?.type === 'circle' && boundary.r > 0) {
    shape.absarc(boundary.c.x - cx, cy - boundary.c.y, boundary.r, 0, Math.PI * 2);
  } else {
    return new THREE.BoxGeometry(w, thickness, h);
  }
  if (points) {
    if (points.length < 3) return new THREE.BoxGeometry(w, thickness, h);
    points.forEach((point, index) => {
      shape[index === 0 ? 'moveTo' : 'lineTo'](point.x - cx, cy - point.y);
    });
    shape.closePath();
  }
  const geometry = new THREE.ExtrudeGeometry(shape, { depth: thickness, bevelEnabled: false, curveSegments: 32 });
  geometry.translate(0, 0, -thickness / 2);
  geometry.rotateX(-Math.PI / 2);
  return geometry;
}

export class Pcb3DViewer {
  constructor(container, opts = {}) {
    this.container = container;
    this.disclaimer = 'موتور بومی مهندس‌یار (بدون KiCad CLI) — مدل تقریبی سه‌بعدی';
    this.explode = 0;
    this._footprintMeshes = [];
    const w = container.clientWidth || 640;
    const h = opts.height || container.clientHeight || 420;
    this.scene = new THREE.Scene();
    this.scene.background = new THREE.Color(0x0a101a);
    this.camera = new THREE.PerspectiveCamera(45, w / h, 0.1, 5000);
    this.camera.position.set(80, 80, 80);
    this.renderer = new THREE.WebGLRenderer({ antialias: true, preserveDrawingBuffer: true });
    this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
    this.renderer.setSize(w, h);
    container.innerHTML = '';
    container.appendChild(this.renderer.domElement);
    this.controls = new OrbitControls(this.camera, this.renderer.domElement);
    this.controls.enableDamping = true;
    const amb = new THREE.AmbientLight(0xffffff, 0.55);
    const dir = new THREE.DirectionalLight(0xffffff, 0.85);
    dir.position.set(50, 100, 40);
    this.scene.add(amb, dir);
    this.root = new THREE.Group();
    this.scene.add(this.root);
    this._running = true;
    const tick = () => {
      if (!this._running) return;
      this._frame = requestAnimationFrame(tick);
      if (!container.isConnected || !container.clientWidth) return;
      this.controls.update();
      this.renderer.render(this.scene, this.camera);
    };
    tick();
    this._resizeObserver = new ResizeObserver(() => this._onResize());
    this._resizeObserver.observe(container);
  }

  _onResize() {
    const w = this.container.clientWidth;
    const h = this.container.clientHeight;
    if (!w || !h) return;
    this.camera.aspect = w / h;
    this.camera.updateProjectionMatrix();
    this.renderer.setSize(w, h);
  }

  dispose() {
    this._running = false;
    cancelAnimationFrame(this._frame);
    this._resizeObserver.disconnect();
    this.controls.dispose();
    this.clear();
    this.renderer.dispose();
  }

  clear() {
    while (this.root.children.length) {
      const ch = this.root.children.pop();
      ch.traverse((o) => {
        if (o.geometry) o.geometry.dispose();
        if (o.material) {
          if (Array.isArray(o.material)) o.material.forEach((m) => m.dispose());
          else o.material.dispose();
        }
      });
    }
    this._footprintMeshes = [];
  }

  loadPcb(pcb) {
    this.clear();
    if (!pcb?.ok) return;
    const b = pcb.bounds;
    const cx = (b.minX + b.maxX) / 2;
    const cy = (b.minY + b.maxY) / 2;
    const boardW = Math.max(b.w, 1);
    const boardH = Math.max(b.h, 1);
    const thickness = pcb.thickness > 0 && pcb.thickness <= 20 ? pcb.thickness : 1.6;

    // substrate
    const boardGeom = substrateGeometry(pcb.outline, cx, cy, boardW, boardH, thickness);
    const boardMat = new THREE.MeshStandardMaterial({ color: 0x1a5c3a, metalness: 0.1, roughness: 0.65 });
    const board = new THREE.Mesh(boardGeom, boardMat);
    board.position.set(0, 0, 0);
    this.root.add(board);

    // outline edge helper on top
    const edge = new THREE.LineSegments(
      new THREE.EdgesGeometry(boardGeom),
      new THREE.LineBasicMaterial({ color: 0x2bb0a6 })
    );
    edge.position.copy(board.position);
    this.root.add(edge);

    // copper tracks — F.Cu on top, B.Cu under board
    const cuTop = new THREE.MeshStandardMaterial({ color: 0xd4a017, metalness: 0.85, roughness: 0.28 });
    const cuBot = new THREE.MeshStandardMaterial({ color: 0xb87333, metalness: 0.8, roughness: 0.32 });
    for (const t of (pcb.tracks || []).slice(0, 8000)) {
      if (t.via) {
        const r = Math.max((t.width || 0.8) / 2, 0.15);
        const v = new THREE.Mesh(new THREE.CylinderGeometry(r, r, thickness + 0.15, 12), cuTop);
        v.position.set(t.start.x - cx, 0, t.start.y - cy);
        v.userData.layer = 'via';
        this.root.add(v);
        // annular ring discs
        const ring = new THREE.Mesh(new THREE.CylinderGeometry(r * 1.15, r * 1.15, 0.04, 12), cuTop);
        ring.position.set(t.start.x - cx, thickness / 2 + 0.02, t.start.y - cy);
        ring.userData.layer = 'via';
        this.root.add(ring);
        continue;
      }
      const len = Math.hypot(t.end.x - t.start.x, t.end.y - t.start.y);
      if (len < 1e-4) continue;
      const midX = (t.start.x + t.end.x) / 2 - cx;
      const midY = (t.start.y + t.end.y) / 2 - cy;
      const ang = Math.atan2(t.end.y - t.start.y, t.end.x - t.start.x);
      const isBack = String(t.layer || '') === 'B.Cu';
      const bar = new THREE.Mesh(
        new THREE.BoxGeometry(len, 0.04, Math.max(t.width, 0.08)),
        isBack ? cuBot : cuTop
      );
      bar.position.set(midX, isBack ? -(thickness / 2 + 0.03) : thickness / 2 + 0.03, midY);
      bar.rotation.y = -ang;
      bar.userData.layer = t.layer;
      this.root.add(bar);
    }

    // footprints: body + copper pads
    const fpMat = new THREE.MeshStandardMaterial({ color: 0x2a3344, metalness: 0.2, roughness: 0.5 });
    const padMat = new THREE.MeshStandardMaterial({ color: 0xc0c5ce, metalness: 0.9, roughness: 0.25 });
    for (const f of pcb.footprints || []) {
      const fw = Math.max(f.bbox.w, 0.8);
      const fh = Math.max(f.bbox.h, 0.8);
      const fhgt = 0.6 + Math.min((f.pad_count || 0) * 0.015, 1.2);
      const mesh = new THREE.Mesh(new THREE.BoxGeometry(Math.max(fw - 0.2, 0.4), fhgt, Math.max(fh - 0.2, 0.4)), fpMat);
      const x = f.at.x - cx;
      const z = f.at.y - cy;
      mesh.position.set(x, thickness / 2 + fhgt / 2, z);
      mesh.userData.baseY = mesh.position.y;
      mesh.userData.ref = f.ref;
      mesh.userData.layer = 'components';
      this.root.add(mesh);
      this._footprintMeshes.push(mesh);
      for (const p of (f.pads || []).slice(0, 64)) {
        const pw = Math.max(p.w || 0.5, 0.2);
        const ph = Math.max(p.h || 0.5, 0.2);
        const pad = new THREE.Mesh(new THREE.BoxGeometry(pw, 0.05, ph), padMat);
        pad.position.set(p.x - cx, thickness / 2 + 0.035, p.y - cy);
        pad.userData.layer = 'components';
        this.root.add(pad);
      }
    }

    this.span = Math.max(boardW, boardH);
    this.setView('fit');
  }

  setView(view) {
    const span = (this.span || 60) * Math.max(1, 0.8 / this.camera.aspect);
    if (view === 'top') this.camera.position.set(0, span * 1.6, span * 0.0001);
    else if (view === 'bottom') this.camera.position.set(0, -span * 1.6, span * 0.0001);
    else this.camera.position.set(span * 0.95, span * 1.05, span * 0.93);
    this.controls.target.set(0, 0, 0);
    this.controls.update();
  }

  zoom(factor) {
    this.camera.position.sub(this.controls.target).multiplyScalar(factor).add(this.controls.target);
    this.controls.update();
  }

  setLayers(layers) {
    this.root.children.forEach((mesh) => {
      mesh.visible = layers[mesh.userData.layer] !== false;
    });
  }

  setExplode(amount) {
    this.explode = amount;
    this._footprintMeshes.forEach((m, i) => {
      m.position.y = (m.userData.baseY || 1) + amount * (1 + (i % 5) * 0.35);
    });
  }

  exportGlb() {
    return new Promise((resolve, reject) => {
      const exporter = new GLTFExporter();
      exporter.parse(
        this.root,
        (result) => {
          if (result instanceof ArrayBuffer) {
            resolve(new Blob([result], { type: 'model/gltf-binary' }));
          } else {
            const json = JSON.stringify(result);
            resolve(new Blob([json], { type: 'model/gltf+json' }));
          }
        },
        (err) => reject(err),
        { binary: true }
      );
    });
  }

  exportPng() {
    this.renderer.render(this.scene, this.camera);
    return this.renderer.domElement.toDataURL('image/png');
  }
}

export function downloadBlob(blob, filename) {
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = filename;
  a.click();
  URL.revokeObjectURL(a.href);
}

export function downloadDataUrl(dataUrl, filename) {
  const a = document.createElement('a');
  a.href = dataUrl;
  a.download = filename;
  a.click();
}
