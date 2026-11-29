<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Myar\Core\Response;
use Myar\Middleware\Csrf;
use Myar\Middleware\RateLimit;
use Myar\Models\Conversation;
use Myar\Services\Engineering\EngineeringWorkerClient;
use Myar\Services\PCB\PcbReviewer;

if (!is_logged_in()) {
    Response::json(['ok' => false, 'error' => 'Unauthorized'], 401);
}

Csrf::enforce();
RateLimit::api('pcb:' . current_user_id());
$body = json_body();
$action = (string) ($body['action'] ?? 'review');
$uid = current_user_id();

try {
    if ($action === 'review') {
        RateLimit::ai($uid);
        $res = PcbReviewer::review(
            $uid,
            (string) ($body['description'] ?? ''),
            is_array($body['file_names'] ?? null) ? $body['file_names'] : [],
            isset($body['image_data_url']) ? (string) $body['image_data_url'] : null,
            isset($body['provider']) ? (string) $body['provider'] : null,
            !empty($body['consent'])
        );
        if (!empty($res['ok'])) {
            $cid = Conversation::create($uid, 'pcb_reviewer', isset($body['project_id']) ? (int)$body['project_id'] : null, 'PCB Review', true, $res['provider'] ?? null, $res['model'] ?? null);
            Conversation::addMessage($cid, 'assistant', is_string($res['text'] ?? null) ? $res['text'] : json_encode($res['json'] ?? [], JSON_UNESCAPED_UNICODE));
            $res['conversation_id'] = $cid;
        }
        unset($res['raw']);
        Response::json($res, !empty($res['ok']) ? 200 : 400);
    }
    if ($action === 'erc_drc') {
        $res = EngineeringWorkerClient::request('kicad_erc_drc', is_array($body['payload'] ?? null) ? $body['payload'] : [], isset($body['project_id']) ? (int)$body['project_id'] : null);
        Response::json($res, !empty($res['ok']) || !empty($res['disabled']) ? ($res['disabled'] ?? false ? 503 : 200) : 503);
    }
    Response::json(['ok' => false, 'error' => 'Unknown action'], 400);
} catch (Throwable $e) {
    error_log('api/pcb: ' . $e->getMessage());
    Response::json(['ok' => false, 'error' => 'Server error'], 500);
}