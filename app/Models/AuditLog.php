<?php
declare(strict_types=1);

namespace Myar\Models;

use Myar\Database\Connection;

final class AuditLog
{
    public static function write(?int $userId, string $action, ?string $entityType = null, ?int $entityId = null, ?array $meta = null): void
    {
        try {
            $pdo = Connection::get();
            $stmt = $pdo->prepare(
                'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, ip_address, user_agent, meta_json)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);
            $stmt->execute([
                $userId,
                $action,
                $entityType,
                $entityId,
                $_SERVER['REMOTE_ADDR'] ?? null,
                $ua,
                $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
            ]);
        } catch (\Throwable $e) {
            // Never break UX for audit failures
            error_log('AuditLog: ' . $e->getMessage());
        }
    }
}
