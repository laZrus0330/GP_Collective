-- Migration: remove the remaining column and table comments
--
-- users_drop_column_comments.sql cleared the users table; this does the same
-- for every other table. Each column keeps its type, default and NULL rule;
-- only the comment is removed.
--
-- Needs a DDL-capable account (the app account is DML only), e.g. run it
-- from phpMyAdmin > gp_collective > Import. Safe to re-run.

ALTER TABLE `admin_activity_log`
    MODIFY `admin_id` int NOT NULL,
    MODIFY `action` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `target_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    MODIFY `target_id` int DEFAULT NULL,
    MODIFY `detail` text COLLATE utf8mb4_unicode_ci,
    MODIFY `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    COMMENT = '';

ALTER TABLE `admin_invitations`
    MODIFY `token` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `invited_email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    MODIFY `created_by` int NOT NULL,
    MODIFY `used_by` int DEFAULT NULL,
    COMMENT = '';

ALTER TABLE `admins`
    MODIFY `admin_id` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `email` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `campus` enum('Main','Cabadbaran') COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `is_active` tinyint(1) NOT NULL DEFAULT '1',
    MODIFY `last_login` timestamp NULL DEFAULT NULL;

ALTER TABLE `cart_items`
    MODIFY `user_id` int NOT NULL;

ALTER TABLE `categories`
    MODIFY `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE `login_attempts`
    MODIFY `actor_type` enum('user','admin') COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `identifier_attempted` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `actor_id` int DEFAULT NULL,
    MODIFY `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `user_agent` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    MODIFY `success` tinyint(1) NOT NULL DEFAULT '0',
    COMMENT = '';

ALTER TABLE `order_items`
    MODIFY `unit_price` decimal(10,2) NOT NULL;

ALTER TABLE `orders`
    MODIFY `order_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `user_id` int NOT NULL;

ALTER TABLE `otps`
    MODIFY `user_id` int DEFAULT NULL,
    MODIFY `admin_id` int DEFAULT NULL,
    MODIFY `email` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `code_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `expires_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    MODIFY `used_at` timestamp NULL DEFAULT NULL,
    MODIFY `attempt_count` tinyint unsigned NOT NULL DEFAULT '0',
    COMMENT = '';

ALTER TABLE `products`
    MODIFY `campus` enum('Main','Cabadbaran','Both') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Both',
    MODIFY `image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    MODIFY `is_active` tinyint(1) NOT NULL DEFAULT '1',
    MODIFY `is_archived` tinyint(1) NOT NULL DEFAULT '0',
    MODIFY `created_by` int DEFAULT NULL,
    MODIFY `low_stock_threshold` int NOT NULL DEFAULT '10';

ALTER TABLE `reviews`
    MODIFY `user_id` int NOT NULL,
    MODIFY `is_hidden` tinyint(1) NOT NULL DEFAULT '0';

ALTER TABLE `security_events`
    MODIFY `event_type` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `actor_id` int DEFAULT NULL,
    MODIFY `details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin,
    COMMENT = '';

ALTER TABLE `security_flags`
    MODIFY `flag_type` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL,
    MODIFY `target` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    MODIFY `severity` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
    MODIFY `flag_date` date DEFAULT NULL;

ALTER TABLE `security_settings`
    MODIFY `updated_by` int DEFAULT NULL,
    COMMENT = '';

ALTER TABLE `user_security_answers`
    MODIFY `question_index` tinyint unsigned NOT NULL,
    MODIFY `answer_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL;

INSERT INTO `schema_migrations` (`step_name`, `executed_at`, `status`)
SELECT 'drop_column_comments', NOW(), 'COMPLETED'
WHERE NOT EXISTS (SELECT 1 FROM `schema_migrations` WHERE `step_name` = 'drop_column_comments');
