<?php
declare(strict_types=1);

/**
 * v3 -> v4: online payments (ZarinPal / Zibal), membership plans & session packs, kiosk
 * check-ins, coach payroll settings, in-app notifications, athlete password reset by SMS OTP.
 * Idempotent like 002/003: every change checks information_schema first. DDL frozen here;
 * database/schema.sql must produce the same result (tests/install_test.sh diffs them).
 */
return static function (Migrator $m): void {
    $opts = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    // ---- payments: online method --------------------------------------------------------
    $t = (string)$m->columnType('payments', 'method');
    if (strpos($t, "'online'") === false) {
        $m->exec("ALTER TABLE `{p}payments` MODIFY `method` ENUM('cash','card','transfer','other','online') NOT NULL DEFAULT 'cash'");
    }

    // ---- coaches: payroll settings ---------------------------------------------------------
    if (!$m->hasColumn('coaches', 'pay_mode')) {
        $m->exec("ALTER TABLE `{p}coaches` ADD COLUMN `pay_mode` ENUM('none','session','percent') NOT NULL DEFAULT 'none' AFTER `bio`");
    }
    if (!$m->hasColumn('coaches', 'pay_rate')) {
        $m->exec("ALTER TABLE `{p}coaches` ADD COLUMN `pay_rate` INT NOT NULL DEFAULT 0 COMMENT 'Toman per session, or percent 0-100' AFTER `pay_mode`");
    }

    // ---- plans & memberships ---------------------------------------------------------------
    $m->exec("CREATE TABLE IF NOT EXISTS `{p}plans` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `title` VARCHAR(150) NOT NULL,
        `kind` ENUM('time','sessions') NOT NULL DEFAULT 'time',
        `duration_days` SMALLINT UNSIGNED NOT NULL,
        `sessions` SMALLINT UNSIGNED NULL,
        `price` INT NOT NULL,
        `sport_id` INT UNSIGNED NULL,
        `description` VARCHAR(500) NULL,
        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
        `created_at` DATETIME NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_plans_title` (`title`),
        KEY `ix_plans_sport` (`sport_id`),
        CONSTRAINT `{p}fk_plans_sport` FOREIGN KEY (`sport_id`) REFERENCES `{p}sports` (`id`) ON DELETE SET NULL
      ) $opts");

    $m->exec("CREATE TABLE IF NOT EXISTS `{p}memberships` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `athlete_id` INT UNSIGNED NOT NULL,
        `plan_id` INT UNSIGNED NULL,
        `title` VARCHAR(150) NOT NULL,
        `kind` ENUM('time','sessions') NOT NULL,
        `start_date` DATE NOT NULL,
        `end_date` DATE NOT NULL,
        `sessions_total` SMALLINT UNSIGNED NULL,
        `sessions_used` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        `price` INT NOT NULL,
        `discount` INT NOT NULL DEFAULT 0,
        `status` ENUM('active','cancelled') NOT NULL DEFAULT 'active',
        `note` VARCHAR(255) NULL,
        `expiry_notified_on` DATE NULL,
        `created_by` INT UNSIGNED NULL,
        `created_at` DATETIME NOT NULL,
        `cancelled_by` INT UNSIGNED NULL,
        `cancelled_at` DATETIME NULL,
        PRIMARY KEY (`id`),
        KEY `ix_mem_athlete` (`athlete_id`, `status`, `end_date`),
        KEY `ix_mem_status` (`status`, `end_date`),
        KEY `ix_mem_plan` (`plan_id`),
        CONSTRAINT `{p}fk_mem_athlete` FOREIGN KEY (`athlete_id`) REFERENCES `{p}athletes` (`id`) ON DELETE CASCADE,
        CONSTRAINT `{p}fk_mem_plan` FOREIGN KEY (`plan_id`) REFERENCES `{p}plans` (`id`) ON DELETE SET NULL
      ) $opts");

    // charges: a plan sale is a charge of kind 'plan' linked to its membership
    $t = (string)$m->columnType('charges', 'kind');
    if (strpos($t, "'plan'") === false) {
        $m->exec("ALTER TABLE `{p}charges` MODIFY `kind` ENUM('tuition','manual','plan') NOT NULL DEFAULT 'manual'");
    }
    if (!$m->hasColumn('charges', 'membership_id')) {
        $m->exec("ALTER TABLE `{p}charges` ADD COLUMN `membership_id` INT UNSIGNED NULL AFTER `class_id`");
    }
    if (!$m->hasIndex('charges', 'ix_ch_membership')) {
        $m->exec("ALTER TABLE `{p}charges` ADD KEY `ix_ch_membership` (`membership_id`)");
    }
    $hasFk = (int)DB::value(
        "SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema = DATABASE() AND table_name = ? AND constraint_name = ?",
        [DB::prefix() . 'charges', DB::prefix() . 'fk_ch_membership']
    );
    if (!$hasFk) {
        $m->exec("ALTER TABLE `{p}charges` ADD CONSTRAINT `{p}fk_ch_membership` FOREIGN KEY (`membership_id`) REFERENCES `{p}memberships` (`id`) ON DELETE SET NULL");
    }

    // ---- check-ins (kiosk) -------------------------------------------------------------------
    $m->exec("CREATE TABLE IF NOT EXISTS `{p}checkins` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `athlete_id` INT UNSIGNED NOT NULL,
        `membership_id` INT UNSIGNED NULL,
        `class_id` INT UNSIGNED NULL,
        `check_date` DATE NOT NULL,
        `checked_at` DATETIME NOT NULL,
        `method` ENUM('qr','typed','manual') NOT NULL DEFAULT 'typed',
        `deducted` TINYINT(1) NOT NULL DEFAULT 0,
        `status` ENUM('ok','void') NOT NULL DEFAULT 'ok',
        `recorded_by` INT UNSIGNED NULL,
        PRIMARY KEY (`id`),
        KEY `ix_chk_athlete` (`athlete_id`, `check_date`),
        KEY `ix_chk_date` (`check_date`),
        KEY `ix_chk_membership` (`membership_id`),
        KEY `ix_chk_class` (`class_id`),
        CONSTRAINT `{p}fk_chk_athlete` FOREIGN KEY (`athlete_id`) REFERENCES `{p}athletes` (`id`) ON DELETE CASCADE,
        CONSTRAINT `{p}fk_chk_membership` FOREIGN KEY (`membership_id`) REFERENCES `{p}memberships` (`id`) ON DELETE SET NULL,
        CONSTRAINT `{p}fk_chk_class` FOREIGN KEY (`class_id`) REFERENCES `{p}classes` (`id`) ON DELETE SET NULL
      ) $opts");

    // ---- online payment transactions -------------------------------------------------------
    $m->exec("CREATE TABLE IF NOT EXISTS `{p}gateway_transactions` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `athlete_id` INT UNSIGNED NOT NULL,
        `gateway` VARCHAR(20) NOT NULL,
        `sandbox` TINYINT(1) NOT NULL DEFAULT 0,
        `amount` INT NOT NULL COMMENT 'Toman, computed server-side',
        `scope` VARCHAR(500) NULL COMMENT 'charge ids the athlete chose, JSON',
        `token` CHAR(32) NOT NULL COMMENT 'random, binds the callback to this row',
        `authority` VARCHAR(64) NULL,
        `status` ENUM('new','pending','verifying','paid','failed','cancelled') NOT NULL DEFAULT 'new',
        `ref_id` VARCHAR(64) NULL,
        `card_pan` VARCHAR(32) NULL,
        `gateway_code` INT NULL,
        `error` VARCHAR(255) NULL,
        `payment_id` INT UNSIGNED NULL,
        `ip` VARCHAR(45) NULL,
        `created_at` DATETIME NOT NULL,
        `updated_at` DATETIME NULL,
        `verified_at` DATETIME NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_gt_authority` (`gateway`, `authority`),
        UNIQUE KEY `uq_gt_payment` (`payment_id`),
        KEY `ix_gt_athlete` (`athlete_id`, `created_at`),
        KEY `ix_gt_status` (`status`, `created_at`),
        CONSTRAINT `{p}fk_gt_athlete` FOREIGN KEY (`athlete_id`) REFERENCES `{p}athletes` (`id`) ON DELETE RESTRICT,
        CONSTRAINT `{p}fk_gt_payment` FOREIGN KEY (`payment_id`) REFERENCES `{p}payments` (`id`) ON DELETE SET NULL
      ) $opts");

    // ---- athlete password reset (SMS OTP) --------------------------------------------------
    $m->exec("CREATE TABLE IF NOT EXISTS `{p}password_resets` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `athlete_id` INT UNSIGNED NOT NULL,
        `code_hash` CHAR(64) NOT NULL COMMENT 'HMAC of the 6-digit code',
        `expires_at` DATETIME NOT NULL,
        `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
        `used_at` DATETIME NULL,
        `ip` VARCHAR(45) NULL,
        `created_at` DATETIME NOT NULL,
        PRIMARY KEY (`id`),
        KEY `ix_pr_athlete` (`athlete_id`, `created_at`),
        KEY `ix_pr_ip` (`ip`, `created_at`),
        CONSTRAINT `{p}fk_pr_athlete` FOREIGN KEY (`athlete_id`) REFERENCES `{p}athletes` (`id`) ON DELETE CASCADE
      ) $opts");

    // ---- in-app notifications (staff) ------------------------------------------------------
    $m->exec("CREATE TABLE IF NOT EXISTS `{p}notifications` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `user_id` INT UNSIGNED NOT NULL,
        `kind` VARCHAR(20) NOT NULL COMMENT 'payment | plan | overdue | birthday | system',
        `title` VARCHAR(190) NOT NULL,
        `body` VARCHAR(255) NULL,
        `link` VARCHAR(190) NULL COMMENT 'route query, e.g. r=athletes/show&id=3',
        `dedupe_key` VARCHAR(80) NOT NULL,
        `read_at` DATETIME NULL,
        `created_at` DATETIME NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uq_notif_dedupe` (`user_id`, `dedupe_key`),
        KEY `ix_notif_user` (`user_id`, `read_at`, `created_at`),
        CONSTRAINT `{p}fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `{p}users` (`id`) ON DELETE CASCADE
      ) $opts");

    // Online payment starts switched off; sandbox mode on, so the first real test costs nothing.
    $m->setting('pay_gateway', 'none');
    $m->setting('pay_sandbox', '1');
};
