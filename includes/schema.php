<?php
/**
 * ساختار جداول دیتابیس (سازگار با MySQL/MariaDB و SQLite)
 */

function schema_statements(string $driver, string $prefix): array
{
    $auto   = ($driver === 'sqlite') ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $int    = ($driver === 'sqlite') ? 'INTEGER' : 'INT UNSIGNED';
    $small  = ($driver === 'sqlite') ? 'INTEGER' : 'SMALLINT';
    $tail   = ($driver === 'sqlite') ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $p      = preg_replace('/[^a-zA-Z0-9_]/', '', $prefix);
    $ine    = ($driver === 'sqlite') ? 'IF NOT EXISTS ' : '';
    $sql    = [];

    $sql[] = "CREATE TABLE IF NOT EXISTS {$p}settings (
        setting_key VARCHAR(100) NOT NULL,
        setting_value TEXT,
        PRIMARY KEY (setting_key)
    )$tail";

    $sql[] = "CREATE TABLE IF NOT EXISTS {$p}users (
        id $auto,
        username VARCHAR(80) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        full_name VARCHAR(150) NOT NULL,
        role VARCHAR(20) NOT NULL DEFAULT 'coach',
        related_id $int NULL,
        is_active $small NOT NULL DEFAULT 1,
        last_login_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    )$tail";
    $sql[] = "CREATE UNIQUE INDEX " . $ine . "idx_{$p}users_username ON {$p}users (username)";

    $sql[] = "CREATE TABLE IF NOT EXISTS {$p}coaches (
        id $auto,
        full_name VARCHAR(150) NOT NULL,
        phone VARCHAR(40) DEFAULT '',
        email VARCHAR(150) DEFAULT '',
        specialty VARCHAR(150) DEFAULT '',
        certifications TEXT,
        hire_date DATE NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        bio TEXT,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    )$tail";

    $sql[] = "CREATE TABLE IF NOT EXISTS {$p}disciplines (
        id $auto,
        name VARCHAR(120) NOT NULL,
        description TEXT,
        color VARCHAR(20) NOT NULL DEFAULT '#0d9488',
        duration_minutes $int NOT NULL DEFAULT 60,
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    )$tail";
    $sql[] = "CREATE UNIQUE INDEX " . $ine . "idx_{$p}disciplines_name ON {$p}disciplines (name)";

    $sql[] = "CREATE TABLE IF NOT EXISTS {$p}athletes (
        id $auto,
        full_name VARCHAR(150) NOT NULL,
        phone VARCHAR(40) NOT NULL,
        email VARCHAR(150) DEFAULT '',
        gender VARCHAR(10) DEFAULT '',
        birth_date DATE NULL,
        join_date DATE NULL,
        membership_type VARCHAR(60) DEFAULT '',
        emergency_contact VARCHAR(150) DEFAULT '',
        medical_notes TEXT,
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        notes TEXT,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL
    )$tail";
    $sql[] = "CREATE UNIQUE INDEX " . $ine . "idx_{$p}athletes_phone ON {$p}athletes (phone)";

    $sql[] = "CREATE TABLE IF NOT EXISTS {$p}athlete_disciplines (
        id $auto,
        athlete_id $int NOT NULL,
        discipline_id $int NOT NULL,
        level VARCHAR(40) DEFAULT 'مبتدی',
        start_date DATE NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        notes TEXT,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    )$tail";
    $sql[] = "CREATE UNIQUE INDEX " . $ine . "idx_{$p}ath_disc_unique ON {$p}athlete_disciplines (athlete_id, discipline_id)";
    $sql[] = "CREATE INDEX " . $ine . "idx_{$p}ath_disc_disc ON {$p}athlete_disciplines (discipline_id)";

    $sql[] = "CREATE TABLE IF NOT EXISTS {$p}classes (
        id $auto,
        title VARCHAR(150) NOT NULL,
        discipline_id $int NOT NULL,
        coach_id $int NULL,
        room VARCHAR(80) DEFAULT '',
        capacity $int NOT NULL DEFAULT 15,
        days VARCHAR(30) NOT NULL DEFAULT '0,2,4',
        start_time VARCHAR(10) NOT NULL DEFAULT '18:00',
        end_time VARCHAR(10) NOT NULL DEFAULT '19:00',
        start_date DATE NULL,
        end_date DATE NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        description TEXT,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    )$tail";
    $sql[] = "CREATE INDEX " . $ine . "idx_{$p}classes_disc ON {$p}classes (discipline_id)";
    $sql[] = "CREATE INDEX " . $ine . "idx_{$p}classes_coach ON {$p}classes (coach_id)";

    $sql[] = "CREATE TABLE IF NOT EXISTS {$p}class_enrollments (
        id $auto,
        class_id $int NOT NULL,
        athlete_id $int NOT NULL,
        enrolled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        status VARCHAR(20) NOT NULL DEFAULT 'active',
        notes TEXT
    )$tail";
    $sql[] = "CREATE UNIQUE INDEX " . $ine . "idx_{$p}enroll_unique ON {$p}class_enrollments (class_id, athlete_id)";
    $sql[] = "CREATE INDEX " . $ine . "idx_{$p}enroll_athlete ON {$p}class_enrollments (athlete_id)";

    $sql[] = "CREATE TABLE IF NOT EXISTS {$p}attendance (
        id $auto,
        class_id $int NOT NULL,
        athlete_id $int NOT NULL,
        session_date DATE NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'present',
        notes VARCHAR(255) DEFAULT '',
        recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    )$tail";
    $sql[] = "CREATE UNIQUE INDEX " . $ine . "idx_{$p}attend_unique ON {$p}attendance (class_id, athlete_id, session_date)";
    $sql[] = "CREATE INDEX " . $ine . "idx_{$p}attend_athlete ON {$p}attendance (athlete_id)";

    $sql[] = "CREATE TABLE IF NOT EXISTS {$p}progress_logs (
        id $auto,
        athlete_id $int NOT NULL,
        discipline_id $int NULL,
        class_id $int NULL,
        coach_id $int NULL,
        log_date DATE NOT NULL,
        weight_kg DECIMAL(6,2) NULL,
        body_fat_pct DECIMAL(5,2) NULL,
        strength_score $small NULL,
        endurance_score $small NULL,
        technique_score $small NULL,
        rating $small NULL,
        title VARCHAR(150) DEFAULT '',
        notes TEXT,
        created_by $int NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    )$tail";
    $sql[] = "CREATE INDEX " . $ine . "idx_{$p}progress_athlete ON {$p}progress_logs (athlete_id, log_date)";

    $sql[] = "CREATE TABLE IF NOT EXISTS {$p}goals (
        id $auto,
        athlete_id $int NOT NULL,
        title VARCHAR(150) NOT NULL,
        target_value DECIMAL(8,2) NULL,
        current_value DECIMAL(8,2) NOT NULL DEFAULT 0,
        unit VARCHAR(30) DEFAULT '',
        deadline DATE NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'in_progress',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    )$tail";
    $sql[] = "CREATE INDEX " . $ine . "idx_{$p}goals_athlete ON {$p}goals (athlete_id)";

    $sql[] = "CREATE TABLE IF NOT EXISTS {$p}audit_logs (
        id $auto,
        user_id $int NULL,
        action VARCHAR(50) NOT NULL,
        entity VARCHAR(50) DEFAULT '',
        entity_id $int NOT NULL DEFAULT 0,
        details VARCHAR(255) DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    )$tail";

    return $sql;
}

function install_schema(PDO $pdo, string $driver, string $prefix): void
{
    foreach (schema_statements($driver, $prefix) as $statement) {
        $pdo->exec($statement);
    }
}

function default_settings(): array
{
    return [
        'club_name'        => 'باشگاه ورزشی من',
        'club_subtitle'    => 'مدیریت یکپارچه کلاس‌ها، ورزشکاران و پیشرفت',
        'club_phone'       => '',
        'club_address'     => '',
        'club_email'       => '',
        'allow_self_register' => '0',
        'installed_at'     => now(),
        'schema_version'   => '1',
    ];
}
