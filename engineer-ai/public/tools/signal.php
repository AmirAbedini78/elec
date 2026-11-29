<?php
declare(strict_types=1);
require_once dirname(__DIR__, 3) . '/app/Core/bootstrap.php';
use Myar\Helpers\View;
use Myar\Services\Signal\SignalAnalyzer;
require_login();
$st = SignalAnalyzer::workerStatus();
ob_start();
?>
<div class="container" style="padding:1.5rem 0 3rem">
  <div class="section-head">
    <h2>Signal Analyzer</h2>
    <p>آمار و رسم موج/FFT ساده در مرورگر. DSP سنگین فقط با Worker.</p>
  </div>
  <div class="worker-banner"><span>⚙</span><div><?= e($st['message']) ?></div></div>
  <div class="panel">
    <input type="file" id="csvFile" accept=".csv,.txt">
    <p class="muted small" id="meta" style="margin-top:.75rem"></p>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-top:1rem" class="sig-grid">
      <div><h3>Waveform</h3><canvas id="wave" width="520" height="220" style="width:100%;background:#0a101a;border-radius:10px;border:1px solid var(--line)"></canvas></div>
      <div><h3>FFT (magnitude)</h3><canvas id="fft" width="520" height="220" style="width:100%;background:#0a101a;border-radius:10px;border:1px solid var(--line)"></canvas></div>
    </div>
    <style>@media(max-width:800px){.sig-grid{grid-template-columns:1fr!important}}</style>
    <div style="margin-top:1rem;display:flex;gap:.5rem;flex-wrap:wrap">
      <button class="btn btn-secondary" type="button" id="btnServerStats">آمار سرور (اختیاری)</button>
      <button class="btn btn-secondary" type="button" id="btnHeavy" <?= !empty($st['heavy_dsp_available']) ? '' : 'disabled' ?>>DSP سنگین Worker</button>
    </div>
    <pre id="serverOut" class="kicad-tree" style="margin-top:1rem;white-space:pre-wrap"></pre>
  </div>
</div>
<script type="module" src="/assets/js/signal.js"></script>
<?php
View::render('Signal Analyzer', ob_get_clean());