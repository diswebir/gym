<?php
/**
 * نقطه ورود سامانه مدیریت باشگاه
 */
require_once __DIR__ . '/includes/bootstrap.php';

if (!APP_INSTALLED) {
    redirect(base_url() . 'install/index.php');
}

$page = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', (string) get('page', 'dashboard')));
$allowed = [
    'login', 'dashboard', 'athletes', 'coaches', 'disciplines',
    'classes', 'enrollments', 'athlete_disciplines', 'progress',
    'settings', 'account',
];
if (!in_array($page, $allowed, true)) {
    $page = 'dashboard';
}

if ($page !== 'login') {
    require_login();
}

require __DIR__ . '/pages/' . $page . '.php';
