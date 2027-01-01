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
define('APP_SECRET', (string)($config['app']['key'] ?? ''));
Auth::startSession(is_https());

// Schema gate: after new files are uploaded over an older install, nothing runs against the
// old schema. Admins are sent to the one-click upgrade screen; coaches see a maintenance page.
$schemaPending = Migrator::pending();

// Once a day: close enrollments whose end date has passed (frees seats) and issue the tuition
// charges that became due. Runs on the first signed-in (staff) request of the day.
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
    // v3: optional automatic debt reminders, on the first ADMIN request of the day (throttled per
    // athlete, capped per run; see Sms::autoDebtReminders). Off unless switched on in SMS settings.
    if (Auth::isAdmin() && setting('sms_on_debt_auto', '0') === '1' && setting('sms_auto_debt_on') !== today_sql()) {
        try {
            $r = Sms::autoDebtReminders();
            if ($r['sent'] + $r['failed'] > 0) {
                Activity::log('sms.auto_debt', 'یادآوری خودکار بدهی: ' . fa((string)$r['sent']) . ' ارسال، ' . fa((string)$r['failed']) . ' ناموفق', 'sms');
            }
        } catch (Throwable $e) {
            error_log('auto debt sms failed: ' . $e->getMessage());
        }
    }
    // v4: optional "plan about to expire" SMS (admin request, once per membership) and the daily
    // in-app notification pass (plans, overdue, birthdays) for every staff member.
    if (Auth::isAdmin() && setting('sms_on_plan_auto', '0') === '1' && setting('sms_plan_auto_on') !== today_sql()) {
        try {
            $r = Membership::autoExpirySms();
            if ($r['sent'] + $r['failed'] > 0) {
                Activity::log('sms.auto_plan', 'هشدار پایان اشتراک: ' . fa((string)$r['sent']) . ' ارسال، ' . fa((string)$r['failed']) . ' ناموفق', 'sms');
            }
        } catch (Throwable $e) {
            error_log('auto plan sms failed: ' . $e->getMessage());
        }
    }
    if (setting('notify_daily_on') !== today_sql()) {
        Notify::daily();
    }
    $_SESSION['_daily_on'] = today_sql();
}

// route => [controller, method, access]
// access: guest | any (staff) | admin | pguest (portal sign-in) | athlete (portal, own data only)
//         public (no session needed: the payment gateway callback, authorised by its own token)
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
    'classes/apply-fee' => ['ClassesController', 'applyFee', 'admin'],

    // v3: weekly schedule + session cancellations / holidays
    'schedule'          => ['ScheduleController', 'index', 'any'],
    'schedule/cancel'   => ['ScheduleController', 'cancel', 'admin'],
    'schedule/restore'  => ['ScheduleController', 'restore', 'admin'],

    'athletes'          => ['AthletesController', 'index', 'any'],
    'athletes/show'     => ['AthletesController', 'show', 'any'],
    'athletes/form'     => ['AthletesController', 'form', 'admin'],
    'athletes/save'     => ['AthletesController', 'save', 'admin'],
    'athletes/delete'   => ['AthletesController', 'delete', 'admin'],
    'athletes/photo'    => ['AthletesController', 'photo', 'any'],
    'athletes/sport'    => ['AthletesController', 'sportSave', 'admin'],
    'athletes/unsport'  => ['AthletesController', 'sportRemove', 'admin'],
    'athletes/portal'   => ['AthletesController', 'portal', 'admin'],
    'athletes/card'     => ['AthletesController', 'card', 'any'],
    'checkin'           => ['AttendanceController', 'checkin', 'any'],
    'search'            => ['SearchController', 'index', 'any'],

    'enrollments'       => ['EnrollmentsController', 'index', 'admin'],
    'enrollments/save'  => ['EnrollmentsController', 'save', 'admin'],
    'enrollments/end'   => ['EnrollmentsController', 'end', 'admin'],
    'enrollments/edit'  => ['EnrollmentsController', 'edit', 'admin'],
    'enrollments/update' => ['EnrollmentsController', 'update', 'admin'],
    'enrollments/renew' => ['EnrollmentsController', 'renew', 'admin'],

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
    'finance/void'          => ['FinanceController', 'voidForm', 'admin'],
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

    // v3: SMS, backup & data, audit log (admin only)
    'sms'               => ['SmsController', 'index', 'admin'],
    'sms/settings'      => ['SmsController', 'settings', 'admin'],
    'sms/test'          => ['SmsController', 'test', 'admin'],
    'sms/debtors'       => ['SmsController', 'debtors', 'admin'],
    'sms/log'           => ['SmsController', 'log', 'admin'],
    'backup'            => ['BackupController', 'index', 'admin'],
    'backup/download'   => ['BackupController', 'download', 'admin'],
    'backup/restore'    => ['BackupController', 'restore', 'admin'],
    'import'            => ['ImportController', 'index', 'admin'],
    'import/preview'    => ['ImportController', 'preview', 'admin'],
    'import/commit'     => ['ImportController', 'commit', 'admin'],
    'import/template'   => ['ImportController', 'template', 'admin'],
    'export/athletes'   => ['ImportController', 'exportAthletes', 'admin'],
    'export/attendance' => ['ImportController', 'exportAttendance', 'admin'],
    'audit'             => ['AuditController', 'index', 'admin'],
    'audit/csv'         => ['AuditController', 'csv', 'admin'],

    // v3: athlete self-service portal (separate session identity, see PortalAuth)
    'portal/login'      => ['PortalController', 'login', 'pguest'],
    'portal/activate'   => ['PortalController', 'activate', 'pguest'],
    'portal/logout'     => ['PortalController', 'logout', 'athlete'],
    'portal'            => ['PortalController', 'home', 'athlete'],
    'portal/schedule'   => ['PortalController', 'schedule', 'athlete'],
    'portal/attendance' => ['PortalController', 'attendance', 'athlete'],
    'portal/progress'   => ['PortalController', 'progress', 'athlete'],
    'portal/finance'    => ['PortalController', 'finance', 'athlete'],
    'portal/receipt'    => ['PortalController', 'receipt', 'athlete'],
    'portal/photo'      => ['PortalController', 'photo', 'athlete'],
    'portal/password'   => ['PortalController', 'password', 'athlete'],

    // v4: password reset by SMS code, online payment, plans, kiosk, analytics, notifications
    'portal/forgot'     => ['PortalController', 'forgot', 'pguest'],
    'portal/pay'        => ['PortalController', 'pay', 'athlete'],
    'pay/callback'      => ['PayController', 'callback', 'public'],
    'pwa/manifest'      => ['PwaController', 'manifest', 'public'],
    'pay/transactions'  => ['PayController', 'transactions', 'admin'],
    'pay/recheck'       => ['PayController', 'recheck', 'admin'],
    'settings/payment'  => ['SettingsController', 'payment', 'admin'],
    'plans'             => ['PlansController', 'index', 'admin'],
    'plans/form'        => ['PlansController', 'form', 'admin'],
    'plans/save'        => ['PlansController', 'save', 'admin'],
    'plans/sell'        => ['PlansController', 'sell', 'admin'],
    'plans/cancel'      => ['PlansController', 'cancel', 'admin'],
    'kiosk'             => ['KioskController', 'index', 'any'],
    'kiosk/lookup'      => ['KioskController', 'lookup', 'any'],
    'kiosk/checkin'     => ['KioskController', 'checkin', 'any'],
    'kiosk/today'       => ['KioskController', 'today', 'admin'],
    'kiosk/void'        => ['KioskController', 'void', 'admin'],
    'analytics'         => ['AnalyticsController', 'index', 'admin'],
    'analytics/csv'     => ['AnalyticsController', 'csv', 'admin'],
    'analytics/statement' => ['AnalyticsController', 'statement', 'admin'],
    'notifications'     => ['NotificationsController', 'index', 'any'],
    'notifications/read' => ['NotificationsController', 'read', 'any'],
    'notifications/count' => ['NotificationsController', 'count', 'any'],

    'system/upgrade'    => ['SystemController', 'upgrade', 'admin'],
    'system/migrate'    => ['SystemController', 'migrate', 'admin'],
];

