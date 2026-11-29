<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Myar\Core\Response;
use Myar\Middleware\Csrf;
use Myar\Middleware\RateLimit;
use Myar\Services\Signal\SignalAnalyzer;

if (!is_logged_in()) {
    Response::json(['ok' => false, 'error' => 'Unauthorized'], 401);
}

RateLimit::api('signal:' . current_user_id());
$body = array_merge($_GET, json_body());
$action = (string) ($body['action'] ?? 'status');

try {
    if ($action === 'status') {
        Response::json(['ok' => true] + SignalAnalyzer::workerStatus());
    }
    if ($action === 'stats') {
        Csrf::enforce();
        $samples = $body['samples'] ?? [];
        if (!is_array($samples)) {
            Response::json(['ok' => false, 'error' => 'samples نامعتبر'], 422);
        }
        $samples = array_map('floatval', array_slice($samples, 0, 50000));
        Response::json(SignalAnalyzer::basicStats($samples));
    }
    if ($action === 'heavy_dsp') {
        Csrf::enforce();
        $res = SignalAnalyzer::requestHeavyDsp(is_array($body['payload'] ?? null) ? $body['payload'] : []);
        Response::json($res, !empty($res['disabled']) ? 503 : 200);
    }
    Response::json(['ok' => false, 'error' => 'Unknown action'], 400);
} catch (Throwable $e) {
    Response::json(['ok' => false, 'error' => 'Server error'], 500);
}