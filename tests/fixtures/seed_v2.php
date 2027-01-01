<?php
declare(strict_types=1);
/**
 * Test helper (not shipped): creates a v2.0.0 install (frozen v2 schema) with v2 data — a monthly
 * class, an enrollment, a tuition charge, a manual charge, a payment with its allocation and an
 * activity entry — so the v2 -> v3 upgrade can be tested on real-looking data.
 *   php seed_v2.php host port name user pass prefix
 */
[$_, $host, $port, $name, $user, $pass, $p] = $argv;
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$schema = str_replace('{p}', $p, (string)file_get_contents(__DIR__ . '/schema-v2.sql'));
$schema = preg_replace('/^\s*--.*$/m', '', $schema);
foreach (array_filter(array_map('trim', explode(";\n", $schema))) as $stmt) {
    $pdo->exec(rtrim($stmt, ';'));
}
$now = date('Y-m-d H:i:s');
$today = date('Y-m-d');
$q = static function (string $sql, array $args = []) use ($pdo): int {
    $pdo->prepare($sql)->execute($args);
    return (int)$pdo->lastInsertId();
};
$q("INSERT INTO `{$p}users` (username, password_hash, full_name, role, is_active, created_at) VALUES ('admin', ?, 'مدیر نسخه دو', 'admin', 1, ?)", [password_hash('Admin@12345', PASSWORD_DEFAULT), $now]);
$q("INSERT INTO `{$p}settings` (k, v) VALUES ('schema_version', '2'), ('installed_at', ?), ('billing_start', ?), ('currency', 'toman')", [$now, date('Y-m-d', strtotime('-60 days'))]);
$sport = $q("INSERT INTO `{$p}sports` (name, is_active, created_at) VALUES ('والیبال', 1, ?)", [$now]);
$class = $q("INSERT INTO `{$p}classes` (title, sport_id, days_mask, start_time, end_time, capacity, fee, fee_period, is_active, created_at)
    VALUES ('والیبال نوجوانان', ?, 21, '16:00:00', '17:30:00', 12, 700000, 'monthly', 1, ?)", [$sport, $now]);
$ath = $q("INSERT INTO `{$p}athletes` (first_name, last_name, national_code, mobile, is_active, created_at) VALUES ('نگار', 'دومی', '0499370899', '09120000002', 1, ?)", [$now]);
$enr = $q("INSERT INTO `{$p}enrollments` (athlete_id, class_id, start_date, status, discount_pct, created_at) VALUES (?, ?, ?, 'active', 10, ?)", [$ath, $class, $today, $now]);
$ch = $q("INSERT INTO `{$p}charges` (athlete_id, enrollment_id, class_id, kind, title, period_start, period_end, amount, discount, due_date, status, created_at)
    VALUES (?, ?, ?, 'tuition', 'شهریه والیبال نوجوانان', ?, ?, 700000, 70000, ?, 'open', ?)", [$ath, $enr, $class, $today, date('Y-m-d', strtotime('+29 days')), $today, $now]);
$q("INSERT INTO `{$p}charges` (athlete_id, kind, title, amount, discount, due_date, status, created_at) VALUES (?, 'manual', 'لباس تیم', 250000, 0, ?, 'void', ?)", [$ath, $today, $now]);
$pay = $q("INSERT INTO `{$p}payments` (athlete_id, amount, method, paid_on, status, created_at) VALUES (?, 300000, 'cash', ?, 'ok', ?)", [$ath, $today, $now]);
$q("INSERT INTO `{$p}payment_allocations` (payment_id, charge_id, amount) VALUES (?, ?, 300000)", [$pay, $ch]);
$q("INSERT INTO `{$p}activity_log` (user_id, action, summary, created_at) VALUES (1, 'payment.create', 'دریافت ۳۰۰٬۰۰۰ تومان از نگار دومی', ?)", [$now]);
echo "seeded v2 prefix $p (athlete $ath, class $class, payment $pay)\n";
