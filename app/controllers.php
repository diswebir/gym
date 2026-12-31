<?php
declare(strict_types=1);

require_once __DIR__ . '/controllers_athletes.php';
require_once __DIR__ . '/controllers_catalog.php';
require_once __DIR__ . '/controllers_classes.php';
require_once __DIR__ . '/controllers_install.php';

function handle_route(string $route): void
{
    if ($route === 'install') {
        handle_install();
        return;
    }
    if ($route === 'login') {
        handle_login();
        return;
    }
    if ($route === 'logout') {
        logout_user();
        redirect('login');
    }

    $user = require_auth();

    switch ($route) {
        case 'dashboard':
            show_dashboard($user);
            break;
        case 'athletes':
            list_athletes();
            break;
        case 'athlete_create':
            show_athlete_form();
            break;
        case 'athlete_save':
            save_athlete();
            break;
        case 'athlete_edit':
            show_athlete_form((int)($_GET['id'] ?? 0));
            break;
        case 'athlete_show':
            show_athlete((int)($_GET['id'] ?? 0));
            break;
        case 'athlete_delete':
            delete_athlete();
            break;
        case 'export_athletes':
            export_athletes();
            break;
        case 'disciplines':
            list_disciplines();
            break;
        case 'discipline_create':
            show_discipline_form();
            break;
        case 'discipline_save':
            save_discipline();
            break;
        case 'discipline_edit':
            show_discipline_form((int)($_GET['id'] ?? 0));
            break;
        case 'discipline_delete':
            delete_discipline();
            break;
        case 'coaches':
            list_coaches();
            break;
        case 'coach_create':
            show_coach_form();
            break;
        case 'coach_save':
            save_coach();
            break;
        case 'coach_edit':
            show_coach_form((int)($_GET['id'] ?? 0));
            break;
        case 'coach_delete':
            delete_coach();
            break;
        case 'classes':
            list_classes();
            break;
        case 'class_create':
            show_class_form();
            break;
        case 'class_save':
            save_class();
            break;
        case 'class_edit':
            show_class_form((int)($_GET['id'] ?? 0));
            break;
        case 'class_show':
            show_class((int)($_GET['id'] ?? 0));
            break;
        case 'class_delete':
            delete_class();
            break;
        case 'enrollment_save':
            save_enrollment();
            break;
        case 'enrollment_update':
            update_enrollment();
            break;
        case 'enrollment_delete':
            delete_enrollment();
            break;
        case 'attendance_save':
            save_attendance();
            break;
        case 'progress_save':
            save_progress();
            break;
        case 'progress_delete':
            delete_progress();
            break;
        case 'settings':
            show_settings($user);
            break;
        case 'settings_save':
            save_settings();
            break;
        case 'activities':
            show_activities();
            break;
        default:
            http_response_code(404);
            render('404', ['title' => 'صفحه پیدا نشد']);
    }
}

function handle_login(): void
{
    unset($_SESSION['install_complete']);
    if (current_user()) {
        redirect('dashboard');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_csrf();
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        try {
            $stmt = db()->prepare('SELECT * FROM users WHERE username = ? AND active = 1 LIMIT 1');
            $stmt->execute([$username]);
            $user = $stmt->fetch();
            if ($user && password_verify($password, $user['password_hash'])) {
                login_user($user);
                $update = db()->prepare('UPDATE users SET last_login_at = ? WHERE id = ?');
                $update->execute([date('Y-m-d H:i:s'), $user['id']]);
                clear_old(); set_flash('success', 'خوش آمدید، ' . $user['name'] . '!');
                redirect('dashboard');
            }
            remember_old(['username' => $username]);
            set_flash('error', 'نام کاربری یا رمز عبور صحیح نیست.');
        } catch (Throwable $e) {
            set_flash('error', 'ارتباط با پایگاه داده برقرار نشد. راهنمای نصب را بررسی کنید.');
        }
        redirect('login');
    }
    render('login', ['title' => 'ورود به پنل مدیریت']);
}

