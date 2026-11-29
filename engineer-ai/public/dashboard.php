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

$user = AuthService::user();
header('Cache-Control: private, no-store');
$projects = $user ? Project::listForUser((int) $user['id']) : [];
$convs = $user ? Conversation::listForUser((int) $user['id'], 8) : [];
$providers = $user ? AiOrchestrator::providersAvailable() : [];
$worker = $user ? EngineeringWorkerClient::status() : ['enabled' => false];
$sections = [
    'studio' => ['استودیو برد', null],
    'assistant' => ['دستیار', null],
    'design' => ['مسیر طراحی', 'design-path.php'],
    'pcb' => ['برد و سه‌بعدی', 'pcb-auto.php'],
    'kicad' => ['بازبینی KiCad', 'kicad.php'],
];
if ($user) {
    $sections['projects'] = ['پروژه‌ها', null];
    $sections['account'] = ['حساب کاربری', null];
}
$tab = $_GET['tab'] ?? 'studio';
$auth = !$user && is_string($_GET['auth'] ?? null) && in_array($_GET['auth'], ['login', 'register'], true) ? $_GET['auth'] : null;
if (!is_string($tab) || !isset($sections[$tab])) {
    $tab = 'studio';
}
$authHtml = '';
if ($auth !== null) {
    $authHtml = (static function (string $file): string {
        $workspaceAuth = true;
        ob_start();
        require __DIR__ . '/' . $file . '.php';
        return ob_get_clean();
    })($auth);
}
$conversation = filter_var($_GET['conversation'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$tabUrl = static function (string $section) use ($conversation): string {
    $query = $section === 'studio' ? [] : ['tab' => $section];
    if ($conversation !== false) {
        $query['conversation'] = $conversation;
    }
    return '/' . ($query ? '?' . http_build_query($query) : '');
};

ob_start();
?>
<main class="engineering-workspace" dir="rtl">
  <a class="workspace-skip" href="#workspace-content">رفتن به محتوای اصلی</a>
  <header class="workspace-heading">
    <a class="workspace-brand" href="/" data-workspace-link>
      <span class="workspace-mark" aria-hidden="true"><i></i></span>
      <div><strong>مهندس‌یار</strong><span>میزکار مهندسی</span></div>
    </a>
    <div class="workspace-account">
      <?php if ($user): ?>
        <a href="/?tab=account" class="workspace-person" data-workspace-link><span aria-hidden="true">●</span> <?= e($user['full_name']) ?></a>
      <?php else: ?>
        <a href="/?auth=login" data-workspace-link>ورود</a><a class="workspace-signup" href="/?auth=register" data-workspace-link>ساخت حساب</a>
      <?php endif; ?>
    </div>
  </header>
  <nav class="workspace-tabs" aria-label="بخش‌های میزکار">
    <?php foreach ($sections as $key => [$label]): ?>
      <a href="<?= e($tabUrl($key)) ?>" data-workspace-link data-section="<?= e($key) ?>" <?= $auth === null && $key === $tab ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="workspace-content" id="workspace-content" tabindex="-1">
  <?php if ($auth !== null): ?>
    <?= $authHtml ?>
  <?php elseif ($tab === 'studio'): ?>
    <?php require __DIR__ . '/views/board-studio.php'; ?>
  <?php elseif (!$user && $tab !== 'assistant'): ?>
    <section class="workspace-intro">
      <h1><?= e($sections[$tab][0]) ?></h1>
      <p>برای ایجاد طرح، بارگذاری فایل پروژه و ذخیره نتیجه، وارد حساب مهندس‌یار شوید.</p>
      <a class="btn btn-primary" href="/?auth=login" data-workspace-link>ورود به میزکار</a>
    </section>
  <?php elseif ($tab === 'assistant'): ?>
  <section class="workspace-intro workspace-hero">
    <div class="workspace-hero-copy">
      <h1>میزکار مهندسی الکترونیک</h1>
      <p>مدار طراحی کنید، برد KiCad را بررسی کنید و محاسبات مهندسی را در همین صفحه انجام دهید.</p>
      <a href="<?= e($tabUrl('design')) ?>" class="workspace-hero-link" data-workspace-link>رفتن به مسیر طراحی <span aria-hidden="true">←</span></a>
    </div>
    <div class="workspace-board" aria-hidden="true">
      <span class="workspace-chip"></span><span class="workspace-trace trace-a"></span>
      <span class="workspace-trace trace-b"></span><span class="workspace-trace trace-c"></span>
      <span class="workspace-trace trace-d"></span><span class="workspace-board-via"></span>
    </div>
  </section>
  <section class="workspace-assistant" aria-label="دستیار مهندسی">
    <div class="panel workspace-chat">
      <div class="workspace-chat-head">
        <h2>گفتگو با دستیار</h2>
        <?php if ($user): ?><button type="button" id="workspace-new-chat" class="btn btn-ghost btn-sm">گفتگوی تازه</button><?php endif; ?>
      </div>
      <div id="workspace-chat-log" class="chat-box" role="log" aria-label="پیام‌های گفتگو"></div>
      <?php if ($user): ?>
      <form id="workspace-chat-form">
        <label for="workspace-message">سؤال یا درخواست مهندسی</label>
        <textarea id="workspace-message" required maxlength="3000" rows="3" placeholder="مثلاً با ۱۲ ولت و ۶ اهم، جریان چقدر است؟"></textarea>
        <div class="workspace-chat-actions">
          <button type="submit" class="btn btn-primary" <?= !$providers ? 'disabled' : '' ?>>ارسال پیام</button>
          <details class="workspace-chat-options">
            <summary>تنظیمات گفتگو</summary>
            <label><input type="checkbox" id="workspace-auto" checked> اجرای خودکار محاسبه پیشنهادی</label>
            <label><input type="checkbox" id="workspace-share"> ارسال پیام‌های اخیر به ارائه‌دهنده هوش مصنوعی</label>
          </details>
        </div>
      </form>
      <p id="workspace-status" role="status"><?= !$providers ? 'ارائه‌دهنده AI تنظیم نشده است. محاسبه دستی در دسترس است.' : '' ?></p>
      <?php else: ?>
      <div class="workspace-guest-action">
        <p>برای گفتگو با دستیار و ذخیره نتایج، وارد حساب شوید.</p>
        <a class="btn btn-primary" href="/?auth=login" data-workspace-link>ورود و شروع گفتگو</a>
      </div>
      <?php endif; ?>
    </div>
    <aside class="panel workspace-manual">
      <h2>محاسبه قانون اهم</h2>
      <p>دو مقدار را وارد کنید و فیلد سوم را خالی بگذارید.</p>
      <form id="workspace-calculate" <?= !$user ? 'data-guest' : '' ?>>
        <div><label for="workspace-voltage">ولتاژ</label><div class="workspace-unit"><input id="workspace-voltage" name="voltage" type="number" step="any" inputmode="decimal" dir="ltr"><span>V</span></div></div>
        <div><label for="workspace-current">جریان</label><div class="workspace-unit"><input id="workspace-current" name="current" type="number" step="any" inputmode="decimal" dir="ltr"><span>A</span></div></div>
        <div><label for="workspace-resistance">مقاومت</label><div class="workspace-unit"><input id="workspace-resistance" name="resistance" type="number" step="any" min="0" inputmode="decimal" dir="ltr"><span>Ω</span></div></div>
        <button type="submit" class="btn workspace-calc-button">محاسبه مقدار سوم</button>
      </form>
      <output id="workspace-calc-output" aria-live="polite"></output>
    </aside>
  </section>
  <script type="module" data-workspace-repeat src="/assets/js/engineering-workspace.js?v=4"></script>
  <?php elseif ($sections[$tab][1] !== null): ?>
    <section class="workspace-tool" aria-label="<?= e($sections[$tab][0]) ?>">
      <?php
      (static function (string $workspaceTool): void {
          $workspaceSection = true;
          require __DIR__ . '/tools/' . $workspaceTool;
      })($sections[$tab][1]);
      ?>
    </section>
  <?php elseif ($tab === 'account'): ?>
    <section class="workspace-intro"><h1>حساب کاربری</h1><p>اطلاعات نشست و دسترسی به پروژه‌ها و گفتگوهای شما.</p></section>
    <section class="panel workspace-profile" aria-label="مشخصات حساب">
      <dl><dt>نام</dt><dd><?= e($user['full_name']) ?></dd><dt>ایمیل</dt><dd dir="ltr"><?= e($user['email']) ?></dd></dl>
      <a class="btn btn-ghost" href="<?= e($tabUrl('projects')) ?>" data-workspace-link>پروژه‌ها و گفتگوها</a>
      <a class="btn btn-ghost" href="/logout.php">خروج از حساب</a>
    </section>
  <?php else: ?>
  <section class="workspace-projects" aria-label="پروژه‌ها و ابزارها">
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
          <p class="muted">ارائه‌دهنده هوش مصنوعی هنوز در دسترس نیست.</p>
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
                  <a data-workspace-link href="/?conversation=<?= (int) $c['id'] ?>"><?= e($c['title'] ?: 'گفتگوی میزکار') ?></a>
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
  </section>
<style>@media(max-width:800px){.dash-cards{grid-template-columns:1fr!important}}</style>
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
  <?php endif; ?>
  </div>
</main>
<script type="module" src="/assets/js/workspace-navigation.js"></script>
<?php
View::render('میزکار', ob_get_clean(), [
    'css' => ['/assets/css/workspace-studio.css', '/assets/css/board-studio.css'], 'hide_nav' => true, 'hide_footer' => true,
    'body_class' => 'workspace-page',
    'seo' => !$user && $auth === null && $tab === 'studio' ? [
        'canonical' => 'https://mohandesyar.minatronic.ir/',
        'description' => 'میزکار فارسی مهندسی الکترونیک برای طراحی مدار، بازبینی KiCad و محاسبات مهندسی.',
        'structured' => [
            '@context' => 'https://schema.org', '@type' => 'WebApplication',
            'name' => app_name(), 'url' => 'https://mohandesyar.minatronic.ir/',
            'applicationCategory' => 'EngineeringApplication', 'operatingSystem' => 'Any', 'inLanguage' => 'fa',
        ],
    ] : null,
]);
