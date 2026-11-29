<?php
declare(strict_types=1);

namespace Myar\Models;

use Myar\Database\Connection;
use PDO;

final class ProjectFile
{
    public static function create(
        int $projectId,
        int $userId,
        string $original,
        string $stored,
        string $rel,
        string $mime,
        int $size,
        string $kind,
        ?string $sha256 = null
    ): int {
        $pdo = Connection::get();
        $stmt = $pdo->prepare(
            'INSERT INTO project_files (project_id, user_id, original_name, stored_name, relative_path, mime_type, size_bytes, file_kind, sha256)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$projectId, $userId, $original, $stored, $rel, $mime, $size, $kind, $sha256]);
        return (int) $pdo->lastInsertId();
    }

    public static function listForProject(int $projectId, int $userId): array
    {
        $pdo = Connection::get();
        $stmt = $pdo->prepare(
            'SELECT pf.* FROM project_files pf
             INNER JOIN projects p ON p.id = pf.project_id
             WHERE pf.project_id = ? AND p.user_id = ?
             ORDER BY pf.created_at DESC'
        );
        $stmt->execute([$projectId, $userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
