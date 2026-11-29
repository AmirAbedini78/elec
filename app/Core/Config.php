<?php
declare(strict_types=1);

namespace Myar\Core;

final class Config
{
    private static array $data = [];
    private static bool $loaded = false;

    public static function load(): void
    {
        if (self::$loaded) {
            return;
        }
        $example = MYAR_APP . '/config/config.example.php';
        $local = MYAR_APP . '/config/config.local.php';
        $base = is_file($example) ? require $example : [];
        $override = is_file($local) ? require $local : [];
        self::$data = self::merge($base, $override);

        // Env-style overrides (optional on cPanel if set)
        self::applyEnv('GROK_API_KEY', 'ai.grok.api_key');
        self::applyEnv('GROK_MODEL', 'ai.grok.model');
        self::applyEnv('GEMINI_API_KEY', 'ai.gemini.api_key');
        self::applyEnv('GEMINI_MODEL', 'ai.gemini.model');
        self::applyEnv('DEFAULT_AI_PROVIDER', 'ai.default_provider');
        self::applyEnv('ENGINEERING_WORKER_URL', 'engineering_worker.url');
        self::applyEnv('ENGINEERING_WORKER_KEY', 'engineering_worker.api_key');

        $workerUrl = (string) self::get('engineering_worker.url', '');
        self::$data['engineering_worker']['enabled'] = $workerUrl !== '';

        self::$loaded = true;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $parts = explode('.', $key);
        $cur = self::$data;
        foreach ($parts as $p) {
            if (!is_array($cur) || !array_key_exists($p, $cur)) {
                return $default;
            }
            $cur = $cur[$p];
        }
        return $cur;
    }

    public static function all(): array
    {
        return self::$data;
    }

    public static function isInstalled(): bool
    {
        return is_file(MYAR_ROOT . '/engineer-ai/public/install.lock')
            && is_file(MYAR_APP . '/config/config.local.php');
    }

    private static function applyEnv(string $env, string $dotKey): void
    {
        $val = getenv($env);
        if ($val === false || $val === '') {
            return;
        }
        $parts = explode('.', $dotKey);
        $ref = &self::$data;
        foreach ($parts as $i => $p) {
            if ($i === count($parts) - 1) {
                $ref[$p] = $val;
                return;
            }
            if (!isset($ref[$p]) || !is_array($ref[$p])) {
                $ref[$p] = [];
            }
            $ref = &$ref[$p];
        }
    }

    private static function merge(array $a, array $b): array
    {
        foreach ($b as $k => $v) {
            if (is_array($v) && isset($a[$k]) && is_array($a[$k])) {
                $a[$k] = self::merge($a[$k], $v);
            } else {
                $a[$k] = $v;
            }
        }
        return $a;
    }
}
