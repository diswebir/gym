<?php
/** چیدمان اصلی صفحات (پس از ورود) */
$u = current_user();
$clubName = setting('club_name', 'باشگاه ورزشی');
$route = isset($_GET['r']) ? $_GET['r'] : '';
$routesActive = array(
    'sports' => array('sports'),
    'coaches' => array('coaches'),
    'athletes' => array('athletes', 'athlete_form', 'athlete_view'),
    'classes' => array('classes', 'class_form', 'class_view'),
    'attendance' => array('attendance'),
    'reports' => array('reports'),
    'payments' => array('payments'),
    'users' => array('users', 'user_form'),
    'settings' => array('settings'),
    'progress' => array('progress_form'),
);
if (!function_exists('nav_active')) {
    function nav_active($group, $route, $routesActive)
    {
        return (isset($routesActive[$group]) && in_array($route, $routesActive[$group], true)) ? ' active' : '';
    }
}
?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e(isset($pageTitle) ? $pageTitle . ' | ' . $clubName : $clubName); ?></title>
    <link rel="stylesheet" href="<?php echo e(asset('css/app.css')); ?>">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>🏋️</text></svg>">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <div class="logo">🏋️</div>
            <div>
                <div class="name"><?php echo e($clubName); ?></div>
                <div class="sub">سامانه مدیریت باشگاه</div>
            </div>
        </div>
        <nav class="nav">
            <a class="nav-link" href="<?php echo e(url('dashboard')); ?>"><span class="ico">🏠</span> داشبورد</a>

            <div class="nav-group-title">مدیریت اصلی</div>
            <a class="nav-link<?php echo nav_active('athletes', $route, $routesActive); ?>" href="<?php echo e(url('athletes')); ?>"><span class="ico">🏃</span> ورزشکاران</a>
            <a class="nav-link<?php echo nav_active('classes', $route, $routesActive); ?>" href="<?php echo e(url('classes')); ?>"><span class="ico">📅</span> کلاس‌ها</a>
            <a class="nav-link<?php echo nav_active('sports', $route, $routesActive); ?>" href="<?php echo e(url('sports')); ?>"><span class="ico">🥇</span> رشته‌های ورزشی</a>
            <a class="nav-link<?php echo nav_active('coaches', $route, $routesActive); ?>" href="<?php echo e(url('coaches')); ?>"><span class="ico">👨‍🏫</span> مربیان</a>

            <div class="nav-group-title">عملیات روزانه</div>
            <a class="nav-link<?php echo nav_active('attendance', $route, $routesActive); ?>" href="<?php echo e(url('attendance')); ?>"><span class="ico">✅</span> حضور و غیاب</a>
            <a class="nav-link" href="<?php echo e(url('progress_form')); ?>"><span class="ico">📈</span> ثبت پیشرفت</a>
            <a class="nav-link<?php echo nav_active('payments', $route, $routesActive); ?>" href="<?php echo e(url('payments')); ?>"><span class="ico">💳</span> پرداخت‌ها</a>

            <div class="nav-group-title">گزارش‌ها و مدیریت</div>
            <a class="nav-link<?php echo nav_active('reports', $route, $routesActive); ?>" href="<?php echo e(url('reports')); ?>"><span class="ico">📊</span> گزارش‌ها</a>
            <?php if (is_super_admin()): ?>
            <a class="nav-link<?php echo nav_active('users', $route, $routesActive); ?>" href="<?php echo e(url('users')); ?>"><span class="ico">👥</span> کاربران سامانه</a>
            <?php endif; ?>
            <a class="nav-link<?php echo nav_active('settings', $route, $routesActive); ?>" href="<?php echo e(url('settings')); ?>"><span class="ico">⚙️</span> تنظیمات</a>
        </nav>
        <div class="sidebar-footer">
            نسخه <?php echo fa_num(APP_VERSION); ?> — <?php echo e($clubName); ?>
        </div>
    </aside>

    <div class="main-area">
        <header class="topbar">
            <div class="d-flex align-center gap-12">
                <button class="mobile-menu-btn" type="button" onclick="document.getElementById('sidebar').classList.toggle('open')" aria-label="منو">☰</button>
                <div>
                    <h1 class="page-title"><?php echo e(isset($pageTitle) ? $pageTitle : 'داشبورد'); ?></h1>
                    <?php if (!empty($pageSub)): ?><div class="page-sub"><?php echo e($pageSub); ?></div><?php endif; ?>
                </div>
            </div>
            <div class="topbar-left">
                <div class="user-chip">
                    <div class="avatar"><?php echo e(initials($u['full_name'])); ?></div>
                    <div class="u-text">
                        <div class="u-name"><?php echo e($u['full_name']); ?></div>
                        <div class="u-role"><?php echo e(role_label($u['role'])); ?></div>
                    </div>
                </div>
                <a class="btn btn-outline btn-sm" href="<?php echo e(url('profile')); ?>">پروفایل</a>
                <a class="btn btn-ghost btn-sm" href="<?php echo e(url('logout')); ?>">خروج</a>
            </div>
        </header>

        <main class="content">
            <?php foreach (take_flashes() as $f): ?>
                <div class="alert alert-<?php echo e($f['type']); ?>">
                    <span class="alert-icon"><?php
                        $icons = array('success' => '✔', 'danger' => '✖', 'info' => 'ℹ', 'warn' => '⚠');
                        echo isset($icons[$f['type']]) ? $icons[$f['type']] : 'ℹ';
                    ?></span>
                    <div><?php echo e($f['message']); ?></div>
                </div>
            <?php endforeach; ?>
            <?php echo $content; ?>
        </main>
    </div>
</div>
</body>
</html>
