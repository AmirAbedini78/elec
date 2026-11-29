<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Core/bootstrap.php';

use Myar\Auth\AuthService;
use Myar\Core\Config;
use Myar\Helpers\View;
use Myar\Models\Conversation;
use Myar\Models\Project;
use Myar\Services\AI\AiOrchestrator;
use Myar\Services\Engineering\EngineeringWorkerClient;

require_login();
$user = AuthService::user();
$projects = Project::listForUser((int)$user['id']);
$convs = Conversation::listForUser((int)$user['id'], 8);
$providers = AiOrchestrator::providersAvailable();
$worker = EngineeringWorkerClient::status();

ob_start();
?>
<link rel="stylesheet" href="/assets/css/engineering-workspace.css">
<div class="container engineering-workspace" dir="rtl">
  <header class="workspace-heading">
    <div><h1>میزکار مهندسی</h1><p>طراحی، تحلیل و محاسبه در یک محیط کاری</p></div>
    <span><?= e($user['full_name']) ?></span>
  </header>
  <div class="workspace-tabs" role="tablist" aria-label="ابزارهای مهندسی">
    <button id="tab-assistant" role="tab" aria-controls="panel-assistant" aria-selected="true">دستیار</button>
    <button id="tab-design" role="tab" aria-controls="panel-tool" aria-selected="false" tabindex="-1" data-tool="/tools/design-path.php">مسیر طراحی</button>
    <button id="tab-pcb" role="tab" aria-controls="panel-tool" aria-selected="false" tabindex="-1" data-tool="/tools/pcb-auto.php">برد و سه‌بعدی</button>
    <button id="tab-kicad" role="tab" aria-controls="panel-tool" aria-selected="false" tabindex="-1" data-tool="/tools/kicad.php">بازبینی KiCad</button>
    <button id="tab-projects" role="tab" aria-controls="panel-projects" aria-selected="false" tabindex="-1">پروژه‌ها و ابزارها</button>
  </div>
  <section id="panel-assistant" role="tabpanel" aria-labelledby="tab-assistant" class="workspace-assistant">
    <div class="panel workspace-chat">
      <div class="workspace-chat-head">
        <h2>گفتگو با دستیار</h2>
        <button type="button" id="workspace-new-chat" class="btn btn-ghost btn-sm">گفتگوی تازه</button>
      </div>
      <div id="workspace-chat-log" class="chat-box" role="log" aria-label="پیام‌های گفتگو"></div>
      <form id="workspace-chat-form">
        <label for="workspace-message">پیام</label>
        <textarea id="workspace-message" required maxlength="3000" rows="3" placeholder="مثلاً با ۱۲ ولت و ۶ اهم، جریان چقدر است؟"></textarea>
        <div class="workspace-chat-actions">
          <label><input type="checkbox" id="workspace-auto" checked> اجرای خودکار محاسبه پیشنهادی</label>
          <label><input type="checkbox" id="workspace-share"> اشتراک پیام‌های اخیر با ارائه‌دهنده AI</label>
          <button type="submit" class="btn btn-primary" <?= !$providers ? 'disabled' : '' ?>>ارسال پیام</button>
        </div>
      </form>
      <p id="workspace-status" role="status"><?= !$providers ? 'ارائه‌دهنده AI تنظیم نشده است. محاسبه دستی در دسترس است.' : '' ?></p>
    </div>
    <aside class="panel workspace-manual">
      <h2>محاسبه قانون اهم</h2>
      <p>دو مقدار را وارد کنید تا مقدار سوم در همین گفتگو محاسبه شود.</p>
      <form id="workspace-calculate">
        <label for="workspace-voltage">ولتاژ (V)</label><input id="workspace-voltage" name="voltage" type="number" step="any" dir="ltr">
        <label for="workspace-current">جریان (A)</label><input id="workspace-current" name="current" type="number" step="any" dir="ltr">
        <label for="workspace-resistance">مقاومت (Ω)</label><input id="workspace-resistance" name="resistance" type="number" step="any" min="0" dir="ltr">
        <button type="submit" class="btn btn-primary">محاسبه</button>
      </form>
    </aside>
  </section>
  <section id="panel-tool" role="tabpanel" aria-labelledby="tab-design" hidden>
    <p><a id="workspace-open-tool" target="_blank" rel="noopener">باز کردن ابزار در تب جدا</a></p>
    <iframe id="workspace-tool-frame" title="ابزار مهندسی"></iframe>
  </section>
