<?php
/**
 * MohandesYar AI — Example configuration
 * Copy to config.local.php and fill real values. NEVER commit config.local.php.
 */
return [
    'app' => [
        'name' => 'مهندس‌یار',
        'name_en' => 'MohandesYar AI',
        'env' => 'production', // local | production
        'url' => 'https://ai.example.com',
        'timezone' => 'Asia/Tehran',
        'locale' => 'fa',
        'debug' => false,
        'session_name' => 'MYAR_SESS',
        'csrf_token_name' => '_csrf',
        'max_upload_mb' => 25,
        'rate_limit_per_minute' => 60,
        'ai_rate_limit_per_hour' => 40,
    ],

    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'mohandesyar',
        'user' => 'db_user',
        'pass' => 'CHANGE_ME',
        'charset' => 'utf8mb4',
    ],

    'ai' => [
        'default_provider' => 'grok', // grok | gemini
        'timeout_seconds' => 60,
        'grok' => [
            'api_key' => '', // GROK_API_KEY
            'model' => 'grok-2-latest',
            'endpoint' => 'https://api.x.ai/v1/chat/completions',
        ],
        'gemini' => [
            'api_key' => '', // GEMINI_API_KEY
            'model' => 'gemini-2.0-flash',
            'endpoint' => 'https://generativelanguage.googleapis.com/v1beta/models',
        ],
    ],

    /**
     * In-source EDA (default on cPanel): browser/WASM always on.
     * Optional CLI pack under tools/eda-bin/bin after scripts/fetch-eda-binaries.*
     */
    'eda' => [
        'cli_enabled' => true,
        'cli_path' => null, // null = auto-detect tools/eda-bin/bin/kicad-cli
        'cli_allow_path' => false, // do not run arbitrary PATH binaries unless set
    ],

    /**
     * Heavy engineering Worker — OPTIONAL upgrade only.
     * Default path is in-source EDA (no VPS required).
     */
    'engineering_worker' => [
        'url' => '', // e.g. https://worker.example.com
        'api_key' => '',
        'timeout_seconds' => 120,
        'enabled' => false,
    ],

    'paths' => [
        // Absolute paths preferred on cPanel after install
        'root' => dirname(__DIR__, 2),
        'storage' => dirname(__DIR__, 2) . '/storage',
        'uploads' => dirname(__DIR__, 2) . '/storage/uploads',
        'private' => dirname(__DIR__, 2) . '/storage/private',
        'logs' => dirname(__DIR__, 2) . '/storage/logs',
    ],

    'security' => [
        'password_min_length' => 8,
        'session_lifetime' => 86400 * 7,
        'allowed_mime' => [
            'text/csv',
            'application/vnd.ms-excel',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/pdf',
            'application/zip',
            'application/x-zip-compressed',
            'text/plain',
            'application/json',
            'image/png',
            'image/jpeg',
            'image/webp',
            'text/x-c',
            'text/x-c++src',
        ],
        'allowed_extensions' => ['csv', 'xlsx', 'xls', 'pdf', 'zip', 'json', 'txt', 'c', 'h', 'cpp', 'hpp', 'log', 'md', 'png', 'jpg', 'jpeg', 'webp'],
    ],
];
