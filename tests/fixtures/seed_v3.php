<?php
declare(strict_types=1);
/**
 * Test helper (not shipped): creates a v3.0.0 install (frozen v3 schema) with v3 data — a coach,
 * a monthly class, an enrollment, tuition + manual charges, a payment with its allocation, an
 * athlete portal account (password Athlete@123), an SMS log row, a holiday and audit entries — so
 * the v3 -> v4 upgrade can be tested on real-looking data.
 *   php seed_v3.php host port name user pass prefix
 */
[$_, $host, $port, $name, $user, $pass, $p] = $argv;
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$schema = str_replace('{p}', $p, (string)file_get_contents(__DIR__ . '/schema-v3.sql'));
$schema = preg_replace('/^\s*--.*$/m', '', $schema);
foreach (array_filter(array_map('trim', explode(";\n", $schema))) as $stmt) {
    $pdo->exec(rtrim($stmt, ';'));
}
date_default_timezone_set('Asia/Tehran');
$now = date('Y-m-d H:i:s');
$today = date('Y-m-d');
$q = static function (string $sql, array $args = []) use ($pdo): int {
    $pdo->prepare($sql)->execute($args);
    return (int)$pdo->lastInsertId();
};
$q("INSERT INTO `{$p}users` (username, password_hash, full_name, role, is_active, created_at) VALUES ('admin', ?, 'مدیر نسخه سه', 'admin', 1, ?)", [password_hash('Admin@12345', PASSWORD_DEFAULT), $now]);
$q("INSERT INTO `{$p}settings` (k, v) VALUES ('schema_version', '3'), ('installed_at', ?), ('billing_start', ?), ('currency', 'toman'), ('sms_driver', 'log'), ('sms_debt_interval_days', '7')",
    [$now, date('Y-m-d', strtotime('-90 days'))]);
$sport = $q("INSERT INTO `{$p}sports` (name, is_active, created_at) VALUES ('تکواندو', 1, ?)", [$now]);
$coach = $q("INSERT INTO `{$p}coaches` (full_name, mobile, is_active, created_at) VALUES ('مربی نسخه سه', '09123334455', 1, ?)", [$now]);
$q("INSERT INTO `{$p}users` (username, password_hash, full_name, role, coach_id, is_active, created_at) VALUES ('coach3', ?, 'مربی نسخه سه', 'coach', ?, 1, ?)", [password_hash('Coach@12345', PASSWORD_DEFAULT), $coach, $now]);
$class = $q("INSERT INTO `{$p}classes` (title, sport_id, coach_id, days_mask, start_time, end_time, capacity, fee, fee_period, is_active, created_at)
    VALUES ('تکواندو نونهالان', ?, ?, 127, '17:00:00', '18:00:00', 15, 800000, 'monthly', 1, ?)", [$sport, $coach, $now]);
$ath = $q("INSERT INTO `{$p}athletes` (first_name, last_name, national_code, mobile, birth_date, is_active, created_at) VALUES ('پارسا', 'سومی', '0499370899', '09120000003', '2012-05-05', 1, ?)", [$now]);
$enr = $q("INSERT INTO `{$p}enrollments` (athlete_id, class_id, start_date, status, discount_pct, created_at, updated_at) VALUES (?, ?, ?, 'active', 0, ?, ?)", [$ath, $class, $today, $now, $now]);
$ch = $q("INSERT INTO `{$p}charges` (athlete_id, enrollment_id, class_id, kind, title, period_start, period_end, amount, discount, due_date, status, created_at)
    VALUES (?, ?, ?, 'tuition', 'شهریه تکواندو نونهالان', ?, ?, 800000, 0, ?, 'open', ?)", [$ath, $enr, $class, $today, date('Y-m-d', strtotime('+29 days')), $today, $now]);
$q("INSERT INTO `{$p}charges` (athlete_id, kind, title, amount, discount, due_date, status, created_at, voided_by, voided_at, void_reason) VALUES (?, 'manual', 'بیمه ورزشی', 150000, 0, ?, 'void', ?, 1, ?, 'ثبت اشتباه')", [$ath, $today, $now, $now]);
$pay = $q("INSERT INTO `{$p}payments` (athlete_id, amount, method, reference, paid_on, status, recorded_by, created_at) VALUES (?, 500000, 'card', '123456', ?, 'ok', 1, ?)", [$ath, $today, $now]);
$q("INSERT INTO `{$p}payment_allocations` (payment_id, charge_id, amount) VALUES (?, ?, 500000)", [$pay, $ch]);
$q("INSERT INTO `{$p}athlete_accounts` (athlete_id, password_hash, is_enabled, created_by, created_at) VALUES (?, ?, 1, 1, ?)", [$ath, password_hash('Athlete@123', PASSWORD_DEFAULT), $now]);
$q("INSERT INTO `{$p}sms_log` (athlete_id, mobile, kind, body, driver, status, created_by, created_at) VALUES (?, '09120000003', 'payment', 'رسید پرداخت', 'log', 'logged', 1, ?)", [$ath, $now]);
$q("INSERT INTO `{$p}session_cancellations` (class_id, session_date, reason, created_by, created_at) VALUES (NULL, ?, 'تعطیل رسمی', 1, ?)", [date('Y-m-d', strtotime('+10 days')), $now]);
$q("INSERT INTO `{$p}activity_log` (user_id, action, summary, route, ref_id, ip, created_at) VALUES (1, 'payment.create', 'دریافت ۵۰۰٬۰۰۰ تومان از پارسا سومی', 'finance/receipt', ?, '127.0.0.1', ?)", [$pay, $now]);
$q("INSERT INTO `{$p}attendance` (class_id, athlete_id, session_date, status, recorded_by, recorded_at) VALUES (?, ?, ?, 'present', 1, ?)", [$class, $ath, date('Y-m-d', strtotime('-1 day')), $now]);
echo "seeded v3 prefix $p (athlete $ath, class $class, payment $pay)\n";
