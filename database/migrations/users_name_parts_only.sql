-- Migration: store each fact once
--
-- 1. users.full_name dropped. The name is stored only as its parts
--    (first_name, middle_name, family_name, name_ext); the app builds the
--    full name when it needs it (includes/services/names.php).
-- 2. users.age dropped (and its CHECK). Age changes every year, so it is
--    worked out from birthdate; registration still refuses anyone under 18.
-- 3. Fields every registration fills are now required (NOT NULL): first and
--    family name, birthdate, username, the address parts, ZIP code and the
--    encrypted contact number. middle_name and name_ext stay optional.
-- 4. users.year_level only takes '1'-'4' (NULL for faculty/staff).
-- 5. order_items.subtotal dropped: it is always quantity x unit_price.
-- 6. security_flags.flag_date is now worked out from flagged_at (a generated
--    column), so the two can never disagree.
--
-- Needs a DDL-capable account, e.g. phpMyAdmin > gp_collective > Import.
-- Step 3 stops with an error if an existing user is missing one of those
-- fields; fix or remove that row first.
-- Safe to re-run: every step checks whether it is still needed.

-- ── 1. users.full_name ─────────────────────────────────────────────────────
SET @need := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'full_name');
SET @s := IF(@need, 'ALTER TABLE `users` DROP COLUMN `full_name`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ── 2. users.age (its CHECK goes first: MySQL will not drop a checked column)
SET @need := (SELECT COUNT(*) FROM information_schema.CHECK_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'chk_users_age_18_plus');
SET @s := IF(@need, 'ALTER TABLE `users` DROP CHECK `chk_users_age_18_plus`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @need := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'age');
SET @s := IF(@need, 'ALTER TABLE `users` DROP COLUMN `age`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ── 3 + 4. Required fields; year level 1-4 ─────────────────────────────────
UPDATE `users` SET `year_level` = NULL WHERE `year_level` = '';

ALTER TABLE `users`
    MODIFY `first_name`      varchar(50)    COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `family_name`     varchar(50)    COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `birthdate`       date           NOT NULL,
    MODIFY `username`        varchar(20)    COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `phone_encrypted` varbinary(255) NOT NULL,
    MODIFY `phone_iv`        varbinary(16)  NOT NULL,
    MODIFY `phone_tag`       varchar(64)    NOT NULL,
    MODIFY `phone_bindex`    varchar(64)    COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `purok`           varchar(50)    COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `barangay`        varchar(50)    COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `municipality`    varchar(50)    COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `province`        varchar(50)    COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `country`         varchar(50)    COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `zip_code`        char(4)        COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `year_level`      enum('1','2','3','4') COLLATE utf8mb4_unicode_ci DEFAULT NULL;

-- ── 5. order_items.subtotal ────────────────────────────────────────────────
SET @need := (SELECT COUNT(*) FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'order_items' AND COLUMN_NAME = 'subtotal');
SET @s := IF(@need, 'ALTER TABLE `order_items` DROP COLUMN `subtotal`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ── 6. security_flags.flag_date from flagged_at ────────────────────────────
-- (uk_sf_type_target_date keeps working: one flag per type, target and day)
SET @need := (SELECT COUNT(*) = 0 FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'security_flags'
                AND COLUMN_NAME = 'flag_date' AND EXTRA LIKE '%GENERATED%');
SET @s := IF(@need, 'ALTER TABLE `security_flags` MODIFY `flag_date` date GENERATED ALWAYS AS (CAST(`flagged_at` AS DATE)) STORED', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT INTO `schema_migrations` (`step_name`, `executed_at`, `status`)
SELECT 'users_name_parts_only', NOW(), 'COMPLETED'
WHERE NOT EXISTS (SELECT 1 FROM `schema_migrations` WHERE `step_name` = 'users_name_parts_only');
