<?php
declare(strict_types=1);

namespace Myar\Services\PCB;

use Myar\Services\AI\AiOrchestrator;
use Myar\Services\Engineering\EngineeringWorkerClient;

/**
 * Advisory PCB review — NOT ERC/DRC. Never fabricates rule-check results.
 */
final class PcbReviewer
{
    public static function disclaimer(): string
    {
        return 'این بررسی مشورتی است و جایگزین ERC/DRC واقعی KiCad نیست. برای ERC/DRC به Engineering Worker نیاز است.';
    }

    public static function review(
        int $userId,
        string $description,
        array $fileNames = [],
        ?string $imageDataUrl = null,
        ?string $provider = null,
        bool $consent = false
    ): array {
        if (!$consent) {
            return ['ok' => false, 'error' => 'رضایت ارسال به AI لازم است.'];
        }
        $description = trim($description);
        if ($description === '' && !$fileNames && !$imageDataUrl) {
            return ['ok' => false, 'error' => 'توضیح طراحی یا نام فایل / تصویر لازم است.'];
        }

        $system = "You are an electronics PCB design advisor. Answer in Persian.\n"
            . "Provide a structured checklist of DESIGN RISKS (power integrity, decoupling, antenna/RF keepout, clearance/creepage suggestions, return paths, connector ESD).\n"
            . "IMPORTANT: This is NOT ERC/DRC. Never claim you ran electrical or design rule checks.\n"
            . "Return JSON with keys: summary, risks (array of {severity:high|medium|low, area, finding, suggestion}), questions_for_engineer, disclaimer.";

        $userParts = [];
        $userParts[] = "توضیح کاربر:\n" . mb_substr($description, 0, 8000);
        if ($fileNames) {
            $userParts[] = "فایل‌های مرتبط پروژه:\n" . implode("\n", array_slice($fileNames, 0, 80));
        }
        if ($imageDataUrl) {
            // Text-only path: describe that image was provided; most providers need multimodal — we send caption note
            $userParts[] = "کاربر تصویر/اسکرین‌شات PCB ضمیمه کرده (بررسی بر اساس توضیح + نام فایل‌ها؛ اگر vision در دسترس نباشد حدس نزن).";
            // Cap base64 inline only if short; otherwise omit binary from text providers
            if (strlen($imageDataUrl) < 200000 && str_starts_with($imageDataUrl, 'data:image/')) {
                $userParts[] = "[image_attached=true mime_hint=" . strtok(substr($imageDataUrl, 5), ';') . "]";
            }
        }

        $messages = [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => implode("\n\n", $userParts)],
        ];

        $res = AiOrchestrator::chat($userId, $messages, 'pcb_reviewer', $provider, [
            'expect_json' => true,
            'json_mode' => true,
        ]);

        $worker = EngineeringWorkerClient::status();
        if ($res['ok']) {
            $res['disclaimer'] = self::disclaimer();
            $res['erc_drc'] = [
                'available' => $worker['enabled'],
                'message' => $worker['enabled']
                    ? 'می‌توانید ERC/DRC واقعی را از Worker درخواست کنید.'
                    : 'ERC/DRC واقعی غیرفعال است (ENGINEERING_WORKER_URL تنظیم نشده).',
            ];
        }
        return $res;
    }
}