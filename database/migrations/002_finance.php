<?php
declare(strict_types=1);

/**
 * v1 -> v2: tuition & payments, activity log, one-time fee period, enrollment discount.
 * Idempotent: every change checks the current schema first, so it is safe to run twice.
 * DDL is frozen here on purpose (not read from schema.sql), so later schema changes
 * cannot silently alter what this step does.
 */
return static function (Migrator $m): void {
    $opts = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    $type = (string)$m->columnType('classes', 'fee_period');
    if (strpos($type, "'once'") === false) {
        $m->exec("ALTER TABLE `{p}classes` MODIFY `fee_period` ENUM('session','monthly','term','once') NULL");
    }
    if (!$m->hasColumn('enrollments', 'discount_pct')) {
        $m->exec("ALTER TABLE `{p}enrollments` ADD COLUMN `discount_pct` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'tuition discount 0-100' AFTER `status`");
    }

    $m->exec("CREATE TABLE IF NOT EXISTS `{p}charges` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `athlete_id` INT UNSIGNED NOT NULL,
      `enrollment_id` INT UNSIGNED NULL,
      `class_id` INT UNSIGNED NULL,
      `kind` ENUM('tuition','manual') NOT NULL DEFAULT 'manual',
      `title` VARCHAR(190) NOT NULL,
      `period_start` DATE NULL,
      `period_end` DATE NULL,
      `amount` INT NOT NULL,
      `discount` INT NOT NULL DEFAULT 0,
      `due_date` DATE NOT NULL,
      `status` ENUM('open','void') NOT NULL DEFAULT 'open',
      `note` VARCHAR(500) NULL,
      `created_by` INT UNSIGNED NULL,
      `created_at` DATETIME NOT NULL,
      `voided_by` INT UNSIGNED NULL,
      `voided_at` DATETIME NULL,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uq_charge_cycle` (`enrollment_id`, `period_start`),
      KEY `ix_ch_athlete` (`athlete_id`, `status`, `due_date`),
      KEY `ix_ch_class` (`class_id`),
      KEY `ix_ch_due` (`status`, `due_date`),
      CONSTRAINT `{p}fk_ch_athlete` FOREIGN KEY (`athlete_id`) REFERENCES `{p}athletes` (`id`) ON DELETE CASCADE,
      CONSTRAINT `{p}fk_ch_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `{p}enrollments` (`id`) ON DELETE SET NULL,
      CONSTRAINT `{p}fk_ch_class` FOREIGN KEY (`class_id`) REFERENCES `{p}classes` (`id`) ON DELETE SET NULL
    ) $opts");

    $m->exec("CREATE TABLE IF NOT EXISTS `{p}payments` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `athlete_id` INT UNSIGNED NOT NULL,
      `amount` INT NOT NULL,
      `method` ENUM('cash','card','transfer','other') NOT NULL DEFAULT 'cash',
      `reference` VARCHAR(80) NULL,
      `paid_on` DATE NOT NULL,
      `note` VARCHAR(500) NULL,
      `status` ENUM('ok','void') NOT NULL DEFAULT 'ok',
      `recorded_by` INT UNSIGNED NULL,
      `created_at` DATETIME NOT NULL,
      `voided_by` INT UNSIGNED NULL,
      `voided_at` DATETIME NULL,
      `void_reason` VARCHAR(255) NULL,
      PRIMARY KEY (`id`),
      KEY `ix_pay_athlete` (`athlete_id`, `status`),
      KEY `ix_pay_date` (`status`, `paid_on`),
      CONSTRAINT `{p}fk_pay_athlete` FOREIGN KEY (`athlete_id`) REFERENCES `{p}athletes` (`id`) ON DELETE RESTRICT
    ) $opts");

    $m->exec("CREATE TABLE IF NOT EXISTS `{p}payment_allocations` (
      `payment_id` INT UNSIGNED NOT NULL,
      `charge_id` INT UNSIGNED NOT NULL,
      `amount` INT NOT NULL,
      PRIMARY KEY (`payment_id`, `charge_id`),
      KEY `ix_alloc_charge` (`charge_id`),
      CONSTRAINT `{p}fk_alloc_payment` FOREIGN KEY (`payment_id`) REFERENCES `{p}payments` (`id`) ON DELETE CASCADE,
      CONSTRAINT `{p}fk_alloc_charge` FOREIGN KEY (`charge_id`) REFERENCES `{p}charges` (`id`) ON DELETE CASCADE
    ) $opts");

    $m->exec("CREATE TABLE IF NOT EXISTS `{p}activity_log` (
      `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
      `user_id` INT UNSIGNED NULL,
      `action` VARCHAR(40) NOT NULL,
      `summary` VARCHAR(255) NOT NULL,
      `route` VARCHAR(60) NULL,
      `ref_id` INT UNSIGNED NULL,
      `created_at` DATETIME NOT NULL,
      PRIMARY KEY (`id`),
      KEY `ix_act_created` (`created_at`)
    ) $opts");

    // Tuition is billed only from the day the finance module is switched on, so an upgraded
    // club is not handed months of back-dated "debts" it may already have collected in cash.
    $m->setting('billing_start', date('Y-m-d'));
    $m->setting('currency', 'toman');
};