$route = isset($_GET['r']) && is_string($_GET['r']) ? trim($_GET['r'], '/') : '';
if ($route === '') {
    $route = Auth::user() ? 'dashboard' : (!$schemaPending && !empty($_SESSION['pid']) ? 'portal' : 'auth/login');
}

try {
    if (!isset($routes[$route])) {
        abort(404);
    }
    [$ctrl, $method, $access] = $routes[$route];

    // CSRF: every state-changing request must carry the session token.
    if (is_post() && !csrf_valid()) {
        if (wants_json()) {
            json_out(['ok' => false, 'error' => 'نشست منقضی شده است؛ صفحه را دوباره باز کنید.'], 419);
        }
        http_response_code(419);
        flash('error', t('flash.csrf'));
        redirect(Auth::user() ? 'dashboard' : (strpos($route, 'portal') === 0 ? 'portal/login' : 'auth/login'));
    }

    if ($access === 'public') {
        if ($schemaPending) {
            http_response_code(503);
            header('Retry-After: 600');
            view('errors/error', ['code' => 503, 'title' => 'در حال به‌روزرسانی',
                'message' => 'سامانه در حال به‌روزرسانی است. اگر پرداخت کرده‌اید، کمی بعد همین صفحه را دوباره باز کنید؛ پرداخت شما ثبت می‌شود.'], 'layout/guest');
            exit;
        }
        (new $ctrl())->$method();
        exit;
    }

    if ($access === 'pguest' || $access === 'athlete') {
        if ($schemaPending) {
            http_response_code(503);
            header('Retry-After: 600');
            view('errors/error', ['code' => 503, 'title' => 'در حال به‌روزرسانی',
                'message' => 'سامانه در حال به‌روزرسانی است. کمی بعد دوباره وارد شوید.'], 'layout/guest');
            exit;
        }
        $athlete = PortalAuth::athlete();
        if ($access === 'pguest' && $athlete) {
            redirect('portal');
        }
        if ($access === 'athlete' && !$athlete) {
            redirect('portal/login');
        }
        (new $ctrl())->$method();
        exit;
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
        // 4.1: a mobile number is required for staff. Accounts from before that are sent to their
        // account page (with a notice) until they add one; JSON calls are left alone.
        if (!$schemaPending && !in_array($route, ['account', 'auth/logout'], true) && !wants_json()
            && (string)DB::value('SELECT mobile FROM {users} WHERE id = ?', [(int)$user['id']]) === '') {
            flash('info', 'برای ادامه، شماره موبایل خود را در همین صفحه ثبت کنید؛ ثبت موبایل برای همه مدیران و مربیان الزامی است.');
            redirect('account');
        }
    }

    (new $ctrl())->$method();
} catch (Throwable $e) {
    error_log('[' . date('c') . '] ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) {
        abort(500, 'خطای غیرمنتظره‌ای رخ داد. جزئیات در لاگ سرور ثبت شد.');
    }
}
