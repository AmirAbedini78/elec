import { api } from './app.js';

let pagesA = [];
let pagesB = [];
let active = 'a';

const $ = (s) => document.querySelector(s);

async function loadPdfJs() {
  const pdfjs = await import('/assets/vendor/pdfjs/pdf.min.mjs');
  pdfjs.GlobalWorkerOptions.workerSrc = '/assets/vendor/pdfjs/pdf.worker.min.mjs';
  return pdfjs;
}

async function extractPdf(file) {
  const pdfjs = await loadPdfJs();
  const buf = await file.arrayBuffer();
  const doc = await pdfjs.getDocument({ data: buf }).promise;
  const pages = [];
  let totalChars = 0;
  for (let i = 1; i <= doc.numPages; i++) {
    const page = await doc.getPage(i);
    const content = await page.getTextContent();
    const text = content.items.map((it) => it.str).join(' ');
    totalChars += text.length;
    pages.push({ page: i, text });
  }
  return { pages, pageCount: doc.numPages, totalChars, scannedLikely: totalChars < 40 };
}

function setMeta(which, info, name) {
  const el = $(which === 'a' ? '#metaA' : '#metaB');
  let msg = `${name} — ${info.pageCount} صفحه، حدود ${info.totalChars} کاراکتر متن.`;
  if (info.scannedLikely) {
    msg += ' ⚠ متن قابل استخراج بسیار کم است؛ احتمالاً اسکن/تصویری. OCR در این نسخه فعال نیست.';
  }
  el.textContent = msg;
  el.className = info.scannedLikely ? 'alert alert-warn' : 'muted small';
  el.style.width = 'auto';
}

$('#pdfA')?.addEventListener('change', async (e) => {
  const f = e.target.files?.[0];
  if (!f) return;
  $('#metaA').textContent = 'در حال استخراج متن…';
  const info = await extractPdf(f);
  pagesA = info.pages;
  setMeta('a', info, f.name);
});

$('#pdfB')?.addEventListener('change', async (e) => {
  const f = e.target.files?.[0];
  if (!f) return;
  $('#metaB').textContent = 'در حال استخراج متن…';
  const info = await extractPdf(f);
  pagesB = info.pages;
  setMeta('b', info, f.name);
});

function provider() {
  return $('#provider')?.value || 'auto';
}

function consentOk() {
  return !!$('#consentDs')?.checked;
}

$('#btnAsk')?.addEventListener('click', async () => {
  if (!consentOk()) return alert('رضایت ارسال به AI لازم است.');
  if (!pagesA.length) return alert('دیتاشیت A را بارگذاری کنید.');
  const q = $('#question').value.trim();
  if (!q) return alert('سوال را بنویسید.');
  $('#out').textContent = '…';
  const res = await api('/api/ai.php', {
    action: 'datasheet_ask',
    pages: pagesA.slice(0, 40).map((p) => ({ page: p.page, text: p.text.slice(0, 6000) })),
    question: q,
    consent: true,
    provider: provider(),
  });
  $('#out').textContent = res.ok ? res.text : (res.error || 'خطا');
});

$('#btnExtract')?.addEventListener('click', async () => {
  if (!consentOk()) return alert('رضایت لازم است.');
  if (!pagesA.length) return alert('دیتاشیت A لازم است.');
  $('#out').textContent = '…';
  const res = await api('/api/ai.php', {
    action: 'datasheet_extract',
    pages: pagesA.slice(0, 30).map((p) => ({ page: p.page, text: p.text.slice(0, 5000) })),
    consent: true,
    provider: provider(),
  });
  if (res.ok) {
    $('#out').textContent = JSON.stringify(res.json || res.text, null, 2);
  } else {
    $('#out').textContent = res.error || 'خطا';
  }
});

$('#btnCompare')?.addEventListener('click', async () => {
  if (!consentOk()) return alert('رضایت لازم است.');
  if (!pagesA.length || !pagesB.length) return alert('هر دو دیتاشیت لازم است.');
  $('#out').textContent = '…';
  const res = await api('/api/ai.php', {
    action: 'datasheet_compare',
    pages_a: pagesA.slice(0, 20).map((p) => ({ page: p.page, text: p.text.slice(0, 4000) })),
    pages_b: pagesB.slice(0, 20).map((p) => ({ page: p.page, text: p.text.slice(0, 4000) })),
    consent: true,
    provider: provider(),
  });
  $('#out').textContent = res.ok ? res.text : (res.error || 'خطا');
});

$('#btnSearch')?.addEventListener('click', async () => {
  const q = $('#searchQ').value.trim();
  if (!q || !pagesA.length) return;
  // Local search first (no AI)
  const local = [];
  const ql = q.toLowerCase();
  pagesA.forEach((p) => {
    const idx = p.text.toLowerCase().indexOf(ql);
    if (idx >= 0) {
      local.push({ page: p.page, snippet: p.text.slice(Math.max(0, idx - 40), idx + q.length + 80) });
    }
  });
  $('#searchOut').innerHTML = local.slice(0, 30).map((h) =>
    `<div class="file"><strong>ص ${h.page}</strong> — ${escapeHtml(h.snippet)}</div>`
  ).join('') || '<div class="muted">موردی یافت نشد.</div>';
});

function escapeHtml(s) {
  return String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

// Load provider list (no keys)
api('/api/ai.php', { action: 'providers' }).then((res) => {
  const sel = $('#provider');
  if (!sel || !res.ok) return;
  if (!res.providers?.length) {
    $('#aiStatus').textContent = 'کلید AI روی سرور تنظیم نشده است.';
    $('#aiStatus').className = 'alert alert-warn';
    $('#aiStatus').style.width = 'auto';
  } else {
    res.providers.forEach((p) => {
      const o = document.createElement('option');
      o.value = p.id;
      o.textContent = `${p.label} (${p.model})`;
      sel.append(o);
    });
  }
});
