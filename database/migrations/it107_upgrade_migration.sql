-- ============================================================================
-- IT 107 Upgrade Migration — Dual-Key Implementation & New Tables
-- database/migrations/it107_upgrade_migration.sql
--
-- Run via: scripts/migrate.php (checkpointed, idempotent, advisory-locked)
-- MUST be run on gp_collective_staging first, then gp_collective.
-- Uses gp_migrator account (DDL + DML privileges).
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;
SET sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

-- ── STEP 1: Migration Checkpoint Table ───────────────────────────────────────
CREATE TABLE IF NOT EXISTS `schema_migrations` (
    `step_name`    VARCHAR(100) PRIMARY KEY,
    `executed_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `status`       ENUM('COMPLETED','FAILED') NOT NULL DEFAULT 'COMPLETED',
    `error_message` TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── STEP 2: Add id_number column ─────────────────────────────────────────────
-- Precondition: id_number column does not exist
-- Uses ADD COLUMN IF NOT EXISTS (MariaDB 10.0.2+)
ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `id_number` VARCHAR(15) NULL AFTER `id`;

-- ── STEP 3: Populate id_number from conforming student_id ────────────────────
UPDATE `users` SET `id_number` = `student_id`
 WHERE `student_id` REGEXP '^([0-9]{3}-[0-9]{5}|[0-9]{4}-[0-9]{4})$'
   AND `id_number` IS NULL;

-- ── STEP 4: Enforce NOT NULL on id_number ────────────────────────────────────
ALTER TABLE `users` MODIFY COLUMN `id_number` VARCHAR(15) NOT NULL;

-- ── STEP 5: Ensure users.id has an explicit UNIQUE key ───────────────────────
ALTER TABLE `users` ADD UNIQUE KEY IF NOT EXISTS `uq_users_internal_id` (`id`);

-- ── STEP 6: Detach child FKs by exact constraint names ───────────────────────
ALTER TABLE `cart_items` DROP FOREIGN KEY IF EXISTS `fk_cart_user`;
ALTER TABLE `orders`     DROP FOREIGN KEY IF EXISTS `fk_orders_user`;
ALTER TABLE `reviews`    DROP FOREIGN KEY IF EXISTS `fk_reviews_user`;
ALTER TABLE `otps`       DROP FOREIGN KEY IF EXISTS `fk_otps_user`;

-- ── STEP 7: Promote id_number to PRIMARY KEY ─────────────────────────────────
ALTER TABLE `users` DROP PRIMARY KEY, ADD PRIMARY KEY (`id_number`);

-- ── STEP 8: Re-attach FKs targeting users(id) with EXACT original rules ──────
ALTER TABLE `cart_items`
  ADD CONSTRAINT `fk_cart_user`
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
  ON UPDATE RESTRICT ON DELETE CASCADE;

-- CRITICAL: orders preserves ON DELETE RESTRICT to protect historical records
ALTER TABLE `orders`
  ADD CONSTRAINT `fk_orders_user`
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
  ON UPDATE CASCADE ON DELETE RESTRICT;

ALTER TABLE `reviews`
  ADD CONSTRAINT `fk_reviews_user`
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
  ON UPDATE RESTRICT ON DELETE CASCADE;

ALTER TABLE `otps`
  ADD CONSTRAINT `fk_otps_user`
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
  ON UPDATE CASCADE ON DELETE CASCADE;

-- ── STEP 9: Add generated compatibility alias for student_id ─────────────────
-- student_id always mirrors id_number; dropped after all code migrates to id_number
-- NOTE: MariaDB does not support IF NOT EXISTS for MODIFY/CHANGE with generated cols.
-- The runner will check existence before executing this step.

-- ── STEP 10: New encryption columns on users ─────────────────────────────────
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `phone_encrypted`   VARBINARY(255)  NULL AFTER `phone_number`,
  ADD COLUMN IF NOT EXISTS `phone_iv`          VARBINARY(16)   NULL AFTER `phone_encrypted`,
  ADD COLUMN IF NOT EXISTS `phone_tag`         VARCHAR(64)     NULL AFTER `phone_iv`,
  ADD COLUMN IF NOT EXISTS `phone_bindex`      VARCHAR(64)     NULL AFTER `phone_tag`,
  ADD COLUMN IF NOT EXISTS `address_encrypted` BLOB            NULL AFTER `phone_bindex`,
  ADD COLUMN IF NOT EXISTS `address_iv`        VARBINARY(16)   NULL AFTER `address_encrypted`,
  ADD COLUMN IF NOT EXISTS `address_tag`       VARBINARY(16)   NULL AFTER `address_iv`,
  ADD COLUMN IF NOT EXISTS `key_version`       TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER `address_tag`;

ALTER TABLE `users`
  ADD INDEX IF NOT EXISTS `idx_users_phone_bindex` (`phone_bindex`);

-- ── STEP 11: Split name columns ──────────────────────────────────────────────
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `first_name`   VARCHAR(100) NULL AFTER `full_name`,
  ADD COLUMN IF NOT EXISTS `middle_name`  VARCHAR(100) NULL AFTER `first_name`,
  ADD COLUMN IF NOT EXISTS `family_name`  VARCHAR(100) NULL AFTER `middle_name`,
  ADD COLUMN IF NOT EXISTS `name_ext`     VARCHAR(10)  NULL AFTER `family_name`,
  ADD COLUMN IF NOT EXISTS `birthdate`    DATE         NULL AFTER `name_ext`,
  ADD COLUMN IF NOT EXISTS `age`          TINYINT UNSIGNED NULL AFTER `birthdate`;

-- ── STEP 12: DPA consent & identity columns ──────────────────────────────────
ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `username`              VARCHAR(25)  NULL AFTER `email`,
  ADD COLUMN IF NOT EXISTS `dpa_consent`           TINYINT(1)   NOT NULL DEFAULT 0 AFTER `age`,
  ADD COLUMN IF NOT EXISTS `dpa_consent_timestamp` DATETIME     NULL AFTER `dpa_consent`,
  ADD COLUMN IF NOT EXISTS `dpa_consent_ip`        VARCHAR(45)  NULL AFTER `dpa_consent_timestamp`;

ALTER TABLE `users`
  ADD UNIQUE KEY IF NOT EXISTS `uq_users_username` (`username`);

-- ── STEP 13: Password history table ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `password_history` (
    `id`          INT AUTO_INCREMENT PRIMARY KEY,
    `user_id`     INT NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `changed_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_pwh_user` (`user_id`),
    CONSTRAINT `fk_pwh_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── STEP 14: User security answers table ─────────────────────────────────────
CREATE TABLE IF NOT EXISTS `user_security_answers` (
    `id`              INT AUTO_INCREMENT PRIMARY KEY,
    `user_id`         INT NOT NULL,
    `question_index`  TINYINT UNSIGNED NOT NULL COMMENT 'Index into canonical 8-question bank (1-8)',
    `answer_hash`     VARCHAR(255) NOT NULL COMMENT 'bcrypt of normalized lowercase answer',
    `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_user_question` (`user_id`, `question_index`),
    CONSTRAINT `fk_usa_user`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── STEP 15: IP blocks table ─────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `ip_blocks` (
    `id`          INT AUTO_INCREMENT PRIMARY KEY,
    `ip_address`  VARCHAR(45) NOT NULL,
    `blocked_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `expires_at`  DATETIME NOT NULL,
    `reason`      VARCHAR(255) NULL,
    INDEX `idx_ip_blocks_ip` (`ip_address`),
    INDEX `idx_ip_blocks_exp` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── STEP 16: Legacy ID mapping table (non-deleting audit) ────────────────────
CREATE TABLE IF NOT EXISTS `legacy_id_mappings` (
    `id`                  INT AUTO_INCREMENT PRIMARY KEY,
    `user_id`             INT NOT NULL,
    `original_id_string`  VARCHAR(50) NOT NULL,
    `approved_id_number`  VARCHAR(15) NOT NULL,
    `approved_by_name`    VARCHAR(100) NOT NULL,
    `approved_by_role`    VARCHAR(50) NOT NULL,
    `approval_notes`      TEXT NOT NULL,
    `approved_at`         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_legacy_user_id` (`user_id`),
    UNIQUE KEY `uq_approved_id_number` (`approved_id_number`),
    CONSTRAINT `fk_legacy_user_audit`
        FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── STEP 17: Security flags table (CLI monitor output) ───────────────────────
CREATE TABLE IF NOT EXISTS `security_flags` (
    `id`           INT AUTO_INCREMENT PRIMARY KEY,
    `flag_type`    VARCHAR(60) NOT NULL COMMENT 'e.g. IP_THRESHOLD, TARGETED_ACCOUNT, OTP_GUESSING, OFF_HOURS',
    `target`       VARCHAR(100) NULL COMMENT 'IP or username being flagged',
    `detail`       TEXT NULL,
    `flagged_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `reviewed`     TINYINT(1) NOT NULL DEFAULT 0,
    INDEX `idx_sf_type` (`flag_type`),
    INDEX `idx_sf_flagged` (`flagged_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── STEP 18: Restore FK checks ───────────────────────────────────────────────
SET FOREIGN_KEY_CHECKS = 1;

INSERT IGNORE INTO `schema_migrations` (`step_name`, `status`) VALUES ('it107_upgrade_migration_v1', 'COMPLETED');

