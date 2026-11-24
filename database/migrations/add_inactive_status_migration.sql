-- ============================================================================
-- Migration: add_inactive_status_migration.sql
-- GP Collective — expand users.status ENUM to include 'inactive'
-- ─────────────────────────────────────────────────────────────────────────────
-- Purpose: scripts/monitor.php Task 4 (auto-expire stale pending registrations
-- after 7 days) assigns status 'inactive'. Legacy schema only allowed
-- ('active','suspended','pending'), which triggers:
--   ERROR 1265 (01000): Data truncated for column 'status'
-- in strict SQL modes, aborting the monitor run before Task 5 executes.
--
-- Scope: Column definition change ONLY. No data rows are modified — existing
-- values ('active','suspended','pending') remain valid members of the new ENUM,
-- and the existing default 'pending' is preserved. Backed-up on
-- 2026-11-07 (see docs/STRUCTURE.md conventions for private code paths).
--
-- Idempotency note: MySQL/MariaDB cannot conditionally MODIFY a column ENUM.
-- Re-running after success yields the same schema and is a harmless no-op
-- redefinition.
-- ============================================================================

ALTER TABLE `users`
  MODIFY COLUMN `status`
    ENUM('active', 'suspended', 'pending', 'inactive') NOT NULL DEFAULT 'pending'
    COMMENT 'Account status: pending = unverified OTP, active = verified, suspended = admin locked, inactive = unverified expired';

-- ── Verification (run manually or via the PDO verify script): ──────────────
-- SELECT COLUMN_TYPE, COLUMN_DEFAULT, IS_NULLABLE
--   FROM information_schema.COLUMNS
--  WHERE TABLE_SCHEMA = 'gp_collective'
--    AND TABLE_NAME   = 'users'
--    AND COLUMN_NAME  = 'status';
-- Expected: enum('active','suspended','pending','inactive'), 'pending', 'NO'
