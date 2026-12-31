<?php
/**
 * نمونهٔ تنظیمات. این فایل را کپی نکنید؛ ویزارد نصب به‌صورت خودکار
 * config/config.php را می‌سازد.
 */
return [
    'installed' => false,
    'demo_mode' => false,
    'app' => [
        'name' => 'باشگاه من',
        'tagline' => 'مدیریت هوشمند باشگاه',
    ],
    'db' => [
        'driver' => 'mysql', // mysql یا sqlite
        'host' => 'localhost',
        'port' => 3306,
        'database' => 'gym',
        'username' => 'root',
        'password' => '',
        // برای SQLite مسیر نسبی داخل storage یا مسیر absolute
        'sqlite_path' => 'storage/gym.sqlite',
    ],
];
