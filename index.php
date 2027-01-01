<?php
declare(strict_types=1);

/**
 * Front controller. Routes are passed as ?r=area/action so the app runs on any
 * shared host without mod_rewrite, in the web root or in a subfolder.
 */
require __DIR__ . '/app/bootstrap.php';

define('BASE_URL', detect_base_url());
send_security_headers();
header('Content-Type: text/html; charset=UTF-8');

if (!is_file(CONFIG_FILE)) {
    header('Location: ' . BASE_URL . 'install/', true, 302);
    exit;
}

$config = require CONFIG_FILE;
date_default_timezone_set($config['app']['timezone'] ?? 'Asia/Tehran');

try {
    DB::init($config['db']);
} catch (Throwable $e) {
    error_log('DB connect failed: ' . $e->getMessage());
    http_response_code(503);
    exit('اتصال به پایگاه داده برقرار نشد. تنظیمات config/config.php را بررسی کنید.');
}

define('APP_NAME', (string)($config['app']['name'] ?? 'باشگاه'));
Auth::startSession(is_https());

// Schema gate: after new files are uploaded over an older install, nothing runs against the
// old schema. Admins are sent to the one-click upgrade screen; coaches see a maintenance page.
$schemaPending = Migrator::pending();

// Once a day: close enrollments whose end date has passed (frees seats) and issue the tuition
// charges that became due. Runs on the first signed-in request of the day.
if (!$schemaPending && Auth::user() && ($_SESSION['_daily_on'] ?? '') !== today_sql()) {
    DB::run("UPDATE {enrollments} SET status = 'ended' WHERE status = 'active' AND end_date IS NOT NULL AND end_date < ?", [today_sql()]);
    if (setting('charges_generated_on') !== today_sql()) {
        try {
            Ledger::generateDue();
            set_setting('charges_generated_on', today_sql());
        } catch (Throwable $e) {
            error_log('charge generation failed: ' . $e->getMessage());
        }
    }
    $_SESSION['_daily_on'] = today_sql();
}

// route => [controller, method, access]   access: guest | any | admin
$routes = [
    'auth/login'        => ['AuthController', 'login', 'guest'],
    'auth/logout'       => ['AuthController', 'logout', 'any'],
    'dashboard'         => ['DashboardController', 'index', 'any'],

    'sports'            => ['SportsController', 'index', 'admin'],
    'sports/form'       => ['SportsController', 'form', 'admin'],
    'sports/save'       => ['SportsController', 'save', 'admin'],
    'sports/delete'     => ['SportsController', 'delete', 'admin'],

    'coaches'           => ['CoachesController', 'index', 'admin'],
    'coaches/form'      => ['CoachesController', 'form', 'admin'],
    'coaches/save'      => ['CoachesController', 'save', 'admin'],
    'coaches/delete'    => ['CoachesController', 'delete', 'admin'],

    'classes'           => ['ClassesController', 'index', 'any'],
    'classes/show'      => ['ClassesController', 'show', 'any'],
    'classes/form'      => ['ClassesController', 'form', 'admin'],
    'classes/save'      => ['ClassesController', 'save', 'admin'],
    'classes/delete'    => ['ClassesController', 'delete', 'admin'],

    'athletes'          => ['AthletesController', 'index', 'any'],
    'athletes/show'     => ['AthletesController', 'show', 'any'],
    'athletes/form'     => ['AthletesController', 'form', 'admin'],
    'athletes/save'     => ['AthletesController', 'save', 'admin'],
    'athletes/delete'   => ['AthletesController', 'delete', 'admin'],
    'athletes/photo'    => ['AthletesController', 'photo', 'any'],
    'athletes/sport'    => ['AthletesController', 'sportSave', 'admin'],
    'athletes/unsport'  => ['AthletesController', 'sportRemove', 'admin'],

    'enrollments'       => ['EnrollmentsController', 'index', 'admin'],
    'enrollments/save'  => ['EnrollmentsController', 'save', 'admin'],
    'enrollments/end'   => ['EnrollmentsController', 'end', 'admin'],

    'attendance'        => ['AttendanceController', 'take', 'any'],

    'progress/save'     => ['ProgressController', 'save', 'any'],
    'progress/delete'   => ['ProgressController', 'delete', 'any'],

    'account'           => ['AccountController', 'index', 'any'],

    // v2: finance (admin only — coaches have no access to money, see ADR-008)
    'finance'               => ['FinanceController', 'index', 'admin'],
    'finance/generate'      => ['FinanceController', 'generate', 'admin'],
    'finance/charge'        => ['FinanceController', 'chargeSave', 'admin'],
    'finance/charge-void'   => ['FinanceController', 'chargeVoid', 'admin'],
    'finance/payment'       => ['FinanceController', 'paymentSave', 'admin'],
    'finance/payment-void'  => ['FinanceController', 'paymentVoid', 'admin'],
    'finance/payments'      => ['FinanceController', 'payments', 'admin'],
    'finance/receipt'       => ['FinanceController', 'receipt', 'admin'],
    'reports'               => ['ReportsController', 'index', 'admin'],
    'reports/csv'           => ['ReportsController', 'csv', 'admin'],

    'users'             => ['UsersController', 'index', 'admin'],
    'users/form'        => ['UsersController', 'form', 'admin'],
    'users/save'        => ['UsersController', 'save', 'admin'],
    'users/toggle'      => ['UsersController', 'toggle', 'admin'],
    'settings'          => ['SettingsController', 'index', 'admin'],
    'settings/save'     => ['SettingsController', 'save', 'admin'],

    'system/upgrade'    => ['SystemController', 'upgrade', 'admin'],
    'system/migrate'    => ['SystemController', 'migrate', 'admin'],
];

$route = isset($_GET['r']) && is_string($_GET['r']) ? trim($_GET['r'], '/') : '';
if ($route === '') {
    $route = Auth::user() ? 'dashboard' : 'auth/login';
}

try {
    if (!isset($routes[$route])) {
        abort(404);
    }
    [$ctrl, $method, $access] = $routes[$route];

    // CSRF: every state-changing request must carry the session token.
    if (is_post() && !csrf_valid()) {
        http_response_code(419);
        flash('error', t('flash.csrf'));
        redirect(Auth::user() ? 'dashboard' : 'auth/login');
    }

    $user = Auth::user();
    if ($access === 'guest') {
        if ($user) {
            redirect('dashboard');
        }
    } else {
        if (!$user) {
            redirect('auth/login');
        }
        if ($access === 'admin' && $user['role'] !== 'admin') {
            abort(403, t('flash.forbidden'));
        }
        if ($schemaPending && !in_array($route, ['system/upgrade', 'system/migrate', 'auth/logout'], true)) {
            if ($user['role'] === 'admin') {
                redirect('system/upgrade');
            }
            http_response_code(503);
            header('Retry-After: 600');
            view('errors/error', ['code' => 503, 'title' => 'در حال به‌روزرسانی',
                'message' => 'سامانه در حال به‌روزرسانی است. مدیر باشگاه باید به‌روزرسانی را از حساب خود تأیید کند.'], 'layout/guest');
            exit;
        }
    }

    (new $ctrl())->$method();
} catch (Throwable $e) {
    error_log('[' . date('c') . '] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        abort(500, 'خطای غیرمنتظره‌ای رخ داد. جزئیات در لاگ سرور ثبت شد.');
    }
}
