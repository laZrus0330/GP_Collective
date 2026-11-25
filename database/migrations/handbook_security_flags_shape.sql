-- ============================================================================
-- Migration: handbook_security_flags_shape.sql
-- GP Collective — align security_flags with the IT 107 Handbook (§13.2 #4, §14)
--
-- Existing schema: id, flag_type, target, detail, flagged_at, reviewed
-- Handbook needs: dedupe per (pattern, target, day) + a severity + created_at.
-- We add: severity, flag_date (unique with flag_type, target), and set
-- flag_date back-filled from flagged_at.
-- ============================================================================

ALTER TABLE `security_flags`
  ADD COLUMN `severity`   varchar(10) NULL DEFAULT NULL COMMENT 'HIGH/MED/LOW',
  ADD COLUMN `flag_date`  date NULL COMMENT 'Day of the flag (dedupe key)'
;

UPDATE `security_flags`
   SET `severity` = COALESCE(`severity`, 'MED'),
       `flag_date` = DATE(`flagged_at`)
 WHERE `flag_date` IS NULL;

-- "No duplicate for the same pattern and target on the same day" — unique index.
-- (NULLs in the index are allowed and treated as distinct by MySQL, so legacy
-- rows without flag_date are unaffected.)
CREATE UNIQUE INDEX `uk_sf_type_target_date` ON `security_flags` (`flag_type`, `target`, `flag_date`);

-- Re-usable dedupe view of today's flags.
ALTER TABLE `security_flags`
  ADD COLUMN `created_at` datetime NULL DEFAULT NULL
;

UPDATE `security_flags`
   SET `created_at` = `flagged_at`
 WHERE `created_at` IS NULL;

-- Verify
-- SELECT id, flag_type, target, severity, flag_date, created_at FROM security_flags ORDER BY id DESC;
