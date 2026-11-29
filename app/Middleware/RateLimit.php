<?php
declare(strict_types=1);

namespace Myar\Middleware;

use Myar\Core\Config;
use Myar\Core\Response;
use Myar\Database\Connection;
use PDO;

final class RateLimit
{
    public static function hit(string $key, int $max, int $windowSeconds = 60): void
    {
        $pdo = Connection::get();
        $fullKey = substr($key, 0, 180);
        $now = new \DateTimeImmutable('now');

        $stmt = $pdo->prepare('SELECT id, hits, window_start FROM rate_limits WHERE rate_key = ? LIMIT 1');
        $stmt->execute([$fullKey]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $ins = $pdo->prepare('INSERT INTO rate_limits (rate_key, hits, window_start) VALUES (?, 1, ?)');
            $ins->execute([$fullKey, $now->format('Y-m-d H:i:s')]);
            return;
        }

        $start = new \DateTimeImmutable($row['window_start']);
        $elapsed = $now->getTimestamp() - $start->getTimestamp();
        if ($elapsed >= $windowSeconds) {
            $upd = $pdo->prepare('UPDATE rate_limits SET hits = 1, window_start = ? WHERE id = ?');
            $upd->execute([$now->format('Y-m-d H:i:s'), $row['id']]);
            return;
        }

        if ((int) $row['hits'] >= $max) {
            Response::json(['ok' => false, 'error' => 'Rate limit exceeded. لطفاً کمی بعد تلاش کنید.'], 429);
        }

        $upd = $pdo->prepare('UPDATE rate_limits SET hits = hits + 1 WHERE id = ?');
        $upd->execute([$row['id']]);
    }

    public static function api(string $bucket): void
    {
        $max = (int) Config::get('app.rate_limit_per_minute', 60);
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0';
        self::hit($bucket . ':' . $ip, $max, 60);
    }

    public static function ai(int $userId): void
    {
        $max = (int) Config::get('app.ai_rate_limit_per_hour', 40);
        self::hit('ai:' . $userId, $max, 3600);
    }
}
