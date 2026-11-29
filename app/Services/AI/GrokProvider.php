<?php
declare(strict_types=1);

namespace Myar\Services\AI;

use Myar\Core\Config;

final class GrokProvider implements AiProviderInterface
{
    public function name(): string
    {
        return 'grok';
    }

    public function chat(array $messages, array $options = []): array
    {
        $key = (string) Config::get('ai.grok.api_key', '');
        $model = (string) ($options['model'] ?? Config::get('ai.grok.model', 'grok-2-latest'));
        $endpoint = (string) Config::get('ai.grok.endpoint', 'https://api.x.ai/v1/chat/completions');
        $timeout = (int) ($options['timeout'] ?? Config::get('ai.timeout_seconds', 60));

        if ($key === '') {
            return ['ok' => false, 'error' => 'کلید Grok پیکربندی نشده است (GROK_API_KEY).'];
        }

        $payload = [
            'model' => $model,
            'messages' => $messages,
            'temperature' => $options['temperature'] ?? 0.2,
        ];
        if (!empty($options['json_mode'])) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $started = hrtime(true);
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $key,
            ],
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
            return ['ok' => false, 'error' => 'پاسخ نامعتبر از Grok (JSON).', 'latency_ms' => $latency, 'model' => $model];
        }
        if ($code >= 400) {
            $msg = $decoded['error']['message'] ?? ($decoded['error'] ?? 'HTTP ' . $code);
            return ['ok' => false, 'error' => is_string($msg) ? $msg : json_encode($msg), 'latency_ms' => $latency, 'model' => $model];
        }
        $text = $decoded['choices'][0]['message']['content'] ?? null;
        if (!is_string($text)) {
            return ['ok' => false, 'error' => 'ساختار پاسخ Grok ناقص است.', 'raw' => $decoded, 'latency_ms' => $latency, 'model' => $model];
        }
        $usage = $decoded['usage'] ?? null;
        return [
            'ok' => true,
            'text' => $text,
            'raw' => $decoded,
            'usage' => is_array($usage) ? $usage : [],
            'model' => $model,
            'latency_ms' => $latency,
        ];
    }
}
