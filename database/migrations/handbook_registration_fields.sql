-- ============================================================================
-- Migration: handbook_registration_fields.sql
-- GP Collective — IT 107 Handbook registration surface (handbook §4)
-- ─────────────────────────────────────────────────────────────────────────────
-- Purpose: Wire the users table to the handbook's registration form:
--   §4.5    Four name parts (first/middle/family/extension) + birthdate/age
--   §4.7    Address — six fields (purok/street, barangay, municipality,
--           province, country, ZIP code)
--   §4.9    Username (handbook: 6–20 chars) — column already exists and is
--           UNIQUE but NULL; here it is set to varchar(20).
--           NOTE: login already queries `WHERE username = ? OR email = ?`.
--   §4.9.5  System fields: Course (exists), Department (exists), Year Level
--           (new dropdown) — Contact Number is stored encrypted at rest in the
--           existing phone_encrypted/phone_iv/phone_tag/phone_bindex columns
--           via includes/services/crypto.php.
--
-- The encrypted contact-number columns already exist; this migration adds the
-- plaintext-backed registration columns used by §4.1–4.7.
--
-- Scope: Schema additions only. No data rows are modified or deleted.
-- Idempotency note: re-running the file after success is a harmless no-op:
-- each ALTER is guarded with column_exists() and re-applies identical
-- definitions otherwise.
-- ============================================================================

DELIMITER $$
DROP PROCEDURE IF EXISTS usp_gpc_add_col_if_missing$$
CREATE PROCEDURE usp_gpc_add_col_if_missing(
    IN p_table  VARCHAR(64),
    IN p_col    VARCHAR(64),
    IN p_def    VARCHAR(512)
)
BEGIN
    IF (SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = 'gp_collective'
           AND TABLE_NAME   = p_table
           AND COLUMN_NAME  = p_col) = 0 THEN
        SET @sql = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_col, '` ', p_def);
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$
DELIMITER ;

CALL usp_gpc_add_col_if_missing('users', 'first_name',        'VARCHAR(50) NULL AFTER full_name');
CALL usp_gpc_add_col_if_missing('users', 'middle_name',       'VARCHAR(50) NULL');
CALL usp_gpc_add_col_if_missing('users', 'family_name',       'VARCHAR(50) NULL');
CALL usp_gpc_add_col_if_missing('users', 'name_ext',          'VARCHAR(10) NULL');
CALL usp_gpc_add_col_if_missing('users', 'birthdate',         'DATE NULL');
CALL usp_gpc_add_col_if_missing('users', 'age',               'TINYINT UNSIGNED NULL');
CALL usp_gpc_add_col_if_missing('users', 'purok',             'VARCHAR(50) NULL');
CALL usp_gpc_add_col_if_missing('users', 'barangay',          'VARCHAR(50) NULL');
CALL usp_gpc_add_col_if_missing('users', 'municipality',      'VARCHAR(50) NULL');
CALL usp_gpc_add_col_if_missing('users', 'province',          'VARCHAR(50) NULL');
CALL usp_gpc_add_col_if_missing('users', 'country',           'VARCHAR(50) NULL');
CALL usp_gpc_add_col_if_missing('users', 'zip_code',          'VARCHAR(10) NULL');
CALL usp_gpc_add_col_if_missing('users', 'year_level',        'VARCHAR(5) NULL');

-- Username width to the handbook maximum (6–20) — column is already UNIQUE
ALTER TABLE `users`
  MODIFY COLUMN `username` VARCHAR(20) NULL
  COMMENT 'Handbook username (unique, 6–20 chars); currently NULL for legacy rows'
;

DROP PROCEDURE usp_gpc_add_col_if_missing;

-- ── Verification ────────────────────────────────────────────────────────────
-- SELECT column_name, column_type, is_nullable
--   FROM information_schema.COLUMNS
--  WHERE table_schema = 'gp_collective' AND table_name = 'users'
--    AND column_name IN ('first_name','middle_name','family_name','name_ext',
--                        'birthdate','age','purok','barangay','municipality',
--                        'province','country','zip_code','year_level','username')
-- ORDER BY ordinal_position;
