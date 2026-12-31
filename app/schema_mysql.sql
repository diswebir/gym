-- اسکیمای پایگاه داده سامانه مدیریت باشگاه (MySQL / MariaDB)
-- کدگذاری: utf8mb4
-- موتور: InnoDB

CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(60) NOT NULL,
    email VARCHAR(150) DEFAULT NULL,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(150) NOT NULL,
    phone VARCHAR(30) DEFAULT NULL,
    role VARCHAR(20) NOT NULL DEFAULT 'manager',
    coach_id INT UNSIGNED DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    last_login_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_users_username (username),
    UNIQUE KEY uniq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
    setting_key VARCHAR(80) NOT NULL,
    setting_value TEXT,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sports (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coaches (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED DEFAULT NULL,
    first_name VARCHAR(80) NOT NULL,
    last_name VARCHAR(80) NOT NULL,
    phone VARCHAR(30) DEFAULT NULL,
    email VARCHAR(150) DEFAULT NULL,
    specialty VARCHAR(150) DEFAULT NULL,
    bio TEXT,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_coaches_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS athletes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    first_name VARCHAR(80) NOT NULL,
    last_name VARCHAR(80) NOT NULL,
    gender VARCHAR(10) NOT NULL DEFAULT 'male',
    birth_date DATE DEFAULT NULL,
    phone VARCHAR(30) DEFAULT NULL,
    member_phone VARCHAR(30) DEFAULT NULL,
    email VARCHAR(150) DEFAULT NULL,
    address VARCHAR(255) DEFAULT NULL,
    emergency_contact VARCHAR(150) DEFAULT NULL,
    medical_notes TEXT,
    level VARCHAR(20) NOT NULL DEFAULT 'beginner',
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    joined_at DATE DEFAULT NULL,
    notes TEXT,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_athletes_name (last_name, first_name),
    KEY idx_athletes_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS athlete_sports (
    athlete_id INT UNSIGNED NOT NULL,
    sport_id INT UNSIGNED NOT NULL,
    level VARCHAR(20) DEFAULT NULL,
    registered_at DATE DEFAULT NULL,
    PRIMARY KEY (athlete_id, sport_id),
    KEY idx_as_sport (sport_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS classes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(150) NOT NULL,
    sport_id INT UNSIGNED NOT NULL,
    coach_id INT UNSIGNED DEFAULT NULL,
    capacity INT UNSIGNED NOT NULL DEFAULT 20,
    days_of_week VARCHAR(30) NOT NULL DEFAULT '',
    start_time VARCHAR(5) DEFAULT NULL,
    end_time VARCHAR(5) DEFAULT NULL,
    room VARCHAR(100) DEFAULT NULL,
    level VARCHAR(20) NOT NULL DEFAULT 'beginner',
    fee DECIMAL(12,0) NOT NULL DEFAULT 0,
    start_date DATE DEFAULT NULL,
    end_date DATE DEFAULT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    description TEXT,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_classes_sport (sport_id),
    KEY idx_classes_coach (coach_id),
    KEY idx_classes_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS class_enrollments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    class_id INT UNSIGNED NOT NULL,
    athlete_id INT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'active',
    enrolled_at DATE DEFAULT NULL,
    notes VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_enrollment (class_id, athlete_id),
    KEY idx_ce_athlete (athlete_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS progress_records (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    athlete_id INT UNSIGNED NOT NULL,
    class_id INT UNSIGNED DEFAULT NULL,
    sport_id INT UNSIGNED DEFAULT NULL,
    recorded_at DATE NOT NULL,
    weight DECIMAL(6,2) DEFAULT NULL,
    height DECIMAL(6,2) DEFAULT NULL,
    score DECIMAL(6,2) DEFAULT NULL,
    metric_name VARCHAR(100) DEFAULT NULL,
    metric_value VARCHAR(100) DEFAULT NULL,
    notes TEXT,
    recorded_by INT UNSIGNED DEFAULT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_progress_athlete (athlete_id),
    KEY idx_progress_date (recorded_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS attendance (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    class_id INT UNSIGNED NOT NULL,
    athlete_id INT UNSIGNED NOT NULL,
    session_date DATE NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'present',
    note VARCHAR(255) DEFAULT NULL,
    recorded_by INT UNSIGNED DEFAULT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_attendance (class_id, athlete_id, session_date),
    KEY idx_att_date (session_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    athlete_id INT UNSIGNED NOT NULL,
    class_id INT UNSIGNED DEFAULT NULL,
    amount DECIMAL(12,0) NOT NULL DEFAULT 0,
    paid_at DATE NOT NULL,
    method VARCHAR(30) DEFAULT 'cash',
    notes VARCHAR(255) DEFAULT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_pay_athlete (athlete_id),
    KEY idx_pay_date (paid_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
