<?php
declare(strict_types=1);

use Myar\Core\Config;
use Myar\Core\Session;
use Myar\Middleware\Csrf;

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    return Csrf::token();
}

function csrf_field(): string
{
    $name = Config::get('app.csrf_token_name', '_csrf');
    return '<input type="hidden" name="' . e($name) . '" value="' . e(Csrf::token()) . '">';
}

function asset_url(string $path): string
{
    $path = ltrim($path, '/');
    return '/assets/' . $path;
}

function app_name(): string
{
    return (string) Config::get('app.name', 'مهندس‌یار');
}

function is_logged_in(): bool
{
    return (int) Session::get('user_id', 0) > 0;
}

function current_user_id(): int
{
    return (int) Session::get('user_id', 0);
}

function require_login(): void
{
    if (!is_logged_in()) {
        Session::flash('error', 'برای ادامه وارد شوید.');
        header('Location: /login.php');
        exit;
    }
}

function json_body(): array
{
    $raw = file_get_contents('php://input') ?: '';
    if ($raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function base_path(string $append = ''): string
{
    return MYAR_ROOT . ($append !== '' ? '/' . ltrim($append, '/') : '');
}
