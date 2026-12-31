<?php
declare(strict_types=1);

/** Create the portable schema for both MySQL/MariaDB and SQLite. */
function install_schema(PDO $pdo): void
{
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $mysql = $driver === 'mysql';
    $auto = $mysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $int = $mysql ? 'INT UNSIGNED' : 'INTEGER';
    $datetime = $mysql ? 'DATETIME' : 'TEXT';
    $decimal = $mysql ? 'DECIMAL(12,2)' : 'REAL';
    $engine = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $tiny = $mysql ? 'TINYINT(1)' : 'INTEGER';

    $tables = [
        "users" => "CREATE TABLE IF NOT EXISTS users (
            id $auto,
            name VARCHAR(120) NOT NULL,
            username VARCHAR(80) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            role VARCHAR(20) NOT NULL DEFAULT 'admin',
            active $tiny NOT NULL DEFAULT 1,
            created_at $datetime NOT NULL,
            last_login_at $datetime NULL
        )$engine",
        "athletes" => "CREATE TABLE IF NOT EXISTS athletes (
            id $auto,
            code VARCHAR(30) NOT NULL UNIQUE,
            full_name VARCHAR(160) NOT NULL,
            phone VARCHAR(30) NULL,
            national_id VARCHAR(30) NULL,
            birth_date DATE NULL,
            gender VARCHAR(20) NULL,
            address TEXT NULL,
            emergency_contact VARCHAR(160) NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            notes TEXT NULL,
            created_at $datetime NOT NULL,
            updated_at $datetime NULL
        )$engine",
        "disciplines" => "CREATE TABLE IF NOT EXISTS disciplines (
            id $auto,
            name VARCHAR(120) NOT NULL UNIQUE,
            description TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at $datetime NOT NULL
        )$engine",
        "athlete_disciplines" => "CREATE TABLE IF NOT EXISTS athlete_disciplines (
            id $auto,
            athlete_id $int NOT NULL,
            discipline_id $int NOT NULL,
            created_at $datetime NOT NULL,
            UNIQUE KEY unique_athlete_discipline (athlete_id, discipline_id),
            FOREIGN KEY (athlete_id) REFERENCES athletes(id) ON DELETE CASCADE,
            FOREIGN KEY (discipline_id) REFERENCES disciplines(id) ON DELETE CASCADE
        )$engine",
        "coaches" => "CREATE TABLE IF NOT EXISTS coaches (
            id $auto,
            full_name VARCHAR(160) NOT NULL,
            phone VARCHAR(30) NULL,
            discipline_id $int NULL,
            bio TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at $datetime NOT NULL,
            FOREIGN KEY (discipline_id) REFERENCES disciplines(id) ON DELETE SET NULL
        )$engine",
        "classes" => "CREATE TABLE IF NOT EXISTS classes (
            id $auto,
            title VARCHAR(160) NOT NULL,
            discipline_id $int NOT NULL,
            coach_id $int NULL,
            day_of_week VARCHAR(20) NOT NULL,
            start_time VARCHAR(5) NOT NULL,
            end_time VARCHAR(5) NOT NULL,
            capacity $int NOT NULL DEFAULT 20,
            location VARCHAR(160) NULL,
            description TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            created_at $datetime NOT NULL,
            FOREIGN KEY (discipline_id) REFERENCES disciplines(id) ON DELETE RESTRICT,
            FOREIGN KEY (coach_id) REFERENCES coaches(id) ON DELETE SET NULL
        )$engine",
        "enrollments" => "CREATE TABLE IF NOT EXISTS enrollments (
            id $auto,
            athlete_id $int NOT NULL,
            class_id $int NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'active',
            payment_status VARCHAR(20) NOT NULL DEFAULT 'unpaid',
            fee $decimal NOT NULL DEFAULT 0,
            registered_at $datetime NOT NULL,
            updated_at $datetime NULL,
            UNIQUE KEY unique_enrollment (athlete_id, class_id),
            FOREIGN KEY (athlete_id) REFERENCES athletes(id) ON DELETE CASCADE,
            FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE
        )$engine",
        "attendance" => "CREATE TABLE IF NOT EXISTS attendance (
            id $auto,
            enrollment_id $int NOT NULL,
            attendance_date DATE NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'present',
            note TEXT NULL,
            created_at $datetime NOT NULL,
            UNIQUE KEY unique_attendance (enrollment_id, attendance_date),
            FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE CASCADE
        )$engine",
        "progress_entries" => "CREATE TABLE IF NOT EXISTS progress_entries (
            id $auto,
            athlete_id $int NOT NULL,
            enrollment_id $int NULL,
            entry_date DATE NOT NULL,
            title VARCHAR(180) NOT NULL,
            description TEXT NULL,
            score $decimal NULL,
            created_by $int NULL,
            created_at $datetime NOT NULL,
            FOREIGN KEY (athlete_id) REFERENCES athletes(id) ON DELETE CASCADE,
            FOREIGN KEY (enrollment_id) REFERENCES enrollments(id) ON DELETE SET NULL,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        )$engine",
        "activities" => "CREATE TABLE IF NOT EXISTS activities (
            id $auto,
            user_id $int NULL,
            action VARCHAR(60) NOT NULL,
            entity_type VARCHAR(60) NULL,
            entity_id $int NULL,
            description TEXT NOT NULL,
            created_at $datetime NOT NULL,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        )$engine",
        "settings" => "CREATE TABLE IF NOT EXISTS settings (
            setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
            setting_value TEXT NOT NULL
        )$engine",
    ];

    foreach ($tables as $sql) {
        if (!$mysql) {
            // SQLite supports foreign keys, but not MySQL's named UNIQUE KEY
            // table constraint. Keep referential integrity intact.
            $sql = preg_replace('/,\s*UNIQUE KEY\s+\w+\s*\([^)]*\)/', '', $sql);
        }
        $pdo->exec($sql);
    }

    if (!$mysql) {
        $uniqueIndexes = [
            'unique_enrollment' => 'enrollments (athlete_id, class_id)',
            'unique_attendance' => 'attendance (enrollment_id, attendance_date)',
            'unique_athlete_discipline' => 'athlete_disciplines (athlete_id, discipline_id)',
        ];
        foreach ($uniqueIndexes as $name => $columns) {
            $pdo->exec("CREATE UNIQUE INDEX IF NOT EXISTS $name ON $columns");
        }
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_athletes_name ON athletes (full_name)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_classes_discipline ON classes (discipline_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_enrollments_class ON enrollments (class_id)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_progress_athlete ON progress_entries (athlete_id)');
    }
}

function setting_get(string $key, string $default = ''): string
{
    try {
        $stmt = db()->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
        $stmt->execute([$key]);
        $value = $stmt->fetchColumn();
        return $value !== false ? (string)$value : $default;
    } catch (Throwable $e) {
        return $default;
    }
}

function setting_set(string $key, string $value): void
{
    $driver = db()->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'mysql') {
        $stmt = db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        $stmt->execute([$key, $value]);
    } else {
        $stmt = db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON CONFLICT(setting_key) DO UPDATE SET setting_value = excluded.setting_value');
        $stmt->execute([$key, $value]);
    }
}
