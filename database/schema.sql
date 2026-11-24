-- ============================================================================
-- GP Collective — Campus Merch & Essentials Store Database Schema
-- Designed for Caraga State University (Main & Cabadbaran Campuses)
-- RDBMS: MySQL 5.7+ / MariaDB 10.2+ (InnoDB, UTF-8 MB4)
-- Last Updated: 2026-10-13 (renamed `students` → `users`)
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `gp_collective` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `gp_collective`;

-- ----------------------------------------------------------------------------
-- 1. USERS TABLE (Shared for Students, Faculty & Staff)
--    Originally named `students`, renamed to `users` for clarity.
--    student_id column stores both Student IDs (e.g. 2021-0281)
--    and Employee IDs (e.g. EMP-2024) depending on the role.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id`           INT AUTO_INCREMENT PRIMARY KEY,
  `student_id`   VARCHAR(20)  NOT NULL UNIQUE    COMMENT 'Student ID (e.g. 2021-0281) or Employee ID (e.g. EMP-2024)',
  `full_name`    VARCHAR(100) NOT NULL,
  `email`        VARCHAR(100) NOT NULL UNIQUE    COMMENT 'Official CSU email (@carsu.edu.ph or @csucc.edu.ph)',
  `phone_number` VARCHAR(20)  DEFAULT NULL       COMMENT 'Optional contact number for order pickup notifications',
  `password`     VARCHAR(255) NOT NULL            COMMENT 'Hashed password using PHP password_hash() — bcrypt',
  `campus`       ENUM('Main', 'Cabadbaran') NOT NULL COMMENT 'Auto-derived from email domain server-side',
  `role`         ENUM('student', 'faculty_staff') NOT NULL DEFAULT 'student' COMMENT 'User type',
  `course`       VARCHAR(100) DEFAULT NULL        COMMENT 'For students: e.g. BSIT, BSCS; NULL for faculty/staff',
  `department`   VARCHAR(100) DEFAULT NULL        COMMENT 'For faculty/staff: their department or office; NULL for students',
  `status`       ENUM('active', 'suspended') NOT NULL DEFAULT 'active',
  `created_at`   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_email`  (`email`),
  INDEX `idx_campus` (`campus`),
  INDEX `idx_role`   (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. ADMINS TABLE (Store Managers & Campus Officers)
--    Separate from users — admins manage the store, not shop in it.
--    Roles: super_admin (full access) | store_manager (campus-scoped)
--    Secret registration key required: admin123
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admins` (
  `id`        INT AUTO_INCREMENT PRIMARY KEY,
  `admin_id`  VARCHAR(20)  NOT NULL UNIQUE COMMENT 'Format: ADM-XXXX or 0000-0000',
  `username`  VARCHAR(50)  NOT NULL UNIQUE,
  `email`     VARCHAR(100) NOT NULL UNIQUE COMMENT 'Official CSU email',
  `password`  VARCHAR(255) NOT NULL        COMMENT 'Hashed password using PHP password_hash() — bcrypt',
  `full_name` VARCHAR(100) NOT NULL,
  `campus`    ENUM('Main', 'Cabadbaran') NOT NULL COMMENT 'Managed campus scope',
  `role`      ENUM('super_admin', 'store_manager') NOT NULL DEFAULT 'store_manager',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_admin_username` (`username`),
  INDEX `idx_admin_campus`   (`campus`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. CATEGORIES TABLE (Merchandise Classification)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
  `id`          INT AUTO_INCREMENT PRIMARY KEY,
  `name`        VARCHAR(100) NOT NULL UNIQUE,
  `slug`        VARCHAR(100) NOT NULL UNIQUE,
  `description` TEXT DEFAULT NULL,
  `created_at`  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. PRODUCTS TABLE (Campus Merchandise Catalog)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `products` (
  `id`             INT AUTO_INCREMENT PRIMARY KEY,
  `category_id`    INT DEFAULT NULL,
  `name`           VARCHAR(150) NOT NULL,
  `slug`           VARCHAR(150) DEFAULT NULL,
  `description`    TEXT DEFAULT NULL,
  `price`          DECIMAL(10,2) NOT NULL,
  `stock_quantity` INT DEFAULT 0 NOT NULL,
  `campus`         ENUM('Main', 'Cabadbaran', 'Both') NOT NULL DEFAULT 'Both' COMMENT 'Scope of availability',
  `image_path`     VARCHAR(255) DEFAULT NULL COMMENT 'Path to product image asset',
  `is_active`      TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = Visible in store, 0 = Hidden',
  `created_by`     INT DEFAULT NULL COMMENT 'Foreign key to admins.id',
  `created_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_products_category`   FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_products_created_by` FOREIGN KEY (`created_by`)  REFERENCES `admins`(`id`)     ON DELETE SET NULL,
  INDEX `idx_products_campus` (`campus`),
  INDEX `idx_products_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. CART ITEMS TABLE (Persistent Shopping Cart)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cart_items` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `user_id`    INT NOT NULL COMMENT 'Refers to users.id',
  `product_id` INT NOT NULL,
  `quantity`   INT NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_cart_user`    FOREIGN KEY (`user_id`)    REFERENCES `users`(`id`)    ON DELETE CASCADE,
  CONSTRAINT `fk_cart_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `unique_user_product` (`user_id`, `product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. ORDERS TABLE (Purchase Orders & Pickup Tracking)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `orders` (
  `id`             INT AUTO_INCREMENT PRIMARY KEY,
  `order_number`   VARCHAR(30)   NOT NULL UNIQUE COMMENT 'Human-readable order ID e.g. GPC-2026-0001',
  `user_id`        INT           NOT NULL        COMMENT 'Refers to users.id',
  `total_amount`   DECIMAL(10,2) NOT NULL,
  `payment_method` ENUM('Cash on Pickup', 'GCash', 'Maya') NOT NULL DEFAULT 'Cash on Pickup',
  `payment_status` ENUM('pending', 'paid', 'refunded')     NOT NULL DEFAULT 'pending',
  `order_status`   ENUM('pending', 'processing', 'ready_for_pickup', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
  `pickup_campus`  ENUM('Main', 'Cabadbaran') NOT NULL,
  `notes`          TEXT DEFAULT NULL,
  `created_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  INDEX `idx_orders_user`   (`user_id`),
  INDEX `idx_orders_status` (`order_status`),
  INDEX `idx_orders_pickup` (`pickup_campus`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. ORDER ITEMS TABLE (Purchased Items Line Detail)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `order_items` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `order_id`   INT           NOT NULL,
  `product_id` INT           NOT NULL,
  `quantity`   INT           NOT NULL,
  `unit_price` DECIMAL(10,2) NOT NULL COMMENT 'Historical price snapshot at purchase time',
  `subtotal`   DECIMAL(10,2) NOT NULL,
  CONSTRAINT `fk_order_items_order`   FOREIGN KEY (`order_id`)   REFERENCES `orders`(`id`)   ON DELETE CASCADE,
  CONSTRAINT `fk_order_items_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. PRODUCT REVIEWS TABLE (Ratings & Feedback)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `reviews` (
  `id`         INT AUTO_INCREMENT PRIMARY KEY,
  `product_id` INT           NOT NULL,
  `user_id`    INT           NOT NULL COMMENT 'Refers to users.id',
  `rating`     TINYINT UNSIGNED NOT NULL CHECK (`rating` BETWEEN 1 AND 5),
  `comment`    TEXT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_reviews_product` FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reviews_user`    FOREIGN KEY (`user_id`)    REFERENCES `users`(`id`)    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SEED DATA (Default Categories & Sample Store Items)
-- ============================================================================

INSERT INTO `categories` (`name`, `slug`, `description`) VALUES
('Apparel & Uniforms',      'apparel-uniforms',      'CSU Hoodies, College Shirts, PE Uniforms, and Lanyards'),
('Stationery & Supplies',   'stationery-supplies',   'Campus Notebooks, Pens, Folders, and Academic Essentials'),
('Drinkware & Accessories', 'drinkware-accessories', 'Insulated Tumblers, Mugs, Tote Bags, and Pins')
ON DUPLICATE KEY UPDATE `name`=`name`;

INSERT INTO `products` (`category_id`, `name`, `slug`, `description`, `price`, `stock_quantity`, `campus`, `image_path`, `is_active`) VALUES
(1, 'CSU Official Gold & Green Lanyard', 'csu-official-lanyard',  'Premium woven lanyard featuring official Caraga State University branding and heavy-duty metal clip.', 120.00, 150, 'Both', 'assets/products/lanyard.png',  1),
(1, 'CSU Heritage Hoodie (Navy Blue)',   'csu-heritage-hoodie',   'Ultra-soft fleece hoodie with embroidered CSU seal. Perfect for cool campus days.',                   750.00,  45, 'Main', 'assets/products/hoodie.png',   1),
(3, 'CSU Stainless Tumbler (750ml)',     'csu-stainless-tumbler', 'Double-wall vacuum insulated water bottle. Keeps drinks cold for up to 24 hours.',                    450.00,  60, 'Both', 'assets/products/tumbler.png',  1),
(2, 'Gold & Green Spiral Notebook (A5)', 'csu-spiral-notebook',  '100-page lined notebook with durable plastic cover and CSU logo watermark.',                           85.00,  200, 'Both', 'assets/products/notebook.png', 1)
ON DUPLICATE KEY UPDATE `name`=`name`;

SET FOREIGN_KEY_CHECKS = 1;
