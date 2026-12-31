<?php
/**
 * سامانه مدیریت باشگاه — هدایت‌کننده ریشه (برای نصب روی هاست سی‌پنل)
 * در هاست‌های سی‌پنل که داکیومنت‌روت روی public_html است، این فایل کافی است.
 */
define('APP_ROOT', __DIR__);
if (is_file(__DIR__ . '/public/index.php')) {
    // اجرای برنامه از مسیر اصلی با تنظیم SCRIPT_NAME درست
    chdir(__DIR__ . '/public');
    require __DIR__ . '/public/index.php';
    exit;
}
http_response_code(500);
echo 'فایل‌های برنامه یافت نشدند. لطفاً فایل‌های سامانه را به‌درستی آپلود کنید.';
