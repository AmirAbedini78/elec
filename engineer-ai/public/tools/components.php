<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/app/Core/bootstrap.php';

use Myar\Helpers\View;

require_login();

ob_start();
?>
<div class="container" style="padding:1.5rem 0 3rem">
  <div class="section-head">
    <h2>Component Finder</h2>
    <p>جستجو و فیلتر روی لیست قطعات محلی شما (CSV/XLSX). داده به سرور/AI ارسال نمی‌شود مگر رضایت جداگانه.</p>
  </div>

  <div class="panel">
    <div class="dropzone" id="compDrop">بارگذاری لیست قطعات / BOM</div>
    <input type="file" id="compFile" accept=".csv,.xlsx,.xls" hidden>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:.75rem;margin-top:1rem">
      <div class="form-row" style="margin:0"><label>جستجو</label><input id="q" placeholder="PN / شرح / سازنده"></div>
      <div class="form-row" style="margin:0"><label>Package</label><input id="pkg" placeholder="مثلاً SOIC-8"></div>
      <div class="form-row" style="margin:0"><label>سازنده</label><input id="mfr" placeholder=""></div>
    </div>
    <p class="muted small" id="compMeta"></p>
    <div class="table-wrap" style="margin-top:1rem">
      <table class="data">
        <thead><tr><th>PN</th><th>Manufacturer</th><th>Description</th><th>Package</th><th>Value</th><th>Qty</th></tr></thead>
        <tbody id="compBody"></tbody>
      </table>
    </div>
  </div>
</div>
<script src="/assets/vendor/xlsx/xlsx.full.min.js"></script>
<script type="module">
const FIELDS = {
  part_number: ['part number','mpn','pn','part no'],
  manufacturer: ['manufacturer','mfr'],
  description: ['description','desc'],
  package: ['package','pkg'],
  value: ['value'],
  qty: ['qty','quantity'],
};
let rows = [];
function norm(h){return String(h||'').toLowerCase().replace(/[_\-]+/g,' ')}
function mapHeaders(hdrs){
  const map={};
  Object.entries(FIELDS).forEach(([k,labs])=>{
    const i=hdrs.findIndex(h=>labs.some(l=>norm(h).includes(l)));
    if(i>=0) map[k]=i;
  });
  return map;
}
function parse(file){
  return new Promise((resolve,reject)=>{
    const r=new FileReader();
    r.onload=e=>{
      const wb=XLSX.read(new Uint8Array(e.target.result),{type:'array'});
      const m=XLSX.utils.sheet_to_json(wb.Sheets[wb.SheetNames[0]],{header:1,defval:''});
      const hdrs=(m[0]||[]).map(String);
      const map=mapHeaders(hdrs);
      const out=m.slice(1).filter(r=>r.some(c=>String(c).trim()!=='')).map(r=>{
        const o={};
        Object.entries(map).forEach(([k,i])=>o[k]=String(r[i]??'').trim());
        return o;
      });
      resolve(out);
    };
    r.onerror=reject;
    r.readAsArrayBuffer(file);
  });
}
function render(){
  const q=document.getElementById('q').value.trim().toLowerCase();
  const pkg=document.getElementById('pkg').value.trim().toLowerCase();
  const mfr=document.getElementById('mfr').value.trim().toLowerCase();
  const filtered=rows.filter(r=>{
    if(pkg && !(r.package||'').toLowerCase().includes(pkg)) return false;
    if(mfr && !(r.manufacturer||'').toLowerCase().includes(mfr)) return false;
    if(!q) return true;
    const blob=[r.part_number,r.manufacturer,r.description,r.value].join(' ').toLowerCase();
    return blob.includes(q);
  }).slice(0,500);
  document.getElementById('compMeta').textContent=`نمایش ${filtered.length} از ${rows.length}`;
  document.getElementById('compBody').innerHTML=filtered.map(r=>`<tr>
    <td class="mono">${esc(r.part_number||'')}</td><td>${esc(r.manufacturer||'')}</td>
    <td>${esc(r.description||'')}</td><td>${esc(r.package||'')}</td>
    <td>${esc(r.value||'')}</td><td>${esc(r.qty||'')}</td></tr>`).join('');
}
function esc(s){return String(s).replace(/[&<>"']/g,c=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[c]))}
const drop=document.getElementById('compDrop');
const input=document.getElementById('compFile');
drop.addEventListener('click',()=>input.click());
input.addEventListener('change',async()=>{
  rows=await parse(input.files[0]);
  render();
});
['q','pkg','mfr'].forEach(id=>document.getElementById(id).addEventListener('input',render));
</script>
<?php
View::render('Component Finder', ob_get_clean());