function show_dashboard(array $user): void
{
    $counts = [];
    foreach (['athletes', 'disciplines', 'coaches', 'classes', 'enrollments'] as $table) {
        $counts[$table] = (int)db()->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    }
    $counts['active_enrollments'] = (int)db()->query("SELECT COUNT(*) FROM enrollments WHERE status = 'active'")->fetchColumn();
    $recentAthletes = db()->query('SELECT * FROM athletes ORDER BY created_at DESC, id DESC LIMIT 6')->fetchAll();
    $upcomingClasses = db()->query('SELECT c.*, d.name AS discipline_name, co.full_name AS coach_name, (SELECT COUNT(*) FROM enrollments e WHERE e.class_id = c.id AND e.status = \'active\') AS enrolled_count FROM classes c LEFT JOIN disciplines d ON d.id = c.discipline_id LEFT JOIN coaches co ON co.id = c.coach_id ORDER BY c.id DESC LIMIT 5')->fetchAll();
    $activities = db()->query('SELECT a.*, u.name AS user_name FROM activities a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 6')->fetchAll();
    $attendanceByDate = [];
    try {
        $rows = db()->query('SELECT attendance_date, COUNT(*) AS total FROM attendance GROUP BY attendance_date ORDER BY attendance_date DESC LIMIT 7')->fetchAll();
        foreach ($rows as $row) {
            $attendanceByDate[$row['attendance_date']] = (int)$row['total'];
        }
    } catch (Throwable $e) {
    }
    $chart = [];
    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $chart[] = ['date' => $date, 'label' => fa_date($date, 'd/m'), 'total' => $attendanceByDate[$date] ?? 0];
    }
    $maxAttendance = max(1, max(array_column($chart, 'total')));
    $disciplineRows = db()->query('SELECT d.name, COUNT(e.id) AS total FROM disciplines d LEFT JOIN classes c ON c.discipline_id = d.id LEFT JOIN enrollments e ON e.class_id = c.id GROUP BY d.id, d.name ORDER BY total DESC LIMIT 5')->fetchAll();
    render('dashboard', [
        'title' => 'داشبورد باشگاه', 'user' => $user, 'counts' => $counts,
        'recentAthletes' => $recentAthletes, 'upcomingClasses' => $upcomingClasses,
        'activities' => $activities, 'chart' => $chart, 'maxAttendance' => $maxAttendance,
        'disciplineRows' => $disciplineRows,
    ]);
}

function show_settings(array $user): void
{
    render('settings', [
        'title' => 'تنظیمات باشگاه', 'user' => $user,
        'gymName' => old('gym_name', setting_get('gym_name', app_config('app')['name'] ?? 'باشگاه من')),
        'gymTagline' => old('gym_tagline', setting_get('gym_tagline', app_config('app')['tagline'] ?? 'مدیریت هوشمند باشگاه')),
        'gymPhone' => old('gym_phone', setting_get('gym_phone', '')),
        'gymAddress' => old('gym_address', setting_get('gym_address', '')),
    ]);
}

function save_settings(): void
{
    require_csrf();
    $gymName = trim((string)($_POST['gym_name'] ?? ''));
    if ($gymName === '') {
        remember_old($_POST);
        set_flash('error', 'نام باشگاه نمی‌تواند خالی باشد.');
        redirect('settings');
    }
    setting_set('gym_name', $gymName);
    setting_set('gym_tagline', trim((string)($_POST['gym_tagline'] ?? '')));
    setting_set('gym_phone', trim((string)($_POST['gym_phone'] ?? '')));
    setting_set('gym_address', trim((string)($_POST['gym_address'] ?? '')));
    log_activity('update', 'settings', null, 'تنظیمات باشگاه به‌روزرسانی شد');
    clear_old(); set_flash('success', 'تنظیمات باشگاه ذخیره شد.');
    redirect('settings');
}

function show_activities(): void
{
    $user = require_auth();
    $activities = db()->query('SELECT a.*, u.name AS user_name FROM activities a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 100')->fetchAll();
    render('activities', ['title' => 'گزارش فعالیت‌ها', 'user' => $user, 'activities' => $activities]);
}
