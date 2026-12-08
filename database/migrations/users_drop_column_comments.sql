-- Migration: remove the column comments from users
--
-- The comments (examples and notes shown under the column names in
-- phpMyAdmin) were out of date, e.g. the email one still described the old
-- CSU-only email rule. Each column keeps its type, default and NULL rule;
-- only the comment is removed.
--
-- Needs a DDL-capable account (the app account is DML only), e.g. run it
-- from phpMyAdmin > gp_collective > Import. Safe to re-run.

ALTER TABLE `users`
    MODIFY `student_id` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `email` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `username` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    MODIFY `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `campus` enum('Main','Cabadbaran') COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `role` enum('student','faculty_staff') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'student',
    MODIFY `department` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    MODIFY `status` enum('active','suspended','pending','inactive') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
    MODIFY `privacy_consent_at` timestamp NULL DEFAULT NULL,
    MODIFY `privacy_consent_ip` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    MODIFY `privacy_consent_version` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    MODIFY `last_login` timestamp NULL DEFAULT NULL;

INSERT INTO `schema_migrations` (`step_name`, `executed_at`, `status`)
SELECT 'users_drop_column_comments', NOW(), 'COMPLETED'
WHERE NOT EXISTS (SELECT 1 FROM `schema_migrations` WHERE `step_name` = 'users_drop_column_comments');
