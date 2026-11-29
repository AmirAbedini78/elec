# Vendor: In-source EDA runtime

این پوشه محل وندور کردن باینری/WASMهای اختیاری موتور EDA درون‌سورس است.

## ساختار پیشنهادی

```
vendor/eda/
  README.md          (این فایل)
  ngspice/
    ngspice.js       (اختیاری — از اسکریپت fetch)
    ngspice.wasm     (اختیاری — ممکن است ده‌ها MB باشد؛ در git نگذارید)
  LICENSE-NOTES.md
```

## ngspice WASM

```bash
# Linux/macOS
./scripts/fetch-ngspice-wasm.sh

# Windows PowerShell
./scripts/fetch-ngspice-wasm.ps1
```

منابع پیشنهادی (MIT/BSD):

- https://github.com/wokwi/ngspice-wasm (MIT — بیلد محلی با Docker)
- https://cdn.jsdelivr.net/npm/@o.z/ngspice-wasm (BSD-3 — بسته npm قابل آینه)
- https://github.com/eelab-dev/EEcircuit (MIT — شبیه‌ساز مبتنی بر ngspice)

اگر WASM موجود نباشد، **Spice-Lite** داخل `assets/js/eda/spice-solver.js` (OP/AC/TRAN برای RLC) به‌صورت پیش‌فرض کار می‌کند — بدون Worker و بدون VPS.

## امنیت

فقط باینری/WASMهایی که اسکریپت‌های همین مخزن می‌کشند مجازند. آپلود کاربر هرگز به‌عنوان باینری اجرا نمی‌شود.
