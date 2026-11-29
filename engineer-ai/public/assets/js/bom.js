import { api, downloadText } from './app.js';

const FIELDS = [
  { key: 'part_number', labels: ['part number', 'partnumber', 'mpn', 'pn', 'manufacturer part', 'part no', 'part_no', 'شماره قطعه'] },
  { key: 'manufacturer', labels: ['manufacturer', 'mfr', 'maker', 'brand', 'سازنده', 'تولیدکننده'] },
  { key: 'refdes', labels: ['refdes', 'ref des', 'designator', 'reference', 'refs', 'مرجع'] },
  { key: 'description', labels: ['description', 'desc', 'شرح', 'توضیحات'] },
  { key: 'qty', labels: ['qty', 'quantity', 'qnty', 'count', 'تعداد'] },
  { key: 'package', labels: ['package', 'pkg', 'پکیج'] },
  { key: 'value', labels: ['value', 'val', 'مقدار'] },
  { key: 'footprint', labels: ['footprint', 'fp', 'landpattern', 'فوت‌پرینت', 'فوتپرینت'] },
];

let bomRows = [];
let invRows = [];
let quoteRows = [];
let headers = [];
let columnMap = {};
let lastCompare = null;
let fuzzyDecisions = {}; // key: bom_index -> accept|reject

const $ = (s) => document.querySelector(s);

function normalizeHeader(h) {
  return String(h || '').trim().toLowerCase().replace(/[_\-]+/g, ' ');
}

function autoMap(hdrs) {
  const map = {};
  FIELDS.forEach((f) => {
    const hit = hdrs.findIndex((h) => f.labels.some((l) => normalizeHeader(h).includes(l) || normalizeHeader(h) === l));
    if (hit >= 0) map[f.key] = hit;
  });
  return map;
}

function sheetToMatrix(file) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = (e) => {
      try {
        const data = new Uint8Array(e.target.result);
        const wb = XLSX.read(data, { type: 'array' });
        const sheet = wb.Sheets[wb.SheetNames[0]];
        const rows = XLSX.utils.sheet_to_json(sheet, { header: 1, defval: '' });
        resolve(rows);
      } catch (err) {
        reject(err);
      }
    };
    reader.onerror = reject;
    reader.readAsArrayBuffer(file);
  });
}

function matrixToObjects(matrix, map) {
  if (!matrix.length) return [];
  const body = matrix.slice(1);
  return body
    .filter((r) => r.some((c) => String(c).trim() !== ''))
    .map((r) => {
      const o = {};
      Object.entries(map).forEach(([k, idx]) => {
        o[k] = r[idx] != null ? String(r[idx]).trim() : '';
      });
      if (o.qty) o.qty = parseFloat(String(o.qty).replace(',', '.')) || 0;
      return o;
    });
}

function renderMapping() {
  const box = $('#mappingBox');
  if (!box) return;
  box.innerHTML = '';
  FIELDS.forEach((f) => {
    const row = document.createElement('div');
    row.className = 'form-row';
    const label = document.createElement('label');
    label.textContent = f.key;
    const sel = document.createElement('select');
    sel.dataset.field = f.key;
    const opt0 = document.createElement('option');
    opt0.value = '';
    opt0.textContent = '— انتخاب ستون —';
    sel.append(opt0);
    headers.forEach((h, i) => {
      const o = document.createElement('option');
      o.value = String(i);
      o.textContent = h || `(ستون ${i + 1})`;
      if (columnMap[f.key] === i) o.selected = true;
      sel.append(o);
    });
    sel.addEventListener('change', () => {
      if (sel.value === '') delete columnMap[f.key];
      else columnMap[f.key] = Number(sel.value);
      rebuildBom();
    });
    row.append(label, sel);
    box.append(row);
  });
}

function rebuildBom() {
  bomRows = matrixToObjects(window.__bomMatrix || [], columnMap);
  $('#bomMeta').textContent = `${bomRows.length} ردیف پس از نگاشت ستون‌ها`;
}

async function loadBomFile(file) {
  const matrix = await sheetToMatrix(file);
  window.__bomMatrix = matrix;
  headers = (matrix[0] || []).map((h) => String(h));
  columnMap = autoMap(headers);
  renderMapping();
  rebuildBom();
  $('#consentNote').hidden = false;
}

async function loadSideFile(file, kind) {
  const matrix = await sheetToMatrix(file);
  const hdrs = (matrix[0] || []).map(String);
  const map = autoMap(hdrs);
  const rows = matrixToObjects(matrix, map);
  if (kind === 'inventory') {
    invRows = rows;
    $('#invMeta').textContent = `موجودی: ${rows.length} ردیف`;
  } else {
    quoteRows = rows;
    $('#quoteMeta').textContent = `پیش‌فاکتور: ${rows.length} ردیف`;
  }
}

function statusClass(s) {
  if (s === 'ok') return 'status-ok';
  if (s === 'missing') return 'status-missing';
  if (s === 'shortage') return 'status-shortage';
  if (s === 'fuzzy_pending') return 'status-fuzzy';
  return 'status-exact';
}

