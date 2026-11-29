<?php if (!isset($sections)) { http_response_code(404); exit; } ?>
<section class="board-studio" aria-labelledby="board-studio-title">
  <header class="board-studio-head">
    <div><h1 id="board-studio-title">استودیو طراحی برد</h1><p>برد نمونه را بررسی کنید یا فایل KiCad خودتان را باز کنید.</p></div>
    <label class="board-upload">باز کردن فایل KiCad <input type="file" id="board-local-file" accept=".kicad_pcb"></label>
  </header>
  <div class="board-studio-grid">
    <section class="board-stage" aria-label="نمای تعاملی برد">
      <div class="board-toolbar">
        <div class="board-mode" role="group" aria-label="نوع نمایش">
          <button type="button" data-mode="3d" aria-pressed="true">سه‌بعدی</button>
          <button type="button" data-mode="2d" aria-pressed="false">دوبعدی</button>
        </div>
        <div class="board-camera" role="group" aria-label="کنترل نما">
          <button type="button" data-camera="fit">نمای کامل</button>
          <button type="button" data-camera="top">بالا</button>
          <button type="button" data-camera="bottom">پایین</button>
          <button type="button" data-zoom="in" aria-label="بزرگ‌نمایی">+</button>
          <button type="button" data-zoom="out" aria-label="کوچک‌نمایی">−</button>
        </div>
      </div>
      <div id="board-viewport" class="board-viewport" aria-label="برد پروژه">
        <div id="board-three"></div>
        <div id="board-two" hidden></div>
      </div>
      <p id="board-state" class="board-state" role="status">در حال بارگذاری برد نمونه…</p>
    </section>
    <aside class="board-inspector">
      <div class="board-inspector-head"><h2 id="board-title">برد نمونه مهندس‌یار</h2><button type="button" id="board-reset">بازگشت به نمونه</button></div>
      <dl id="board-metrics" class="board-metrics"></dl>
      <section class="board-control-section">
        <h3>لایه‌های قابل مشاهده</h3>
        <div id="board-layers" class="board-layers"></div>
        <label class="board-explode" for="board-explode">فاصله قطعات از برد</label>
        <input id="board-explode" type="range" min="0" max="10" value="0" step="0.25">
      </section>
      <details class="board-control-section" open><summary>قطعات برد</summary><ul id="board-parts" class="board-parts"></ul></details>
      <button type="button" id="board-glb" disabled>دریافت مدل GLB</button>
      <p class="board-note">نمای سه‌بعدی از داده برد و ابعاد تقریبی قطعات ساخته می‌شود.</p>
    </aside>
  </div>
</section>
<script type="module" data-workspace-repeat src="/assets/js/board-studio.js"></script>
