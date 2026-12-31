<?php
/**
 * اجراکننده تست‌های سامانه مدیریت باشگاه
 * اجرا: php tests/run.php
 */

require __DIR__ . '/bootstrap.php';

// اعتبارسنجی سینتکس همه فایل‌های PHP پروژه (lint)
// (در ورک‌فلو به صورت جداگانه هم اجرا می‌شود)

$files = glob(__DIR__ . '/test_*.php');
sort($files);

foreach ($files as $file) {
    run_test_file($file);
}

exit(TestRunner::summary());
