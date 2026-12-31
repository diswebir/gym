# بستهٔ نصب باشگاه

فایل نهایی برای نصب روی هاست cPanel:

`gym-cpanel.zip`

این ZIP بدون تنظیمات محلی و بدون دیتابیس SQLite ساخته می‌شود. بعد از استخراج، پوشهٔ `public_html` را در cPanel استفاده کنید و ویزارد نصب را باز کنید.

GitHub Actions در هر `push` تست‌ها را اجرا و نسخهٔ تازهٔ این بسته را به‌صورت GitHub Artifact می‌سازد. برای به‌روزرسانی فایل tracked در مخزن، پس از تغییرات `bash tools/build-cpanel-package.sh` را اجرا و فایل را commit کنید.
