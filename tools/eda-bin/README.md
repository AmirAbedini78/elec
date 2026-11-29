# Optional EDA CLI pack (Docker / local / cPanel with exec)

KiCad کامل روی هاست اشتراکی cPanel نصب‌شدنی نیست، اما می‌توانید **CLI قابل‌حمل** را *داخل سورس* بیاورید:

```
tools/eda-bin/
  README.md
  bin/                 ← gitignored (خروجی اسکریپت fetch)
    kicad-cli          ← یا kicad-cli.exe
    VERSION.txt
```

## فعال‌سازی

```bash
# Linux / WSL / cPanel SSH (اگر curl و اجازهٔ exec دارید)
./scripts/fetch-eda-binaries.sh

# Windows
./scripts/fetch-eda-binaries.ps1
```

سپس در `config.local.php`:

```php
'eda' => [
    'cli_enabled' => true,
    'cli_path' => null, // null = auto-detect tools/eda-bin/bin/kicad-cli
],
```

PHP از طریق `Myar\Services\Eda\EdaCliAdapter` فقط وقتی `exec`/`proc_open` مجاز باشد CLI را صدا می‌زند. در غیر این صورت ابزارها شفاف به مسیر **مرورگر/WASM** می‌روند.

## حجم

فول KiCad اغلب صدها مگابایت است — **در git commit نکنید**. فقط اسکریپت fetch + `.gitignore` روی `tools/eda-bin/bin/`.

## Docker

Compose پیش‌فرض WASM/JS است. نصب `kicad` روی ایمیج اختیاری است و سایز را زیاد می‌کند؛ ترجیح: mount کردن `tools/eda-bin/bin` پس از fetch.
