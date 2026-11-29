<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Core/bootstrap.php';

use Myar\Core\Config;
use Myar\Helpers\View;

if (!Config::isInstalled() && is_file(__DIR__ . '/install.php')) {
    // Soft hint only on landing if not installed
}

ob_start();
?>
<section class="hero">
  <div class="container hero-layout">
    <div class="hero-copy">
      <p class="muted small" style="margin:0 0 .5rem;letter-spacing:.04em"><?= e(app_name()) ?></p>
      <h1>مهندسی الکترونیک، سریع‌تر با هوش مصنوعی</h1>
      <p class="lead">از تحلیل دیتاشیت و بررسی PCB تا طراحی مدار و توسعه Firmware؛ ابزارهای هوشمند برای پیشبرد سریع‌تر پروژه‌های مهندسی.</p>
      <div class="hero-cta">
        <a class="btn btn-primary" href="<?= is_logged_in() ? '/dashboard.php' : '/register.php' ?>">شروع کار با ابزارهای مهندسی</a>
        <a class="btn btn-secondary" href="#features">مشاهده امکانات</a>
      </div>
    </div>
    <div class="hero-visual" aria-hidden="true">
      <svg class="pcb-art" viewBox="0 0 520 420" xmlns="http://www.w3.org/2000/svg" role="img">
        <defs>
          <linearGradient id="cu" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stop-color="#2bb0a6"/>
            <stop offset="100%" stop-color="#c47a3a"/>
          </linearGradient>
          <filter id="soft"><feGaussianBlur stdDeviation="6" result="b"/><feMerge><feMergeNode in="b"/><feMergeNode in="SourceGraphic"/></feMerge></filter>
        </defs>
        <rect x="24" y="28" width="472" height="364" rx="18" fill="#0c1624" stroke="#2a3b55" stroke-width="2"/>
        <rect x="40" y="44" width="440" height="332" rx="12" fill="#09111c" stroke="#1e2d42"/>
        <!-- grid vias -->
        <g fill="#1f334c" opacity=".7">
          <?php for ($y = 70; $y < 360; $y += 28): for ($x = 70; $x < 460; $x += 28): ?>
          <circle cx="<?= $x ?>" cy="<?= $y ?>" r="1.4"/>
          <?php endfor; endfor; ?>
        </g>
        <!-- traces -->
        <g fill="none" stroke="url(#cu)" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" filter="url(#soft)">
          <path class="trace-anim" d="M80 120 H180 V200 H260 V140 H360"/>
          <path class="trace-anim" style="animation-delay:.35s" d="M100 300 H220 V240 H340 V320 H420"/>
          <path class="trace-anim" style="animation-delay:.7s" d="M420 90 V180 H300 V260"/>
        </g>
        <!-- IC -->
        <g transform="translate(200 170)">
          <rect width="120" height="80" rx="6" fill="#152033" stroke="#3d5573"/>
          <text x="60" y="46" text-anchor="middle" fill="#8fa0b6" font-family="JetBrains Mono, monospace" font-size="14">MCU</text>
          <?php for ($i = 0; $i < 6; $i++): ?>
          <rect x="-10" y="<?= 10 + $i * 12 ?>" width="10" height="5" fill="#c47a3a" class="pad-glow"/>
          <rect x="120" y="<?= 10 + $i * 12 ?>" width="10" height="5" fill="#c47a3a" class="pad-glow" style="animation-delay:<?= $i * .15 ?>s"/>
          <?php endfor; ?>
        </g>
        <!-- connector -->
        <g transform="translate(380 280)">
          <rect width="64" height="40" rx="4" fill="#182536" stroke="#2bb0a6"/>
          <circle class="pad-glow" cx="16" cy="20" r="4" fill="#2bb0a6"/>
          <circle class="pad-glow" cx="32" cy="20" r="4" fill="#2bb0a6" style="animation-delay:.4s"/>
          <circle class="pad-glow" cx="48" cy="20" r="4" fill="#2bb0a6" style="animation-delay:.8s"/>
        </g>
        <text x="56" y="68" fill="#5a6f88" font-family="JetBrains Mono, monospace" font-size="11">SCH / PCB / BOM</text>
      </svg>
    </div>
  </div>
</section>

<section class="section" id="features">
  <div class="container">
    <div class="section-head">
      <h2>ابزارهای مهندسی — آماده استفاده</h2>
      <p>ابزارهای فعال برای کار واقعی روی BOM، دیتاشیت، KiCad، مسیر طراحی و <strong>PCB Auto Designer بومی</strong> (چیدمان + مسیریاب JS روی cPanel).</p>
    </div>
    <div class="tool-grid">
      <a class="tool-card" href="/tools/bom.php">
        <span class="badge badge-live">فعال</span>
        <h3>BOM Analyzer</h3>
        <p>تحلیل BOM، تشخیص تکراری، مقایسه با موجودی/پیش‌فاکتور، کمبود تعداد و تطبیق Exact / Normalized / Fuzzy.</p>
        <span class="trace"></span>
      </a>
      <a class="tool-card" href="/tools/datasheet.php">
        <span class="badge badge-live">فعال</span>
        <h3>Datasheet AI</h3>
        <p>استخراج متن PDF، پرسش‌وپاسخ فارسی با ارجاع صفحه، استخراج مشخصات و مقایسه دیتاشیت‌ها (Grok / Gemini).</p>
        <span class="trace"></span>
      </a>
      <a class="tool-card" href="/tools/kicad.php">
        <span class="badge badge-live">فعال</span>
        <h3>KiCad Project Inspector</h3>
        <p>بررسی ساختار ZIP پروژه، وجود فایل‌های .kicad_pro / .sch / .pcb — بدون ادعای ERC/DRC جعلی.</p>
        <span class="trace"></span>
      </a>
      <a class="tool-card" href="/tools/copilot.php">
        <span class="badge badge-live">فعال</span>
        <h3>Engineering AI Copilot</h3>
        <p>دستیار مهندسی در محدوده داده پروژه‌ای که خودتان اجازه اشتراک می‌دهید.</p>
        <span class="trace"></span>
      </a>
      <a class="tool-card" href="/tools/components.php">
        <span class="badge badge-live">فعال</span>
        <h3>Component Finder</h3>
        <p>جستجوی قطعات بر اساس کلیدواژه، پکیج و مشخصات داخل BOM/لیست محلی شما.</p>
        <span class="trace"></span>
      </a>
      <a class="tool-card" href="/tools/pcb.php">
        <span class="badge badge-live">فعال</span>
        <h3>PCB Reviewer</h3>
        <p>چک‌لیست مشورتی ریسک طراحی — صریحاً غیر از ERC/DRC. Worker برای قوانین واقعی.</p>
        <span class="trace"></span>
      </a>
      <a class="tool-card" href="/tools/firmware.php">
        <span class="badge badge-live">فعال</span>
        <h3>Firmware AI</h3>
        <p>توضیح کد، پیشنهاد و رمزگشایی لاگ ESP-IDF/STM32 — بدون کامپایل روی هاست.</p>
        <span class="trace"></span>
      </a>
      <a class="tool-card" href="/tools/signal.php">
        <span class="badge badge-live">فعال</span>
        <h3>Signal Analyzer</h3>
        <p>آمار و FFT ساده سمت مرورگر روی CSV؛ DSP سنگین فقط با Worker.</p>
        <span class="trace"></span>
      </a>
      <a class="tool-card" href="/tools/circuit.php">
        <span class="badge badge-live">فعال*</span>
        <h3>Circuit Designer</h3>
        <p>مشخصات معماری و پیشنهاد قطعه (JSON). شماتیک/SPICE واقعی Worker-gated.</p>
        <span class="trace"></span>
      </a>
      <a class="tool-card" href="/tools/design-path.php">
        <span class="badge badge-live">فعال*</span>
        <h3>مسیر طراحی خودکار</h3>
        <p>اسکفولد ۸ مرحله‌ای + تأیید مهندس. Text-to-PCB کامل ادعا نمی‌شود.</p>
        <span class="trace"></span>
      </a>
      <a class="tool-card" href="/tools/pcb-auto.php">
        <span class="badge badge-live">فعال · بومی</span>
        <h3>PCB Auto Designer</h3>
        <p>چیدمان + مسیریاب maze/A* بومی در مرورگر — JSON/SVG/GLB/.kicad_pcb حداقلی. نه Freerouting/KiCad CLI.</p>
        <span class="trace"></span>
      </a>
    </div>
  </div>
</section>

<section class="section" style="padding-top:0">
  <div class="container panel">
    <h2>استقرار روی هاست اشتراکی</h2>
    <p class="muted">طراحی‌شده برای PHP ۸٫۲+ / MySQL روی cPanel. ابزارهای پیشرفته با <strong>موتور بومی مهندس‌یار</strong> در مرورگر کار می‌کنند (پارس KiCad، ۳بعدی GLB، ERC/DRC-Lite). Worker فقط مسیر ارتقای دقت آینده است.</p>
    <div style="margin-top:1rem;display:flex;gap:.75rem;flex-wrap:wrap">
      <a class="btn btn-secondary btn-sm" href="/install.php">نصب‌کننده</a>
      <a class="btn btn-ghost btn-sm" href="/login.php">ورود</a>
    </div>
  </div>
</section>
<?php
$body = ob_get_clean();
$description = 'میزکار فارسی مهندسی الکترونیک برای بازبینی شماتیک و برد KiCad، تحلیل فهرست قطعات و کار با دیتاشیت.';
$canonical = 'https://mohandesyar.minatronic.ir/';
View::render('میزکار طراحی و تحلیل الکترونیک', $body, [
    'body_class' => 'page-home',
    'seo' => [
        'description' => $description,
        'canonical' => $canonical,
        'structured' => [
            '@context' => 'https://schema.org',
            '@type' => 'WebApplication',
            'name' => app_name(),
            'description' => $description,
            'url' => $canonical,
            'applicationCategory' => 'EngineeringApplication',
            'operatingSystem' => 'Any',
            'inLanguage' => 'fa',
        ],
    ],
]);
