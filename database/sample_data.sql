-- ============================================================================
-- sample_data.sql — GP Collective Comprehensive Seed & Sample Data
-- Designed for Caraga State University (Main & Cabadbaran Campuses)
-- Safe to run multiple times (idempotent with INSERT IGNORE / ON DUPLICATE KEY)
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;
USE `gp_collective`;

-- ----------------------------------------------------------------------------
-- 1. CATEGORIES
-- ----------------------------------------------------------------------------
INSERT INTO `categories` (`id`, `name`, `slug`, `description`) VALUES
(1, 'Apparel & Uniforms',      'apparel-uniforms',      'CSU Hoodies, College Shirts, PE Uniforms, and Lanyards'),
(2, 'Stationery & Supplies',   'stationery-supplies',   'Campus Notebooks, Pens, Folders, and Academic Essentials'),
(3, 'Drinkware & Accessories', 'drinkware-accessories', 'Insulated Tumblers, Mugs, Tote Bags, and Pins'),
(4, 'Bags & Totes',            'bags-totes',            'Official Campus Backpacks, Drawstrings, and Canvas Totes'),
(5, 'Campus Pins & Patches',   'campus-pins-patches',   'Collectible Enamel Pins, Embroidered Crest Patches, and Stickers')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `description` = VALUES(`description`);

-- ----------------------------------------------------------------------------
-- 2. USERS (CSU Main & Cabadbaran Campus Students & Faculty)
-- Password for all sample users: Password@123 ($2y$10$qR1mJmN484jS2y4d81x6nO918hV597iL5xYp4L2iTq8GkR8R3VjSm or standard hash)
-- ----------------------------------------------------------------------------
INSERT INTO `users` (`id`, `student_id`, `full_name`, `email`, `phone_number`, `password`, `campus`, `role`, `course`, `department`, `status`) VALUES
(1, '2021-0281', 'Juan Dela Cruz', 'juan@carsu.edu.ph', '09123456789', '$2y$10$64fU3bC1N2mO4k5l6m7n8u9v0w1x2y3z4a5b6c7d8e9f0g1h2i3j4', 'Main', 'student', 'BS Information Technology', NULL, 'active'),
(2, 'EMP-2024-001', 'Prof. Alan Turing', 'aturing@csucc.edu.ph', '09187654321', '$2y$10$64fU3bC1N2mO4k5l6m7n8u9v0w1x2y3z4a5b6c7d8e9f0g1h2i3j4', 'Cabadbaran', 'faculty_staff', NULL, 'College of Engineering & Technology', 'active'),
(3, '123-12345', 'Vhen Ian Balsicas', 'balsicas@csucc.edu.ph', '09223344556', '$2y$10$64fU3bC1N2mO4k5l6m7n8u9v0w1x2y3z4a5b6c7d8e9f0g1h2i3j4', 'Cabadbaran', 'student', 'BS Computer Science', NULL, 'active'),
(4, '2022-0452', 'Maria Clara Santos', 'mc.santos@carsu.edu.ph', '09171234567', '$2y$10$64fU3bC1N2mO4k5l6m7n8u9v0w1x2y3z4a5b6c7d8e9f0g1h2i3j4', 'Main', 'student', 'BS Biology', NULL, 'active'),
(5, '2023-1108', 'Joshua Kyle Ramos', 'jk.ramos@carsu.edu.ph', '09289876543', '$2y$10$64fU3bC1N2mO4k5l6m7n8u9v0w1x2y3z4a5b6c7d8e9f0g1h2i3j4', 'Main', 'student', 'BS Forestry', NULL, 'active'),
(6, 'EMP-2019-042', 'Dr. Elena Rosal', 'erosal@carsu.edu.ph', '09395551234', '$2y$10$64fU3bC1N2mO4k5l6m7n8u9v0w1x2y3z4a5b6c7d8e9f0g1h2i3j4', 'Main', 'faculty_staff', NULL, 'College of Education', 'active'),
(7, '2024-0199', 'Mark Lester Datu', 'ml.datu@csucc.edu.ph', '09458889900', '$2y$10$64fU3bC1N2mO4k5l6m7n8u9v0w1x2y3z4a5b6c7d8e9f0g1h2i3j4', 'Cabadbaran', 'student', 'BS Industrial Technology', NULL, 'suspended')
ON DUPLICATE KEY UPDATE `full_name` = VALUES(`full_name`), `status` = VALUES(`status`);

