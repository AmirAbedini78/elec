import { api } from './app.js';

const $ = (s) => document.querySelector(s);
let samples = [];
let times = [];

function parseCsv(text) {
  const lines = text.trim().split(/\r?\n/).filter(Boolean);
  if (!lines.length) return { t: [], y: [] };
  const rows = lines.map((l) => l.split(/[,;\t]/).map((c) => c.trim()));
  const start = /[a-zA-Zا-ی]/.test(rows[0][0]) ? 1 : 0;
  const t = [];
  const y = [];
  for (let i = start; i < rows.length; i++) {
    const r = rows[i];
    if (r.length >= 2) {
      t.push(parseFloat(r[0]));
      y.push(parseFloat(r[1]));
    } else if (r.length === 1) {
      t.push(i - start);
      y.push(parseFloat(r[0]));
    }
  }
  return { t: t.filter((v) => !Number.isNaN(v)), y: y.filter((v) => !Number.isNaN(v)) };
}

function stats(arr) {
  const n = arr.length;
  if (!n) return null;
  let min = arr[0], max = arr[0], sum = 0;
  for (const v of arr) { min = Math.min(min, v); max = Math.max(max, v); sum += v; }
  const mean = sum / n;
  let vsum = 0;
  for (const v of arr) vsum += (v - mean) ** 2;
  return { n, min, max, mean, std: Math.sqrt(vsum / n), pp: max - min };
}

/** Radix-2 Cooley–Tukey FFT (real input → magnitude spectrum) */
function fftMag(realIn) {
  let n = 1;
  while (n < realIn.length) n <<= 1;
  n = Math.min(n, 4096);
  const re = new Float64Array(n);
  const im = new Float64Array(n);
  for (let i = 0; i < Math.min(n, realIn.length); i++) re[i] = realIn[i];
  // bit reverse
  for (let i = 1, j = 0; i < n; i++) {
    let bit = n >> 1;
    for (; j & bit; bit >>= 1) j ^= bit;
    j ^= bit;
    if (i < j) { const tr = re[i]; re[i] = re[j]; re[j] = tr; }
  }
  for (let len = 2; len <= n; len <<= 1) {
    const ang = -2 * Math.PI / len;
    const wlenRe = Math.cos(ang), wlenIm = Math.sin(ang);
    for (let i = 0; i < n; i += len) {
      let wRe = 1, wIm = 0;
      for (let j = 0; j < len / 2; j++) {
        const uRe = re[i + j], uIm = im[i + j];
        const vRe = re[i + j + len / 2] * wRe - im[i + j + len / 2] * wIm;
        const vIm = re[i + j + len / 2] * wIm + im[i + j + len / 2] * wRe;
        re[i + j] = uRe + vRe; im[i + j] = uIm + vIm;
        re[i + j + len / 2] = uRe - vRe; im[i + j + len / 2] = uIm - vIm;
        const nWRe = wRe * wlenRe - wIm * wlenIm;
        wIm = wRe * wlenIm + wIm * wlenRe;
        wRe = nWRe;
      }
    }
  }
  const mag = [];
  for (let i = 0; i < n / 2; i++) mag.push(Math.hypot(re[i], im[i]) / n);
  return mag;
}

function draw(canvas, data, color = '#2bb0a6') {
  const ctx = canvas.getContext('2d');
  const w = canvas.width, h = canvas.height;
  ctx.fillStyle = '#0a101a';
  ctx.fillRect(0, 0, w, h);
  if (!data.length) return;
  const min = Math.min(...data), max = Math.max(...data);
  const span = (max - min) || 1;
  ctx.strokeStyle = color;
  ctx.lineWidth = 1.5;
  ctx.beginPath();
  data.forEach((v, i) => {
    const x = (i / (data.length - 1)) * (w - 20) + 10;
    const y = h - 10 - ((v - min) / span) * (h - 20);
    if (i === 0) ctx.moveTo(x, y); else ctx.lineTo(x, y);
  });
  ctx.stroke();
  ctx.fillStyle = '#8fa0b6';
  ctx.font = '12px JetBrains Mono, monospace';
  ctx.fillText(`min ${min.toFixed(3)}  max ${max.toFixed(3)}`, 12, 16);
}

$('#csvFile')?.addEventListener('change', async (e) => {
  const f = e.target.files?.[0];
  if (!f) return;
  const parsed = parseCsv(await f.text());
  times = parsed.t;
  samples = parsed.y;
  const s = stats(samples);
  $('#meta').textContent = s ? `${s.n} نمونه | mean=${s.mean.toFixed(4)} std=${s.std.toFixed(4)} p-p=${s.pp.toFixed(4)}` : 'خالی';
  draw($('#wave'), samples.slice(0, 8000));
  const mag = fftMag(samples.slice(0, 4096));
  draw($('#fft'), mag, '#c47a3a');
});

$('#btnServerStats')?.addEventListener('click', async () => {
  if (!samples.length) return alert('CSV لازم است');
  const res = await api('/api/signal.php', { action: 'stats', samples: samples.slice(0, 20000) });
  $('#serverOut').textContent = JSON.stringify(res, null, 2);
});

$('#btnHeavy')?.addEventListener('click', async () => {
  const res = await api('/api/signal.php', { action: 'heavy_dsp', payload: { note: 'client asks heavy DSP' } });
  $('#serverOut').textContent = JSON.stringify(res, null, 2);
});

api('/api/signal.php', { action: 'status' }).catch(() => {});