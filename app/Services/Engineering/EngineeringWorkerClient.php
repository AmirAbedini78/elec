<?php
declare(strict_types=1);

namespace Myar\Services\Engineering;

use Myar\Core\Config;

/**
 * Adapter for off-host heavy engineering jobs (KiCad ERC/DRC, NGSpice, compilers).
 * When ENGINEERING_WORKER_URL is unset, features MUST stay disabled — never fake results.
 */
final class EngineeringWorkerClient
{
    public const JOB_TYPES = [
        'kicad_erc_drc' => 'KiCad ERC/DRC',
        'kicad_bom' => 'KiCad BOM export',
        'kicad_gerber' => 'Gerber/Drill',
        'kicad_step' => 'STEP/GLB 3D',
        'kicad_schematic_gen' => 'Auto schematic generation',
        'kicad_pcb_route' => 'PCB auto-route/layout',
        'ngspice_sim' => 'NGSpice simulation',
        'firmware_build' => 'Firmware compile (ESP-IDF/STM32/GCC)',
        'signal_dsp' => 'Heavy DSP / protocol decode',
    ];

    public static function isEnabled(): bool
    {
        $url = trim((string) Config::get('engineering_worker.url', ''));
        return $url !== '' && (bool) Config::get('engineering_worker.enabled', false);
    }

    public static function status(): array
    {
        if (!self::isEnabled()) {
            return [
                'enabled' => false,
                'message' => 'Worker کارخانه‌ای اختیاری است. مسیر پیش‌فرض: موتور EDA درون‌سورس (سازگار با KiCad) در مرورگر — Place/Route/Gerber/Spice-Lite. بدون نیاز به VPS.',
                'job_types' => array_keys(self::JOB_TYPES),
            ];
        }
        return [
            'enabled' => true,
            'url_host' => parse_url((string) Config::get('engineering_worker.url'), PHP_URL_HOST),
            'message' => 'Engineering Worker متصل است.',
            'job_types' => array_keys(self::JOB_TYPES),
        ];
    }

    public static function contract(): array
    {
        return [
            'base_path' => '/v1/jobs',
            'create' => [
                'method' => 'POST',
                'body' => ['job_type' => 'string', 'payload' => 'object', 'project_id' => 'int|null', 'callback_url' => 'string|null'],
            ],
            'get' => [
                'method' => 'GET',
                'path' => '/v1/jobs/{job_id}',
            ],
            'status_enum' => ['queued', 'running', 'succeeded', 'failed', 'cancelled'],
            'job_types' => self::JOB_TYPES,
            'response_shape' => [
                'ok' => 'bool',
                'job_id' => 'string',
                'status' => 'string',
                'result' => 'object|null',
                'artifacts' => 'array|null',
                'error' => 'string|null',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function request(string $jobType, array $payload = [], ?int $projectId = null): array
    {
        if (!self::isEnabled()) {
            return [
                'ok' => false,
                'disabled' => true,
                'error' => 'Engineering Worker غیرفعال است. نتیجه جعلی تولید نمی‌شود.',
                'job_type' => $jobType,
            ];
        }
        if (!isset(self::JOB_TYPES[$jobType])) {
            return ['ok' => false, 'error' => 'Unknown job_type: ' . $jobType];
        }

        $base = rtrim((string) Config::get('engineering_worker.url'), '/');
        $url = $base . '/v1/jobs';
        $key = (string) Config::get('engineering_worker.api_key', '');
        $timeout = (int) Config::get('engineering_worker.timeout_seconds', 120);

        $body = json_encode([
            'job_type' => $jobType,
            'payload' => $payload,
            'project_id' => $projectId,
        ], JSON_UNESCAPED_UNICODE);

        return self::curlJson('POST', $url, $body, $key, $timeout);
    }

    public static function poll(string $jobId): array
    {
        if (!self::isEnabled()) {
            return [
                'ok' => false,
                'disabled' => true,
                'error' => 'Engineering Worker غیرفعال است.',
            ];
        }
        $jobId = preg_replace('/[^a-zA-Z0-9_\-]/', '', $jobId) ?? '';
        if ($jobId === '') {
            return ['ok' => false, 'error' => 'job_id نامعتبر'];
        }
        $base = rtrim((string) Config::get('engineering_worker.url'), '/');
        $url = $base . '/v1/jobs/' . rawurlencode($jobId);
        $key = (string) Config::get('engineering_worker.api_key', '');
        $timeout = (int) Config::get('engineering_worker.timeout_seconds', 60);
        return self::curlJson('GET', $url, null, $key, $timeout);
    }

    private static function curlJson(string $method, string $url, ?string $body, string $key, int $timeout): array
    {
        $headers = ['Accept: application/json'];
        if ($key !== '') {
            $headers[] = 'Authorization: Bearer ' . $key;
        }
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_CUSTOMREQUEST => $method,
        ];
        if ($method === 'POST') {
            $headers[] = 'Content-Type: application/json';
            $opts[CURLOPT_HTTPHEADER] = $headers;
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = $body ?? '{}';
        }
        curl_setopt_array($ch, $opts);
        $resp = curl_exec($ch);
        $errno = curl_errno($ch);
        $err = curl_error($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($errno) {
            return ['ok' => false, 'error' => 'Worker unreachable: ' . $err];
        }
        $decoded = json_decode((string) $resp, true);
        if (!is_array($decoded)) {
            return ['ok' => false, 'error' => 'پاسخ Worker نامعتبر است.', 'http' => $code];
        }
        $decoded['ok'] = $decoded['ok'] ?? ($code >= 200 && $code < 300);
        $decoded['http'] = $code;
        return $decoded;
    }
}