function renderResults(data) {
  lastCompare = data;
  const tbody = $('#resultBody');
  tbody.innerHTML = '';
  (data.results || []).forEach((r) => {
    const tr = document.createElement('tr');
    const decision = fuzzyDecisions[r.bom_index];
    let fuzzyCell = '—';
    if (r.requires_confirm) {
      fuzzyCell = `<button type="button" data-i="${r.bom_index}" data-d="accept" class="btn btn-sm btn-primary fuzzy-btn">تأیید</button>
        <button type="button" data-i="${r.bom_index}" data-d="reject" class="btn btn-sm btn-secondary fuzzy-btn">رد</button>`;
      if (decision) fuzzyCell = `<span class="status-pill ${decision === 'accept' ? 'status-ok' : 'status-missing'}">${decision}</span>`;
    }
    tr.innerHTML = `
      <td class="mono">${escapeHtml(r.part_number || '')}</td>
      <td><span class="status-pill ${statusClass(r.match_level === 'exact' ? 'exact' : r.status)}">${escapeHtml(r.match_level)}</span></td>
      <td><span class="status-pill ${statusClass(r.status)}">${escapeHtml(r.status)}</span></td>
      <td>${r.needed_qty}</td>
      <td>${r.available_qty}</td>
      <td>${r.shortage}</td>
      <td>${r.manufacturer_mismatch ? '⚠' : '—'}</td>
      <td>${fuzzyCell}</td>`;
    tbody.append(tr);
  });

  tbody.querySelectorAll('.fuzzy-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      fuzzyDecisions[btn.dataset.i] = btn.dataset.d;
      renderResults(lastCompare);
    });
  });

  const dup = (data.duplicates || []).length;
  const sim = (data.similar || []).length;
  $('#summaryBox').innerHTML = `
    <p>تکراری‌ها: <strong>${dup}</strong> · مشابه (نیاز به بررسی): <strong>${sim}</strong></p>
    <p class="muted small">Fuzzy هرگز خودکار قبول نمی‌شود — دکمه تأیید/رد را بزنید.</p>`;
}

function escapeHtml(s) {
  return String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function exportCsv() {
  if (!lastCompare) return;
  const lines = [['part_number', 'match_level', 'status', 'needed', 'available', 'shortage', 'fuzzy_decision'].join(',')];
  lastCompare.results.forEach((r) => {
    lines.push([
      JSON.stringify(r.part_number || ''),
      r.match_level,
      r.status,
      r.needed_qty,
      r.available_qty,
      r.shortage,
      fuzzyDecisions[r.bom_index] || '',
    ].join(','));
  });
  downloadText('bom-analysis.csv', lines.join('\n'));
}

function exportPrintable() {
  const w = window.open('', '_blank');
  w.document.write(`<html lang="fa" dir="rtl"><head><title>BOM Report</title>
    <style>body{font-family:Tahoma;padding:24px} table{border-collapse:collapse;width:100%} td,th{border:1px solid #ccc;padding:6px;font-size:12px}</style>
    </head><body><h1>گزارش BOM — مهندس‌یار</h1>${$('#resultTable').outerHTML}</body></html>`);
  w.document.close();
  w.print();
}

function setupDrop(zoneId, inputId, handler) {
  const zone = $(zoneId);
  const input = $(inputId);
  if (!zone || !input) return;
  zone.addEventListener('click', () => input.click());
  zone.addEventListener('dragover', (e) => { e.preventDefault(); zone.classList.add('dragover'); });
  zone.addEventListener('dragleave', () => zone.classList.remove('dragover'));
  zone.addEventListener('drop', async (e) => {
    e.preventDefault();
    zone.classList.remove('dragover');
    const f = e.dataTransfer.files?.[0];
    if (f) await handler(f);
  });
  input.addEventListener('change', async () => {
    const f = input.files?.[0];
    if (f) await handler(f);
  });
}

setupDrop('#bomDrop', '#bomFile', loadBomFile);
setupDrop('#invDrop', '#invFile', (f) => loadSideFile(f, 'inventory'));
setupDrop('#quoteDrop', '#quoteFile', (f) => loadSideFile(f, 'quote'));

$('#btnAnalyze')?.addEventListener('click', async () => {
  if (!bomRows.length) {
    alert('ابتدا BOM را بارگذاری و ستون‌ها را نگاشت کنید.');
    return;
  }
  const compareAgainst = invRows.length ? invRows : quoteRows;
  if (!compareAgainst.length) {
    // Still run duplicate/similar via server with empty inventory
  }
  $('#btnAnalyze').disabled = true;
  const res = await api('/api/bom.php', {
    action: 'compare',
    bom: bomRows,
    inventory: compareAgainst,
  });
  $('#btnAnalyze').disabled = false;
  if (!res.ok) {
    alert(res.error || 'خطا');
    return;
  }
  fuzzyDecisions = {};
  renderResults(res);
});

$('#btnExportCsv')?.addEventListener('click', exportCsv);
$('#btnExportPrint')?.addEventListener('click', exportPrintable);

$('#btnSendAi')?.addEventListener('click', async () => {
  if (!$('#consentAi')?.checked) {
    alert('برای ارسال به AI باید رضایت را تأیید کنید.');
    return;
  }
  if (!lastCompare) {
    alert('ابتدا تحلیل را اجرا کنید.');
    return;
  }
  const issues = (lastCompare.results || []).filter((r) => r.status !== 'ok').slice(0, 80);
  const ctx = JSON.stringify({ issues, duplicates: lastCompare.duplicates }, null, 0);
  const res = await api('/api/ai.php', {
    action: 'copilot',
    consent: true,
    message: 'خلاصه مشکلات BOM را به فارسی بگو و پیشنهاد جایگزین کلی (بدون ادعای موجودی فروشنده) بده.',
    context: ctx,
  });
  $('#aiOut').textContent = res.ok ? res.text : (res.error || 'خطا');
});
