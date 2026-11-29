<?php
declare(strict_types=1);

namespace Myar\Services\Signal;

use Myar\Services\Engineering\EngineeringWorkerClient;

/**
 * Light server-side helpers for signal CSV. Heavy DSP = Worker only.
 * Primary stats/FFT run client-side for privacy/performance on cPanel.
 */
final class SignalAnalyzer
{
    /**
     * @param list<float> $samples
     */
    public static function basicStats(array $samples): array
    {
        $n = count($samples);
        if ($n === 0) {
            return ['ok' => false, 'error' => 'نمونه خالی است.'];
        }
        $min = min($samples);
        $max = max($samples);
        $sum = array_sum($samples);
        $mean = $sum / $n;
        $var = 0.0;
        foreach ($samples as $v) {
            $var += ($v - $mean) ** 2;
        }
        $var /= $n;
        return [
            'ok' => true,
            'count' => $n,
            'min' => $min,
            'max' => $max,
            'mean' => $mean,
            'std' => sqrt($var),
            'peak_to_peak' => $max - $min,
        ];
    }

    public static function workerStatus(): array
    {
        $st = EngineeringWorkerClient::status();
        return [
            'heavy_dsp_available' => !empty($st['enabled']),
            'message' => !empty($st['enabled'])
                ? 'DSP سنگین / پروتکل‌دیکود از Worker قابل درخواست است (signal_dsp).'
                : 'تحلیل سنگین DSP روی این استقرار غیرفعال است. آمار و FFT ساده سمت مرورگر انجام می‌شود.',
            'worker' => $st,
        ];
    }

    public static function requestHeavyDsp(array $payload): array
    {
        return EngineeringWorkerClient::request('signal_dsp', $payload);
    }
}