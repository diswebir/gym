<?php
declare(strict_types=1);

/**
 * v2 -> v3: athlete self-service portal, SMS notifications, class session cancellations /
 * holidays, void reasons on charges, enrollment renewal trail, richer audit log.
 * Idempotent like 002: every change checks information_schema first. DDL frozen here.
 */
return static function (Migrator $m): void {
    $opts = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    if (!$m->hasColumn('charges', 'void_reason')) {
        $m->exec("ALTER TABLE `{p}charges` ADD COLUMN `void_reason` VARCHAR(255) NULL AFTER `voided_at`");
    }
    if (!$m->hasColumn('enrollments', 'renewed_from')) {
        $m->exec("ALTER TABLE `{p}enrollments` ADD COLUMN `renewed_from` INT UNSIGNED NULL AFTER `discount_pct`");
    }
    if (!$m->hasColumn('enrollments', 'updated_at')) {
        $m->exec("ALTER TABLE `{p}enrollments` ADD COLUMN `updated_at` DATETIME NULL AFTER `created_at`");
    }
    if (!$m->hasColumn('activity_log', 'ip')) {
        $m->exec("ALTER TABLE `{p}activity_log` ADD COLUMN `ip` VARCHAR(45) NULL AFTER `ref_id`");
    }
    if (!$m->hasIndex('activity_log', 'ix_act_user')) {
        $m->exec("ALTER TABLE `{p}activity_log` ADD KEY `ix_act_user` (`user_id`, `created_at`)");
    }
    if (!$m->hasIndex('activity_log', 'ix_act_action')) {
        $m->exec("ALTER TABLE `{p}activity_log` ADD KEY `ix_act_action` (`action`)");
    }

    $m->exec("CREATE TABLE IF NOT EXISTS `{p}athlete_accounts` (
        `athlete_id` INT UNSIGNED NOT NULL,
        `password_hash` VARCHAR(255) NULL,
        `invite_hash` CHAR(64) NULL COMMENT 'sha256 of the one-time invite code',
        `invite_expires` DATETIME NULL,
        `is_enabled` TINYINT(1) NOT NULL DEFAULT 1,
        `last_login_at` DATETIME NULL,
        `created_by` INT UNSIGNED NULL,
        `created_at` DATETIME NOT NULL,
        `updated_at` DATETIME NULL,
        PRIMARY KEY (`athlete_id`),
        CONSTRAINT `{p}fk_acc_athlete` FOREIGN KEY (`athlete_id`) REFERENCES `{p}athletes` (`id`) ON DELETE CASCADE
      ) $opts");

    $m->exec("CREATE TABLE IF NOT EXISTS `{p}sms_log` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `athlete_id` INT UNSIGNED NULL,
        `mobile` VARCHAR(15) NOT NULL,
        `kind` VARCHAR(20) NOT NULL COMMENT 'debt | enroll | payment | cancel | invite | test',
        `body` TEXT NOT NULL,
        `driver` VARCHAR(20) NOT NULL,
        `status` ENUM('sent','failed','logged') NOT NULL,
        `provider_ref` VARCHAR(64) NULL,
        `error` VARCHAR(255) NULL,
        `created_by` INT UNSIGNED NULL,
        `created_at` DATETIME NOT NULL,
        PRIMARY KEY (`id`),
        KEY `ix_sms_athlete` (`athlete_id`, `kind`, `created_at`),
        KEY `ix_sms_created` (`created_at`),
        CONSTRAINT `{p}fk_sms_athlete` FOREIGN KEY (`athlete_id`) REFERENCES `{p}athletes` (`id`) ON DELETE SET NULL
      ) $opts");

    $m->exec("CREATE TABLE IF NOT EXISTS `{p}session_cancellations` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `class_id` INT UNSIGNED NULL COMMENT 'NULL = club-wide holiday',
        `session_date` DATE NOT NULL,
        `reason` VARCHAR(190) NOT NULL,
        `notified` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        `created_by` INT UNSIGNED NULL,
        `created_at` DATETIME NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_cancel` (`class_id`, `session_date`),
        KEY `ix_cancel_date` (`session_date`),
        CONSTRAINT `{p}fk_cancel_class` FOREIGN KEY (`class_id`) REFERENCES `{p}classes` (`id`) ON DELETE CASCADE
      ) $opts");

    // SMS starts on the "log only" driver with every automatic trigger off: nothing leaves the
    // server until the owner picks a provider and switches triggers on.
    $m->setting('sms_driver', 'log');
    $m->setting('sms_debt_interval_days', '7');
};
