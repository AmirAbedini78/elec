<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Myar\Core\Response;
use Myar\Helpers\UploadGuard;
use Myar\Middleware\Csrf;
use Myar\Middleware\RateLimit;
use Myar\Models\Project;
use Myar\Models\ProjectFile;

if (!is_logged_in()) {
    Response::json(['ok' => false, 'error' => 'Unauthorized'], 401);
}

Csrf::enforce();
RateLimit::api('upload:' . current_user_id());

if (empty($_FILES['file'])) {
    Response::json(['ok' => false, 'error' => 'فایلی ارسال نشد'], 422);
}

$validated = UploadGuard::validateUploadedFile($_FILES['file']);
if (!$validated['ok']) {
    Response::json($validated, 422);
}

$projectId = (int) ($_POST['project_id'] ?? 0);
$kind = (string) ($_POST['file_kind'] ?? 'other');
$allowedKinds = ['bom', 'datasheet', 'kicad_zip', 'other', 'inventory', 'quote'];
if (!in_array($kind, $allowedKinds, true)) {
    $kind = 'other';
}

$uid = current_user_id();
if ($projectId > 0) {
    $p = Project::find($projectId, $uid);
    if (!$p) {
        Response::json(['ok' => false, 'error' => 'پروژه یافت نشد'], 404);
    }
} else {
    // Create ephemeral project bucket id 0 not allowed by FK — require or auto-create
    $projectId = Project::create($uid, 'آپلود ' . date('Y-m-d H:i'), '', 'draft');
}

$stored = UploadGuard::storePrivate($validated, $uid, $kind);
if (!$stored['ok']) {
    Response::json($stored, 500);
}

$id = ProjectFile::create(
    $projectId,
    $uid,
    $stored['original'],
    $stored['stored_name'],
    $stored['relative_path'],
    $stored['mime'],
    $stored['size'],
    $kind,
    $stored['sha256']
);

Response::json([
    'ok' => true,
    'file_id' => $id,
    'project_id' => $projectId,
    'original_name' => $stored['original'],
    'size' => $stored['size'],
    'sha256' => $stored['sha256'],
    // Never return absolute server path
]);
