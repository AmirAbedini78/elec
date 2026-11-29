<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/app/Core/bootstrap.php';

use Myar\Core\Config;
use Myar\Core\Response;

if (!Config::isInstalled()) {
    Response::json(['ok' => false, 'error' => 'App not installed'], 503);
}

header('X-Content-Type-Options: nosniff');
