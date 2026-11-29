<?php
declare(strict_types=1);

namespace Myar\Models;

use Myar\Database\Connection;
use PDO;

final class Project
{
    public static function listForUser(int $userId): array
    {
        $pdo = Connection::get();
        $stmt = $pdo->prepare(
            'SELECT id, title, description, status, created_at, updated_at
             FROM projects WHERE user_id = ? ORDER BY updated_at DESC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function find(int $id, int $userId): ?array
    {
        $pdo = Connection::get();
        $stmt = $pdo->prepare('SELECT * FROM projects WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$id, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function create(int $userId, string $title, string $description = '', string $status = 'active'): int
    {
        $pdo = Connection::get();
        $stmt = $pdo->prepare(
            'INSERT INTO projects (user_id, title, description, status) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$userId, mb_substr(trim($title), 0, 200), $description, $status]);
        $id = (int) $pdo->lastInsertId();
        AuditLog::write($userId, 'project.create', 'project', $id);
        return $id;
    }

    public static function update(int $id, int $userId, array $fields): bool
    {
        $allowed = ['title', 'description', 'status'];
        $sets = [];
        $vals = [];
        foreach ($allowed as $k) {
            if (array_key_exists($k, $fields)) {
                $sets[] = "$k = ?";
                $vals[] = $fields[$k];
            }
        }
        if (!$sets) {
            return false;
        }
        $vals[] = $id;
        $vals[] = $userId;
        $pdo = Connection::get();
        $sql = 'UPDATE projects SET ' . implode(', ', $sets) . ' WHERE id = ? AND user_id = ?';
        $stmt = $pdo->prepare($sql);
        $ok = $stmt->execute($vals);
        if ($ok) {
            AuditLog::write($userId, 'project.update', 'project', $id);
        }
        return $ok;
    }

    public static function delete(int $id, int $userId): bool
    {
        $pdo = Connection::get();
        $stmt = $pdo->prepare('DELETE FROM projects WHERE id = ? AND user_id = ?');
        $ok = $stmt->execute([$id, $userId]);
        if ($ok && $stmt->rowCount()) {
            AuditLog::write($userId, 'project.delete', 'project', $id);
            return true;
        }
        return false;
    }
}
