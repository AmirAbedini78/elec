<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Myar\Core\Response;
use Myar\Middleware\Csrf;
use Myar\Middleware\RateLimit;
use Myar\Services\Engineering\EngineeringWorkerClient;

if (!is_logged_in()) {
    Response::json(['ok' => false, 'error' => 'Unauthorized'], 401);
}

RateLimit::api('worker:' . current_user_id());
$body = array_merge($_GET, $_POST, json_body());
$action = (string) ($body['action'] ?? 'status');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $action !== 'status' && $action !== 'contract') {
    Csrf::enforce();
}

try {
    if ($action === 'status') {
        Response::json(['ok' => true, 'worker' => EngineeringWorkerClient::status()]);
    }
    if ($action === 'contract') {
        Response::json(['ok' => true, 'contract' => EngineeringWorkerClient::contract()]);
    }
    if ($action === 'submit') {
        Csrf::enforce();
        $jobType = (string) ($body['job_type'] ?? '');
        $payload = is_array($body['payload'] ?? null) ? $body['payload'] : [];
        $projectId = isset($body['project_id']) ? (int) $body['project_id'] : null;
        $res = EngineeringWorkerClient::request($jobType, $payload, $projectId);
        Response::json($res, !empty($res['ok']) || !empty($res['job_id']) ? 200 : 503);
    }
    if ($action === 'poll') {
        $jobId = (string) ($body['job_id'] ?? '');
        $res = EngineeringWorkerClient::poll($jobId);
        Response::json($res, !empty($res['ok']) ? 200 : 503);
    }
    Response::json(['ok' => false, 'error' => 'Unknown action'], 400);
} catch (Throwable $e) {
    Response::json(['ok' => false, 'error' => 'Server error'], 500);
}