<?php
declare(strict_types=1);

namespace Myar\Helpers;

use Myar\Auth\AuthService;
use Myar\Core\Config;
use Myar\Core\Session;

final class View
{
    public static function render(string $title, string $bodyHtml, array $opts = []): void
    {
        $app = app_name();
        $user = AuthService::user();
        $flashError = Session::flash('error');
        $flashOk = Session::flash('success');
        $bodyClass = $opts['body_class'] ?? '';
        $extraCss = $opts['css'] ?? [];
        $extraJs = $opts['js'] ?? [];
        $hideNav = !empty($opts['hide_nav']);
        $seo = $opts['seo'] ?? null;

        header('Content-Type: text/html; charset=utf-8');
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        ?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#0b1220">
  <title><?= e($title) ?> | <?= e($app) ?></title>
  <?php if (is_array($seo)): ?>
  <meta name="description" content="<?= e($seo['description']) ?>">
  <link rel="canonical" href="<?= e($seo['canonical']) ?>">
  <meta property="og:type" content="website">
  <meta property="og:locale" content="fa_IR">
  <meta property="og:title" content="<?= e($title . ' | ' . $app) ?>">
  <meta property="og:description" content="<?= e($seo['description']) ?>">
  <meta property="og:url" content="<?= e($seo['canonical']) ?>">
  <script type="application/ld+json"><?= json_encode($seo['structured'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
  <?php else: ?>
  <meta name="robots" content="noindex, follow">
  <?php endif; ?>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="/assets/css/app.css">
  <?php foreach ($extraCss as $c): ?>
  <link rel="stylesheet" href="<?= e($c) ?>">
  <?php endforeach; ?>
</head>
<body class="<?= e($bodyClass) ?>">
  <div class="bg-grid" aria-hidden="true"></div>
  <?php if (!$hideNav): ?>
  <header class="site-header">
    <div class="container header-inner">
      <a class="brand" href="/">
        <span class="brand-mark" aria-hidden="true"></span>
        <span class="brand-text"><?= e($app) ?></span>
      </a>
      <nav class="nav">
        <a href="/#features">امکانات</a>
        <a href="/dashboard.php">میزکار</a>
        <a href="/tools/bom.php">BOM</a>
        <a href="/tools/datasheet.php">دیتاشیت</a>
        <a href="/tools/design-path.php">مسیر طراحی</a>
        <?php if ($user): ?>
          <a class="btn btn-ghost" href="/logout.php">خروج</a>
        <?php else: ?>
          <a href="/login.php">ورود</a>
          <a class="btn btn-primary btn-sm" href="/register.php">ثبت‌نام</a>
        <?php endif; ?>
      </nav>
    </div>
  </header>
  <?php endif; ?>

  <?php if ($flashError): ?>
    <div class="container"><div class="alert alert-error"><?= e((string)$flashError) ?></div></div>
  <?php endif; ?>
  <?php if ($flashOk): ?>
    <div class="container"><div class="alert alert-ok"><?= e((string)$flashOk) ?></div></div>
  <?php endif; ?>

  <?= $bodyHtml ?>

  <?php if (empty($opts['hide_footer'])): ?>
  <footer class="site-footer">
    <div class="container footer-inner">
      <div>
        <strong><?= e($app) ?></strong>
        <span class="muted"> — ابزارهای مهندسی الکترونیک با هوش مصنوعی</span>
      </div>
    </div>
  </footer>
  <?php endif; ?>
  <script>window.MYAR = { csrf: <?= json_encode(csrf_token(), JSON_UNESCAPED_UNICODE) ?>, user: <?= json_encode($user ? ['id'=>$user['id'],'name'=>$user['full_name']] : null, JSON_UNESCAPED_UNICODE) ?> };</script>
  <script type="module" src="/assets/js/app.js"></script>
  <?php foreach ($extraJs as $j): ?>
  <script type="module" src="<?= e($j) ?>"></script>
  <?php endforeach; ?>
</body>
</html>
        <?php
    }
}
