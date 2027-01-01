<?php
declare(strict_types=1);

/**
 * v5 -> v6: staff mobile number (mobile is required for admins, coaches and athletes from 4.1).
 * - users.mobile: nullable so existing accounts keep working; staff without one are sent to their
 *   account page after sign-in until they add it (index.php).
 * - Coach login accounts take the coach profile's mobile when it already has a valid one.
 * Idempotent like 002-005; database/schema.sql must produce the same result.
 */
return static function (Migrator $m): void {
    if (!$m->hasColumn('users', 'mobile')) {
        $m->exec("ALTER TABLE `{p}users` ADD COLUMN `mobile` VARCHAR(15) NULL AFTER `full_name`");
    }
    $m->exec("UPDATE `{p}users` u JOIN `{p}coaches` c ON c.id = u.coach_id
              SET u.mobile = c.mobile
              WHERE u.mobile IS NULL AND c.mobile REGEXP '^09[0-9]{9}$'");
};
