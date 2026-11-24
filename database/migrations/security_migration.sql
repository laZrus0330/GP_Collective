-- ============================================================================
-- security_migration.sql — GP Collective Security & Monitoring Upgrade
-- Designed for Caraga State University (Main & Cabadbaran Campuses)
-- Safe to run multiple times (idempotent via IF NOT EXISTS / ON DUPLICATE KEY)
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;
USE `gp_collective`;

-- ----------------------------------------------------------------------------
-- 1. USERS TABLE ENHANCEMENTS
--    - Extend status ENUM to include 'pending' (for registration OTP verification)
--    - Add Data Privacy Act (DPA 2012) consent tracking
--    - Add last_login timestamp
-- ----------------------------------------------------------------------------
ALTER TABLE `users`
  MODIFY COLUMN `status` ENUM('active', 'suspended', 'pending') NOT NULL DEFAULT 'pending'
    COMMENT 'Account status: pending = unverified OTP, active = verified, suspended = admin locked';

ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `privacy_consent_at` TIMESTAMP NULL DEFAULT NULL
    COMMENT 'Timestamp when user agreed to Data Privacy Act of 2012'
  AFTER `status`;

ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `privacy_consent_ip` VARCHAR(45) NULL DEFAULT NULL
    COMMENT 'Client IP address during privacy consent acceptance'
  AFTER `privacy_consent_at`;

ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `privacy_consent_version` VARCHAR(20) NULL DEFAULT NULL
    COMMENT 'Policy version accepted e.g. v1.0-2026'
  AFTER `privacy_consent_ip`;

ALTER TABLE `users`
  ADD COLUMN IF NOT EXISTS `last_login` TIMESTAMP NULL DEFAULT NULL
    COMMENT 'Timestamp of most recent successful login'
  AFTER `privacy_consent_version`;

ALTER TABLE `users`
  ADD INDEX IF NOT EXISTS `idx_users_status` (`status`);

