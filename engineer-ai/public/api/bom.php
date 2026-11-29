<?php
declare(strict_types=1);

require_once __DIR__ . '/_init.php';

use Myar\Core\Response;
use Myar\Middleware\Csrf;
use Myar\Middleware\RateLimit;
use Myar\Services\BOM\BomAnalyzer;

if (!is_logged_in()) {
    Response::json(['ok' => false, 'error' => 'Unauthorized'], 401);
}

RateLimit::api('bom:' . current_user_id());
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    Csrf::enforce();
}

$body = array_merge($_POST, json_body());
$action = (string) ($body['action'] ?? 'compare');

try {
    if ($action === 'compare') {
        $bom = $body['bom'] ?? [];
        $inventory = $body['inventory'] ?? [];
        if (!is_array($bom) || !is_array($inventory)) {
            Response::json(['ok' => false, 'error' => 'داده‌ی نامعتبر'], 422);
        }
        // Cap size to protect host
        $bom = array_slice($bom, 0, 5000);
        $inventory = array_slice($inventory, 0, 10000);
        $results = BomAnalyzer::compareInventory($bom, $inventory);
        $dups = BomAnalyzer::detectDuplicates($bom);
        $similar = BomAnalyzer::similarPartNumbers($bom);
        Response::json([
            'ok' => true,
            'results' => $results,
            'duplicates' => $dups,
            'similar' => $similar,
            'note' => 'تطبیق Fuzzy هرگز به‌صورت خودکار پذیرفته نمی‌شود.',
        ]);
    }

    if ($action === 'normalize') {
        $pn = (string) ($body['part_number'] ?? '');
        Response::json(['ok' => true, 'normalized' => BomAnalyzer::normalizePn($pn)]);
    }

    Response::json(['ok' => false, 'error' => 'Unknown action'], 400);
} catch (Throwable $e) {
    Response::json(['ok' => false, 'error' => 'Server error'], 500);
}
