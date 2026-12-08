-- Migration: drop users.key_version
--
-- key_version was meant to record which encryption key protected each
-- contact number, for a future key change. The app has one key and never
-- reads or writes this column (every row holds the default, 1), and the
-- handbook does not ask for it, so it is removed.
-- The contact number keeps its three parts: phone_encrypted, phone_iv and
-- phone_tag (all needed to decrypt it).
--
-- Needs a DDL-capable account, e.g. phpMyAdmin > gp_collective > Import.
-- Safe to re-run.

SET @need := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'key_version');
SET @s := IF(@need, 'ALTER TABLE `users` DROP COLUMN `key_version`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT INTO `schema_migrations` (`step_name`, `executed_at`, `status`)
SELECT 'users_drop_key_version', NOW(), 'COMPLETED'
WHERE NOT EXISTS (SELECT 1 FROM `schema_migrations` WHERE `step_name` = 'users_drop_key_version');
