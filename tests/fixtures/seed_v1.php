<?php
declare(strict_types=1);
/**
 * Test helper (not shipped): creates a v1.0.0 install in the given database/prefix from the
 * frozen v1 schema, with some v1 data, so tests can upgrade it through the web UI.
 *   php seed_v1.php host port name user pass prefix
 * Also: php seed_v1.php ... prefix --columns   -> prints a normalised schema dump (tables+columns+indexes)
 *       php seed_v1.php ... prefix --sql "SELECT ..." -> prints the first column of the first row
 */
[$_, $host, $port, $name, $user, $pass, $p] = $argv;
$mode = $argv[7] ?? '--seed';
$pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

if ($mode === '--columns') {
    $st = $pdo->prepare("SELECT SUBSTRING(table_name, ?) t, column_name, column_type, is_nullable, COALESCE(column_default, 'NULL') d, extra
        FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name LIKE ? ORDER BY t, column_name");
    $st->execute([strlen($p) + 1, str_replace('_', '\_', $p) . '%']);
    foreach ($st->fetchAll(PDO::FETCH_NUM) as $r) {
        echo implode(' | ', $r), "\n";
    }
    // Auto-created FK index names carry the table prefix; strip it so installs compare equal.
    $st = $pdo->prepare("SELECT SUBSTRING(table_name, ?) t, REPLACE(index_name, ?, '') idx, GROUP_CONCAT(column_name ORDER BY seq_in_index) cols, non_unique
        FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name LIKE ? GROUP BY t, idx, non_unique ORDER BY t, idx");
    $st->execute([strlen($p) + 1, $p, str_replace('_', '\_', $p) . '%']);
    foreach ($st->fetchAll(PDO::FETCH_NUM) as $r) {
        echo 'IDX ', implode(' | ', $r), "\n";
    }
    exit(0);
}
if ($mode === '--sql') {
    $v = $pdo->query(str_replace('{p}', $p, $argv[8]))->fetchColumn();
    echo $v === false ? '' : $v;
    exit(0);
}

$schema = str_replace('{p}', $p, (string)file_get_contents(__DIR__ . '/schema-v1.sql'));
$schema = preg_replace('/^\s*--.*$/m', '', $schema);
foreach (array_filter(array_map('trim', explode(";\n", $schema))) as $stmt) {
    $pdo->exec(rtrim($stmt, ';'));
}
$now = date('Y-m-d H:i:s');
$pdo->prepare("INSERT INTO `{$p}users` (username, password_hash, full_name, role, is_active, created_at) VALUES ('admin', ?, 'مدیر قدیمی', 'admin', 1, ?)")
    ->execute([password_hash('Admin@12345', PASSWORD_DEFAULT), $now]);
$pdo->exec("INSERT INTO `{$p}settings` (k, v) VALUES ('schema_version', '1'), ('installed_at', '$now')");
$pdo->exec("INSERT INTO `{$p}sports` (name, is_active, created_at) VALUES ('شنا', 1, '$now')");
$sport = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO `{$p}classes` (title, sport_id, days_mask, start_time, end_time, capacity, fee, fee_period, is_active, created_at)
    VALUES ('شنای بزرگسالان', $sport, 127, '08:00:00', '09:00:00', 10, 600000, 'monthly', 1, '$now')");
$class = (int)$pdo->lastInsertId();
$pdo->exec("INSERT INTO `{$p}athletes` (first_name, last_name, is_active, created_at) VALUES ('مهدی', 'قدیمی', 1, '$now')");
$ath = (int)$pdo->lastInsertId();
// Enrolled 45 days ago: its past monthly cycles must NOT be back-billed after the upgrade.
$start = date('Y-m-d', strtotime('-45 days'));
$pdo->exec("INSERT INTO `{$p}enrollments` (athlete_id, class_id, start_date, status, created_at) VALUES ($ath, $class, '$start', 'active', '$now')");
echo "seeded v1 prefix $p (athlete $ath, class $class)\n";