-- ----------------------------------------------------------------------------
-- 3. PRODUCTS (Including Normal, Low-Stock, and Archived Items)
-- ----------------------------------------------------------------------------
INSERT INTO `products` (`id`, `category_id`, `name`, `slug`, `description`, `price`, `stock_quantity`, `low_stock_threshold`, `campus`, `image_path`, `is_active`, `is_archived`) VALUES
(1, 1, 'CSU Official Gold & Green Lanyard', 'csu-official-lanyard', 'Premium woven lanyard featuring official Caraga State University branding and heavy-duty metal clip.', 120.00, 150, 20, 'Both', 'assets/products/lanyard.png', 1, 0),
(2, 1, 'CSU Heritage Hoodie (Navy Blue)', 'csu-heritage-hoodie', 'Ultra-soft fleece hoodie with embroidered CSU seal. Perfect for cool campus days.', 750.00, 45, 15, 'Main', 'assets/products/hoodie.png', 1, 0),
(3, 3, 'CSU Stainless Tumbler (750ml)', 'csu-stainless-tumbler', 'Double-wall vacuum insulated water bottle. Keeps drinks cold for up to 24 hours.', 450.00, 4, 10, 'Both', 'assets/products/tumbler.png', 1, 0),
(4, 2, 'Gold & Green Spiral Notebook (A5)', 'csu-spiral-notebook', '100-page lined notebook with durable plastic cover and CSU logo watermark.', 85.00, 200, 25, 'Both', 'assets/products/notebook.png', 1, 0),
(5, 4, 'CSU Eco Canvas Tote Bag', 'csu-eco-canvas-tote', 'Sturdy 12oz natural cotton canvas tote featuring the iconic CSU Gold and Green crest.', 220.00, 8, 15, 'Both', 'assets/products/totebag.png', 1, 0),
(6, 5, 'CSU Golden Eagles Enamel Pin', 'csu-golden-eagles-pin', 'Die-cast metal gold-plated collector pin. Suitable for graduation caps, jackets, and ID lanyards.', 95.00, 6, 20, 'Both', 'assets/products/pin.png', 1, 0),
(7, 1, 'CSU Forest Green Polo Shirt', 'csu-forest-green-polo', 'Breathable pique cotton campus polo with embroidered CSU monogram on left chest.', 480.00, 32, 10, 'Main', 'assets/products/polo.png', 1, 0),
(8, 3, 'CSU Frosted Glass Coffee Mug', 'csu-frosted-glass-mug', 'Heavy-base 11oz frosted glass mug with wrap-around Caraga State University seal.', 195.00, 0, 10, 'Cabadbaran', 'assets/products/mug.png', 1, 0),
(9, 1, 'CSU Vintage 2024 Centennial Jersey', 'csu-vintage-jersey', 'Commemorative athletic jersey. Discontinued collector edition.', 550.00, 0, 10, 'Both', 'assets/products/jersey.png', 0, 1)
ON DUPLICATE KEY UPDATE
  `stock_quantity` = VALUES(`stock_quantity`),
  `low_stock_threshold` = VALUES(`low_stock_threshold`),
  `is_active` = VALUES(`is_active`),
  `is_archived` = VALUES(`is_archived`);

-- ----------------------------------------------------------------------------
-- 4. ORDERS (Diverse statuses across Main & Cabadbaran)
-- ----------------------------------------------------------------------------
INSERT INTO `orders` (`id`, `order_number`, `user_id`, `total_amount`, `payment_method`, `payment_status`, `order_status`, `pickup_campus`, `notes`, `created_at`) VALUES
(1, 'GPC-2026-0001', 1, 870.00,  'Cash on Pickup', 'paid',    'completed',        'Main',       'Will pick up at Student Council Office during lunch.', '2026-10-01 10:15:00'),
(2, 'GPC-2026-0002', 2, 450.00,  'GCash',          'paid',    'completed',        'Cabadbaran', 'Faculty pickup at CET Dean office.',                  '2026-10-03 14:30:00'),
(3, 'GPC-2026-0003', 3, 315.00,  'Maya',           'paid',    'ready_for_pickup', 'Cabadbaran', 'Ready at the Cabadbaran bookstore counter.',         '2026-10-08 09:20:00'),
(4, 'GPC-2026-0004', 4, 750.00,  'Cash on Pickup', 'pending', 'processing',       'Main',       'Please prepare size L if possible.',                  '2026-10-10 11:45:00'),
(5, 'GPC-2026-0005', 5, 240.00,  'Cash on Pickup', 'pending', 'pending',          'Main',       'First-time ordering campus merch.',                  '2026-10-12 16:05:00'),
(6, 'GPC-2026-0006', 6, 960.00,  'GCash',          'paid',    'completed',        'Main',       'Faculty bulk order for department seminar.',         '2026-10-12 08:50:00'),
(7, 'GPC-2026-0007', 3, 195.00,  'Cash on Pickup', 'pending', 'cancelled',        'Cabadbaran', 'Cancelled by customer due to schedule conflict.',    '2026-10-13 13:10:00'),
(8, 'GPC-2026-0008', 1, 315.00,  'Maya',           'paid',    'pending',          'Main',       'Urgent for upcoming university sports fest.',        '2026-10-13 19:40:00')
ON DUPLICATE KEY UPDATE
  `total_amount`   = VALUES(`total_amount`),
  `payment_status` = VALUES(`payment_status`),
  `order_status`   = VALUES(`order_status`),
  `pickup_campus`  = VALUES(`pickup_campus`);

