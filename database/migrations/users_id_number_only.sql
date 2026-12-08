-- Migration: id_number is the only ID in users
--
-- users had three ID columns: id (auto number), id_number (the school ID,
-- primary key) and student_id (a copy of id_number). Now only id_number is
-- kept, and every table that pointed at users.id points at users.id_number:
--
--   1. Drop the foreign keys to users.id.
--   2. Change each user_id column to VARCHAR(15) and replace the old number
--      with the user's school ID.
--   3. Log columns that can hold a user (login_attempts.actor_id,
--      security_events.actor_id, admin_activity_log.target_id) become
--      VARCHAR(20); user rows get the school ID, other rows keep their id.
--   4. Drop users.id and users.student_id.
--   5. Re-create the foreign keys against users.id_number.
--
-- Needs a DDL-capable account (the app account is DML only), e.g. run it
-- from phpMyAdmin > gp_collective > Import. Safe to re-run: nothing runs once
-- users.id is gone.

SET @go := (SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'id');

-- 1. Drop the foreign keys to users.id
SET @s := IF(@go > 0, 'ALTER TABLE `cart_items` DROP FOREIGN KEY `fk_cart_user`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `legacy_id_mappings` DROP FOREIGN KEY `fk_legacy_user_audit`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `orders` DROP FOREIGN KEY `fk_orders_user`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `otps` DROP FOREIGN KEY `fk_otps_user`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `password_history` DROP FOREIGN KEY `fk_pwh_user`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `reviews` DROP FOREIGN KEY `fk_reviews_user`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `user_security_answers` DROP FOREIGN KEY `fk_usa_user`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 2. user_id columns hold the school ID
SET @s := IF(@go > 0, 'ALTER TABLE `cart_items` MODIFY `user_id` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'UPDATE `cart_items` x JOIN `users` u ON x.`user_id` = u.`id` SET x.`user_id` = u.`id_number`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `legacy_id_mappings` MODIFY `user_id` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'UPDATE `legacy_id_mappings` x JOIN `users` u ON x.`user_id` = u.`id` SET x.`user_id` = u.`id_number`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `orders` MODIFY `user_id` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'UPDATE `orders` x JOIN `users` u ON x.`user_id` = u.`id` SET x.`user_id` = u.`id_number`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `otps` MODIFY `user_id` varchar(15) COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'UPDATE `otps` x JOIN `users` u ON x.`user_id` = u.`id` SET x.`user_id` = u.`id_number`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `password_history` MODIFY `user_id` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'UPDATE `password_history` x JOIN `users` u ON x.`user_id` = u.`id` SET x.`user_id` = u.`id_number`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `reviews` MODIFY `user_id` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'UPDATE `reviews` x JOIN `users` u ON x.`user_id` = u.`id` SET x.`user_id` = u.`id_number`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `user_security_answers` MODIFY `user_id` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'UPDATE `user_security_answers` x JOIN `users` u ON x.`user_id` = u.`id` SET x.`user_id` = u.`id_number`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3. Log columns
SET @s := IF(@go > 0, 'ALTER TABLE `login_attempts` MODIFY `actor_id` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'UPDATE `login_attempts` x JOIN `users` u ON x.`actor_id` = u.`id` SET x.`actor_id` = u.`id_number` WHERE x.`actor_type` = ''user''', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `security_events` MODIFY `actor_id` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'UPDATE `security_events` x JOIN `users` u ON x.`actor_id` = u.`id` SET x.`actor_id` = u.`id_number` WHERE x.`actor_type` = ''user''', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `admin_activity_log` MODIFY `target_id` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'UPDATE `admin_activity_log` x JOIN `users` u ON x.`target_id` = u.`id` SET x.`target_id` = u.`id_number` WHERE x.`target_type` = ''user''', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 4. Drop users.id and users.student_id
SET @s := IF(@go > 0, 'ALTER TABLE `users` DROP INDEX `uq_users_internal_id`, DROP COLUMN `id`, DROP INDEX `student_id`, DROP COLUMN `student_id`', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 5. Foreign keys to users.id_number
SET @s := IF(@go > 0, 'ALTER TABLE `cart_items` ADD CONSTRAINT `fk_cart_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id_number`) ON DELETE CASCADE', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `legacy_id_mappings` ADD CONSTRAINT `fk_legacy_user_audit` FOREIGN KEY (`user_id`) REFERENCES `users` (`id_number`) ON UPDATE CASCADE', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `orders` ADD CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id_number`) ON UPDATE CASCADE', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `otps` ADD CONSTRAINT `fk_otps_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id_number`) ON DELETE CASCADE ON UPDATE CASCADE', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `password_history` ADD CONSTRAINT `fk_pwh_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id_number`) ON DELETE CASCADE ON UPDATE CASCADE', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `reviews` ADD CONSTRAINT `fk_reviews_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id_number`) ON DELETE CASCADE', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @s := IF(@go > 0, 'ALTER TABLE `user_security_answers` ADD CONSTRAINT `fk_usa_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id_number`) ON DELETE CASCADE ON UPDATE CASCADE', 'DO 0');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

INSERT INTO `schema_migrations` (`step_name`, `executed_at`, `status`)
SELECT 'users_id_number_only', NOW(), 'COMPLETED'
WHERE NOT EXISTS (SELECT 1 FROM `schema_migrations` WHERE `step_name` = 'users_id_number_only');
