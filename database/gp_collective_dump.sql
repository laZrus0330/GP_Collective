-- MySQL dump 10.13  Distrib 8.4.11, for Win64 (x86_64)
--
-- Host: 127.0.0.1    Database: gp_collective
-- ------------------------------------------------------
-- Server version	8.4.11

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `admin_activity_log`
--

DROP TABLE IF EXISTS `admin_activity_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin_activity_log` (
  `id` int NOT NULL AUTO_INCREMENT,
  `admin_id` int NOT NULL COMMENT 'Refers to admins.id',
  `action` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Short action descriptor',
  `target_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Entity type affected',
  `target_id` int DEFAULT NULL COMMENT 'PK of the affected record',
  `detail` text COLLATE utf8mb4_unicode_ci COMMENT 'Extra context (JSON or plain text)',
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Admin IP at time of action',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_log_admin` (`admin_id`),
  KEY `idx_log_target` (`target_type`,`target_id`),
  KEY `idx_log_created_at` (`created_at`),
  CONSTRAINT `fk_activity_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Immutable audit log of all admin state-changing actions';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admin_activity_log`
--

LOCK TABLES `admin_activity_log` WRITE;
/*!40000 ALTER TABLE `admin_activity_log` DISABLE KEYS */;
INSERT INTO `admin_activity_log` VALUES (1,3,'order_status_updated','order',1,'Order GPC-2026-0001 marked completed. Payment confirmed: Cash on Pickup.','127.0.0.1','2026-10-01 02:45:00'),(2,3,'order_status_updated','order',2,'Order GPC-2026-0002 marked completed. Picked up at Cabadbaran CET office.','127.0.0.1','2026-10-03 07:10:00'),(3,3,'product_stock_adjusted','product',3,'Adjusted stock quantity for CSU Stainless Tumbler from 10 to 4 (Low stock alert triggered).','127.0.0.1','2026-10-05 00:30:00'),(4,3,'order_status_updated','order',3,'Order GPC-2026-0003 status changed to ready_for_pickup.','127.0.0.1','2026-10-08 06:00:00'),(5,3,'review_hidden','review',6,'Flagged and hid review #6 due to spam link violation.','127.0.0.1','2026-10-13 01:30:00'),(6,3,'order_status_updated','order',7,'Order GPC-2026-0007 marked cancelled upon student request.','127.0.0.1','2026-10-13 05:15:00'),(7,3,'order_status_updated','order',8,'Quick action: GPC-2026-0008 advanced from pending to processing.','::1','2026-10-13 16:15:25'),(8,3,'product_stock_adjusted','product',8,'Quick restock for \'CSU Frosted Glass Coffee Mug\': added 10 units (total: 10).','::1','2026-10-13 16:16:06'),(9,3,'invite_generated','admin',1,'Generated moderator invite link for CSU Main (expires 2026-10-18 13:11:20).','::1','2026-10-16 11:11:20'),(10,3,'invite_revoked','admin',1,'Revoked unused invitation token ID #1.','::1','2026-10-16 11:23:08'),(11,3,'product_stock_adjusted','product',7,'Stock adjusted for \'CSU Forest Green Polo Shirt\': 32 ΓåÆ 32.','::1','2026-10-16 16:00:43');
/*!40000 ALTER TABLE `admin_activity_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `admin_invitations`
--

DROP TABLE IF EXISTS `admin_invitations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `admin_invitations` (
  `id` int NOT NULL AUTO_INCREMENT,
  `token` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Unique single-use token',
  `campus` enum('Main','Cabadbaran') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Main',
  `role` enum('super_admin','moderator') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'moderator',
  `invited_email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Optional email restriction or note',
  `created_by` int NOT NULL COMMENT 'Refers to admins.id',
  `expires_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `used_at` timestamp NULL DEFAULT NULL,
  `used_by` int DEFAULT NULL COMMENT 'Refers to created admin id',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `token` (`token`),
  KEY `fk_invite_created_by` (`created_by`),
  KEY `fk_invite_used_by` (`used_by`),
  KEY `idx_invite_token` (`token`),
  KEY `idx_invite_expires` (`expires_at`),
  KEY `idx_invite_used` (`used_at`),
  CONSTRAINT `fk_invite_created_by` FOREIGN KEY (`created_by`) REFERENCES `admins` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_invite_used_by` FOREIGN KEY (`used_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Single-use admin onboarding invitation links';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admin_invitations`
--

LOCK TABLES `admin_invitations` WRITE;
/*!40000 ALTER TABLE `admin_invitations` DISABLE KEYS */;
/*!40000 ALTER TABLE `admin_invitations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `admins`
--

DROP TABLE IF EXISTS `admins`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `admins` (
  `id` int NOT NULL AUTO_INCREMENT,
  `admin_id` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Format: 0000-0000 or ADM-XXXX',
  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Official CSU email',
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Hashed password using PHP password_hash()',
  `full_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `campus` enum('Main','Cabadbaran') COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Managed campus scope',
  `role` enum('super_admin','moderator') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'moderator',
  `is_active` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1 = active, 0 = deactivated',
  `last_login` timestamp NULL DEFAULT NULL COMMENT 'Timestamp of the most recent successful login',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `admin_id` (`admin_id`),
  UNIQUE KEY `username` (`username`),
  UNIQUE KEY `email` (`email`),
  KEY `idx_admin_username` (`username`),
  KEY `idx_admin_campus` (`campus`),
  KEY `idx_admins_active` (`is_active`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `admins`
--

LOCK TABLES `admins` WRITE;
/*!40000 ALTER TABLE `admins` DISABLE KEYS */;
INSERT INTO `admins` VALUES (3,'ADM-0001','admin','admin@carsu.edu.ph','$2y$10$wqmQUYURcalMgbFRUK3Exu3rcllgSy/ST.a6/iyWhJqdbP0f2molm','GP Collective Admin','Main','super_admin',1,NULL,'2026-10-13 13:54:50');
/*!40000 ALTER TABLE `admins` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `cart_items`
--

DROP TABLE IF EXISTS `cart_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `cart_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL COMMENT 'Refers to students.id',
  `product_id` int NOT NULL,
  `quantity` int NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_user_product` (`user_id`,`product_id`),
  KEY `fk_cart_product` (`product_id`),
  CONSTRAINT `fk_cart_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cart_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `cart_items`
--

LOCK TABLES `cart_items` WRITE;
/*!40000 ALTER TABLE `cart_items` DISABLE KEYS */;
/*!40000 ALTER TABLE `cart_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `categories`
--

DROP TABLE IF EXISTS `categories`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `categories` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last modification timestamp',
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`),
  UNIQUE KEY `slug` (`slug`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `categories`
--

LOCK TABLES `categories` WRITE;
/*!40000 ALTER TABLE `categories` DISABLE KEYS */;
INSERT INTO `categories` VALUES (1,'Apparel & Uniforms','apparel-uniforms','CSU Hoodies, College Shirts, PE Uniforms, and Lanyards','2026-10-04 13:29:59',NULL),(2,'Stationery & Supplies','stationery-supplies','Campus Notebooks, Pens, Folders, and Academic Essentials','2026-10-04 13:29:59',NULL),(3,'Drinkware & Accessories','drinkware-accessories','Insulated Tumblers, Mugs, Tote Bags, and Pins','2026-10-04 13:29:59',NULL),(4,'Bags & Totes','bags-totes','Official Campus Backpacks, Drawstrings, and Canvas Totes','2026-10-13 15:04:29',NULL),(5,'Campus Pins & Patches','campus-pins-patches','Collectible Enamel Pins, Embroidered Crest Patches, and Stickers','2026-10-13 15:04:29',NULL);
/*!40000 ALTER TABLE `categories` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `ip_blocks`
--

DROP TABLE IF EXISTS `ip_blocks`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `ip_blocks` (
  `id` int NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL,
  `blocked_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at` datetime NOT NULL,
  `reason` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ip_blocks_ip` (`ip_address`),
  KEY `idx_ip_blocks_exp` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `ip_blocks`
--

LOCK TABLES `ip_blocks` WRITE;
/*!40000 ALTER TABLE `ip_blocks` DISABLE KEYS */;
/*!40000 ALTER TABLE `ip_blocks` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `legacy_id_mappings`
--

DROP TABLE IF EXISTS `legacy_id_mappings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `legacy_id_mappings` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `original_id_string` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `approved_id_number` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `approved_by_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `approved_by_role` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `approval_notes` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `approved_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_legacy_user_id` (`user_id`),
  UNIQUE KEY `uq_approved_id_number` (`approved_id_number`),
  CONSTRAINT `fk_legacy_user_audit` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `legacy_id_mappings`
--

LOCK TABLES `legacy_id_mappings` WRITE;
/*!40000 ALTER TABLE `legacy_id_mappings` DISABLE KEYS */;
/*!40000 ALTER TABLE `legacy_id_mappings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `login_attempts`
--

DROP TABLE IF EXISTS `login_attempts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `login_attempts` (
  `id` int NOT NULL AUTO_INCREMENT,
  `actor_type` enum('user','admin') COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Whether attempt was storefront user or admin portal',
  `identifier_attempted` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Email, Student ID, or Admin Username attempted',
  `actor_id` int DEFAULT NULL COMMENT 'Resolved user_id or admin_id if account exists',
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Client IP address (IPv4 or IPv6)',
  `user_agent` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Browser user agent string',
  `success` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1 = successful authentication, 0 = failed',
  `attempted_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_attempts_actor_ident` (`actor_type`,`identifier_attempted`,`attempted_at`),
  KEY `idx_attempts_actor_ip` (`actor_type`,`ip_address`,`attempted_at`),
  KEY `idx_attempts_created` (`attempted_at`)
) ENGINE=InnoDB AUTO_INCREMENT=141 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Audit log of authentication attempts for brute-force defense';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `login_attempts`
--

LOCK TABLES `login_attempts` WRITE;
/*!40000 ALTER TABLE `login_attempts` DISABLE KEYS */;
/*!40000 ALTER TABLE `login_attempts` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `order_items`
--

DROP TABLE IF EXISTS `order_items`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `order_items` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order_id` int NOT NULL,
  `product_id` int NOT NULL,
  `quantity` int NOT NULL,
  `unit_price` decimal(10,2) NOT NULL COMMENT 'Historical price snapshot at purchase time',
  `subtotal` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `fk_order_items_order` (`order_id`),
  KEY `fk_order_items_product` (`product_id`),
  CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_order_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `order_items`
--

LOCK TABLES `order_items` WRITE;
/*!40000 ALTER TABLE `order_items` DISABLE KEYS */;
INSERT INTO `order_items` VALUES (1,1,2,1,750.00,750.00),(2,1,1,1,120.00,120.00),(4,3,5,1,220.00,220.00),(5,3,6,1,95.00,95.00),(6,4,2,1,750.00,750.00),(7,5,1,2,120.00,240.00),(9,7,8,1,195.00,195.00),(10,8,5,1,220.00,220.00),(11,8,6,1,95.00,95.00);
/*!40000 ALTER TABLE `order_items` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `orders`
--

DROP TABLE IF EXISTS `orders`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `orders` (
  `id` int NOT NULL AUTO_INCREMENT,
  `order_number` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Human-readable order ID e.g. GPC-2026-0001',
  `user_id` int NOT NULL COMMENT 'Refers to students.id',
  `total_amount` decimal(10,2) NOT NULL,
  `payment_method` enum('Cash on Pickup','GCash','Maya') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Cash on Pickup',
  `payment_status` enum('pending','paid','refunded') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `order_status` enum('pending','processing','ready_for_pickup','completed','cancelled') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending',
  `pickup_campus` enum('Main','Cabadbaran') COLLATE utf8mb4_unicode_ci NOT NULL,
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `order_number` (`order_number`),
  KEY `idx_orders_user` (`user_id`),
  KEY `idx_orders_status` (`order_status`),
  KEY `idx_orders_pickup` (`pickup_campus`),
  KEY `idx_orders_created_at` (`created_at`),
  CONSTRAINT `fk_orders_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `orders`
--

LOCK TABLES `orders` WRITE;
/*!40000 ALTER TABLE `orders` DISABLE KEYS */;
INSERT INTO `orders` VALUES (1,'GPC-2026-0001',1,870.00,'Cash on Pickup','paid','completed','Main','Will pick up at Student Council Office during lunch.','2026-10-01 02:15:00','2026-10-13 15:04:29'),(3,'GPC-2026-0003',3,315.00,'Maya','paid','ready_for_pickup','Cabadbaran','Ready at the Cabadbaran bookstore counter.','2026-10-08 01:20:00','2026-10-13 15:04:29'),(4,'GPC-2026-0004',4,750.00,'Cash on Pickup','pending','processing','Main','Please prepare size L if possible.','2026-10-10 03:45:00','2026-10-13 15:04:29'),(5,'GPC-2026-0005',5,240.00,'Cash on Pickup','pending','pending','Main','First-time ordering campus merch.','2026-10-12 08:05:00','2026-10-13 15:04:29'),(7,'GPC-2026-0007',3,195.00,'Cash on Pickup','pending','cancelled','Cabadbaran','Cancelled by customer due to schedule conflict.','2026-10-13 05:10:00','2026-10-13 15:04:29'),(8,'GPC-2026-0008',1,315.00,'Maya','paid','processing','Main','Urgent for upcoming university sports fest.','2026-10-13 11:40:00','2026-10-13 16:15:25');
/*!40000 ALTER TABLE `orders` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `otps`
--

DROP TABLE IF EXISTS `otps`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `otps` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int DEFAULT NULL COMMENT 'Refers to users.id (NULL for pending registration)',
  `admin_id` int DEFAULT NULL COMMENT 'Refers to admins.id',
  `email` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Destination email address',
  `purpose` enum('registration','login','password_reset','admin_login') COLLATE utf8mb4_unicode_ci NOT NULL,
  `code_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Bcrypt hash of the 6-digit OTP',
  `expires_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'OTP expiration timestamp (usually now + 10m)',
  `used_at` timestamp NULL DEFAULT NULL COMMENT 'Timestamp when successfully consumed',
  `attempt_count` tinyint unsigned NOT NULL DEFAULT '0' COMMENT 'Number of failed verification attempts',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_otps_admin` (`admin_id`),
  KEY `idx_otp_lookup` (`email`,`purpose`),
  KEY `idx_otp_expires` (`expires_at`),
  KEY `idx_otp_used` (`used_at`),
  KEY `fk_otps_user` (`user_id`),
  CONSTRAINT `fk_otps_admin` FOREIGN KEY (`admin_id`) REFERENCES `admins` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_otps_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Cryptographically hashed single-use OTP codes';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `otps`
--

LOCK TABLES `otps` WRITE;
/*!40000 ALTER TABLE `otps` DISABLE KEYS */;
INSERT INTO `otps` VALUES (6,15,NULL,'student1@carsu.edu.ph','password_reset','$2y$10$0QQdNHCJStHC1Nwfbh1ns.Vo2X6P.8fHAobWfD9Gn2IlcRQtF96Ke','2026-11-25 12:44:05','2026-11-25 12:44:05',0,'2026-11-25 12:43:30'),(7,15,NULL,'student1@carsu.edu.ph','password_reset','$2y$10$DrVylUT7lickvIHzD9O24OhAfJpOKXK8Z9tQ0/lGrYUcMHqVmNs8q','2026-11-25 12:44:10','2026-11-25 12:44:10',0,'2026-11-25 12:44:05'),(10,NULL,3,'admin@carsu.edu.ph','password_reset','$2y$10$822hbW2t67TxwOyI9GDkweGxQpY/AqQZd/MjPhIozwAqmtPhkC0oe','2026-11-25 12:57:45',NULL,0,'2026-11-25 12:52:45');
/*!40000 ALTER TABLE `otps` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `password_history`
--

DROP TABLE IF EXISTS `password_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `password_history` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `changed_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pwh_user` (`user_id`),
  CONSTRAINT `fk_pwh_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `password_history`
--

LOCK TABLES `password_history` WRITE;
/*!40000 ALTER TABLE `password_history` DISABLE KEYS */;
INSERT INTO `password_history` VALUES (16,15,'$2y$10$SizpoiPHUv5L2TM1/8TpCu3RdkZViyu15dMDbBDEw2.2fPNh0jCd6','2026-11-25 20:44:48');
/*!40000 ALTER TABLE `password_history` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `products`
--

DROP TABLE IF EXISTS `products`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `products` (
  `id` int NOT NULL AUTO_INCREMENT,
  `category_id` int DEFAULT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `slug` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `price` decimal(10,2) NOT NULL,
  `stock_quantity` int NOT NULL DEFAULT '0',
  `campus` enum('Main','Cabadbaran','Both') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Both' COMMENT 'Scope of availability',
  `image_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Path to product image asset',
  `is_active` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1 = Visible in store, 0 = Hidden',
  `is_archived` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1 = archived (soft-deleted), 0 = active',
  `created_by` int DEFAULT NULL COMMENT 'Foreign key to admins.id',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `low_stock_threshold` int NOT NULL DEFAULT '10' COMMENT 'Alert when stock_quantity falls at or below this value',
  PRIMARY KEY (`id`),
  KEY `fk_products_category` (`category_id`),
  KEY `fk_products_created_by` (`created_by`),
  KEY `idx_products_campus` (`campus`),
  KEY `idx_products_active` (`is_active`),
  KEY `idx_products_archived` (`is_archived`),
  CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_products_created_by` FOREIGN KEY (`created_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `products`
--

LOCK TABLES `products` WRITE;
/*!40000 ALTER TABLE `products` DISABLE KEYS */;
INSERT INTO `products` VALUES (1,1,'CSU Official Gold & Green Lanyard','csu-official-lanyard','Premium woven lanyard featuring official Caraga State University branding and heavy-duty metal clip.',120.00,150,'Both','assets/products/lanyard.png',1,0,NULL,'2026-10-04 13:29:59','2026-10-13 15:04:29',20),(2,1,'CSU Heritage Hoodie (Navy Blue)','csu-heritage-hoodie','Ultra-soft fleece hoodie with embroidered CSU seal. Perfect for cool campus days.',750.00,45,'Main','assets/products/hoodie.png',1,0,NULL,'2026-10-04 13:29:59','2026-10-13 15:04:29',15),(3,3,'CSU Stainless Tumbler (750ml)','csu-stainless-tumbler','Double-wall vacuum insulated water bottle. Keeps drinks cold for up to 24 hours.',450.00,4,'Both','assets/products/tumbler.png',1,0,NULL,'2026-10-04 13:29:59','2026-10-13 15:04:29',10),(4,2,'Gold & Green Spiral Notebook (A5)','csu-spiral-notebook','100-page lined notebook with durable plastic cover and CSU logo watermark.',85.00,200,'Both','assets/products/notebook.png',1,0,NULL,'2026-10-04 13:29:59','2026-10-13 15:04:29',25),(5,4,'CSU Eco Canvas Tote Bag','csu-eco-canvas-tote','Sturdy 12oz natural cotton canvas tote featuring the iconic CSU Gold and Green crest.',220.00,8,'Both','assets/products/totebag.png',1,0,NULL,'2026-10-13 15:04:29','2026-10-13 15:04:29',15),(6,5,'CSU Golden Eagles Enamel Pin','csu-golden-eagles-pin','Die-cast metal gold-plated collector pin. Suitable for graduation caps, jackets, and ID lanyards.',95.00,6,'Both','assets/products/pin.png',1,0,NULL,'2026-10-13 15:04:29','2026-10-13 15:04:29',20),(7,1,'CSU Forest Green Polo Shirt','csu-forest-green-polo','Breathable pique cotton campus polo with embroidered CSU monogram on left chest.',480.00,32,'Main','assets/products/polo.png',1,0,NULL,'2026-10-13 15:04:29','2026-10-16 16:00:43',10),(8,3,'CSU Frosted Glass Coffee Mug','csu-frosted-glass-mug','Heavy-base 11oz frosted glass mug with wrap-around Caraga State University seal.',195.00,10,'Cabadbaran','assets/products/mug.png',1,0,NULL,'2026-10-13 15:04:29','2026-10-13 16:16:06',10),(9,1,'CSU Vintage 2024 Centennial Jersey','csu-vintage-jersey','Commemorative athletic jersey. Discontinued collector edition.',550.00,0,'Both','assets/products/jersey.png',0,1,NULL,'2026-10-13 15:04:29','2026-10-13 15:04:29',10);
/*!40000 ALTER TABLE `products` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reviews`
--

DROP TABLE IF EXISTS `reviews`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `reviews` (
  `id` int NOT NULL AUTO_INCREMENT,
  `product_id` int NOT NULL,
  `user_id` int NOT NULL COMMENT 'Refers to students.id',
  `rating` tinyint unsigned NOT NULL,
  `comment` text COLLATE utf8mb4_unicode_ci,
  `is_hidden` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1 = hidden from storefront, 0 = visible',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_reviews_product` (`product_id`),
  KEY `idx_reviews_hidden` (`is_hidden`),
  KEY `idx_reviews_rating` (`rating`),
  KEY `fk_reviews_user` (`user_id`),
  CONSTRAINT `fk_reviews_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reviews_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `reviews_chk_1` CHECK ((`rating` between 1 and 5))
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reviews`
--

LOCK TABLES `reviews` WRITE;
/*!40000 ALTER TABLE `reviews` DISABLE KEYS */;
INSERT INTO `reviews` VALUES (1,1,1,5,'The woven material is superb! Sturdy buckle and the CSU gold color looks authentic.',0,'2026-10-02 03:30:00'),(2,2,1,5,'Very thick and warm hoodie. The embroidered seal is top-tier quality.',0,'2026-10-02 03:35:00'),(4,5,3,5,'Spacious tote bag! Fits my laptop and notebook easily.',0,'2026-10-09 02:15:00'),(6,6,3,2,'Inappropriate review text containing promotional link (test moderation).',1,'2026-10-13 01:00:00');
/*!40000 ALTER TABLE `reviews` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `schema_migrations`
--

DROP TABLE IF EXISTS `schema_migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `schema_migrations` (
  `step_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `executed_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `status` enum('COMPLETED','FAILED') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'COMPLETED',
  `error_message` text COLLATE utf8mb4_unicode_ci,
  PRIMARY KEY (`step_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `schema_migrations`
--

LOCK TABLES `schema_migrations` WRITE;
/*!40000 ALTER TABLE `schema_migrations` DISABLE KEYS */;
INSERT INTO `schema_migrations` VALUES ('it107_upgrade_migration_v1','2026-11-02 01:11:05','COMPLETED',NULL);
/*!40000 ALTER TABLE `schema_migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `security_events`
--

DROP TABLE IF EXISTS `security_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_events` (
  `id` int NOT NULL AUTO_INCREMENT,
  `event_type` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'e.g. login_success, login_failed, account_locked, otp_issued, otp_verified',
  `actor_type` enum('user','admin','system') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'system',
  `actor_id` int DEFAULT NULL COMMENT 'user_id or admin_id',
  `email` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `request_uri` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin COMMENT 'Structured event context (old/new values, failure reason)',
  `severity` enum('info','warning','critical') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'info',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sec_events_type` (`event_type`),
  KEY `idx_sec_events_actor` (`actor_type`,`actor_id`),
  KEY `idx_sec_events_severity` (`severity`),
  KEY `idx_sec_events_created` (`created_at`),
  KEY `idx_sec_events_ip` (`ip_address`),
  CONSTRAINT `security_events_chk_1` CHECK (json_valid(`details`))
) ENGINE=InnoDB AUTO_INCREMENT=71 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Centralized security event trail for real-time monitoring';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `security_events`
--

LOCK TABLES `security_events` WRITE;
/*!40000 ALTER TABLE `security_events` DISABLE KEYS */;
INSERT INTO `security_events` VALUES (1,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-10-31 14:40:03'),(2,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-07 07:08:34'),(3,'pdo_smoke_test','system',NULL,'smoke_test@carsu.edu.ph','127.0.0.1','Unknown','','{\"php_version\":\"8.2.12\",\"driver\":\"mysql\"}','info','2026-11-07 09:36:18'),(4,'login_failed','user',NULL,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/login.php','{\"ip\":\"::1\"}','info','2026-11-07 11:42:50'),(5,'login_failed','user',NULL,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/login.php','{\"ip\":\"::1\"}','info','2026-11-07 11:42:50'),(6,'captcha_failed_login','user',NULL,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/login.php',NULL,'info','2026-11-07 11:42:50'),(7,'captcha_failed_login','user',NULL,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/login.php',NULL,'info','2026-11-07 11:42:50'),(8,'captcha_failed_login','user',NULL,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/login.php',NULL,'info','2026-11-07 11:42:50'),(9,'login_blocked_locked','user',NULL,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/login.php','{\"retry_after\":26100}','warning','2026-11-07 11:42:50'),(10,'privacy_consent_granted','user',9,'dbg.rehearsal.888@carsu.edu.ph','::1','Unknown','/GP_Collective/register.php','{\"version\":\"v1.0-2026\",\"ip\":\"::1\"}','info','2026-11-07 11:45:50'),(11,'user_registered_pending_otp','user',9,'dbg.rehearsal.888@carsu.edu.ph','::1','Unknown','/GP_Collective/register.php','{\"campus\":\"Main\",\"role\":\"student\"}','info','2026-11-07 11:45:50'),(12,'otp_issued','user',9,'dbg.rehearsal.888@carsu.edu.ph','::1','Unknown','/GP_Collective/register.php','{\"purpose\":\"registration\"}','info','2026-11-07 11:45:53'),(13,'privacy_consent_granted','user',10,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/register.php','{\"version\":\"v1.0-2026\",\"ip\":\"::1\"}','info','2026-11-07 11:46:50'),(14,'user_registered_pending_otp','user',10,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/register.php','{\"campus\":\"Main\",\"role\":\"student\"}','info','2026-11-07 11:46:50'),(15,'otp_issued','user',10,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/register.php','{\"purpose\":\"registration\"}','info','2026-11-07 11:46:55'),(16,'otp_failed','user',10,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/verify_otp.php','{\"purpose\":\"registration\",\"error\":\"Incorrect verification code. You have 4 attempt(s) remaining.\"}','info','2026-11-07 11:46:55'),(17,'otp_verified','user',10,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/verify_otp.php','{\"purpose\":\"registration\"}','info','2026-11-07 11:46:55'),(18,'privacy_consent_granted','user',11,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/register.php','{\"version\":\"v1.0-2026\",\"ip\":\"::1\"}','info','2026-11-07 11:48:15'),(19,'user_registered_pending_otp','user',11,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/register.php','{\"campus\":\"Main\",\"role\":\"student\"}','info','2026-11-07 11:48:15'),(20,'otp_issued','user',11,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/register.php','{\"purpose\":\"registration\"}','info','2026-11-07 11:48:18'),(21,'otp_failed','user',11,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/verify_otp.php','{\"purpose\":\"registration\",\"error\":\"Incorrect verification code. You have 4 attempt(s) remaining.\"}','info','2026-11-07 11:48:18'),(22,'otp_verified','user',11,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/verify_otp.php','{\"purpose\":\"registration\"}','info','2026-11-07 11:48:18'),(23,'login_failed','user',11,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/login.php','{\"ip\":\"::1\"}','info','2026-11-07 11:48:18'),(24,'login_failed','user',11,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/login.php','{\"ip\":\"::1\"}','info','2026-11-07 11:48:19'),(25,'login_failed','user',11,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/login.php','{\"ip\":\"::1\"}','info','2026-11-07 11:48:19'),(26,'login_failed','user',11,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/login.php','{\"ip\":\"::1\"}','info','2026-11-07 11:48:19'),(27,'login_failed','user',11,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/login.php','{\"ip\":\"::1\"}','info','2026-11-07 11:48:19'),(28,'login_blocked_locked','user',NULL,'gp.rehearsal.999@carsu.edu.ph','::1','GP-Rehearsal/1.0','/GP_Collective/login.php','{\"retry_after\":26099}','warning','2026-11-07 11:48:20'),(29,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":1,\"anomalies_detected\":0}','info','2026-11-07 11:50:32'),(30,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-07 11:58:13'),(31,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":2,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-18 10:57:53'),(32,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-18 10:58:38'),(33,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-18 11:00:38'),(34,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-18 11:30:40'),(35,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-18 12:00:40'),(36,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-18 12:30:40'),(37,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-18 13:00:39'),(38,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-18 13:30:39'),(39,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-24 14:32:27'),(40,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-24 14:36:55'),(41,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-24 14:37:12'),(42,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-24 14:37:54'),(43,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-24 15:00:40'),(44,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-24 15:30:39'),(45,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-24 16:30:41'),(46,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-24 17:00:40'),(47,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-24 17:30:47'),(48,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-24 19:30:53'),(49,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-24 23:44:52'),(50,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-25 00:00:41'),(51,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-25 01:30:41'),(52,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-25 02:14:28'),(53,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-25 02:30:40'),(54,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-25 09:00:39'),(55,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-25 09:30:42'),(56,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-25 10:00:41'),(57,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-25 11:00:40'),(58,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"purged_otps\":0,\"purged_login_attempts\":0,\"purged_old_events\":0,\"expired_registrations\":0,\"anomalies_detected\":0}','info','2026-11-25 11:30:39'),(59,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"scanned\":20,\"flags_written\":1,\"flags_existing\":0}','info','2026-11-25 11:56:22'),(60,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"scanned\":21,\"flags_written\":0,\"flags_existing\":1}','info','2026-11-25 11:56:38'),(61,'maintenance_completed','system',NULL,NULL,'127.0.0.1','Unknown','','{\"scanned\":22,\"flags_written\":0,\"flags_existing\":1}','info','2026-11-25 12:00:39'),(62,'password_reset_requested','user',15,'student1@carsu.edu.ph','127.0.0.1','curl/8.21.0','/GP_Collective/forgot_password.php?stage=questions',NULL,'info','2026-11-25 12:43:34'),(63,'otp_verified','user',15,'student1@carsu.edu.ph','127.0.0.1','curl/8.21.0','/GP_Collective/verify_otp.php','{\"purpose\":\"password_reset\"}','info','2026-11-25 12:44:10'),(64,'password_reset_success','user',15,'student1@carsu.edu.ph','127.0.0.1','curl/8.21.0','/GP_Collective/reset_password.php',NULL,'info','2026-11-25 12:44:45'),(65,'alert_email_sent','user',15,'student1@carsu.edu.ph','127.0.0.1','curl/8.21.0','/GP_Collective/reset_password.php','{\"reason\":\"password_changed\"}','info','2026-11-25 12:44:51'),(66,'privacy_consent_granted','user',19,'gp.qa.reg@carsu.edu.ph','127.0.0.1','curl/8.21.0','/GP_Collective/register.php','{\"version\":\"v1.0-2026\",\"ip\":\"127.0.0.1\"}','info','2026-11-25 12:51:06'),(67,'user_registered_pending_otp','user',19,'gp.qa.reg@carsu.edu.ph','127.0.0.1','curl/8.21.0','/GP_Collective/register.php','{\"campus\":\"Main\",\"role\":\"student\"}','info','2026-11-25 12:51:06'),(68,'otp_issued','user',19,'gp.qa.reg@carsu.edu.ph','127.0.0.1','curl/8.21.0','/GP_Collective/register.php','{\"purpose\":\"registration\"}','info','2026-11-25 12:51:08'),(69,'otp_verified','user',19,'gp.qa.reg@carsu.edu.ph','127.0.0.1','curl/8.21.0','/GP_Collective/verify_otp.php','{\"purpose\":\"registration\"}','info','2026-11-25 12:52:07'),(70,'password_reset_requested','admin',3,'admin@carsu.edu.ph','127.0.0.1','curl/8.21.0','/GP_Collective/forgot_password.php',NULL,'info','2026-11-25 12:52:47');
/*!40000 ALTER TABLE `security_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `security_flags`
--

DROP TABLE IF EXISTS `security_flags`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_flags` (
  `id` int NOT NULL AUTO_INCREMENT,
  `flag_type` varchar(60) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'e.g. IP_THRESHOLD, TARGETED_ACCOUNT, OTP_GUESSING, OFF_HOURS',
  `target` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'IP or username being flagged',
  `detail` text COLLATE utf8mb4_unicode_ci,
  `flagged_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reviewed` tinyint(1) NOT NULL DEFAULT '0',
  `severity` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'HIGH/MED/LOW',
  `flag_date` date DEFAULT NULL COMMENT 'Day of the flag (dedupe key)',
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_sf_type_target_date` (`flag_type`,`target`,`flag_date`),
  KEY `idx_sf_type` (`flag_type`),
  KEY `idx_sf_flagged` (`flagged_at`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `security_flags`
--

LOCK TABLES `security_flags` WRITE;
/*!40000 ALTER TABLE `security_flags` DISABLE KEYS */;
INSERT INTO `security_flags` VALUES (1,'IP over threshold','127.0.0.1',NULL,'2026-11-25 19:56:22',0,'HIGH','2026-11-25',NULL);
/*!40000 ALTER TABLE `security_flags` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `security_settings`
--

DROP TABLE IF EXISTS `security_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `security_settings` (
  `settings_key` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `settings_value` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `updated_by` int DEFAULT NULL COMMENT 'Refers to admins.id who last changed the setting',
  PRIMARY KEY (`settings_key`),
  KEY `fk_sec_settings_admin` (`updated_by`),
  CONSTRAINT `fk_sec_settings_admin` FOREIGN KEY (`updated_by`) REFERENCES `admins` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Dynamic runtime security thresholds and session configuration';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `security_settings`
--

LOCK TABLES `security_settings` WRITE;
/*!40000 ALTER TABLE `security_settings` DISABLE KEYS */;
INSERT INTO `security_settings` VALUES ('captcha_threshold_admins','2','2026-10-31 14:37:34',NULL),('captcha_threshold_users','2','2026-10-31 14:37:34',NULL),('ip_throttle_limit_users','15','2026-10-31 14:37:34',NULL),('lockout_duration_admins','30','2026-10-31 14:37:34',NULL),('lockout_duration_users','15','2026-10-31 14:37:34',NULL),('lockout_enabled_admins','1','2026-10-31 14:37:34',NULL),('lockout_enabled_users','1','2026-10-31 14:37:34',NULL),('lockout_max_attempts_admins','4','2026-10-31 14:37:34',NULL),('lockout_max_attempts_users','5','2026-10-31 14:37:34',NULL),('lockout_window_admins','15','2026-10-31 14:37:34',NULL),('lockout_window_users','15','2026-10-31 14:37:34',NULL),('session_generation','1','2026-10-31 14:37:34',NULL),('session_timeout_admins','15','2026-10-31 14:37:34',NULL),('session_timeout_users','15','2026-11-24 14:34:35',NULL);
/*!40000 ALTER TABLE `security_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `user_security_answers`
--

DROP TABLE IF EXISTS `user_security_answers`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `user_security_answers` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `question_index` tinyint unsigned NOT NULL COMMENT 'Index into canonical 8-question bank (1-8)',
  `answer_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'bcrypt of normalized lowercase answer',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_question` (`user_id`,`question_index`),
  CONSTRAINT `fk_usa_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `user_security_answers`
--

LOCK TABLES `user_security_answers` WRITE;
/*!40000 ALTER TABLE `user_security_answers` DISABLE KEYS */;
INSERT INTO `user_security_answers` VALUES (7,15,1,'$2y$10$pQQNwsm2n5HrgvUWYs/IWeUM94cQpKGX8o8Jc8sg8hdizByd8//Zi','2026-11-25 20:41:58','2026-11-25 20:41:58'),(8,15,4,'$2y$10$dpHo2isOir.mtBP.VsDDbeZlpyZFrX5gz2TLMOErOVbkTw1Sm1BiS','2026-11-25 20:41:58','2026-11-25 20:41:58'),(9,15,7,'$2y$10$p4l9UfD0hew5XXET/0DM3efLPZ/LD023jrKN6L7z/GOTFyqpeiNSG','2026-11-25 20:41:58','2026-11-25 20:41:58'),(10,16,1,'$2y$10$kOY/6LpijVdHFMKgH/bXT.E19wA3TcumXQYX8PLHXRaoCIWZkDwUS','2026-11-25 20:41:58','2026-11-25 20:41:58'),(11,16,3,'$2y$10$or5.vav2qn6Hy6hcNrvnmuE87gpJdFY/EubEDSLQjyGY0zaKL2zn6','2026-11-25 20:41:59','2026-11-25 20:41:59'),(12,16,8,'$2y$10$LH7imfPtvubNwjOS.OzYZ.G57CthvBIaUCzZBri3.T6y1gy.fMVrC','2026-11-25 20:41:59','2026-11-25 20:41:59');
/*!40000 ALTER TABLE `user_security_answers` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `users`
--

DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE `users` (
  `id` int NOT NULL AUTO_INCREMENT,
  `id_number` varchar(15) COLLATE utf8mb4_unicode_ci NOT NULL,
  `student_id` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Student ID (e.g. 2021-0281) or Employee ID (e.g. EMP-2024)',
  `full_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `first_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `middle_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `family_name` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `name_ext` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `birthdate` date DEFAULT NULL,
  `age` tinyint unsigned DEFAULT NULL,
  `dpa_consent` tinyint(1) NOT NULL DEFAULT '0',
  `dpa_consent_timestamp` datetime DEFAULT NULL,
  `dpa_consent_ip` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Official CSU email (@carsu.edu.ph or @csucc.edu.ph)',
  `username` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Handbook username (unique, 6???20 chars); currently NULL for legacy rows',
  `phone_encrypted` varbinary(255) DEFAULT NULL,
  `phone_iv` varbinary(16) DEFAULT NULL,
  `phone_tag` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone_bindex` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `address_encrypted` blob,
  `address_iv` varbinary(16) DEFAULT NULL,
  `address_tag` varbinary(16) DEFAULT NULL,
  `key_version` tinyint unsigned NOT NULL DEFAULT '1',
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Hashed password using PHP password_hash()',
  `campus` enum('Main','Cabadbaran') COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'Auto-derived from email domain server-side',
  `role` enum('student','faculty_staff') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'student' COMMENT 'User type',
  `department` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'College at the user''s campus (registration Department field); NULL if not given',
  `status` enum('active','suspended','pending','inactive') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pending' COMMENT 'Account status: pending = unverified OTP, active = verified, suspended = admin locked, inactive = unverified expired',
  `privacy_consent_at` timestamp NULL DEFAULT NULL COMMENT 'Timestamp when user agreed to Data Privacy Act of 2012',
  `privacy_consent_ip` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Client IP address during privacy consent acceptance',
  `privacy_consent_version` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Policy version accepted e.g. v1.0-2026',
  `last_login` timestamp NULL DEFAULT NULL COMMENT 'Timestamp of most recent successful login',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `purok` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `barangay` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `municipality` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `province` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `country` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `zip_code` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `year_level` varchar(5) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  PRIMARY KEY (`id_number`),
  UNIQUE KEY `student_id` (`student_id`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `uq_users_internal_id` (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  KEY `idx_email` (`email`),
  KEY `idx_campus` (`campus`),
  KEY `idx_role` (`role`),
  KEY `idx_users_status` (`status`),
  KEY `idx_users_phone_bindex` (`phone_bindex`)
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `users`
--

LOCK TABLES `users` WRITE;
/*!40000 ALTER TABLE `users` DISABLE KEYS */;
INSERT INTO `users` VALUES (8,'1111-1111','1111-1111','Vhen Ian Balsicas',NULL,NULL,NULL,NULL,NULL,NULL,0,NULL,NULL,'one@csucc.edu.ph',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,1,'$2y$10$jGBSfiyLVOoU6rlCJxg8gubjrw3liM2GECx4d./Sb18e3oec9MaiW','Cabadbaran','student','College of Engineering and Information Technology','active',NULL,NULL,NULL,NULL,'2026-10-29 06:33:00','2026-11-01 17:11:05',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(3,'123-12345','123-12345','Vhen Ian Balsicas',NULL,NULL,NULL,NULL,NULL,NULL,0,NULL,NULL,'balsicas@csucc.edu.ph',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,1,'$2y$10$/HZErV8ZKOqiLKW0J2.FOuuSWDhwA0SIRSE6Vi01Sp0qjE5tLS1N2','Cabadbaran','student',NULL,'active',NULL,NULL,NULL,NULL,'2026-10-13 13:12:07','2026-11-01 17:11:05',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(1,'2021-0281','2021-0281','Juan Dela Cruz',NULL,NULL,NULL,NULL,NULL,NULL,0,NULL,NULL,'juan@carsu.edu.ph',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,1,'$2y$10$grjRlQ/aS0WXwCgRUuEsc.TNgLWAPKx504o4MyFV.EH35hgBawt1u','Main','student','College of Computing and Information Sciences','active',NULL,NULL,NULL,NULL,'2026-10-13 12:47:05','2026-11-01 17:11:05',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(4,'2022-0452','2022-0452','Maria Clara Santos',NULL,NULL,NULL,NULL,NULL,NULL,0,NULL,NULL,'mc.santos@carsu.edu.ph',NULL,_binary 'alCsVmsVBFpYH8g=',_binary 'E/LNxN3iD17PjOsD','XxDPVicXUvIfWUTb','da4926d46aa8bb4c8505d9dd65f62b0d323a6b80b0b27bc47fa2303786c32491',NULL,NULL,NULL,1,'$2y$10$64fU3bC1N2mO4k5l6m7n8u9v0w1x2y3z4a5b6c7d8e9f0g1h2i3j4','Main','student','College of Mathematics and Natural Sciences','active',NULL,NULL,NULL,NULL,'2026-10-13 15:04:29','2026-11-05 10:56:53',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(5,'2023-1108','2023-1108','Joshua Kyle Ramos',NULL,NULL,NULL,NULL,NULL,NULL,0,NULL,NULL,'jk.ramos@carsu.edu.ph',NULL,_binary 'cO4qVyk/kHnGOJM=',_binary 'TD0wXA0/7+X8Zh/K','IP4CKyrlY80kAHvO','5a9e08c233865a77f715516d12b4386b81db30c7eebb639c8a87ba1128730631',NULL,NULL,NULL,1,'$2y$10$64fU3bC1N2mO4k5l6m7n8u9v0w1x2y3z4a5b6c7d8e9f0g1h2i3j4','Main','student','College of Forestry and Environmental Sciences','active',NULL,NULL,NULL,NULL,'2026-10-13 15:04:29','2026-11-05 10:56:53',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(7,'2024-0199','2024-0199','Mark Lester Datu',NULL,NULL,NULL,NULL,NULL,NULL,0,NULL,NULL,'ml.datu@csucc.edu.ph',NULL,_binary 'y9Jv9UcotoSRSaQ=',_binary 'xvZcsHC6fsRzZjKu','0+7fA2N+InqQS5hJ','d206a6d7cd6626e0fa32af5fdeaf434b408a44c7398fcd6d40d359c5fc695405',NULL,NULL,NULL,1,'$2y$10$64fU3bC1N2mO4k5l6m7n8u9v0w1x2y3z4a5b6c7d8e9f0g1h2i3j4','Cabadbaran','student','College of Industrial Technology','suspended',NULL,NULL,NULL,NULL,'2026-10-13 15:04:29','2026-11-05 10:56:53',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(15,'2026-0335','2026-0335','Demo Student One',NULL,NULL,NULL,NULL,NULL,NULL,0,NULL,NULL,'student1@carsu.edu.ph','student1',NULL,NULL,NULL,NULL,NULL,NULL,NULL,1,'$2y$10$iMq1fhd1KJ12WuNEU.8Uzukd4Hx2Jr4CGZDQWLy.PbIhar1hB0BFS','Main','student',NULL,'active',NULL,NULL,NULL,NULL,'2026-11-25 12:17:39','2026-11-25 12:45:11',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(16,'2026-0336','2026-0336','Demo Student Two',NULL,NULL,NULL,NULL,NULL,NULL,0,NULL,NULL,'student2@carsu.edu.ph','student2',NULL,NULL,NULL,NULL,NULL,NULL,NULL,1,'$2y$10$r.BLUjdwFLevalb0Ain5G./0Q7DZfXYdIeo7UlBlzwzbdqrFGqm5m','Main','student',NULL,'active',NULL,NULL,NULL,NULL,'2026-11-25 12:17:39','2026-11-25 12:41:42',NULL,NULL,NULL,NULL,NULL,NULL,NULL),(11,'2026-0999','2026-0999','Rehearsal Test Account',NULL,NULL,NULL,NULL,NULL,NULL,1,'2026-11-07 12:48:15','::1','gp.rehearsal.999@carsu.edu.ph',NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL,1,'$2y$10$CYzvbBEpAm1IS5kWycUAP.wvzoP90auAnhUxIozFnLosX41M9HBRe','Main','student','College of Computing and Information Sciences','active','2026-11-07 04:48:15','::1','v1.0-2026',NULL,'2026-11-07 11:48:15','2026-11-07 11:48:18',NULL,NULL,NULL,NULL,NULL,NULL,NULL);
/*!40000 ALTER TABLE `users` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-25 20:54:51
