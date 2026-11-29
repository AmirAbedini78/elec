<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/app/Core/bootstrap.php';

use Myar\Helpers\View;

require_login();
$tool = preg_replace('/[^a-z0-9_\-]/i', '', (string)($_GET['tool'] ?? 'tool')) ?: 'tool';

// PCB Auto Designer is live — redirect away from Coming Soon
if ($tool === 'pcb-auto') {
    header('Location: /tools/pcb-auto.php', true, 302);
    exit;
}

$labels = [
    'firmware' => 'Firmware AI',
    'circuit' => 'Circuit Designer',
    'signal' => 'Signal Analyzer',
];
$title = $labels[$tool] ?? 'ابزار آینده';

ob_start();
?>
<div class="container" style="padding:2rem 0 3rem">
  <div class="panel">
    <span class="badge badge-soon">به‌زودی</span>
    <h2><?= e($title) ?></h2>
    <p class="muted">این صفحهٔ Coming Soon عمومی است. PCB Auto Designer بومی فعال است: <a href="/tools/pcb-auto.php">/tools/pcb-auto.php</a></p>
    <a class="btn btn-secondary" href="/dashboard.php">بازگشت به میزکار</a>
  </div>
</div>
<?php
View::render($title, ob_get_clean());
