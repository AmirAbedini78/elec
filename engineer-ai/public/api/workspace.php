<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Myar\Core\Response;
use Myar\Database\Connection;
use Myar\Middleware\Csrf;
use Myar\Middleware\RateLimit;
use Myar\Models\Conversation;
use Myar\Services\AI\AiOrchestrator;
use Myar\Services\Engineering\WorkspaceTools;

if (!is_logged_in()) {
    Response::json(['ok' => false, 'error' => 'ابتدا وارد حساب شوید.'], 401);
}

Csrf::enforce();
$userId = current_user_id();
RateLimit::api('workspace:' . $userId);
$body = json_body();
$action = $body['action'] ?? '';
$id = $body['conversation_id'] ?? null;
$pdo = Connection::get();
$history = [];
if ($id !== null) {
    if (!is_int($id) || $id < 1) {
        Response::json(['ok' => false, 'error' => 'شناسه گفتگو معتبر نیست.'], 422);
    }
    $own = $pdo->prepare("SELECT id FROM ai_conversations WHERE id = ? AND user_id = ? AND tool_slug = 'workspace'");
    $own->execute([$id, $userId]);
    if (!$own->fetchColumn()) {
        Response::json(['ok' => false, 'error' => 'گفتگو پیدا نشد.'], 404);
    }
    $messages = $pdo->prepare("SELECT role, content FROM ai_messages WHERE conversation_id = ? ORDER BY id DESC LIMIT 24");
    $messages->execute([$id]);
    $history = array_reverse($messages->fetchAll(PDO::FETCH_ASSOC));
}

if ($action === 'history') {
    Response::json(['ok' => true, 'history' => $history]);
}

try {
    $message = $body['message'] ?? null;
    $result = null;
    $provider = null;
    $model = null;
    if ($action === 'calculate') {
        $call = $body['call'] ?? null;
        if (!is_array($call)) {
            throw new InvalidArgumentException('ساختار درخواست محاسبه معتبر نیست.');
        }
        $result = WorkspaceTools::execute($call);
        $message = 'قانون اهم: ' . json_encode($call['arguments'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $reply = 'نتیجه محاسبه: ' . sprintf('%.10g', $result['value']) . ' ' . $result['unit'];
    } elseif ($action === 'chat' && is_string($message) && trim($message) !== '' && mb_strlen($message) <= 3000) {
        $message = trim($message);
        $auto = ($body['autopilot'] ?? false) === true;
        $share = ($body['share_history'] ?? false) === true;
        $system = 'You are the MohandesYar engineering assistant. Answer in Persian. Never claim any simulation or tool ran without a tool result.';
        if ($auto) {
            $system .= ' Return only a JSON object with reply (Persian string) and call (null or an object with tool="ohm_law" and arguments). '
                . 'For Ohm law give exactly two numeric arguments from voltage in V, current in A, resistance in ohms. '
                . 'If insufficient information ask in reply. Do not invent input values. For other tasks use null call.';
        }
        $turns = [['role' => 'system', 'content' => $system]];
        if ($share) {
            $turns = array_merge($turns, array_slice($history, -8));
        }
        $turns[] = ['role' => 'user', 'content' => $message];
        $available = array_column(AiOrchestrator::providersAvailable(), 'id');
        if (!$available) {
            Response::json(['ok' => false, 'error' => 'ارائه‌دهنده هوش مصنوعی روی سرور تنظیم نشده است.'], 503);
        }
        RateLimit::ai($userId);
        $ai = AiOrchestrator::chat($userId, $turns, 'workspace', $available[0], ['expect_json' => $auto]);
        if (!$ai['ok']) {
            Response::json(['ok' => false, 'error' => 'پاسخ معتبری از ارائه‌دهنده دریافت نشد.'], 502);
        }
        $provider = $ai['provider'];
        $model = $ai['model'];
        $reply = $auto ? ($ai['json']['reply'] ?? null) : $ai['text'];
        $call = $auto ? ($ai['json']['call'] ?? null) : null;
        if (!is_string($reply) || mb_strlen($reply) > 8000 || (!$reply && $call === null)) {
            Response::json(['ok' => false, 'error' => 'ساختار پاسخ دستیار معتبر نبود.'], 502);
        }
        if ($call !== null) {
            if (!is_array($call)) {
                throw new InvalidArgumentException('ساختار ابزار پیشنهادی معتبر نیست.');
            }
            $result = WorkspaceTools::execute($call);
            $reply = 'نتیجه محاسبه: ' . sprintf('%.10g', $result['value']) . ' ' . $result['unit'];
        }
    } else {
        throw new InvalidArgumentException('پیام یا عملیات میزکار معتبر نیست.');
    }

    $pdo->beginTransaction();
    $id ??= Conversation::create($userId, 'workspace', null, mb_substr($message, 0, 80), false, $provider, $model);
    Conversation::addMessage($id, 'user', $message);
    Conversation::addMessage($id, 'assistant', $reply);
    $pdo->commit();
    Response::json(['ok' => true, 'conversation_id' => $id, 'message' => $message, 'reply' => $reply, 'result' => $result]);
} catch (InvalidArgumentException $error) {
    Response::json(['ok' => false, 'error' => $error->getMessage()], 422);
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('workspace: ' . $error::class);
    Response::json(['ok' => false, 'error' => 'خطا در اجرای درخواست میزکار.'], 500);
}
