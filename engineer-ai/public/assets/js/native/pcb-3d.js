/**
 * Interactive 3D PCB viewer + GLB/PNG export (Three.js vendored).
 * Label: موتور بومی مهندس‌یار — نه رندر رسمی KiCad.
 */
import * as THREE from '/assets/vendor/three/three.module.min.js';
import { OrbitControls } from '/assets/vendor/three/OrbitControls.js';
import { GLTFExporter } from '/assets/vendor/three/GLTFExporter.js';

export class Pcb3DViewer {
  constructor(container, opts = {}) {
    this.container = container;
    this.disclaimer = 'موتور بومی مهندس‌یار (بدون KiCad CLI) — مدل تقریبی سه‌بعدی';
    this.explode = 0;
    this._footprintMeshes = [];
    const w = container.clientWidth || 640;
    const h = opts.height || 420;
    this.scene = new THREE.Scene();
    this.scene.background = new THREE.Color(0x0a101a);
    this.camera = new THREE.PerspectiveCamera(45, w / h, 0.1, 5000);
    this.camera.position.set(80, 80, 80);
    this.renderer = new THREE.WebGLRenderer({ antialias: true, preserveDrawingBuffer: true });
    this.renderer.setSize(w, h);
    this.renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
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
      requestAnimationFrame(tick);
      this.controls.update();
      this.renderer.render(this.scene, this.camera);
    };
    tick();
    window.addEventListener('resize', () => this._onResize());
  }

  _onResize() {
    const w = this.container.clientWidth || 640;
    const h = this.renderer.domElement.height;
    this.camera.aspect = w / h;
    this.camera.updateProjectionMatrix();
    this.renderer.setSize(w, h);
  }

  dispose() {
    this._running = false;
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
    const thickness = 1.6;

    // substrate
    const boardGeom = new THREE.BoxGeometry(boardW, thickness, boardH);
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
        this.root.add(v);
        // annular ring discs
        const ring = new THREE.Mesh(new THREE.CylinderGeometry(r * 1.15, r * 1.15, 0.04, 12), cuTop);
        ring.position.set(t.start.x - cx, thickness / 2 + 0.02, t.start.y - cy);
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
      this.root.add(mesh);
      this._footprintMeshes.push(mesh);
      for (const p of (f.pads || []).slice(0, 64)) {
        const pw = Math.max(p.w || 0.5, 0.2);
        const ph = Math.max(p.h || 0.5, 0.2);
        const pad = new THREE.Mesh(new THREE.BoxGeometry(pw, 0.05, ph), padMat);
        pad.position.set(p.x - cx, thickness / 2 + 0.035, p.y - cy);
        this.root.add(pad);
      }
    }

    const span = Math.max(boardW, boardH);
    this.camera.position.set(span * 0.9, span * 0.8, span * 0.9);
    this.controls.target.set(0, 0, 0);
    this.controls.update();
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