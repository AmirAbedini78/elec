<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Myar\Core\Response;
use Myar\Middleware\Csrf;
use Myar\Services\Eda\EdaCliAdapter;
use Myar\Services\Eda\EdaEngineStatus;

require_login();

$action = $_GET['action'] ?? ($_POST['action'] ?? 'status');

if ($action === 'status') {
    Response::json(EdaEngineStatus::snapshot());
}

if ($action === 'cli_version') {
    Csrf::checkOrFail();
    $res = EdaCliAdapter::run(['--version'], 8);
    Response::json(['ok' => true, 'cli' => EdaCliAdapter::status(), 'run' => $res]);
}

Response::json(['ok' => false, 'error' => 'unknown action'], 400);
