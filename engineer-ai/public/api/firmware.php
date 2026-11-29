<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Myar\Core\Response;
use Myar\Middleware\Csrf;
use Myar\Middleware\RateLimit;
use Myar\Models\Conversation;
use Myar\Services\Engineering\EngineeringWorkerClient;
use Myar\Services\Firmware\FirmwareAiService;

if (!is_logged_in()) {
    Response::json(['ok' => false, 'error' => 'Unauthorized'], 401);
}

Csrf::enforce();
RateLimit::api('fw:' . current_user_id());
$body = json_body();
$action = (string) ($body['action'] ?? 'analyze');
$uid = current_user_id();

try {
    if ($action === 'analyze') {
        RateLimit::ai($uid);
        $res = FirmwareAiService::analyze(
            $uid,
            (string) ($body['mode'] ?? 'explain'),
            (string) ($body['content'] ?? ''),
            (string) ($body['platform'] ?? 'generic'),
            isset($body['provider']) ? (string) $body['provider'] : null,
            !empty($body['consent'])
        );
        if (!empty($res['ok'])) {
            $cid = Conversation::create($uid, 'firmware_ai', isset($body['project_id']) ? (int)$body['project_id'] : null, 'Firmware AI', true, $res['provider'] ?? null, $res['model'] ?? null);
            Conversation::addMessage($cid, 'user', mb_substr((string)($body['content'] ?? ''), 0, 500));
            Conversation::addMessage($cid, 'assistant', (string) ($res['text'] ?? ''));
            $res['conversation_id'] = $cid;
        }
        unset($res['raw']);
        Response::json($res, !empty($res['ok']) ? 200 : 400);
    }
    if ($action === 'build') {
        $res = EngineeringWorkerClient::request('firmware_build', is_array($body['payload'] ?? null) ? $body['payload'] : [], isset($body['project_id']) ? (int)$body['project_id'] : null);
        Response::json($res, !empty($res['disabled']) ? 503 : (!empty($res['ok']) || !empty($res['job_id']) ? 200 : 503));
    }
    Response::json(['ok' => false, 'error' => 'Unknown action'], 400);
} catch (Throwable $e) {
    error_log('api/firmware: ' . $e->getMessage());
    Response::json(['ok' => false, 'error' => 'Server error'], 500);
}