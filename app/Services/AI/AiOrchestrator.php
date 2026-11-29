<?php
declare(strict_types=1);

namespace Myar\Services\AI;

use Myar\Core\Config;
use Myar\Database\Connection;
use Myar\Models\AuditLog;

/**
 * Single-provider orchestrator. Auto must NOT dual-send without explicit consent.
 */
final class AiOrchestrator
{
    public static function providersAvailable(): array
    {
        $out = [];
        if ((string) Config::get('ai.grok.api_key', '') !== '') {
            $out[] = ['id' => 'grok', 'label' => 'xAI Grok', 'model' => Config::get('ai.grok.model')];
        }
        if ((string) Config::get('ai.gemini.api_key', '') !== '') {
            $out[] = ['id' => 'gemini', 'label' => 'Google Gemini', 'model' => Config::get('ai.gemini.model')];
        }
        return $out;
    }

    public static function resolveProvider(?string $requested): AiProviderInterface
    {
        $req = strtolower(trim((string) $requested));
        if ($req === '' || $req === 'auto' || $req === 'default') {
            $req = strtolower((string) Config::get('ai.default_provider', 'grok'));
        }
        return match ($req) {
            'gemini' => new GeminiProvider(),
            default => new GrokProvider(),
        };
    }

    /**
     * @param array<int, array{role:string, content:string}> $messages
     */
    public static function chat(
        int $userId,
        array $messages,
        string $toolSlug = 'copilot',
        ?string $provider = null,
        array $options = []
    ): array {
        // Never dual-send: one provider only
        $impl = self::resolveProvider($provider);
        $result = $impl->chat($messages, $options);

        self::logUsage($userId, $impl->name(), $result, $toolSlug);

        if (!$result['ok']) {
            return [
                'ok' => false,
                'error' => $result['error'] ?? 'AI request failed',
                'provider' => $impl->name(),
            ];
        }

        $text = $result['text'];
        $parsed = null;
        if (!empty($options['expect_json'])) {
            $parsed = self::parseJsonStrict($text);
            if ($parsed === null) {
                return [
                    'ok' => false,
                    'error' => 'پاسخ AI JSON معتبر نبود.',
                    'provider' => $impl->name(),
                    'raw_text' => mb_substr($text, 0, 2000),
                ];
            }
        }

        return [
            'ok' => true,
            'text' => $text,
            'json' => $parsed,
            'provider' => $impl->name(),
            'model' => $result['model'] ?? null,
            'usage' => $result['usage'] ?? [],
            'latency_ms' => $result['latency_ms'] ?? null,
        ];
    }

    public static function parseJsonStrict(string $text): ?array
    {
        $text = trim($text);
        // Strip markdown fences if present
        if (preg_match('/^```(?:json)?\s*([\s\S]*?)\s*```$/i', $text, $m)) {
            $text = trim($m[1]);
        }
        $data = json_decode($text, true);
        return is_array($data) ? $data : null;
    }

    private static function logUsage(int $userId, string $provider, array $result, string $toolSlug): void
    {
        try {
            $pdo = Connection::get();
            $usage = $result['usage'] ?? [];
            $stmt = $pdo->prepare(
                'INSERT INTO ai_usage (user_id, provider, model, tool_slug, prompt_tokens, completion_tokens, total_tokens, success, error_message, latency_ms)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $userId,
                $provider,
                $result['model'] ?? null,
                $toolSlug,
                $usage['prompt_tokens'] ?? ($usage['prompt_tokens'] ?? null),
                $usage['completion_tokens'] ?? null,
                $usage['total_tokens'] ?? null,
                !empty($result['ok']) ? 1 : 0,
                empty($result['ok']) ? mb_substr((string) ($result['error'] ?? ''), 0, 500) : null,
                $result['latency_ms'] ?? null,
            ]);
            AuditLog::write($userId, 'ai.chat', 'ai_usage', null, [
                'provider' => $provider,
                'tool' => $toolSlug,
                'ok' => !empty($result['ok']),
            ]);
        } catch (\Throwable $e) {
            error_log('ai_usage: ' . $e->getMessage());
        }
    }
}
