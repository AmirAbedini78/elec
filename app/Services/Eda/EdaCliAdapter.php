<?php
declare(strict_types=1);

namespace Myar\Services\Eda;

use Myar\Core\Config;

/**
 * Optional in-repo KiCad CLI adapter.
 * Never required on cPanel — browser/WASM is the default path.
 * Only executes vendored binaries under tools/eda-bin/bin (or configured path).
 * Uploaded user projects are NEVER executed as code.
 */
final class EdaCliAdapter
{
    public static function isExecAllowed(): bool
    {
        if (!function_exists('proc_open') && !function_exists('exec')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        if (in_array('proc_open', $disabled, true) && in_array('exec', $disabled, true)) {
            return false;
        }
        return true;
    }

    public static function resolveBinary(): ?string
    {
        $configured = Config::get('eda.cli_path');
        if (is_string($configured) && $configured !== '' && is_file($configured)) {
            return $configured;
        }

        $root = MYAR_ROOT;
        $candidates = [
            $root . '/tools/eda-bin/bin/kicad-cli',
            $root . '/tools/eda-bin/bin/kicad-cli.exe',
            $root . '/bin/eda/kicad-cli',
            $root . '/bin/eda/kicad-cli.exe',
        ];
        // PATH lookup only when explicitly enabled
        if ((bool) Config::get('eda.cli_allow_path', false)) {
            $candidates[] = 'kicad-cli';
        }
        foreach ($candidates as $c) {
            if ($c === 'kicad-cli') {
                continue;
            }
            if (is_file($c) && is_executable($c)) {
                return $c;
            }
            // Windows: is_executable may be false for .exe without +x
            if (is_file($c) && preg_match('/\.exe$/i', $c)) {
                return $c;
            }
        }
        return null;
    }

    public static function isAvailable(): bool
    {
        if (!(bool) Config::get('eda.cli_enabled', true)) {
            return false;
        }
        if (!self::isExecAllowed()) {
            return false;
        }
        return self::resolveBinary() !== null;
    }

    public static function status(): array
    {
        $bin = self::resolveBinary();
        $execOk = self::isExecAllowed();
        $available = self::isAvailable();
        $version = null;
        if ($available && $bin) {
            $version = self::runSafe([$bin, '--version'], 5);
        }
        return [
            'available' => $available,
            'exec_allowed' => $execOk,
            'binary' => $bin,
            'version_raw' => $version['stdout'] ?? null,
            'message' => $available
                ? 'CLI داخل سورس (kicad-cli) شناسایی شد — ERC/DRC/export اختیاری از سرور.'
                : ($execOk
                    ? 'باینری CLI یافت نشد. اسکریپت: scripts/fetch-eda-binaries.sh|.ps1 → tools/eda-bin/bin/'
                    : 'exec/proc_open روی این هاست غیرفعال است — مسیر پیش‌فرض مرورگر/WASM.'),
            'mode_when_missing' => 'browser-wasm',
        ];
    }

    /**
     * Run kicad-cli with argument allow-list. Returns structured result.
     * @param list<string> $args
     */
    public static function run(array $args, int $timeoutSec = 60): array
    {
        if (!self::isAvailable()) {
            return [
                'ok' => false,
                'skipped' => true,
                'error' => 'CLI unavailable — use browser/WASM engine',
                'fallback' => 'browser-wasm',
            ];
        }
        $bin = self::resolveBinary();
        if ($bin === null) {
            return ['ok' => false, 'error' => 'binary missing', 'fallback' => 'browser-wasm'];
        }

        // Safety: only allow known subcommands
        $allowed = ['--version', 'pcb', 'sch', 'fp', 'sym', 'jobset'];
        if ($args === [] || (!in_array($args[0], $allowed, true) && $args[0] !== '--version')) {
            return ['ok' => false, 'error' => 'subcommand not allowed'];
        }

        $cmd = array_merge([$bin], $args);
        $res = self::runSafe($cmd, $timeoutSec);
        $res['ok'] = ($res['exit_code'] === 0);
        $res['engine'] = 'kicad-cli-in-source';
        return $res;
    }

    /**
     * @param list<string> $cmd
     * @return array{exit_code:int,stdout:string,stderr:string}
     */
    private static function runSafe(array $cmd, int $timeoutSec): array
    {
        $stdout = '';
        $stderr = '';
        $exit = -1;

        if (function_exists('proc_open') && !self::isDisabled('proc_open')) {
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            // Escape for Windows vs Unix
            $command = self::buildCommandLine($cmd);
            $proc = @proc_open($command, $descriptors, $pipes, MYAR_ROOT, null, ['bypass_shell' => false]);
            if (is_resource($proc)) {
                fclose($pipes[0]);
                stream_set_blocking($pipes[1], false);
                stream_set_blocking($pipes[2], false);
                $start = time();
                while (true) {
                    $stdout .= (string) stream_get_contents($pipes[1]);
                    $stderr .= (string) stream_get_contents($pipes[2]);
                    $status = proc_get_status($proc);
                    if (!$status['running']) {
                        $exit = (int) $status['exitcode'];
                        break;
                    }
                    if ((time() - $start) >= $timeoutSec) {
                        proc_terminate($proc);
                        $stderr .= "\ntimeout";
                        $exit = 124;
                        break;
                    }
                    usleep(50000);
                }
                fclose($pipes[1]);
                fclose($pipes[2]);
                proc_close($proc);
            }
        } elseif (function_exists('exec') && !self::isDisabled('exec')) {
            $line = self::buildCommandLine($cmd) . ' 2>&1';
            $out = [];
            @exec($line, $out, $exit);
            $stdout = implode("\n", $out);
        }

        return [
            'exit_code' => $exit,
            'stdout' => mb_substr($stdout, 0, 20000),
            'stderr' => mb_substr($stderr, 0, 8000),
        ];
    }

    private static function isDisabled(string $fn): bool
    {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        return in_array($fn, $disabled, true);
    }

    /** @param list<string> $cmd */
    private static function buildCommandLine(array $cmd): string
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return implode(' ', array_map(static function (string $p): string {
                if ($p === '') return '""';
                if (!preg_match('/[\s"]/', $p)) return $p;
                return '"' . str_replace('"', '\\"', $p) . '"';
            }, $cmd));
        }
        return implode(' ', array_map('escapeshellarg', $cmd));
    }
}
