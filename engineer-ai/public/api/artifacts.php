<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Myar\Core\Response;
use Myar\Database\Connection;
use Myar\Middleware\Csrf;
use Myar\Middleware\RateLimit;
use Myar\Models\AuditLog;
use Myar\Models\Project;

if (!is_logged_in()) {
    Response::json(['ok' => false, 'error' => 'Unauthorized'], 401);
}

Csrf::enforce();
RateLimit::api('artifacts:' . current_user_id());
$body = json_body();
$action = (string) ($body['action'] ?? 'save');
$uid = current_user_id();

try {
    if ($action === 'save') {
        $projectId = (int) ($body['project_id'] ?? 0);
        if ($projectId <= 0 || !Project::find($projectId, $uid)) {
            Response::json(['ok' => false, 'error' => 'پروژه نامعتبر'], 422);
        }
        $type = preg_replace('/[^a-z0-9_\-]/i', '', (string) ($body['artifact_type'] ?? 'artifact')) ?: 'artifact';
        $format = preg_replace('/[^a-z0-9_\-]/i', '', (string) ($body['format'] ?? 'json')) ?: 'json';
        $step = (int) ($body['step_number'] ?? 0);
        $content = $body['content'] ?? [];
        if (!is_array($content)) {
            Response::json(['ok' => false, 'error' => 'content باید شیء JSON باشد'], 422);
        }
        // size cap ~1.5MB json
        $json = json_encode($content, JSON_UNESCAPED_UNICODE);
        if ($json === false || strlen($json) > 1_500_000) {
            Response::json(['ok' => false, 'error' => 'حجم آرتیفکت زیاد است'], 422);
        }
        $pdo = Connection::get();
        $stmt = $pdo->prepare(
            'INSERT INTO design_artifacts (project_id, user_id, step_number, artifact_type, format, content_json, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([$projectId, $uid, $step, $type, $format, $json]);
        $id = (int) $pdo->lastInsertId();
        AuditLog::write($uid, 'artifact.save', 'design_artifact', $id, ['type' => $type]);
        Response::json(['ok' => true, 'id' => $id]);
    }
    Response::json(['ok' => false, 'error' => 'Unknown action'], 400);
} catch (Throwable $e) {
    error_log('artifacts: ' . $e->getMessage());
    Response::json(['ok' => false, 'error' => 'Server error — آیا migration جداول design اجرا شده؟'], 500);
}