</div>
<section id="panel-projects" role="tabpanel" aria-labelledby="tab-projects" hidden>
<div class="container dash-grid">
  <aside class="panel side-nav">
    <h3 style="margin-top:0">میزکار</h3>
    <a class="active" href="/dashboard.php">خلاصه</a>
    <a href="/tools/bom.php">BOM Analyzer</a>
    <a href="/tools/datasheet.php">Datasheet AI</a>
    <a href="/tools/kicad.php">KiCad Inspector</a>
    <a href="/tools/components.php">Component Finder</a>
    <a href="/tools/pcb.php">PCB Reviewer</a>
    <a href="/tools/firmware.php">Firmware AI</a>
    <a href="/tools/signal.php">Signal Analyzer</a>
    <a href="/tools/circuit.php">Circuit Designer</a>
    <a href="/tools/design-path.php">مسیر طراحی</a>
    <a href="/tools/pcb-auto.php">PCB Auto Designer</a>
    <a href="/tools/eda-engine.php">موتور EDA</a>
    <a href="/tools/copilot.php">AI Copilot</a>
    <hr style="border-color:var(--line-soft);border-style:solid;border-width:1px 0 0;margin:1rem 0">
    <p class="muted small">سلام، <?= e($user['full_name']) ?></p>
  </aside>
  <main>
    <?php if (!$worker['enabled']): ?>
    <div class="worker-banner">
      <span>⚙</span>
      <div><?= e($worker['message']) ?></div>
    </div>
    <?php endif; ?>

    <div class="panel" style="margin-bottom:1rem">
      <div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;align-items:center">
        <div>
          <h2 style="margin:0">پروژه‌ها</h2>
          <p class="muted small" style="margin:.35rem 0 0">فضای کاری مهندسی — فایل‌ها و فعالیت‌ها به پروژه متصل می‌شوند.</p>
        </div>
        <button class="btn btn-primary btn-sm" id="btnNewProject" type="button">پروژه جدید</button>
      </div>
      <div class="table-wrap" style="margin-top:1rem">
        <table class="data" id="projectsTable">
          <thead><tr><th>عنوان</th><th>وضعیت</th><th>به‌روزرسانی</th><th></th></tr></thead>
          <tbody>
          <?php if (!$projects): ?>
            <tr><td colspan="4" class="muted">هنوز پروژه‌ای ندارید.</td></tr>
          <?php else: foreach ($projects as $p): ?>
            <tr data-id="<?= (int)$p['id'] ?>">
              <td><?= e($p['title']) ?></td>
              <td><span class="status-pill status-ok"><?= e($p['status']) ?></span></td>
              <td class="mono"><?= e($p['updated_at']) ?></td>
              <td><button class="btn btn-ghost btn-sm btn-del-proj" type="button">حذف</button></td>
            </tr>
          <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem" class="dash-cards">
      <div class="panel">
        <h3>ابزارهای فعال</h3>
        <ul style="margin:0;padding-right:1.1rem;color:var(--muted)">
          <li><a href="/tools/bom.php">BOM Analyzer</a></li>
          <li><a href="/tools/datasheet.php">Datasheet AI</a></li>
          <li><a href="/tools/kicad.php">KiCad Inspector</a></li>
          <li><a href="/tools/components.php">Component Finder</a></li>
          <li><a href="/tools/pcb.php">PCB Reviewer</a></li>
          <li><a href="/tools/firmware.php">Firmware AI</a></li>
          <li><a href="/tools/signal.php">Signal Analyzer</a></li>
          <li><a href="/tools/circuit.php">Circuit Designer</a></li>
          <li><a href="/tools/design-path.php">مسیر طراحی خودکار</a></li>
          <li><a href="/tools/pcb-auto.php">PCB Auto Designer (EDA درون‌سورس)</a></li>
          <li><a href="/tools/eda-engine.php">وضعیت موتور EDA</a></li>
          <li><a href="/tools/copilot.php">Engineering Copilot</a></li>
        </ul>
      </div>
      <div class="panel">
        <h3>وضعیت AI</h3>
        <?php if (!$providers): ?>
          <p class="muted">هیچ کلید AI روی سرور تنظیم نشده. از config.local.php مقادیر GROK_API_KEY / GEMINI_API_KEY را وارد کنید.</p>
        <?php else: ?>
          <ul style="margin:0;padding-right:1.1rem">
            <?php foreach ($providers as $pr): ?>
              <li><span class="status-pill status-exact"><?= e($pr['label']) ?></span> <span class="mono small"><?= e((string)$pr['model']) ?></span></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <h3 style="margin-top:1.25rem">گفتگوهای اخیر</h3>
        <?php if (!$convs): ?>
          <p class="muted small">گفتگویی ثبت نشده.</p>
        <?php else: ?>
          <ul style="margin:0;padding-right:1.1rem;font-size:.9rem">
            <?php foreach ($convs as $c): ?>
              <li>
                <?php if ($c['tool_slug'] === 'workspace'): ?>
                  <a href="/dashboard.php?conversation=<?= (int) $c['id'] ?>"><?= e($c['title'] ?: 'گفتگوی میزکار') ?></a>
                <?php else: ?>
                  <?= e($c['title'] ?: $c['tool_slug']) ?>
                <?php endif; ?>
                <span class="muted mono"><?= e($c['updated_at']) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
  </main>
</div>
</section>
<style>@media(max-width:800px){.dash-cards{grid-template-columns:1fr!important}}</style>
<script type="module" src="/assets/js/engineering-workspace.js"></script>
<script type="module">
import { api } from '/assets/js/app.js';
document.getElementById('btnNewProject')?.addEventListener('click', async () => {
  const title = prompt('عنوان پروژه:');
  if (!title) return;
  const res = await api('/api/projects.php', { action: 'create', title });
  if (res.ok) location.reload();
  else alert(res.error || 'خطا');
});
document.querySelectorAll('.btn-del-proj').forEach(btn => {
  btn.addEventListener('click', async () => {
    if (!confirm('حذف پروژه؟')) return;
    const id = btn.closest('tr').dataset.id;
    const res = await api('/api/projects.php', { action: 'delete', id: Number(id) });
    if (res.ok) location.reload();
    else alert(res.error || 'خطا');
  });
});
</script>
<?php
View::render('میزکار', ob_get_clean());
