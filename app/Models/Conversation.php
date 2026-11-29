<?php
declare(strict_types=1);

namespace Myar\Models;

use Myar\Database\Connection;
use PDO;

final class Conversation
{
    public static function create(int $userId, string $toolSlug, ?int $projectId = null, ?string $title = null, bool $consent = false, ?string $provider = null, ?string $model = null): int
    {
        $pdo = Connection::get();
        $stmt = $pdo->prepare(
            'INSERT INTO ai_conversations (user_id, project_id, tool_slug, title, provider, model, consent_share)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $projectId, $toolSlug, $title, $provider, $model, $consent ? 1 : 0]);
        return (int) $pdo->lastInsertId();
    }

    public static function addMessage(int $conversationId, string $role, string $content, ?array $citations = null): int
    {
        $pdo = Connection::get();
        $stmt = $pdo->prepare(
            'INSERT INTO ai_messages (conversation_id, role, content, citations_json) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([
            $conversationId,
            $role,
            $content,
            $citations ? json_encode($citations, JSON_UNESCAPED_UNICODE) : null,
        ]);
        $upd = $pdo->prepare('UPDATE ai_conversations SET updated_at = NOW() WHERE id = ?');
        $upd->execute([$conversationId]);
        return (int) $pdo->lastInsertId();
    }

    public static function listForUser(int $userId, int $limit = 30): array
    {
        $pdo = Connection::get();
        $stmt = $pdo->prepare(
            'SELECT id, project_id, tool_slug, title, provider, created_at, updated_at
             FROM ai_conversations WHERE user_id = ? ORDER BY updated_at DESC LIMIT ?'
        );
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function messages(int $conversationId, int $userId): array
    {
        $pdo = Connection::get();
        $own = $pdo->prepare('SELECT id FROM ai_conversations WHERE id = ? AND user_id = ?');
        $own->execute([$conversationId, $userId]);
        if (!$own->fetch()) {
            return [];
        }
        $stmt = $pdo->prepare('SELECT role, content, citations_json, created_at FROM ai_messages WHERE conversation_id = ? ORDER BY id ASC');
        $stmt->execute([$conversationId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
}
