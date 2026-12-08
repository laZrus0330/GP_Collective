-- Migration: database polish (handbook alignment)
--
-- A. Bugs
--    1. otps.expires_at no longer resets to "now" whenever the row changes
--       (a wrong OTP guess used to expire the code at once; handbook §6).
--    2. Same for admin_invitations.expires_at.
--    3. users.full_name widened to 160 (first + middle + family can be 152).
-- B. Column limits and CHECK rules that mirror the handbook (§4, §5, §6)
--    first/middle/family name 50; ZIP exactly 4 digits; question 1-8;
--    email stored in lowercase; age 18+; at most 3 OTP attempts.
-- C. Unused or duplicate parts removed
--    users.address_encrypted/_iv/_tag (never written), users.dpa_consent*
--    (copy of privacy_consent_*), 3 duplicate indexes, 9 unused settings,
--    security_flags.created_at (never written), legacy_id_mappings table.
-- D. Append-only logs (handbook §13.3): triggers refuse UPDATE and DELETE on
--    security_events, login_attempts and admin_activity_log.
--
-- Needs a DDL-capable account, e.g. phpMyAdmin > gp_collective > Import.
-- Safe to re-run: every step checks whether it is still needed.

-- ── A1/A2. Expiry columns keep their value ─────────────────────────────────
ALTER TABLE `otps`
    MODIFY `expires_at` timestamp NOT NULL;
ALTER TABLE `admin_invitations`
    MODIFY `expires_at` timestamp NOT NULL;

-- ── A3 + B. users column sizes ─────────────────────────────────────────────
ALTER TABLE `users`
    MODIFY `full_name`   varchar(160) COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `first_name`  varchar(50)  COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    MODIFY `middle_name` varchar(50)  COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    MODIFY `family_name` varchar(50)  COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    MODIFY `zip_code`    char(4)      COLLATE utf8mb4_unicode_ci DEFAULT NULL;

-- ── B. CHECK rules (added once each) ───────────────────────────────────────
SET @need := (SELECT COUNT(*) = 0 FROM information_schema.CHECK_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'chk_users_zip_4_digits');
SET @s := IF(@need, 'ALTER TABLE `users` ADD CONSTRAINT `chk_users_zip_4_digits` CHECK (`zip_code` IS NULL OR `zip_code` REGEXP ''^[0-9]{4}$'')', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @need := (SELECT COUNT(*) = 0 FROM information_schema.CHECK_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'chk_users_email_lowercase');
SET @s := IF(@need, 'ALTER TABLE `users` ADD CONSTRAINT `chk_users_email_lowercase` CHECK (CAST(`email` AS BINARY) = CAST(LOWER(`email`) AS BINARY))', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @need := (SELECT COUNT(*) = 0 FROM information_schema.CHECK_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'chk_users_age_18_plus');
SET @s := IF(@need, 'ALTER TABLE `users` ADD CONSTRAINT `chk_users_age_18_plus` CHECK (`age` IS NULL OR `age` >= 18)', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @need := (SELECT COUNT(*) = 0 FROM information_schema.CHECK_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'chk_usa_question_1_to_8');
SET @s := IF(@need, 'ALTER TABLE `user_security_answers` ADD CONSTRAINT `chk_usa_question_1_to_8` CHECK (`question_index` BETWEEN 1 AND 8)', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @need := (SELECT COUNT(*) = 0 FROM information_schema.CHECK_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'chk_otps_max_3_attempts');
SET @s := IF(@need, 'ALTER TABLE `otps` ADD CONSTRAINT `chk_otps_max_3_attempts` CHECK (`attempt_count` <= 3)', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ── C. Unused columns ──────────────────────────────────────────────────────
SET @need := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'address_encrypted');
SET @s := IF(@need, 'ALTER TABLE `users` DROP COLUMN `address_encrypted`, DROP COLUMN `address_iv`, DROP COLUMN `address_tag`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @need := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'dpa_consent');
SET @s := IF(@need, 'ALTER TABLE `users` DROP COLUMN `dpa_consent`, DROP COLUMN `dpa_consent_timestamp`, DROP COLUMN `dpa_consent_ip`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @need := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'security_flags' AND COLUMN_NAME = 'created_at');
SET @s := IF(@need, 'ALTER TABLE `security_flags` DROP COLUMN `created_at`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ── C. Duplicate indexes (each repeats a UNIQUE index on the same column) ──
SET @need := (SELECT COUNT(*) FROM information_schema.STATISTICS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'idx_email');
SET @s := IF(@need, 'ALTER TABLE `users` DROP INDEX `idx_email`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @need := (SELECT COUNT(*) FROM information_schema.STATISTICS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admins' AND INDEX_NAME = 'idx_admin_username');
SET @s := IF(@need, 'ALTER TABLE `admins` DROP INDEX `idx_admin_username`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @need := (SELECT COUNT(*) FROM information_schema.STATISTICS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'admin_invitations' AND INDEX_NAME = 'idx_invite_token');
SET @s := IF(@need, 'ALTER TABLE `admin_invitations` DROP INDEX `idx_invite_token`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ── C. Unused settings (the lockout ladder is fixed: 3/6/9 -> 15/30/60 s) ──
DELETE FROM `security_settings`
WHERE `settings_key` IN (
    'lockout_duration_admins', 'lockout_duration_users',
    'lockout_enabled_admins', 'lockout_enabled_users',
    'lockout_max_attempts_admins', 'lockout_max_attempts_users',
    'lockout_window_admins', 'lockout_window_users',
    'ip_throttle_limit_users'
);

-- ── C. Old one-time table ──────────────────────────────────────────────────
DROP TABLE IF EXISTS `legacy_id_mappings`;

-- ── D. Append-only logs ────────────────────────────────────────────────────
DROP TRIGGER IF EXISTS `trg_security_events_no_update`;
CREATE TRIGGER `trg_security_events_no_update` BEFORE UPDATE ON `security_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'security_events is append-only: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_security_events_no_delete`;
CREATE TRIGGER `trg_security_events_no_delete` BEFORE DELETE ON `security_events` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'security_events is append-only: rows cannot be deleted';

DROP TRIGGER IF EXISTS `trg_login_attempts_no_update`;
CREATE TRIGGER `trg_login_attempts_no_update` BEFORE UPDATE ON `login_attempts` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'login_attempts is append-only: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_login_attempts_no_delete`;
CREATE TRIGGER `trg_login_attempts_no_delete` BEFORE DELETE ON `login_attempts` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'login_attempts is append-only: rows cannot be deleted';

DROP TRIGGER IF EXISTS `trg_admin_activity_log_no_update`;
CREATE TRIGGER `trg_admin_activity_log_no_update` BEFORE UPDATE ON `admin_activity_log` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'admin_activity_log is append-only: rows cannot be changed';
DROP TRIGGER IF EXISTS `trg_admin_activity_log_no_delete`;
CREATE TRIGGER `trg_admin_activity_log_no_delete` BEFORE DELETE ON `admin_activity_log` FOR EACH ROW
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'admin_activity_log is append-only: rows cannot be deleted';

INSERT INTO `schema_migrations` (`step_name`, `executed_at`, `status`)
SELECT 'database_polish', NOW(), 'COMPLETED'
WHERE NOT EXISTS (SELECT 1 FROM `schema_migrations` WHERE `step_name` = 'database_polish');
