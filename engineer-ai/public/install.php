<?php
declare(strict_types=1);

/**
 * One-time installer for shared cPanel hosting.
 * Creates config.local.php, runs schema, creates admin, then locks.
 */
define('MYAR_ROOT', dirname(__DIR__, 2));
define('MYAR_APP', MYAR_ROOT . '/app');

$lockFile = __DIR__ . '/install.lock';
$localConfig = MYAR_APP . '/config/config.local.php';

if (is_file($lockFile) && is_file($localConfig)) {
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>نصب قفل شده</title>';
    echo '<body style="font-family:Tahoma;background:#0b1220;color:#e8eef8;padding:2rem">';
    echo '<h1>نصب قبلاً انجام شده</h1><p>برای نصب مجدد، فایل install.lock و در صورت نیاز config.local.php را حذف کنید.</p>';
    echo '<p><a href="/" style="color:#5ec8ff">بازگشت</a></p></body></html>';
    exit;
}

$error = '';
$ok = '';
$step = $_POST['step'] ?? 'form';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $step === 'install') {
    $dbHost = trim((string) ($_POST['db_host'] ?? 'localhost'));
    $dbPort = (int) ($_POST['db_port'] ?? 3306);
    $dbName = trim((string) ($_POST['db_name'] ?? ''));
    $dbUser = trim((string) ($_POST['db_user'] ?? ''));
    $dbPass = (string) ($_POST['db_pass'] ?? '');
    $appUrl = rtrim(trim((string) ($_POST['app_url'] ?? '')), '/');
    $adminEmail = strtolower(trim((string) ($_POST['admin_email'] ?? '')));
    $adminName = trim((string) ($_POST['admin_name'] ?? 'مدیر'));
    $adminPass = (string) ($_POST['admin_pass'] ?? '');
    $grokKey = trim((string) ($_POST['grok_key'] ?? ''));
    $geminiKey = trim((string) ($_POST['gemini_key'] ?? ''));
    $defaultAi = in_array($_POST['default_ai'] ?? 'grok', ['grok', 'gemini'], true) ? $_POST['default_ai'] : 'grok';
    $workerUrl = trim((string) ($_POST['worker_url'] ?? ''));

    try {
        if ($dbName === '' || $dbUser === '' || $appUrl === '') {
            throw new RuntimeException('فیلدهای پایگاه‌داده و آدرس سایت الزامی است.');
        }
        if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('ایمیل مدیر نامعتبر است.');
        }
        if (mb_strlen($adminPass) < 8) {
            throw new RuntimeException('رمز مدیر حداقل ۸ کاراکتر باشد.');
        }

        $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";
        $pdo = new PDO($dsn, $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        $schema = file_get_contents(MYAR_ROOT . '/database/schema.sql');
        if ($schema === false) {
            throw new RuntimeException('خواندن schema.sql ممکن نشد.');
        }
        $pdo->exec($schema);

        $hash = password_hash($adminPass, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare(
            'INSERT INTO users (email, password_hash, full_name, role) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), full_name = VALUES(full_name), role = VALUES(role)'
        );
        $stmt->execute([$adminEmail, $hash, $adminName, 'admin']);

        foreach (['uploads', 'private', 'logs'] as $d) {
            $path = MYAR_ROOT . '/storage/' . $d;
            if (!is_dir($path)) {
                mkdir($path, 0750, true);
            }
        }

        $configPhp = "<?php\ndeclare(strict_types=1);\n\nreturn "
            . var_export([
                'app' => [
                    'url' => $appUrl,
                    'env' => 'production',
                    'debug' => false,
                ],
                'db' => [
                    'host' => $dbHost,
                    'port' => $dbPort,
                    'name' => $dbName,
                    'user' => $dbUser,
                    'pass' => $dbPass,
                    'charset' => 'utf8mb4',
                ],
                'ai' => [
                    'default_provider' => $defaultAi,
                    'grok' => [
                        'api_key' => $grokKey,
                        'model' => 'grok-2-latest',
                    ],
                    'gemini' => [
                        'api_key' => $geminiKey,
                        'model' => 'gemini-2.0-flash',
                    ],
                ],
                'engineering_worker' => [
                    'url' => $workerUrl,
                    'api_key' => '',
                    'enabled' => $workerUrl !== '',
                ],
                'paths' => [
                    'root' => MYAR_ROOT,
                    'storage' => MYAR_ROOT . '/storage',
                    'uploads' => MYAR_ROOT . '/storage/uploads',
                    'private' => MYAR_ROOT . '/storage/private',
                    'logs' => MYAR_ROOT . '/storage/logs',
                ],
            ], true)
            . ";\n";

        if (file_put_contents($localConfig, $configPhp) === false) {
            throw new RuntimeException('نوشتن config.local.php ممکن نشد. مجوز پوشه app/config را بررسی کنید.');
        }
        file_put_contents($lockFile, date('c') . " installed\n");
        $ok = 'نصب با موفقیت انجام شد. اکنون می‌توانید وارد شوید.';
        $step = 'done';
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>نصب مهندس‌یار</title>
  <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;600;700&display=swap" rel="stylesheet">
  <style>
    :root { --bg:#0b1220; --card:#121a2b; --line:#243149; --text:#e8eef8; --muted:#9aa8bc; --accent:#2bb0a6; --warn:#e8a54b; }
    *{box-sizing:border-box} body{margin:0;font-family:Vazirmatn,Tahoma,sans-serif;background:radial-gradient(1200px 600px at 80% -10%,#16324a 0%,var(--bg) 55%);color:var(--text);min-height:100vh}
    .wrap{max-width:720px;margin:0 auto;padding:2.5rem 1.25rem}
    .card{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:1.5rem}
    h1{margin:0 0 .5rem;font-size:1.6rem} p{color:var(--muted)}
    label{display:block;margin:.85rem 0 .35rem;font-size:.9rem;color:var(--muted)}
    input,select{width:100%;padding:.7rem .85rem;border-radius:10px;border:1px solid var(--line);background:#0d1524;color:var(--text);font:inherit}
    .grid{display:grid;grid-template-columns:1fr 1fr;gap:0 1rem}
    @media(max-width:640px){.grid{grid-template-columns:1fr}}
    .btn{margin-top:1.25rem;background:var(--accent);color:#041513;border:0;border-radius:999px;padding:.8rem 1.2rem;font:inherit;font-weight:700;cursor:pointer}
    .err{background:#3a1820;border:1px solid #7a3040;padding:.8rem 1rem;border-radius:10px;margin-bottom:1rem}
    .ok{background:#143028;border:1px solid #2a6a55;padding:.8rem 1rem;border-radius:10px;margin-bottom:1rem}
    .hint{font-size:.82rem;color:var(--warn);margin-top:.35rem}
  </style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <h1>نصب مهندس‌یار AI</h1>
    <p>نصب‌کننده یک‌بارمصرف برای هاست اشتراکی cPanel (PHP + MySQL).</p>
    <?php if ($error): ?><div class="err"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <?php if ($ok): ?><div class="ok"><?= htmlspecialchars($ok, ENT_QUOTES, 'UTF-8') ?> <a href="/login.php" style="color:#5ec8ff">ورود</a></div><?php endif; ?>
    <?php if ($step !== 'done'): ?>
    <form method="post">
      <input type="hidden" name="step" value="install">
      <h3>پایگاه‌داده</h3>
      <div class="grid">
        <div><label>هاست</label><input name="db_host" value="localhost" required></div>
        <div><label>پورت</label><input name="db_port" value="3306" required></div>
        <div><label>نام دیتابیس</label><input name="db_name" required></div>
        <div><label>کاربر</label><input name="db_user" required></div>
      </div>
      <label>رمز دیتابیس</label><input name="db_pass" type="password">
      <label>آدرس سایت (مثال: https://ai.example.com)</label><input name="app_url" placeholder="https://" required>
      <h3>مدیر</h3>
      <div class="grid">
        <div><label>نام</label><input name="admin_name" value="مدیر سیستم" required></div>
        <div><label>ایمیل</label><input name="admin_email" type="email" required></div>
      </div>
      <label>رمز عبور</label><input name="admin_pass" type="password" minlength="8" required>
      <h3>هوش مصنوعی (اختیاری — بعداً قابل تنظیم)</h3>
      <label>ارائه‌دهنده پیش‌فرض</label>
      <select name="default_ai"><option value="grok">Grok</option><option value="gemini">Gemini</option></select>
      <label>GROK_API_KEY</label><input name="grok_key" type="password" autocomplete="off">
      <label>GEMINI_API_KEY</label><input name="gemini_key" type="password" autocomplete="off">
      <label>ENGINEERING_WORKER_URL (اختیاری)</label><input name="worker_url" placeholder="خالی = غیرفعال صادقانه">
      <p class="hint">کلیدها فقط روی سرور ذخیره می‌شوند و هرگز به مرورگر ارسال نمی‌گردند.</p>
      <button class="btn" type="submit">ایجاد جداول و ادمین</button>
    </form>
    <?php endif; ?>
  </div>
</div>
</body>
</html>
