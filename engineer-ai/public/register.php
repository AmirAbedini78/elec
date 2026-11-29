<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Core/bootstrap.php';

use Myar\Auth\AuthService;
use Myar\Core\Config;
use Myar\Helpers\View;
use Myar\Middleware\Csrf;
use Myar\Middleware\RateLimit;

if (!Config::isInstalled()) {
    header('Location: /install.php');
    exit;
}
if (is_logged_in()) {
    header('Location: /dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Csrf::validate($_POST['_csrf'] ?? null)) {
        $error = 'CSRF نامعتبر.';
    } else {
        try {
            RateLimit::api('register');
            $res = AuthService::register(
                (string)($_POST['email'] ?? ''),
                (string)($_POST['password'] ?? ''),
                (string)($_POST['full_name'] ?? '')
            );
            if ($res['ok']) {
                header('Location: /dashboard.php');
                exit;
            }
            $error = $res['error'] ?? 'خطا';
        } catch (Throwable $e) {
            $error = 'ثبت‌نام ممکن نشد.';
        }
    }
}

ob_start();
?>
<div class="container auth-wrap">
  <div class="panel">
    <h2>ثبت‌نام مهندس</h2>
    <?php if ($error): ?><div class="alert alert-error" style="width:auto;margin:0 0 1rem"><?= e($error) ?></div><?php endif; ?>
    <form method="post">
      <?= csrf_field() ?>
      <div class="form-row"><label>نام کامل</label><input name="full_name" required maxlength="120"></div>
      <div class="form-row"><label>ایمیل</label><input type="email" name="email" required autocomplete="username"></div>
      <div class="form-row"><label>رمز عبور (حداقل ۸ کاراکتر)</label><input type="password" name="password" required minlength="8" autocomplete="new-password"></div>
      <button class="btn btn-primary" type="submit" style="width:100%">ایجاد حساب</button>
    </form>
    <p class="muted small" style="margin-top:1rem">قبلاً ثبت‌نام کرده‌اید؟ <a href="/login.php">ورود</a></p>
  </div>
</div>
<?php
View::render('ثبت‌نام', ob_get_clean());
