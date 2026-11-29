<?php
declare(strict_types=1);

namespace Myar\Services\Datasheet;

use Myar\Services\AI\AiOrchestrator;

/**
 * Datasheet AI — server only receives text the user extracted client-side (PDF.js)
 * plus explicit consent for AI. Scanned PDFs with no text must be reported honestly.
 */
final class DatasheetService
{
    public static function buildSystemPrompt(): string
    {
        return <<<'PROMPT'
You are an electronics engineering assistant specialized in component datasheets.
Answer in Persian (Farsi) unless the user asks otherwise.
Always cite page numbers when the user provides page-tagged excerpts like [Page N].
If information is missing from the provided text, say so honestly — do not invent specs.
When extracting structured data, return valid JSON only if asked.
PROMPT;
    }

    /**
     * @param list<array{page:int, text:string}> $pages
     */
    public static function ask(
        int $userId,
        array $pages,
        string $question,
        ?string $provider = null,
        bool $consent = false
    ): array {
        if (!$consent) {
            return ['ok' => false, 'error' => 'ارسال محتوای دیتاشیت به AI نیازمند رضایت صریح کاربر است.'];
        }
        $plain = self::pagesToContext($pages, 120000);
        if (trim($plain) === '') {
            return [
                'ok' => false,
                'error' => 'متن قابل استخراج از PDF یافت نشد. احتمالاً اسکن/تصویری است؛ OCR در این نسخه فعال نیست.',
                'scanned_or_empty' => true,
            ];
        }

        $messages = [
            ['role' => 'system', 'content' => self::buildSystemPrompt()],
            ['role' => 'user', 'content' => "متن دیتاشیت (با شماره صفحه):\n{$plain}\n\nسوال کاربر:\n{$question}"],
        ];
        return AiOrchestrator::chat($userId, $messages, 'datasheet', $provider);
    }

    /**
     * @param list<array{page:int, text:string}> $pages
     */
    public static function extractSpecs(int $userId, array $pages, ?string $provider = null, bool $consent = false): array
    {
        if (!$consent) {
            return ['ok' => false, 'error' => 'رضایت کاربر برای ارسال به AI لازم است.'];
        }
        $plain = self::pagesToContext($pages, 100000);
        if (trim($plain) === '') {
            return ['ok' => false, 'error' => 'متن PDF خالی است (احتمالاً اسکن).', 'scanned_or_empty' => true];
        }
        $messages = [
            ['role' => 'system', 'content' => self::buildSystemPrompt() . "\nReturn ONLY valid JSON."],
            ['role' => 'user', 'content' => "از متن زیر مشخصات را استخراج کن و JSON با کلیدهای زیر برگردان:\n"
                . "part_number, manufacturer, description, package, pinout_summary, voltage_supply, current, temperature_range, "
                . "communications, key_features (array), warnings (array), citations (array of {field, page}).\n\n"
                . $plain],
        ];
        return AiOrchestrator::chat($userId, $messages, 'datasheet_extract', $provider, [
            'expect_json' => true,
            'json_mode' => true,
        ]);
    }

    /**
     * @param list<array{page:int, text:string}> $pagesA
     * @param list<array{page:int, text:string}> $pagesB
     */
    public static function compare(
        int $userId,
        array $pagesA,
        array $pagesB,
        string $labelA = 'A',
        string $labelB = 'B',
        ?string $provider = null,
        bool $consent = false
    ): array {
        if (!$consent) {
            return ['ok' => false, 'error' => 'رضایت کاربر لازم است.'];
        }
        $a = self::pagesToContext($pagesA, 60000);
        $b = self::pagesToContext($pagesB, 60000);
        if (trim($a) === '' || trim($b) === '') {
            return ['ok' => false, 'error' => 'یکی از دیتاشیت‌ها متن قابل استخراج ندارد.'];
        }
        $messages = [
            ['role' => 'system', 'content' => self::buildSystemPrompt()],
            ['role' => 'user', 'content' => "دو دیتاشیت را مقایسه کن (ولتاژ، جریان، دما، پکیج، پین‌اوت، ارتباطات، تفاوت‌های کلیدی). ارجاع صفحه بده.\n\n"
                . "=== Datasheet {$labelA} ===\n{$a}\n\n=== Datasheet {$labelB} ===\n{$b}"],
        ];
        return AiOrchestrator::chat($userId, $messages, 'datasheet_compare', $provider);
    }

    /**
     * @param list<array{page:int, text:string}> $pages
     */
    public static function pagesToContext(array $pages, int $maxChars): string
    {
        $chunks = [];
        $len = 0;
        foreach ($pages as $p) {
            $page = (int) ($p['page'] ?? 0);
            $text = trim((string) ($p['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $block = "[Page {$page}]\n" . mb_substr($text, 0, 8000) . "\n";
            if ($len + mb_strlen($block) > $maxChars) {
                break;
            }
            $chunks[] = $block;
            $len += mb_strlen($block);
        }
        return implode("\n", $chunks);
    }

    public static function searchInPages(array $pages, string $query): array
    {
        $q = mb_strtolower(trim($query));
        if ($q === '') {
            return [];
        }
        $hits = [];
        foreach ($pages as $p) {
            $page = (int) ($p['page'] ?? 0);
            $text = (string) ($p['text'] ?? '');
            $lower = mb_strtolower($text);
            $pos = 0;
            while (($idx = mb_strpos($lower, $q, $pos)) !== false) {
                $start = max(0, $idx - 60);
                $snippet = mb_substr($text, $start, mb_strlen($q) + 120);
                $hits[] = ['page' => $page, 'snippet' => $snippet, 'offset' => $idx];
                $pos = $idx + mb_strlen($q);
                if (count($hits) >= 50) {
                    return $hits;
                }
            }
        }
        return $hits;
    }
}
