<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Myar\Core\Response;
use Myar\Middleware\Csrf;
use Myar\Middleware\RateLimit;
use Myar\Models\Conversation;
use Myar\Services\AI\AiOrchestrator;
use Myar\Services\Datasheet\DatasheetService;

if (!is_logged_in()) {
    Response::json(['ok' => false, 'error' => 'Unauthorized'], 401);
}

Csrf::enforce();
RateLimit::api('ai:' . current_user_id());

$body = json_body();
$action = (string) ($body['action'] ?? 'copilot');
$uid = current_user_id();
$provider = isset($body['provider']) ? (string) $body['provider'] : null;
$consent = !empty($body['consent']);

try {
    if ($action === 'providers') {
        Response::json(['ok' => true, 'providers' => AiOrchestrator::providersAvailable()]);
    }

    RateLimit::ai($uid);

    if ($action === 'copilot') {
        $message = trim((string) ($body['message'] ?? ''));
        if ($message === '') {
            Response::json(['ok' => false, 'error' => 'پیام خالی است'], 422);
        }
        $context = '';
        if ($consent && !empty($body['context'])) {
            $context = mb_substr((string) $body['context'], 0, 40000);
        } elseif (!empty($body['context']) && !$consent) {
            Response::json(['ok' => false, 'error' => 'ارسال داده پروژه به AI نیازمند رضایت است.'], 403);
        }

        $system = 'You are MohandesYar Engineering Copilot. Answer in Persian. Be precise about electronics. Do not invent test results (ERC/DRC/SPICE).';
        $messages = [
            ['role' => 'system', 'content' => $system],
        ];
        if ($context !== '') {
            $messages[] = ['role' => 'user', 'content' => "Context (user-consented):\n" . $context];
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        $res = AiOrchestrator::chat($uid, $messages, 'copilot', $provider);
        if ($res['ok']) {
            $cid = Conversation::create($uid, 'copilot', isset($body['project_id']) ? (int)$body['project_id'] : null, mb_substr($message, 0, 80), $consent, $res['provider'] ?? null, $res['model'] ?? null);
            Conversation::addMessage($cid, 'user', $message);
            Conversation::addMessage($cid, 'assistant', $res['text']);
            $res['conversation_id'] = $cid;
        }
        unset($res['raw']);
        Response::json($res, $res['ok'] ? 200 : 502);
    }

    if ($action === 'datasheet_ask') {
        $pages = $body['pages'] ?? [];
        $q = (string) ($body['question'] ?? '');
        $res = DatasheetService::ask($uid, is_array($pages) ? $pages : [], $q, $provider, $consent);
        unset($res['raw']);
        Response::json($res, !empty($res['ok']) ? 200 : 400);
    }

    if ($action === 'datasheet_extract') {
        $pages = $body['pages'] ?? [];
        $res = DatasheetService::extractSpecs($uid, is_array($pages) ? $pages : [], $provider, $consent);
        unset($res['raw']);
        Response::json($res, !empty($res['ok']) ? 200 : 400);
    }

    if ($action === 'datasheet_compare') {
        $res = DatasheetService::compare(
            $uid,
            is_array($body['pages_a'] ?? null) ? $body['pages_a'] : [],
            is_array($body['pages_b'] ?? null) ? $body['pages_b'] : [],
            (string) ($body['label_a'] ?? 'A'),
            (string) ($body['label_b'] ?? 'B'),
            $provider,
            $consent
        );
        unset($res['raw']);
        Response::json($res, !empty($res['ok']) ? 200 : 400);
    }

    if ($action === 'datasheet_search') {
        $pages = $body['pages'] ?? [];
        $q = (string) ($body['query'] ?? '');
        Response::json(['ok' => true, 'hits' => DatasheetService::searchInPages(is_array($pages) ? $pages : [], $q)]);
    }

    Response::json(['ok' => false, 'error' => 'Unknown action'], 400);
} catch (Throwable $e) {
    error_log('api/ai: ' . $e->getMessage());
    Response::json(['ok' => false, 'error' => 'Server error'], 500);
}