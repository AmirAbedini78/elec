# استقرار روی cPanel (MihanWebHost و مشابه)

## پیش‌نیاز

- PHP 8.2+ (سازگار با 8.4)
- افزونه‌ها: `pdo_mysql`, `curl`, `mbstring`, `fileinfo`, `json`
- MySQL / MariaDB
- ساب‌دامین با SSL (Let's Encrypt از cPanel)

## گام‌ها

1. **ایجاد ساب‌دامین** مثلاً `ai.yourdomain.com`
2. **ایجاد دیتابیس MySQL** و کاربر با دسترسی کامل به همان دیتابیس
3. **آپلود کد** از طریق Git در cPanel یا File Manager:
   - Document Root ساب‌دامین → پوشه `engineer-ai/public`
   - پوشه `app/` و `storage/` و `database/` را **یک سطح بالاتر از public** یا مسیر امن نگه دارید
4. اگر ساختار پوشه را جابه‌جا کردید، در `bootstrap` و `config.local.php` مسیرهای `paths.*` را اصلاح کنید (نصب‌کننده این کار را انجام می‌دهد اگر از ریشه پروژه نصب شود).
5. مجوز پوشه `storage/` را قابل نوشتن برای PHP قرار دهید (مثلاً 750/750).
6. مرورگر: `https://ai.yourdomain.com/install.php`
7. فرم را پر کنید → جداول ساخته می‌شود → ادمین ساخته می‌شود → `install.lock` ایجاد می‌شود
8. کلیدهای AI را در نصب یا بعداً در `app/config/config.local.php` تنظیم کنید
9. `install.php` را پس از موفقیت می‌توانید از دسترس خارج کنید (یا با lock کافی است)

## Git Deployment

فایل `.cpanel.yml` شامل **مسیرهای PLACEHOLDER** است. قبل از استفاده:

- `ACCOUNT` و دامنه را با مقدار واقعی عوض کنید
- هرگز مسیر واقعی همراه پسورد را در مخزن عمومی نگذارید

## موارد ممنوع روی هاست اشتراکی

- Node همیشه روشن، Docker، Redis اجباری، daemon پایتون، WebSocket اختصاصی
- اجرای KiCad / NGSpice / کامپایلرهای سنگین روی همین هاست
- Composer اجباری در runtime (این پروژه autoload ساده خودش را دارد)

## Worker مهندسی

اگر `ENGINEERING_WORKER_URL` خالی باشد، ERC/DRC و شبیه‌سازی در UI **غیرفعال و صادقانه** نمایش داده می‌شود.

## عیب‌یابی

| مشکل | بررسی |
|------|--------|
| صفحه سفید | `display_errors` را موقتاً در local روشن کنید؛ log در `storage/logs` |
| خطای DB | host معمولاً `localhost`؛ نام دیتابیس کامل cPanel |
| آپلود شکست | حجم `upload_max_filesize` در MultiPHP INI |
| AI خطا | کلید، مدل، و دسترسی خروجی cURL به api.x.ai / Google |


## به‌روزرسانی از فاز ۱

اگر قبلاً نصب کرده‌اید، فایل `database/migrations/002_design_path.sql` را روی MySQL اجرا کنید (جداول design_artifacts، design_jobs، project_versions).


## موتور بومی

پس از استقرار، KiCad ZIP را در /tools/kicad.php آپلود کنید تا ۲بعدی/۳بعدی/GLB/ERC-Lite بدون Worker کار کند. فایل‌های Three.js در ssets/vendor/three از قبل vendored هستند.
