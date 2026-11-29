<?php
declare(strict_types=1);

namespace Myar\Helpers;

use Myar\Core\Config;

/**
 * Secure upload validation — MIME, extension, size, path safety.
 * Never execute uploaded files; store outside docroot when possible.
 */
final class UploadGuard
{
    public static function validateUploadedFile(array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'آپلود ناموفق بود.'];
        }
        $maxMb = (int) Config::get('app.max_upload_mb', 25);
        $maxBytes = $maxMb * 1024 * 1024;
        if (($file['size'] ?? 0) <= 0 || $file['size'] > $maxBytes) {
            return ['ok' => false, 'error' => "حجم فایل حداکثر {$maxMb} مگابایت است."];
        }

        $orig = (string) ($file['name'] ?? '');
        $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
        $allowedExt = Config::get('security.allowed_extensions', []);
        if (!in_array($ext, $allowedExt, true)) {
            return ['ok' => false, 'error' => 'پسوند فایل مجاز نیست.'];
        }

        // Block dangerous double extensions / PHP-like
        $dangerous = ['php', 'phtml', 'phar', 'cgi', 'pl', 'exe', 'sh', 'bat', 'cmd', 'js', 'html', 'htm', 'shtml'];
        $base = strtolower(pathinfo($orig, PATHINFO_FILENAME));
        foreach ($dangerous as $d) {
            if (str_ends_with($base, '.' . $d) || $ext === $d) {
                return ['ok' => false, 'error' => 'نوع فایل اجرایی مجاز نیست.'];
            }
        }

        $tmp = (string) $file['tmp_name'];
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp) ?: 'application/octet-stream';
        $allowedMime = Config::get('security.allowed_mime', []);
        // XLSX often reported as application/zip — allow with extension check
        $okMime = in_array($mime, $allowedMime, true)
            || ($ext === 'xlsx' && in_array($mime, ['application/zip', 'application/octet-stream'], true))
            || ($ext === 'csv' && in_array($mime, ['text/plain', 'application/csv', 'text/csv'], true))
            || (in_array($ext, ['c', 'h', 'cpp', 'hpp', 'log', 'md', 'txt'], true) && str_starts_with($mime, 'text/'))
            || (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true) && str_starts_with($mime, 'image/'));

        if (!$okMime) {
            return ['ok' => false, 'error' => 'نوع MIME فایل مجاز نیست: ' . $mime];
        }

        return [
            'ok' => true,
            'ext' => $ext,
            'mime' => $mime,
            'original' => self::safeOriginalName($orig),
            'size' => (int) $file['size'],
            'tmp' => $tmp,
        ];
    }

    public static function storePrivate(array $validated, int $userId, string $subdir = 'files'): array
    {
        $root = (string) Config::get('paths.private', MYAR_ROOT . '/storage/private');
        $dir = $root . '/' . $userId . '/' . $subdir;
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            return ['ok' => false, 'error' => 'ایجاد پوشه ذخیره‌سازی ممکن نشد.'];
        }

        $stored = bin2hex(random_bytes(16)) . '.' . $validated['ext'];
        $dest = $dir . '/' . $stored;
        if (!move_uploaded_file($validated['tmp'], $dest)) {
            return ['ok' => false, 'error' => 'ذخیره فایل ناموفق بود.'];
        }
        @chmod($dest, 0640);

        $rel = $userId . '/' . $subdir . '/' . $stored;
        $hash = hash_file('sha256', $dest);

        return [
            'ok' => true,
            'stored_name' => $stored,
            'relative_path' => $rel,
            'absolute_path' => $dest,
            'sha256' => $hash,
            'mime' => $validated['mime'],
            'original' => $validated['original'],
            'size' => $validated['size'],
        ];
    }

    public static function safeOriginalName(string $name): string
    {
        $name = basename(str_replace(["\0", '\\'], '', $name));
        $name = preg_replace('/[^\p{L}\p{N}\.\-_\s]/u', '_', $name) ?? 'file';
        return mb_substr($name, 0, 200);
    }

    /**
     * Validate ZIP entries against zip-slip / zip-bomb heuristics.
     */
    public static function validateZipEntries(array $entries, int $maxFiles = 500, int $maxUncompressed = 200_000_000): array
    {
        if (count($entries) > $maxFiles) {
            return ['ok' => false, 'error' => 'تعداد فایل‌های ZIP بیش از حد مجاز است.'];
        }
        $total = 0;
        foreach ($entries as $e) {
            $name = str_replace('\\', '/', (string) ($e['name'] ?? ''));
            if ($name === '' || str_contains($name, '..') || str_starts_with($name, '/') || preg_match('#^[A-Za-z]:/#', $name)) {
                return ['ok' => false, 'error' => 'مسیر ناامن در ZIP شناسایی شد (zip slip).'];
            }
            $size = (int) ($e['size'] ?? 0);
            $total += max(0, $size);
            if ($total > $maxUncompressed) {
                return ['ok' => false, 'error' => 'حجم فشرده‌نشده ZIP مشکوک است (zip bomb).'];
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $blocked = ['php', 'phtml', 'phar', 'exe', 'sh', 'bat', 'cmd', 'cgi'];
            if (in_array($ext, $blocked, true)) {
                return ['ok' => false, 'error' => 'فایل اجرایی داخل ZIP مجاز نیست: ' . $name];
            }
        }
        return ['ok' => true];
    }
}
