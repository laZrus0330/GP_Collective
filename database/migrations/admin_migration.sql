-- ============================================================================
-- admin_migration.sql — GP Collective Admin Dashboard Schema Migration
-- Safe to run multiple times (idempotent via IF NOT EXISTS / IF EXISTS checks)
-- Run this BEFORE building any admin dashboard pages.
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. products: add low_stock_threshold
--    Used for low-stock alerts on Overview and Products pages.
-- ----------------------------------------------------------------------------
ALTER TABLE `products`
  ADD COLUMN IF NOT EXISTS `low_stock_threshold` INT NOT NULL DEFAULT 10
    COMMENT 'Alert when stock_quantity falls at or below this value';

-- ----------------------------------------------------------------------------
-- 2. products: add is_archived (soft-delete)
--    Products referenced by order_items must never be hard-deleted.
--    Archive/restore replaces delete. ON DELETE RESTRICT on order_items
--    is the safety net; is_archived is the UX mechanism.
-- ----------------------------------------------------------------------------
ALTER TABLE `products`
  ADD COLUMN IF NOT EXISTS `is_archived` TINYINT(1) NOT NULL DEFAULT 0
    COMMENT '1 = archived (soft-deleted), 0 = active'
  AFTER `is_active`;

-- ----------------------------------------------------------------------------
-- 3. admins: add is_active
--    Allows deactivating an admin account without deleting it.
--    PHP enforces: the last active super_admin cannot be deactivated.
-- ----------------------------------------------------------------------------
ALTER TABLE `admins`
  ADD COLUMN IF NOT EXISTS `is_active` TINYINT(1) NOT NULL DEFAULT 1
    COMMENT '1 = active, 0 = deactivated'
  AFTER `role`;

-- ----------------------------------------------------------------------------
-- 4. admins: add last_login
--    Recorded on every successful admin login for auditing.
-- ----------------------------------------------------------------------------
ALTER TABLE `admins`
  ADD COLUMN IF NOT EXISTS `last_login` TIMESTAMP NULL DEFAULT NULL
    COMMENT 'Timestamp of the most recent successful login'
  AFTER `is_active`;

-- ----------------------------------------------------------------------------
-- 5. reviews: add is_hidden
--    Store managers can hide/unhide reviews. Super admins can delete.
--    Hidden reviews are not shown on the storefront.
-- ----------------------------------------------------------------------------
ALTER TABLE `reviews`
  ADD COLUMN IF NOT EXISTS `is_hidden` TINYINT(1) NOT NULL DEFAULT 0
    COMMENT '1 = hidden from storefront, 0 = visible'
  AFTER `comment`;

-- ----------------------------------------------------------------------------
-- 6. categories: add updated_at for consistency
-- ----------------------------------------------------------------------------
ALTER TABLE `categories`
  ADD COLUMN IF NOT EXISTS `updated_at` TIMESTAMP NULL DEFAULT NULL
    ON UPDATE CURRENT_TIMESTAMP
    COMMENT 'Last modification timestamp'
  AFTER `created_at`;

-- ----------------------------------------------------------------------------
-- 7. Fix orders.user_id FK: CASCADE → RESTRICT
--    Prevents accidentally wiping order history if a user is ever deleted.
--    The correct action is to suspend users, not delete them.
-- ----------------------------------------------------------------------------
ALTER TABLE `orders` DROP FOREIGN KEY IF EXISTS `fk_orders_user`;
ALTER TABLE `orders`
  ADD CONSTRAINT `fk_orders_user`
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE;

-- ----------------------------------------------------------------------------
-- 8. Add missing indexes — orders
-- ----------------------------------------------------------------------------
ALTER TABLE `orders`
  ADD INDEX IF NOT EXISTS `idx_orders_status`     (`order_status`),
  ADD INDEX IF NOT EXISTS `idx_orders_created_at` (`created_at`),
  ADD INDEX IF NOT EXISTS `idx_orders_pickup`     (`pickup_campus`);

-- ----------------------------------------------------------------------------
-- 9. Add missing indexes — users
-- ----------------------------------------------------------------------------
ALTER TABLE `users`
  ADD INDEX IF NOT EXISTS `idx_users_status` (`status`);

