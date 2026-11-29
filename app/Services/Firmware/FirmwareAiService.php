<?php
declare(strict_types=1);

namespace Myar\Services\Firmware;

use Myar\Services\AI\AiOrchestrator;
use Myar\Services\Engineering\EngineeringWorkerClient;

/**
 * Firmware AI — explain/suggest/decode logs. NO compiler on shared host.
 */
final class FirmwareAiService
{
    public static function analyze(
        int $userId,
        string $action,
        string $content,
        string $platform = 'generic',
        ?string $provider = null,
        bool $consent = false
    ): array {
        if (!$consent) {
            return ['ok' => false, 'error' => 'رضایت ارسال کد/لاگ به AI لازم است.'];
        }
        $content = trim($content);
        if ($content === '') {
            return ['ok' => false, 'error' => 'محتوای کد یا لاگ خالی است.'];
        }
        if (mb_strlen($content) > 80000) {
            $content = mb_substr($content, 0, 80000) . "\n/* truncated */";
        }

        $platform = in_array($platform, ['esp-idf', 'stm32', 'gcc', 'generic'], true) ? $platform : 'generic';
        $action = in_array($action, ['explain', 'suggest', 'decode_log', 'review'], true) ? $action : 'explain';

        $prompts = [
            'explain' => 'کد را توضیح بده (ماژول‌ها، ISR، ریسک‌ها). ادعا نکن که کامپایل شده.',
            'suggest' => 'پیشنهاد بهبود امن/پایدار بده (با تکه‌کد). بدون ادعای بیلد موفق.',
            'decode_log' => 'لاگ/خطا را رمزگشایی کن؛ علت محتمل و گام بعدی دیباگ را بگو.',
            'review' => 'بازبینی سریع: باگ‌های محتمل، race، stack، peripheral misuse.',
        ];

        $system = "You are an embedded firmware assistant for {$platform}. Answer in Persian. "
            . "Never claim you compiled or flashed firmware. Shared hosting cannot run toolchains.";

        $messages = [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $prompts[$action] . "\n\n```\n" . $content . "\n```"],
        ];

        $res = AiOrchestrator::chat($userId, $messages, 'firmware_ai', $provider);
        $worker = EngineeringWorkerClient::status();
        if ($res['ok']) {
            $res['build'] = [
                'available' => $worker['enabled'],
                'message' => $worker['enabled']
                    ? 'بیلد واقعی از طریق Worker (firmware_build) قابل درخواست است.'
                    : 'کامپایل روی هاست اشتراکی غیرفعال است. ENGINEERING_WORKER_URL لازم است.',
            ];
        }
        return $res;
    }
}