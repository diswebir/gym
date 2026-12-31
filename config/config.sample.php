<?php
/**
 * نمونه فایل پیکربندی
 * در حالت عادی ویزارد نصب این فایل را به صورت خودکار در مسیر config/config.php می‌سازد.
 * اگر می‌خواهید به‌صورت دستی نصب کنید، این فایل را به config.php تغییر نام داده و مقادیر را پر کنید،
 * سپس یک بار آدرس install/index.php را باز کنید تا جداول ساخته شوند.
 */

return [
    // منطقه زمانی
    'timezone' => 'Asia/Tehran',

    // در حالت توسعه true کنید تا خطاهای PHP نمایش داده شوند
    'debug' => false,

    'db' => [
        // mysql یا sqlite
        'driver' => 'mysql',

        // تنظیمات MySQL / MariaDB
        'host' => 'localhost',
        'port' => 3306,
        'database' => 'cpaneluser_gym',
        'username' => 'cpaneluser_gymuser',
        'password' => 'your-password',

        // تنظیمات SQLite (در صورت انتخاب درایور sqlite)
        'path' => dirname(__DIR__) . '/storage/database.sqlite',
    ],
];