-- ----------------------------------------------------------------------------
-- 10. Add missing indexes — products
-- ----------------------------------------------------------------------------
ALTER TABLE `products`
  ADD INDEX IF NOT EXISTS `idx_products_archived` (`is_archived`);

-- ----------------------------------------------------------------------------
-- 11. Add missing indexes — admins
-- ----------------------------------------------------------------------------
ALTER TABLE `admins`
  ADD INDEX IF NOT EXISTS `idx_admins_active` (`is_active`);

-- ----------------------------------------------------------------------------
-- 12. Add missing indexes — reviews
-- ----------------------------------------------------------------------------
ALTER TABLE `reviews`
  ADD INDEX IF NOT EXISTS `idx_reviews_hidden` (`is_hidden`),
  ADD INDEX IF NOT EXISTS `idx_reviews_rating` (`rating`);

-- ----------------------------------------------------------------------------
-- 13. admin_activity_log — audit trail for all state-changing admin actions
--    target_type: 'order', 'product', 'user', 'review', 'admin', 'category'
--    target_id:   the primary key of the affected record (NULL for bulk ops)
--    action:      short descriptor e.g. 'status_changed', 'user_suspended'
--    detail:      optional JSON or plain text with before/after values
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_activity_log` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `admin_id`    INT          NOT NULL            COMMENT 'Refers to admins.id',
  `action`      VARCHAR(100) NOT NULL            COMMENT 'Short action descriptor',
  `target_type` VARCHAR(50)  DEFAULT NULL        COMMENT 'Entity type affected',
  `target_id`   INT          DEFAULT NULL        COMMENT 'PK of the affected record',
  `detail`      TEXT         DEFAULT NULL        COMMENT 'Extra context (JSON or plain text)',
  `ip_address`  VARCHAR(45)  DEFAULT NULL        COMMENT 'Admin IP at time of action',
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_activity_admin`
    FOREIGN KEY (`admin_id`) REFERENCES `admins`(`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  INDEX `idx_log_admin`       (`admin_id`),
  INDEX `idx_log_target`      (`target_type`, `target_id`),
  INDEX `idx_log_created_at`  (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Immutable audit log of all admin state-changing actions';

-- ----------------------------------------------------------------------------
-- 14. admins: update role ENUM to support 'moderator'
-- ----------------------------------------------------------------------------
ALTER TABLE `admins`
  MODIFY COLUMN `role` ENUM('super_admin', 'store_manager', 'moderator')
  NOT NULL DEFAULT 'moderator';

UPDATE `admins`
  SET `role` = 'moderator'
  WHERE `role` = 'store_manager';

ALTER TABLE `admins`
  MODIFY COLUMN `role` ENUM('super_admin', 'moderator')
  NOT NULL DEFAULT 'moderator';

-- ----------------------------------------------------------------------------
-- 15. admin_invitations — single-use, time-limited onboarding links
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admin_invitations` (
  `id`            INT AUTO_INCREMENT PRIMARY KEY,
  `token`         VARCHAR(64)  NOT NULL UNIQUE COMMENT 'Unique single-use token',
  `campus`        ENUM('Main', 'Cabadbaran') NOT NULL DEFAULT 'Main',
  `role`          ENUM('super_admin', 'moderator') NOT NULL DEFAULT 'moderator',
  `invited_email` VARCHAR(100) DEFAULT NULL COMMENT 'Optional email restriction or note',
  `created_by`    INT          NOT NULL COMMENT 'Refers to admins.id',
  `expires_at`    TIMESTAMP    NOT NULL,
  `used_at`       TIMESTAMP    NULL DEFAULT NULL,
  `used_by`       INT          DEFAULT NULL COMMENT 'Refers to created admin id',
  `created_at`    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_invite_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `admins`(`id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_invite_used_by`
    FOREIGN KEY (`used_by`) REFERENCES `admins`(`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  INDEX `idx_invite_token`   (`token`),
  INDEX `idx_invite_expires` (`expires_at`),
  INDEX `idx_invite_used`    (`used_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Single-use admin onboarding invitation links';

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- END OF MIGRATION
-- ============================================================================