-- ----------------------------------------------------------------------------
-- 5. ORDER ITEMS (Purchased Items Line Detail)
-- ----------------------------------------------------------------------------
INSERT INTO `order_items` (`id`, `order_id`, `product_id`, `quantity`, `unit_price`, `subtotal`) VALUES
-- Order 1: 1 Hoodie + 1 Lanyard = 750 + 120 = 870
(1, 1, 2, 1, 750.00, 750.00),
(2, 1, 1, 1, 120.00, 120.00),
-- Order 2: 1 Tumbler = 450
(3, 2, 3, 1, 450.00, 450.00),
-- Order 3: 1 Tote Bag + 1 Pin = 220 + 95 = 315
(4, 3, 5, 1, 220.00, 220.00),
(5, 3, 6, 1,  95.00,  95.00),
-- Order 4: 1 Hoodie = 750
(6, 4, 2, 1, 750.00, 750.00),
-- Order 5: 2 Lanyards = 240
(7, 5, 1, 2, 120.00, 240.00),
-- Order 6: 2 Polo Shirts = 960
(8, 6, 7, 2, 480.00, 960.00),
-- Order 7: 1 Mug = 195
(9, 7, 8, 1, 195.00, 195.00),
-- Order 8: 1 Tote Bag + 1 Pin = 315
(10, 8, 5, 1, 220.00, 220.00),
(11, 8, 6, 1,  95.00,  95.00)
ON DUPLICATE KEY UPDATE `quantity` = VALUES(`quantity`), `subtotal` = VALUES(`subtotal`);

-- ----------------------------------------------------------------------------
-- 6. REVIEWS (Product Ratings & Moderation Flags)
-- ----------------------------------------------------------------------------
INSERT INTO `reviews` (`id`, `product_id`, `user_id`, `rating`, `comment`, `is_hidden`, `created_at`) VALUES
(1, 1, 1, 5, 'The woven material is superb! Sturdy buckle and the CSU gold color looks authentic.', 0, '2026-10-02 11:30:00'),
(2, 2, 1, 5, 'Very thick and warm hoodie. The embroidered seal is top-tier quality.', 0, '2026-10-02 11:35:00'),
(3, 3, 2, 4, 'Keeps my coffee hot throughout my 3-hour lecture. Very satisfied.', 0, '2026-10-04 16:00:00'),
(4, 5, 3, 5, 'Spacious tote bag! Fits my laptop and notebook easily.', 0, '2026-10-09 10:15:00'),
(5, 7, 6, 4, 'Comfortable polo shirt for daily faculty wear. Size runs slightly large.', 0, '2026-10-12 17:20:00'),
(6, 6, 3, 2, 'Inappropriate review text containing promotional link (test moderation).', 1, '2026-10-13 09:00:00')
ON DUPLICATE KEY UPDATE `rating` = VALUES(`rating`), `comment` = VALUES(`comment`), `is_hidden` = VALUES(`is_hidden`);

-- ----------------------------------------------------------------------------
-- 7. ADMIN ACTIVITY LOG (Audit Trail)
-- ----------------------------------------------------------------------------
INSERT INTO `admin_activity_log` (`id`, `admin_id`, `action`, `target_type`, `target_id`, `detail`, `ip_address`, `created_at`) VALUES
(1, 3, 'order_status_updated', 'order', 1, 'Order GPC-2026-0001 marked completed. Payment confirmed: Cash on Pickup.', '127.0.0.1', '2026-10-01 10:45:00'),
(2, 3, 'order_status_updated', 'order', 2, 'Order GPC-2026-0002 marked completed. Picked up at Cabadbaran CET office.', '127.0.0.1', '2026-10-03 15:10:00'),
(3, 3, 'product_stock_adjusted', 'product', 3, 'Adjusted stock quantity for CSU Stainless Tumbler from 10 to 4 (Low stock alert triggered).', '127.0.0.1', '2026-10-05 08:30:00'),
(4, 3, 'order_status_updated', 'order', 3, 'Order GPC-2026-0003 status changed to ready_for_pickup.', '127.0.0.1', '2026-10-08 14:00:00'),
(5, 3, 'review_hidden', 'review', 6, 'Flagged and hid review #6 due to spam link violation.', '127.0.0.1', '2026-10-13 09:30:00'),
(6, 3, 'order_status_updated', 'order', 7, 'Order GPC-2026-0007 marked cancelled upon student request.', '127.0.0.1', '2026-10-13 13:15:00')
ON DUPLICATE KEY UPDATE `action` = VALUES(`action`), `detail` = VALUES(`detail`);

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- END OF SAMPLE DATA SEED
-- ============================================================================