-- ----------------------------------------------------------------------------
-- 2. OTPS TABLE (One-Time Passwords for Registration, Login, & Password Resets)
--    - Single-use, 6-digit numeric codes stored as bcrypt hashes
--    - Expires in 10 minutes by default
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `otps` (
  `id`            INT AUTO_INCREMENT PRIMARY KEY,
  `user_id`       INT NULL DEFAULT NULL            COMMENT 'Refers to users.id (NULL for pending registration)',
  `admin_id`      INT NULL DEFAULT NULL            COMMENT 'Refers to admins.id',
  `email`         VARCHAR(100) NOT NULL            COMMENT 'Destination email address',
  `purpose`       ENUM('registration', 'login', 'password_reset', 'admin_login') NOT NULL,
  `code_hash`     VARCHAR(255) NOT NULL            COMMENT 'Bcrypt hash of the 6-digit OTP',
  `expires_at`    TIMESTAMP NOT NULL               COMMENT 'OTP expiration timestamp (usually now + 10m)',
  `used_at`       TIMESTAMP NULL DEFAULT NULL      COMMENT 'Timestamp when successfully consumed',
  `attempt_count` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Number of failed verification attempts',
  `created_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_otps_user`
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_otps_admin`
    FOREIGN KEY (`admin_id`) REFERENCES `admins`(`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  INDEX `idx_otp_lookup`  (`email`, `purpose`),
  INDEX `idx_otp_expires` (`expires_at`),
  INDEX `idx_otp_used`    (`used_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Cryptographically hashed single-use OTP codes';

-- ----------------------------------------------------------------------------
-- 3. LOGIN_ATTEMPTS TABLE (Brute-Force & Rate Limiting Audit Trail)
--    - Logs all student, faculty, and administrator login attempts
--    - Indexed for fast windowed counting and IP throttling
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id`                   INT AUTO_INCREMENT PRIMARY KEY,
  `actor_type`           ENUM('user', 'admin') NOT NULL COMMENT 'Whether attempt was storefront user or admin portal',
  `identifier_attempted` VARCHAR(100) NOT NULL         COMMENT 'Email, Student ID, or Admin Username attempted',
  `actor_id`             INT NULL DEFAULT NULL         COMMENT 'Resolved user_id or admin_id if account exists',
  `ip_address`           VARCHAR(45) NOT NULL          COMMENT 'Client IP address (IPv4 or IPv6)',
  `user_agent`           VARCHAR(255) DEFAULT NULL     COMMENT 'Browser user agent string',
  `success`              TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = successful authentication, 0 = failed',
  `attempted_at`         TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_attempts_actor_ident` (`actor_type`, `identifier_attempted`, `attempted_at`),
  INDEX `idx_attempts_actor_ip`    (`actor_type`, `ip_address`, `attempted_at`),
  INDEX `idx_attempts_created`     (`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Audit log of authentication attempts for brute-force defense';

-- ----------------------------------------------------------------------------
-- 4. SECURITY_SETTINGS TABLE (Admin-Configurable Dynamic Security Controls)
--    - Key-value store editable by Super Admins via the admin portal
--    - Changes take effect on the very next request without restarting server
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `security_settings` (
  `settings_key`   VARCHAR(50) PRIMARY KEY,
  `settings_value` VARCHAR(255) NOT NULL,
  `updated_at`     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `updated_by`     INT NULL DEFAULT NULL COMMENT 'Refers to admins.id who last changed the setting',
  CONSTRAINT `fk_sec_settings_admin`
    FOREIGN KEY (`updated_by`) REFERENCES `admins`(`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Dynamic runtime security thresholds and session configuration';

-- Seed Default Security Settings (Idempotent)
INSERT INTO `security_settings` (`settings_key`, `settings_value`) VALUES
  ('lockout_enabled_users',       '1'),
  ('lockout_max_attempts_users',   '5'),
  ('lockout_window_users',         '15'),
  ('lockout_duration_users',       '15'),
  ('captcha_threshold_users',      '2'),
  ('ip_throttle_limit_users',      '15'),
  ('lockout_enabled_admins',      '1'),
  ('lockout_max_attempts_admins',  '4'),
  ('lockout_window_admins',        '15'),
  ('lockout_duration_admins',      '30'),
  ('captcha_threshold_admins',     '2'),
  ('session_timeout_users',        '30'),
  ('session_timeout_admins',       '15'),
  ('session_generation',           '1')
ON DUPLICATE KEY UPDATE `settings_value` = `settings_value`;

-- ----------------------------------------------------------------------------
-- 5. SECURITY_EVENTS TABLE (Security Incidents & Event Audit Log)
--    - Logs all logins, OTP events, lockouts, password resets, and critical alerts
--    - Consumed by admin/monitoring.php dashboard and scripts/monitor.php
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `security_events` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `event_type`  VARCHAR(60) NOT NULL COMMENT 'e.g. login_success, login_failed, account_locked, otp_issued, otp_verified',
  `actor_type`  ENUM('user', 'admin', 'system') NOT NULL DEFAULT 'system',
  `actor_id`    INT NULL DEFAULT NULL COMMENT 'user_id or admin_id',
  `email`       VARCHAR(100) DEFAULT NULL,
  `ip_address`  VARCHAR(45) DEFAULT NULL,
  `user_agent`  VARCHAR(255) DEFAULT NULL,
  `request_uri` VARCHAR(255) DEFAULT NULL,
  `details`     JSON DEFAULT NULL COMMENT 'Structured event context (old/new values, failure reason)',
  `severity`    ENUM('info', 'warning', 'critical') NOT NULL DEFAULT 'info',
  `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_sec_events_type`     (`event_type`),
  INDEX `idx_sec_events_actor`    (`actor_type`, `actor_id`),
  INDEX `idx_sec_events_severity` (`severity`),
  INDEX `idx_sec_events_created`  (`created_at`),
  INDEX `idx_sec_events_ip`       (`ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Centralized security event trail for real-time monitoring';

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- END OF SECURITY MIGRATION
-- ============================================================================

