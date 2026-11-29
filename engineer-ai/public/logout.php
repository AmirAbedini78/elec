<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/Core/bootstrap.php';

use Myar\Auth\AuthService;

AuthService::logout();
header('Location: /');
exit;
