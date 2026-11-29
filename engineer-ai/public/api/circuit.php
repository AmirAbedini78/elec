<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Myar\Core\Response;
use Myar\Middleware\Csrf;
use Myar\Middleware\RateLimit;
use Myar\Models\Conversation;
use Myar\Services\Circuit\CircuitDesigner;

if (!is_logged_in()) {
    Response::json(['ok' => false, 'error' => 'Unauthorized'], 401);
}

Csrf::enforce();
RateLimit::api('circuit:' . current_user_id());
$body = json_body();
$action = (string) ($body['action'] ?? 'spec');
$uid = current_user_id();

try {
    if ($action === 'spec') {
        RateLimit::ai($uid);
        $req = is_array($body['requirements'] ?? null) ? $body['requirements'] : [];
        $res = CircuitDesigner::generateSpec(
            $uid,
            $req,
            isset($body['component_hints']) ? (string) $body['component_hints'] : null,
            isset($body['provider']) ? (string) $body['provider'] : null,
            !empty($body['consent'])
        );
        if (!empty($res['ok'])) {
            $cid = Conversation::create($uid, 'circuit_designer', isset($body['project_id']) ? (int)$body['project_id'] : null, (string)($req['title'] ?? 'Circuit Spec'), true, $res['provider'] ?? null, $res['model'] ?? null);
            Conversation::addMessage($cid, 'assistant', json_encode($res['spec_json'] ?? $res['json'] ?? [], JSON_UNESCAPED_UNICODE));
            $res['conversation_id'] = $cid;
        }
        unset($res['raw']);
        Response::json($res, !empty($res['ok']) ? 200 : 400);
    }
    if ($action === 'simulate') {
        $res = CircuitDesigner::requestSimulation(is_array($body['payload'] ?? null) ? $body['payload'] : [], isset($body['project_id']) ? (int)$body['project_id'] : null);
        Response::json($res, !empty($res['disabled']) ? 503 : 200);
    }
    if ($action === 'schematic') {
        $res = CircuitDesigner::requestSchematic(is_array($body['payload'] ?? null) ? $body['payload'] : [], isset($body['project_id']) ? (int)$body['project_id'] : null);
        Response::json($res, !empty($res['disabled']) ? 503 : 200);
    }
    Response::json(['ok' => false, 'error' => 'Unknown action'], 400);
} catch (Throwable $e) {
    error_log('api/circuit: ' . $e->getMessage());
    Response::json(['ok' => false, 'error' => 'Server error'], 500);
}