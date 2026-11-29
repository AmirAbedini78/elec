<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Myar\Core\Response;
use Myar\Middleware\Csrf;
use Myar\Middleware\RateLimit;
use Myar\Models\Project;

if (!is_logged_in()) {
    Response::json(['ok' => false, 'error' => 'Unauthorized'], 401);
}

RateLimit::api('projects:' . current_user_id());
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$body = $method === 'GET' ? $_GET : array_merge($_POST, json_body());

if ($method !== 'GET') {
    Csrf::enforce();
}

$uid = current_user_id();
$action = (string) ($body['action'] ?? 'list');

try {
    switch ($action) {
        case 'list':
            Response::json(['ok' => true, 'projects' => Project::listForUser($uid)]);
        case 'get':
            $id = (int) ($body['id'] ?? 0);
            $p = Project::find($id, $uid);
            if (!$p) {
                Response::json(['ok' => false, 'error' => 'یافت نشد'], 404);
            }
            Response::json(['ok' => true, 'project' => $p]);
        case 'create':
            $title = trim((string) ($body['title'] ?? ''));
            if ($title === '') {
                Response::json(['ok' => false, 'error' => 'عنوان لازم است'], 422);
            }
            $id = Project::create($uid, $title, (string) ($body['description'] ?? ''));
            Response::json(['ok' => true, 'id' => $id]);
        case 'update':
            $id = (int) ($body['id'] ?? 0);
            $ok = Project::update($id, $uid, [
                'title' => $body['title'] ?? null,
                'description' => $body['description'] ?? null,
                'status' => $body['status'] ?? null,
            ]);
            Response::json(['ok' => $ok]);
        case 'delete':
            $id = (int) ($body['id'] ?? 0);
            Response::json(['ok' => Project::delete($id, $uid)]);
        default:
            Response::json(['ok' => false, 'error' => 'Unknown action'], 400);
    }
} catch (Throwable $e) {
    Response::json(['ok' => false, 'error' => 'Server error'], 500);
}
