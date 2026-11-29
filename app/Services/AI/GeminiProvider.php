<?php
declare(strict_types=1);

namespace Myar\Services\AI;

use Myar\Core\Config;

final class GeminiProvider implements AiProviderInterface
{
    public function name(): string
    {
        return 'gemini';
    }

    public function chat(array $messages, array $options = []): array
    {
        $key = (string) Config::get('ai.gemini.api_key', '');
        $model = (string) ($options['model'] ?? Config::get('ai.gemini.model', 'gemini-2.0-flash'));
        $base = rtrim((string) Config::get('ai.gemini.endpoint', 'https://generativelanguage.googleapis.com/v1beta/models'), '/');
        $timeout = (int) ($options['timeout'] ?? Config::get('ai.timeout_seconds', 60));

        if ($key === '') {
            return ['ok' => false, 'error' => 'کلید Gemini پیکربندی نشده است (GEMINI_API_KEY).'];
        }

        // Convert OpenAI-style messages to Gemini contents
        $contents = [];
        $system = '';
        foreach ($messages as $m) {
            $role = $m['role'] ?? 'user';
            $content = (string) ($m['content'] ?? '');
            if ($role === 'system') {
                $system .= $content . "\n";
                continue;
            }
            $contents[] = [
                'role' => $role === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $content]],
            ];
        }
        if ($system !== '' && $contents) {
            $contents[0]['parts'][0]['text'] = trim($system) . "\n\n" . $contents[0]['parts'][0]['text'];
        }

        $url = $base . '/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($key);
        $payload = ['contents' => $contents];
        if (!empty($options['json_mode'])) {
            $payload['generationConfig'] = ['responseMimeType' => 'application/json'];
        }

        $started = hrtime(true);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $latency = (int) ((hrtime(true) - $started) / 1e6);

        if ($errno) {
            return ['ok' => false, 'error' => 'cURL error: ' . $err, 'latency_ms' => $latency, 'model' => $model];
        }
        $decoded = json_decode((string) $body, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'error' => 'پاسخ نامعتبر از Gemini (JSON).', 'latency_ms' => $latency, 'model' => $model];
        }
        if ($code >= 400 || isset($decoded['error'])) {
            $msg = $decoded['error']['message'] ?? ('HTTP ' . $code);
            return ['ok' => false, 'error' => is_string($msg) ? $msg : json_encode($msg), 'latency_ms' => $latency, 'model' => $model];
        }
        $text = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!is_string($text)) {
            return ['ok' => false, 'error' => 'ساختار پاسخ Gemini ناقص است.', 'raw' => $decoded, 'latency_ms' => $latency, 'model' => $model];
        }
        $usageMeta = $decoded['usageMetadata'] ?? [];
        $usage = [
            'prompt_tokens' => $usageMeta['promptTokenCount'] ?? null,
            'completion_tokens' => $usageMeta['candidatesTokenCount'] ?? null,
            'total_tokens' => $usageMeta['totalTokenCount'] ?? null,
        ];
        return [
            'ok' => true,
            'text' => $text,
            'raw' => $decoded,
            'usage' => $usage,
            'model' => $model,
            'latency_ms' => $latency,
        ];
    }
}
