<?php
declare(strict_types=1);

namespace Myar\Middleware;

use Myar\Core\Config;
use Myar\Core\Response;
use Myar\Core\Session;

final class Csrf
{
    public static function token(): string
    {
        $t = Session::get('_csrf');
        if (!is_string($t) || $t === '') {
            $t = bin2hex(random_bytes(32));
            Session::set('_csrf', $t);
        }
        return $t;
    }

    public static function validate(?string $token): bool
    {
        $session = Session::get('_csrf');
        return is_string($session) && is_string($token) && hash_equals($session, $token);
    }

    public static function enforce(): void
    {
        $name = Config::get('app.csrf_token_name', '_csrf');
        $token = $_POST[$name] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if ($token === null) {
            $body = json_decode(file_get_contents('php://input') ?: '', true);
            if (is_array($body) && isset($body[$name])) {
                $token = $body[$name];
            }
        }
        if (!self::validate(is_string($token) ? $token : null)) {
            Response::json(['ok' => false, 'error' => 'CSRF validation failed'], 419);
        }
    }
}
