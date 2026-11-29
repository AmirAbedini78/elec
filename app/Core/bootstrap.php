<?php
declare(strict_types=1);

/**
 * MohandesYar AI bootstrap — include from public entry points.
 * Resolves project root for both repo layout and cPanel docroot layouts.
 */
if (!defined('MYAR_ROOT')) {
    $candidates = [
        dirname(__DIR__, 2),                    // .../mohandesyar-ai/app/Core -> mohandesyar-ai
        dirname(__DIR__, 3) . '/mohandesyar-ai',
        dirname(__DIR__),                       // if app is sibling mishap
        dirname(__DIR__, 2) . '/..',
    ];
    // When this file lives at app/Core/bootstrap.php, root is two levels up.
    $root = dirname(__DIR__, 2);
    // Alternate: public is at DOMAIN_ROOT and app is at DOMAIN_ROOT/../app
    $alt = dirname(__DIR__, 2);
    if (!is_dir($root . '/app') && is_dir(dirname(__DIR__) . '/config')) {
        $root = dirname(__DIR__, 1); // app itself as root — unsupported
    }
    define('MYAR_ROOT', $root);
}
if (!defined('MYAR_APP')) {
    define('MYAR_APP', MYAR_ROOT . '/app');
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'Myar\\';
    if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = MYAR_APP . '/' . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

require_once MYAR_APP . '/Helpers/functions.php';

use Myar\Core\Config;
use Myar\Core\Session;

Config::load();
date_default_timezone_set(Config::get('app.timezone', 'Asia/Tehran'));

if (!Config::get('app.debug', false)) {
    ini_set('display_errors', '0');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}

Session::start();
