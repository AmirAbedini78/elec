<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Myar\Core\Response;
use Myar\Middleware\Csrf;
use Myar\Middleware\RateLimit;
use Myar\Models\Project;
use Myar\Models\ProjectVersion;
use Myar\Services\DesignPath\DesignPathService;
use Myar\Services\Engineering\EngineeringWorkerClient;

if (!is_logged_in()) {
    Response::json(['ok' => false, 'error' => 'Unauthorized'], 401);
}

RateLimit::api('dpath:' . current_user_id());
$body = array_merge($_GET, json_body());
$action = (string) ($body['action'] ?? 'steps');
$uid = current_user_id();

try {
    if ($action === 'steps') {
        Response::json([
            'ok' => true,
            'steps' => DesignPathService::stepsMeta(),
            'worker' => EngineeringWorkerClient::status(),
        ]);
    }

    if (in_array($action, ['run_local', 'run_worker', 'human_review', 'exports', 'version'], true)) {
        Csrf::enforce();
    }

    $projectId = (int) ($body['project_id'] ?? 0);
    if ($projectId > 0 && !Project::find($projectId, $uid)) {
        Response::json(['ok' => false, 'error' => 'پروژه یافت نشد'], 404);
    }

    if ($action === 'run_local') {
        RateLimit::ai($uid);
        if ($projectId <= 0) {
            Response::json(['ok' => false, 'error' => 'project_id لازم است'], 422);
        }
        $res = DesignPathService::runLocalStep(
            $uid,
            $projectId,
            (int) ($body['step'] ?? 0),
            is_array($body['input'] ?? null) ? $body['input'] : [],
            isset($body['provider']) ? (string) $body['provider'] : null,
            !empty($body['consent'])
        );
        unset($res['raw']);
        Response::json($res, !empty($res['ok']) ? 200 : 400);
    }

    if ($action === 'run_worker') {
        if ($projectId <= 0) {
            Response::json(['ok' => false, 'error' => 'project_id لازم است'], 422);
        }
        $res = DesignPathService::runWorkerStep(
            $uid,
            $projectId,
            (int) ($body['step'] ?? 0),
            is_array($body['payload'] ?? null) ? $body['payload'] : []
        );
        Response::json($res, !empty($res['disabled']) ? 503 : 200);
    }

    if ($action === 'human_review') {
        if ($projectId <= 0) {
            Response::json(['ok' => false, 'error' => 'project_id لازم است'], 422);
        }
        Response::json(DesignPathService::setHumanReview($projectId, $uid, !empty($body['approved']), (string) ($body['note'] ?? '')));
    }

    if ($action === 'exports') {
        if ($projectId <= 0) {
            Response::json(['ok' => false, 'error' => 'project_id لازم است'], 422);
        }
        Response::json(DesignPathService::exportPanel($projectId, $uid));
    }

    if ($action === 'artifacts') {
        if ($projectId <= 0) {
            Response::json(['ok' => false, 'error' => 'project_id لازم است'], 422);
        }
        Response::json(['ok' => true, 'artifacts' => DesignPathService::listArtifacts($projectId, $uid)]);
    }

    if ($action === 'version') {
        if ($projectId <= 0) {
            Response::json(['ok' => false, 'error' => 'project_id لازم است'], 422);
        }
        $id = ProjectVersion::create($projectId, $uid, (string) ($body['label'] ?? 'v' . date('Ymd-His')), (string) ($body['notes'] ?? ''), is_array($body['snapshot'] ?? null) ? $body['snapshot'] : null);
        Response::json(['ok' => true, 'version_id' => $id]);
    }

    if ($action === 'versions') {
        if ($projectId <= 0) {
            Response::json(['ok' => false, 'error' => 'project_id لازم است'], 422);
        }
        Response::json(['ok' => true, 'versions' => ProjectVersion::listForProject($projectId, $uid)]);
    }

    Response::json(['ok' => false, 'error' => 'Unknown action'], 400);
} catch (Throwable $e) {
    error_log('api/design_path: ' . $e->getMessage());
    Response::json(['ok' => false, 'error' => 'Server error'], 500);
}