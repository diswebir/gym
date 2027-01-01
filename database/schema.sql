-- Gym / sports club management - schema v4 (full current schema for NEW installs).
-- Existing installs are upgraded by database/migrations/*.php (see app/core/Migrator.php);
-- both paths must produce the same tables, and tests/install_test.sh compares them.
-- {p} is replaced by the table prefix chosen in the installer (default: gym_).
-- Constraint names are prefixed too: they are unique per database, not per table.
-- Requires MySQL 5.7+ / MariaDB 10.3+, InnoDB, utf8mb4.

CREATE TABLE IF NOT EXISTS `{p}settings` (
  `k` VARCHAR(64) NOT NULL,
  `v` TEXT NULL,
  PRIMARY KEY (`k`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}sports` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `description` TEXT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sports_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}coaches` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(150) NOT NULL,
  `mobile` VARCHAR(15) NULL,
  `national_code` CHAR(10) NULL,
  `bio` TEXT NULL,
  `pay_mode` ENUM('none','session','percent') NOT NULL DEFAULT 'none',
  `pay_rate` INT NOT NULL DEFAULT 0 COMMENT 'Toman per session, or percent 0-100',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_coaches_ncode` (`national_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}coach_sports` (
  `coach_id` INT UNSIGNED NOT NULL,
  `sport_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`coach_id`, `sport_id`),
  KEY `ix_cs_sport` (`sport_id`),
  CONSTRAINT `{p}fk_cs_coach` FOREIGN KEY (`coach_id`) REFERENCES `{p}coaches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `{p}fk_cs_sport` FOREIGN KEY (`sport_id`) REFERENCES `{p}sports` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(60) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(150) NOT NULL,
  `mobile` VARCHAR(15) NULL,
  `role` ENUM('admin','coach') NOT NULL DEFAULT 'coach',
  `coach_id` INT UNSIGNED NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_coach` (`coach_id`),
  CONSTRAINT `{p}fk_users_coach` FOREIGN KEY (`coach_id`) REFERENCES `{p}coaches` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}login_attempts` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip` VARCHAR(45) NOT NULL,
  `username` VARCHAR(60) NOT NULL,
  `attempted_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_la_ip` (`ip`, `attempted_at`),
  KEY `ix_la_user` (`username`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}classes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(150) NOT NULL,
  `sport_id` INT UNSIGNED NOT NULL,
  `coach_id` INT UNSIGNED NULL,
  `days_mask` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'bit0=Saturday ... bit6=Friday',
  `start_time` TIME NOT NULL,
  `end_time` TIME NOT NULL,
  `capacity` SMALLINT UNSIGNED NOT NULL DEFAULT 20,
  `fee` INT UNSIGNED NULL COMMENT 'Toman',
  `fee_period` ENUM('session','monthly','term','once') NULL,
  `location` VARCHAR(150) NULL,
  `notes` TEXT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_classes_coach` (`coach_id`),
  KEY `ix_classes_sport` (`sport_id`),
  CONSTRAINT `{p}fk_classes_sport` FOREIGN KEY (`sport_id`) REFERENCES `{p}sports` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `{p}fk_classes_coach` FOREIGN KEY (`coach_id`) REFERENCES `{p}coaches` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}athletes` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `first_name` VARCHAR(80) NOT NULL,
  `last_name` VARCHAR(80) NOT NULL,
  `national_code` CHAR(10) NULL,
  `mobile` VARCHAR(15) NULL,
  `birth_date` DATE NULL,
  `gender` ENUM('male','female') NULL,
  `emergency_name` VARCHAR(150) NULL,
  `emergency_phone` VARCHAR(15) NULL,
  `photo` VARCHAR(80) NULL,
  `notes` TEXT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_athletes_ncode` (`national_code`),
  KEY `ix_athletes_name` (`last_name`, `first_name`),
  KEY `ix_athletes_mobile` (`mobile`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}athlete_sports` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `athlete_id` INT UNSIGNED NOT NULL,
  `sport_id` INT UNSIGNED NOT NULL,
  `level` VARCHAR(80) NULL COMMENT 'level or belt',
  `started_on` DATE NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_as` (`athlete_id`, `sport_id`),
  KEY `ix_as_sport` (`sport_id`),
  CONSTRAINT `{p}fk_as_athlete` FOREIGN KEY (`athlete_id`) REFERENCES `{p}athletes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `{p}fk_as_sport` FOREIGN KEY (`sport_id`) REFERENCES `{p}sports` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}enrollments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `athlete_id` INT UNSIGNED NOT NULL,
  `class_id` INT UNSIGNED NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NULL,
  `status` ENUM('active','ended','cancelled') NOT NULL DEFAULT 'active',
  `discount_pct` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'tuition discount 0-100',
  `renewed_from` INT UNSIGNED NULL,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL,
  `updated_at` DATETIME NULL,
  PRIMARY KEY (`id`),
  KEY `ix_enr_class` (`class_id`, `status`),
  KEY `ix_enr_athlete` (`athlete_id`, `status`),
  CONSTRAINT `{p}fk_enr_athlete` FOREIGN KEY (`athlete_id`) REFERENCES `{p}athletes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `{p}fk_enr_class` FOREIGN KEY (`class_id`) REFERENCES `{p}classes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}attendance` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `class_id` INT UNSIGNED NOT NULL,
  `athlete_id` INT UNSIGNED NOT NULL,
  `session_date` DATE NOT NULL,
  `status` ENUM('present','late','absent','excused') NOT NULL,
  `recorded_by` INT UNSIGNED NULL,
  `recorded_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_att` (`class_id`, `athlete_id`, `session_date`),
  KEY `ix_att_athlete` (`athlete_id`, `session_date`),
  CONSTRAINT `{p}fk_att_class` FOREIGN KEY (`class_id`) REFERENCES `{p}classes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `{p}fk_att_athlete` FOREIGN KEY (`athlete_id`) REFERENCES `{p}athletes` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}assessments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `athlete_id` INT UNSIGNED NOT NULL,
  `sport_id` INT UNSIGNED NULL,
  `assessed_on` DATE NOT NULL,
  `weight` DECIMAL(5,1) NULL COMMENT 'kg',
  `metric_name` VARCHAR(80) NULL,
  `metric_value` DECIMAL(10,2) NULL,
  `score` TINYINT UNSIGNED NULL COMMENT '0-100',
  `notes` TEXT NULL,
  `recorded_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_asm_athlete` (`athlete_id`, `assessed_on`),
  CONSTRAINT `{p}fk_asm_athlete` FOREIGN KEY (`athlete_id`) REFERENCES `{p}athletes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `{p}fk_asm_sport` FOREIGN KEY (`sport_id`) REFERENCES `{p}sports` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- v4: membership plans & session packs (before charges: charges reference them) ----------

CREATE TABLE IF NOT EXISTS `{p}plans` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}memberships` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- v2: tuition & payments ----------
-- Amounts are whole Toman in signed INT (validated >= 0 in the app) so SUM/subtraction never
-- hits unsigned-overflow errors. Charges and payments are voided, never deleted.

CREATE TABLE IF NOT EXISTS `{p}charges` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `athlete_id` INT UNSIGNED NOT NULL,
  `enrollment_id` INT UNSIGNED NULL,
  `class_id` INT UNSIGNED NULL,
  `membership_id` INT UNSIGNED NULL,
  `kind` ENUM('tuition','manual','plan') NOT NULL DEFAULT 'manual',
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
  `void_reason` VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_charge_cycle` (`enrollment_id`, `period_start`),
  KEY `ix_ch_athlete` (`athlete_id`, `status`, `due_date`),
  KEY `ix_ch_class` (`class_id`),
  KEY `ix_ch_due` (`status`, `due_date`),
  KEY `ix_ch_membership` (`membership_id`),
  CONSTRAINT `{p}fk_ch_athlete` FOREIGN KEY (`athlete_id`) REFERENCES `{p}athletes` (`id`) ON DELETE CASCADE,
  CONSTRAINT `{p}fk_ch_enrollment` FOREIGN KEY (`enrollment_id`) REFERENCES `{p}enrollments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `{p}fk_ch_class` FOREIGN KEY (`class_id`) REFERENCES `{p}classes` (`id`) ON DELETE SET NULL,
  CONSTRAINT `{p}fk_ch_membership` FOREIGN KEY (`membership_id`) REFERENCES `{p}memberships` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `athlete_id` INT UNSIGNED NOT NULL,
  `amount` INT NOT NULL,
  `method` ENUM('cash','card','transfer','other','online') NOT NULL DEFAULT 'cash',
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}payment_allocations` (
  `payment_id` INT UNSIGNED NOT NULL,
  `charge_id` INT UNSIGNED NOT NULL,
  `amount` INT NOT NULL,
  PRIMARY KEY (`payment_id`, `charge_id`),
  KEY `ix_alloc_charge` (`charge_id`),
  CONSTRAINT `{p}fk_alloc_payment` FOREIGN KEY (`payment_id`) REFERENCES `{p}payments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `{p}fk_alloc_charge` FOREIGN KEY (`charge_id`) REFERENCES `{p}charges` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}activity_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NULL,
  `action` VARCHAR(40) NOT NULL,
  `summary` VARCHAR(255) NOT NULL,
  `route` VARCHAR(60) NULL,
  `ref_id` INT UNSIGNED NULL,
  `ip` VARCHAR(45) NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ix_act_created` (`created_at`),
  KEY `ix_act_user` (`user_id`, `created_at`),
  KEY `ix_act_action` (`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- v3: athlete portal, SMS, schedule exceptions ----------

CREATE TABLE IF NOT EXISTS `{p}athlete_accounts` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}sms_log` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}session_cancellations` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------- v4: kiosk check-ins, online payments, password reset, notifications ----------

CREATE TABLE IF NOT EXISTS `{p}checkins` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}gateway_transactions` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}password_resets` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `{p}notifications` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
