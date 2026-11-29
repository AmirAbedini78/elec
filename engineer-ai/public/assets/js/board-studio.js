import { parseKicadPcb } from './native/kicad-parse.js?studio=2';
import { pcbToSvg } from './native/pcb-svg.js?studio=2';

const studio = document.querySelector('.board-studio');
if (studio) void mount(studio);

async function mount(root) {
  const find = (selector) => root.querySelector(selector);
  const three = find('#board-three');
  const two = find('#board-two');
  const status = find('#board-state');
  const exportButton = find('#board-glb');
  const explode = find('#board-explode');
  const parts = find('#board-parts');
  const demo = '/assets/demo/DemoBoard.kicad_pcb';
  const layerLabels = { 'F.Cu': 'مس روی برد', 'B.Cu': 'مس پشت برد', via: 'ویاها', components: 'قطعات و پایه‌ها' };
  const layers = Object.fromEntries(Object.keys(layerLabels).map((key) => [key, true]));
  let viewer, renderer, model, selected, currentViewBox, drag;
  let mode = '3d';
  let loadId = 0;
  const watcher = new MutationObserver(() => {
    if (root.isConnected) return;
    watcher.disconnect();
    viewer?.dispose();
    ++loadId;
  });
  watcher.observe(root.closest('.engineering-workspace'), { childList: true, subtree: true });

  function render2d() {
    if (!model) return;
    two.innerHTML = pcbToSvg(model, { padding: 4, layers, selected });
    if (currentViewBox) two.firstElementChild?.setAttribute('viewBox', currentViewBox.join(' '));
  }

  function chooseMode(next) {
    mode = next === '3d' && !viewer && model ? '2d' : next;
    three.hidden = mode !== '3d';
    two.hidden = mode !== '2d';
    explode.disabled = mode !== '3d';
    exportButton.disabled = !viewer;
    root.querySelectorAll('[data-mode]').forEach((button) => {
      button.setAttribute('aria-pressed', String(button.dataset.mode === mode));
      if (button.dataset.mode === '3d') button.disabled = Boolean(model && !viewer);
    });
    root.querySelectorAll('[data-camera="top"],[data-camera="bottom"]').forEach((button) => { button.disabled = mode !== '3d'; });
    if (mode === '2d') render2d();
  }

  function setPart(ref) {
    selected = ref;
    parts.querySelectorAll('button').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.ref === ref)));
    if (mode === '2d') render2d();
    else if (viewer) {
      const part = viewer.root.children.find((mesh) => mesh.userData.ref === ref);
      if (part) {
        const offset = viewer.camera.position.clone().sub(viewer.controls.target);
        viewer.controls.target.copy(part.position);
        viewer.camera.position.copy(part.position).add(offset);
        viewer.controls.update();
      }
    }
  }

  async function load(read, name) {
    const id = ++loadId;
    status.textContent = 'در حال خواندن داده برد…';
    try {
      const text = await read();
      if (id !== loadId) return;
      const parsed = parseKicadPcb(text);
      if (!parsed.ok || !Number.isFinite(parsed.bounds?.w) || !Number.isFinite(parsed.bounds?.h)) throw new Error('فایل برد KiCad معتبر نیست.');
      if (parsed.footprints.length > 2500 || parsed.tracks.length > 8000) throw new Error('برد برای پیش‌نمایش مرورگر بیش از حد بزرگ است.');
      model = parsed;
      currentViewBox = null;
      selected = null;
      explode.value = '0';
      find('#board-title').textContent = name;
      const metrics = [
        ['ابعاد برد', `${parsed.bounds.w.toFixed(1)} × ${parsed.bounds.h.toFixed(1)} mm`],
        ['قطعات', String(parsed.footprints.length)], ['مسیر و ویا', String(parsed.tracks.length)],
      ];
      find('#board-metrics').replaceChildren(...metrics.map(([label, value]) => {
        const line = document.createElement('div');
        const key = document.createElement('dt');
        const data = document.createElement('dd');
        key.textContent = label;
        data.textContent = value;
        data.dir = 'ltr';
        line.append(key, data);
        return line;
      }));
      parts.replaceChildren(...parsed.footprints.filter((part) => part.ref).map((part) => {
        const item = document.createElement('li');
        const button = document.createElement('button');
        button.type = 'button';
        button.dataset.ref = part.ref;
        button.setAttribute('aria-pressed', 'false');
        button.textContent = [part.ref, part.value].filter(Boolean).join(' · ');
        item.append(button);
        return item;
      }));
      try {
        renderer ??= await import('./native/pcb-3d.js?studio=2');
        if (id !== loadId) return;
        three.hidden = false;
        viewer ??= new renderer.Pcb3DViewer(three);
        viewer.loadPcb(model);
        viewer.setLayers(layers);
        status.textContent = 'برای چرخاندن برد در نمای سه‌بعدی، آن را بکشید. نمای دوبعدی هم قابل بزرگ‌نمایی و جابه‌جایی است.';
      } catch {
        viewer?.dispose();
        viewer = null;
        status.textContent = 'نمای سه‌بعدی در این مرورگر در دسترس نیست؛ داده برد در نمای دوبعدی باز شد.';
      }
      chooseMode(viewer ? '3d' : '2d');
    } catch (error) {
      if (id === loadId) status.textContent = error.message || 'باز کردن فایل ممکن نشد.';
    }
  }

  const loadDemo = () => load(async () => {
    const response = await fetch(demo);
    if (!response.ok) throw new Error('برد نمونه بارگیری نشد.');
    return response.text();
  }, 'برد نمونه مهندس‌یار');

  const getBox = () => (two.firstElementChild?.getAttribute('viewBox') || '').trim().split(/\s+/).map(Number);
  const applyBox = (box) => {
    currentViewBox = box;
    two.firstElementChild?.setAttribute('viewBox', box.join(' '));
  };
  function zoom(factor) {
    if (mode === '3d') { viewer?.zoom(factor); return; }
    const [x, y, width, height] = getBox();
    if (!width || width * factor < model.bounds.w / 20 || width * factor > (model.bounds.w + 8) * 10) return;
    applyBox([x + width * (1 - factor) / 2, y + height * (1 - factor) / 2, width * factor, height * factor]);
  }
  const svgPoint = (event) => {
    const svg = two.firstElementChild;
    const matrix = svg?.getScreenCTM();
    return matrix ? new DOMPoint(event.clientX, event.clientY).matrixTransform(matrix.inverse()) : null;
  };
  two.addEventListener('pointerdown', (event) => {
    const p = svgPoint(event);
    if (!p || event.button !== 0) return;
    const ref = event.target.closest('[data-part]')?.dataset.part;
    drag = { p, box: getBox(), ref, screenX: event.clientX, screenY: event.clientY };
    two.setPointerCapture(event.pointerId);
  });
  two.addEventListener('pointermove', (event) => {
    if (!drag) return;
    const p = svgPoint(event);
    if (!p) return;
    const [x, y, width, height] = getBox();
    applyBox([x + drag.p.x - p.x, y + drag.p.y - p.y, width, height]);
  });
  two.addEventListener('pointerup', (event) => {
    if (drag?.ref && Math.hypot(event.clientX - drag.screenX, event.clientY - drag.screenY) < 5) setPart(drag.ref);
    drag = null;
  });
  two.addEventListener('pointercancel', () => { drag = null; });
  root.addEventListener('click', (event) => {
    const button = event.target.closest('button');
    if (!button) return;
    if (button.dataset.mode) chooseMode(button.dataset.mode);
    if (button.dataset.camera) {
      if (mode === '3d') viewer?.setView(button.dataset.camera);
      else { currentViewBox = null; render2d(); }
    }
    if (button.dataset.zoom && model) zoom(button.dataset.zoom === 'in' ? 0.8 : 1.25);
    if (button.dataset.ref) setPart(button.dataset.ref);
  });
  const layerBox = find('#board-layers');
  for (const [key, label] of Object.entries(layerLabels)) {
    const row = document.createElement('label');
    const toggle = document.createElement('input');
    toggle.type = 'checkbox';
    toggle.checked = true;
    toggle.addEventListener('change', () => {
      layers[key] = toggle.checked;
      viewer?.setLayers(layers);
      if (mode === '2d') render2d();
    });
    row.append(toggle, label);
    layerBox.append(row);
  }
  explode.addEventListener('input', () => viewer?.setExplode(Number(explode.value)));
  exportButton.addEventListener('click', async () => {
    if (!viewer || !renderer) return;
    exportButton.disabled = true;
    try { renderer.downloadBlob(await viewer.exportGlb(), 'board.glb'); }
    catch { status.textContent = 'ساخت فایل سه‌بعدی ممکن نشد.'; }
    finally { exportButton.disabled = !viewer; }
  });
  find('#board-local-file').addEventListener('change', (event) => {
    const [file] = event.target.files;
    event.target.value = '';
    if (!file) return;
    if (!/\.kicad_pcb$/i.test(file.name) || file.size > 5 * 1024 * 1024) {
      status.textContent = 'فایل KiCad با پسوند .kicad_pcb و حداکثر ۵ مگابایت انتخاب کنید.';
      return;
    }
    void load(() => file.text(), file.name);
  });
  find('#board-reset').addEventListener('click', () => void loadDemo());
  chooseMode('3d');
  await loadDemo();
}
