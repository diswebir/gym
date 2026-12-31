<?php
/**
 * نمونه فایل تنظیمات باشگاه
 * برای نصب، نیازی به ویرایش دستی این فایل نیست؛ ویزارد نصب، فایل config.php را می‌سازد.
 */
return [
    // درایور دیتابیس: 'mysql' (پیشنهادی برای cPanel) یا 'sqlite'
    'db_driver'    => 'mysql',
    'db_host'      => 'localhost',
    'db_port'      => '3306',
    'db_name'      => 'your_database_name',
    'db_user'      => 'your_database_user',
    'db_pass'      => '',
    'db_prefix'    => 'gym_',
    // فقط برای درایور sqlite
    'db_sqlite_path' => __DIR__ . '/storage/gym.sqlite',
    // آدرس کامل سایت را فقط در صورت نیاز پُر کنید (مثلاً https://club.ir)
    'app_url'      => '',
    'timezone'     => 'Asia/Tehran',
];
