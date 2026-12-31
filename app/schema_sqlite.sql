-- اسکیمای پایگاه داده سامانه مدیریت باشگاه (SQLite)

CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    username TEXT NOT NULL UNIQUE,
    email TEXT UNIQUE,
    password_hash TEXT NOT NULL,
    full_name TEXT NOT NULL,
    phone TEXT,
    role TEXT NOT NULL DEFAULT 'manager',
    coach_id INTEGER,
    is_active INTEGER NOT NULL DEFAULT 1,
    last_login_at TEXT,
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS settings (
    setting_key TEXT PRIMARY KEY,
    setting_value TEXT
);

CREATE TABLE IF NOT EXISTS sports (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    description TEXT,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS coaches (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER,
    first_name TEXT NOT NULL,
    last_name TEXT NOT NULL,
    phone TEXT,
    email TEXT,
    specialty TEXT,
    bio TEXT,
    is_active INTEGER NOT NULL DEFAULT 1,
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS athletes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    first_name TEXT NOT NULL,
    last_name TEXT NOT NULL,
    gender TEXT NOT NULL DEFAULT 'male',
    birth_date TEXT,
    phone TEXT,
    member_phone TEXT,
    email TEXT,
    address TEXT,
    emergency_contact TEXT,
    medical_notes TEXT,
    level TEXT NOT NULL DEFAULT 'beginner',
    status TEXT NOT NULL DEFAULT 'active',
    joined_at TEXT,
    notes TEXT,
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS athlete_sports (
    athlete_id INTEGER NOT NULL,
    sport_id INTEGER NOT NULL,
    level TEXT,
    registered_at TEXT,
    PRIMARY KEY (athlete_id, sport_id)
);

CREATE TABLE IF NOT EXISTS classes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    sport_id INTEGER NOT NULL,
    coach_id INTEGER,
    capacity INTEGER NOT NULL DEFAULT 20,
    days_of_week TEXT NOT NULL DEFAULT '',
    start_time TEXT,
    end_time TEXT,
    room TEXT,
    level TEXT NOT NULL DEFAULT 'beginner',
    fee REAL NOT NULL DEFAULT 0,
    start_date TEXT,
    end_date TEXT,
    status TEXT NOT NULL DEFAULT 'active',
    description TEXT,
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS class_enrollments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    class_id INTEGER NOT NULL,
    athlete_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'active',
    enrolled_at TEXT,
    notes TEXT,
    UNIQUE (class_id, athlete_id)
);

CREATE TABLE IF NOT EXISTS progress_records (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    athlete_id INTEGER NOT NULL,
    class_id INTEGER,
    sport_id INTEGER,
    recorded_at TEXT NOT NULL,
    weight REAL,
    height REAL,
    score REAL,
    metric_name TEXT,
    metric_value TEXT,
    notes TEXT,
    recorded_by INTEGER,
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS attendance (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    class_id INTEGER NOT NULL,
    athlete_id INTEGER NOT NULL,
    session_date TEXT NOT NULL,
    status TEXT NOT NULL DEFAULT 'present',
    note TEXT,
    recorded_by INTEGER,
    created_at TEXT NOT NULL,
    UNIQUE (class_id, athlete_id, session_date)
);

CREATE TABLE IF NOT EXISTS payments (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    athlete_id INTEGER NOT NULL,
    class_id INTEGER,
    amount REAL NOT NULL DEFAULT 0,
    paid_at TEXT NOT NULL,
    method TEXT DEFAULT 'cash',
    notes TEXT,
    created_at TEXT NOT NULL
);
