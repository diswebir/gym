<?php
/**
 * تعریف ساختار جداول پایگاه داده برای MySQL و SQLite
 */

function schema_statements(string $driver): array
{
    $isSqlite = $driver === 'sqlite';
    $pk = $isSqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
    $engine = $isSqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $fk = $isSqlite ? '' : '';

    $sql = [];

    $sql[] = "CREATE TABLE IF NOT EXISTS `settings` (
        `k` VARCHAR(64) NOT NULL PRIMARY KEY,
        `v` TEXT NULL
    )" . $engine;

    $sql[] = "CREATE TABLE IF NOT EXISTS `users` (
        `id` {$pk},
        `name` VARCHAR(120) NOT NULL,
        `username` VARCHAR(60) NOT NULL,
        `password` VARCHAR(255) NOT NULL,
        `role` VARCHAR(16) NOT NULL DEFAULT 'staff',
        `coach_id` INT NULL,
        `active` INT NOT NULL DEFAULT 1,
        `last_login` DATETIME NULL,
        `created_at` DATETIME NULL,
        UNIQUE (`username`)
    )" . $engine;

    $sql[] = "CREATE TABLE IF NOT EXISTS `sports` (
        `id` {$pk},
        `name` VARCHAR(120) NOT NULL,
        `color` VARCHAR(16) NOT NULL DEFAULT '#0e9f6e',
        `description` TEXT NULL,
        `active` INT NOT NULL DEFAULT 1,
        `created_at` DATETIME NULL
    )" . $engine;

    $sql[] = "CREATE TABLE IF NOT EXISTS `coaches` (
        `id` {$pk},
        `first_name` VARCHAR(80) NOT NULL,
        `last_name` VARCHAR(80) NOT NULL,
        `national_id` VARCHAR(20) NULL,
        `phone` VARCHAR(30) NULL,
        `email` VARCHAR(120) NULL,
        `sport_id` INT NULL,
        `bio` TEXT NULL,
        `hire_date` DATE NULL,
        `photo` VARCHAR(255) NULL,
        `active` INT NOT NULL DEFAULT 1,
        `created_at` DATETIME NULL
    )" . $engine;

    $sql[] = "CREATE TABLE IF NOT EXISTS `classes` (
        `id` {$pk},
        `name` VARCHAR(120) NOT NULL,
        `sport_id` INT NULL,
        `coach_id` INT NULL,
        `room` VARCHAR(80) NULL,
        `days` VARCHAR(60) NULL,
        `start_time` VARCHAR(8) NULL,
        `end_time` VARCHAR(8) NULL,
        `capacity` INT NOT NULL DEFAULT 20,
        `fee` DECIMAL(12,0) NOT NULL DEFAULT 0,
        `level` VARCHAR(40) NULL,
        `start_date` DATE NULL,
        `end_date` DATE NULL,
        `active` INT NOT NULL DEFAULT 1,
        `notes` TEXT NULL,
        `created_at` DATETIME NULL
    )" . $engine;

    $sql[] = "CREATE TABLE IF NOT EXISTS `athletes` (
        `id` {$pk},
        `first_name` VARCHAR(80) NOT NULL,
        `last_name` VARCHAR(80) NOT NULL,
        `national_id` VARCHAR(20) NULL,
        `gender` VARCHAR(10) NOT NULL DEFAULT 'male',
        `birth_date` DATE NULL,
        `phone` VARCHAR(30) NULL,
        `guardian_name` VARCHAR(120) NULL,
        `guardian_phone` VARCHAR(30) NULL,
        `address` TEXT NULL,
        `blood_type` VARCHAR(5) NULL,
        `height` DECIMAL(6,1) NULL,
        `weight` DECIMAL(6,1) NULL,
        `medical_notes` TEXT NULL,
        `photo` VARCHAR(255) NULL,
        `status` VARCHAR(16) NOT NULL DEFAULT 'active',
        `join_date` DATE NULL,
        `notes` TEXT NULL,
        `created_at` DATETIME NULL
    )" . $engine;

    $sql[] = "CREATE TABLE IF NOT EXISTS `athlete_sports` (
        `id` {$pk},
        `athlete_id` INT NOT NULL,
        `sport_id` INT NOT NULL,
        `level` VARCHAR(40) NULL,
        `started_at` DATE NULL,
        UNIQUE (`athlete_id`, `sport_id`),
        FOREIGN KEY (`athlete_id`) REFERENCES `athletes`(`id`) ON DELETE CASCADE{$fk}
    )" . $engine;

    $sql[] = "CREATE TABLE IF NOT EXISTS `enrollments` (
        `id` {$pk},
        `athlete_id` INT NOT NULL,
        `class_id` INT NOT NULL,
        `status` VARCHAR(16) NOT NULL DEFAULT 'active',
        `start_date` DATE NULL,
        `end_date` DATE NULL,
        `fee` DECIMAL(12,0) NOT NULL DEFAULT 0,
        `discount` DECIMAL(12,0) NOT NULL DEFAULT 0,
        `paid` DECIMAL(12,0) NOT NULL DEFAULT 0,
        `notes` TEXT NULL,
        `created_at` DATETIME NULL,
        UNIQUE (`athlete_id`, `class_id`),
        FOREIGN KEY (`athlete_id`) REFERENCES `athletes`(`id`) ON DELETE CASCADE
    )" . $engine;

    $sql[] = "CREATE TABLE IF NOT EXISTS `attendance` (
        `id` {$pk},
        `class_id` INT NOT NULL,
        `athlete_id` INT NOT NULL,
        `session_date` DATE NOT NULL,
        `status` VARCHAR(12) NOT NULL DEFAULT 'present',
        `note` VARCHAR(255) NULL,
        `created_at` DATETIME NULL,
        UNIQUE (`class_id`, `athlete_id`, `session_date`),
        FOREIGN KEY (`athlete_id`) REFERENCES `athletes`(`id`) ON DELETE CASCADE
    )" . $engine;

    $sql[] = "CREATE TABLE IF NOT EXISTS `progress` (
        `id` {$pk},
        `athlete_id` INT NOT NULL,
        `sport_id` INT NULL,
        `class_id` INT NULL,
        `coach_id` INT NULL,
        `pdate` DATE NOT NULL,
        `weight` DECIMAL(6,1) NULL,
        `body_fat` DECIMAL(5,1) NULL,
        `height` DECIMAL(6,1) NULL,
        `endurance` INT NULL,
        `strength` INT NULL,
        `flexibility` INT NULL,
        `score` INT NULL,
        `notes` TEXT NULL,
        `created_at` DATETIME NULL,
        FOREIGN KEY (`athlete_id`) REFERENCES `athletes`(`id`) ON DELETE CASCADE
    )" . $engine;

    $sql[] = "CREATE TABLE IF NOT EXISTS `payments` (
        `id` {$pk},
        `athlete_id` INT NOT NULL,
        `enrollment_id` INT NULL,
        `amount` DECIMAL(12,0) NOT NULL DEFAULT 0,
        `method` VARCHAR(16) NOT NULL DEFAULT 'cash',
        `ptype` VARCHAR(24) NOT NULL DEFAULT 'monthly',
        `paid_at` DATE NULL,
        `note` VARCHAR(255) NULL,
        `created_at` DATETIME NULL,
        FOREIGN KEY (`athlete_id`) REFERENCES `athletes`(`id`) ON DELETE CASCADE
    )" . $engine;

    return $sql;
}
