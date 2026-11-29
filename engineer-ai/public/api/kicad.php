<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Myar\Core\Response;
use Myar\Middleware\Csrf;
use Myar\Middleware\RateLimit;
use Myar\Services\Engineering\EngineeringWorkerClient;
use Myar\Services\KiCad\KiCadInspector;

if (!is_logged_in()) {
    Response::json(['ok' => false, 'error' => 'Unauthorized'], 401);
}

RateLimit::api('kicad:' . current_user_id());
$body = array_merge($_GET, $_POST, json_body());
$action = (string) ($body['action'] ?? 'inspect');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    Csrf::enforce();
}

try {
    if ($action === 'worker_status') {
        Response::json(['ok' => true, 'worker' => EngineeringWorkerClient::status()]);
    }

    if ($action === 'inspect') {
        $entries = $body['entries'] ?? [];
        if (!is_array($entries)) {
            Response::json(['ok' => false, 'error' => 'entries نامعتبر'], 422);
        }
        $res = KiCadInspector::analyzeStructure($entries);
        Response::json($res, !empty($res['ok']) ? 200 : 400);
    }

    if ($action === 'erc_drc') {
        // Honest: only via worker — never fake
        $res = KiCadInspector::requestErcDrc([
            'project_hint' => $body['project_hint'] ?? null,
        ]);
        Response::json($res, !empty($res['ok']) ? 200 : 503);
    }

    Response::json(['ok' => false, 'error' => 'Unknown action'], 400);
} catch (Throwable $e) {
    Response::json(['ok' => false, 'error' => 'Server error'], 500);
}
