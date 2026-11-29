<?php
declare(strict_types=1);

namespace Myar\Models;

use Myar\Database\Connection;
use PDO;

final class ProjectVersion
{
    public static function create(int $projectId, int $userId, string $label, string $notes = '', ?array $snapshot = null): int
    {
        $pdo = Connection::get();
        $stmt = $pdo->prepare(
            'INSERT INTO project_versions (project_id, user_id, version_label, notes, snapshot_json) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $projectId,
            $userId,
            mb_substr(trim($label), 0, 60),
            $notes,
            $snapshot ? json_encode($snapshot, JSON_UNESCAPED_UNICODE) : null,
        ]);
        $id = (int) $pdo->lastInsertId();
        AuditLog::write($userId, 'project.version', 'project', $projectId, ['version_id' => $id]);
        return $id;
    }

    public static function listForProject(int $projectId, int $userId): array
    {
        $pdo = Connection::get();
        $stmt = $pdo->prepare(
            'SELECT v.* FROM project_versions v
             INNER JOIN projects p ON p.id = v.project_id
             WHERE v.project_id = ? AND p.user_id = ?
             ORDER BY v.id DESC'
        );
        $stmt->execute([$projectId, $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}