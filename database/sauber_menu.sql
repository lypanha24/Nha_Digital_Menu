-- ==========================================================
-- Sauber Digital Menu — MySQL Database Schema & Sample Data
-- Charset: utf8mb4 (Full Khmer Unicode Support)
-- ==========================================================

CREATE DATABASE IF NOT EXISTS `sauber_digital_menu`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `sauber_digital_menu`;

-- 1. Admins Table
CREATE TABLE IF NOT EXISTS `admins` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(60) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `role` ENUM('owner', 'staff') NOT NULL DEFAULT 'owner',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Dining Tables
CREATE TABLE IF NOT EXISTS `dining_tables` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `table_code` VARCHAR(30) NOT NULL UNIQUE,
  `table_name` VARCHAR(80) NOT NULL,
  `seats` TINYINT UNSIGNED NOT NULL DEFAULT 4,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Categories
CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `name_km` VARCHAR(100) NOT NULL,
  `name_en` VARCHAR(100) NOT NULL,
  `icon` VARCHAR(20) NOT NULL DEFAULT '🍽️',
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Menu Items
CREATE TABLE IF NOT EXISTS `menu_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `category_id` INT UNSIGNED NOT NULL,
  `name_km` VARCHAR(150) NOT NULL,
  `name_en` VARCHAR(150) NOT NULL,
  `description_km` VARCHAR(255) DEFAULT '',
  `description_en` VARCHAR(255) DEFAULT '',
  `price` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  `image_url` VARCHAR(500) DEFAULT '',
  `is_available` TINYINT(1) NOT NULL DEFAULT 1,
  `is_popular` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_menu_category`
    FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Orders
CREATE TABLE IF NOT EXISTS `orders` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `order_code` VARCHAR(32) NOT NULL UNIQUE,
  `table_code` VARCHAR(30) NOT NULL,
  `customer_note` TEXT NULL,
  `total_amount` DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
  `status` ENUM('PENDING', 'PREPARING', 'READY', 'SERVED', 'PAID', 'CANCELLED') NOT NULL DEFAULT 'PENDING',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_orders_status` (`status`),
  INDEX `idx_orders_table` (`table_code`),
  INDEX `idx_orders_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Order Items
CREATE TABLE IF NOT EXISTS `order_items` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `order_id` INT UNSIGNED NOT NULL,
  `menu_item_id` INT UNSIGNED NULL,
  `item_name_km` VARCHAR(150) NOT NULL,
  `item_name_en` VARCHAR(150) NOT NULL,
  `unit_price` DECIMAL(10, 2) NOT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `item_note` VARCHAR(255) DEFAULT '',
  `subtotal` DECIMAL(10, 2) NOT NULL,
  CONSTRAINT `fk_order_items_order`
    FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Service Alerts (Call Staff / Request Bill / Water)
CREATE TABLE IF NOT EXISTS `service_alerts` (
  `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `table_code` VARCHAR(30) NOT NULL,
  `alert_type` ENUM('CALL_STAFF', 'REQUEST_BILL', 'WATER', 'OTHER') NOT NULL DEFAULT 'CALL_STAFF',
  `message` VARCHAR(255) DEFAULT '',
  `status` ENUM('OPEN', 'RESOLVED') NOT NULL DEFAULT 'OPEN',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `resolved_at` TIMESTAMP NULL DEFAULT NULL,
  INDEX `idx_alerts_status` (`status`),
  INDEX `idx_alerts_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==========================================================
-- Sample Seed Data (Demo Menu & Tables)
-- Note: Default Admin (admin / admin123) is auto-created on first visit to /admin/login.php
-- ==========================================================

INSERT INTO `dining_tables` (`table_code`, `table_name`, `seats`) VALUES
('T01', 'តុទី ០១ (Table 01)', 4),
('T02', 'តុទី ០២ (Table 02)', 4),
('T03', 'តុទី ០៣ (Table 03)', 2),
('T04', 'តុទី ០៤ (Table 04)', 6),
('VIP01', 'បន្ទប់ VIP 01', 8)
ON DUPLICATE KEY UPDATE `table_name` = VALUES(`table_name`);

INSERT INTO `categories` (`id`, `name_km`, `name_en`, `icon`, `sort_order`) VALUES
(1, 'កាហ្វេពិសេស', 'Signature Coffee', '☕', 1),
(2, 'តែ និង ភេសជ្ជៈត្រជាក់', 'Tea & Cold Drinks', '🧋', 2),
(3, 'អាហារពេលព្រឹក និង ថ្ងៃត្រង់', 'Main Dishes', '🍛', 3),
(4, 'នំ និង បង្អែម', 'Bakery & Desserts', '🥐', 4)
ON DUPLICATE KEY UPDATE `name_km` = VALUES(`name_km`);

INSERT INTO `menu_items` (`category_id`, `name_km`, `name_en`, `description_km`, `description_en`, `price`, `image_url`, `is_available`, `is_popular`) VALUES
(1, 'អាយស៍ឡាតេ ពិសេស', 'Sauber Iced Latte', 'កាហ្វេអារ៉ាប៊ីកា លាយទឹកដោះគោស្រស់ រសជាតិឈ្ងុយឆ្ងាញ់', 'Double shot Arabica espresso with silky fresh milk', 2.75, 'https://images.unsplash.com/photo-1517701550927-30cf4ba1dba5?auto=format&fit=crop&w=600&q=80', 1, 1),
(1, 'អាមេរិកាណូ ទឹកកក', 'Iced Americano', 'កាហ្វេខ្មៅត្រជាក់ ស្រស់ស្រាយពេញមួយថ្ងៃ', 'Bold espresso over crystal ice and filtered water', 2.25, 'https://images.unsplash.com/photo-1514432324607-a09d9b4aefdd?auto=format&fit=crop&w=600&q=80', 1, 0),
(1, 'កាហ្វេទឹកដោះគោខាប់', 'Khmer Iced Coffee', 'កាហ្វេលីងបុរាណ លាយទឹកដោះគោខាប់ ផ្អែមល្មម', 'Traditional dark roast with sweetened condensed milk', 2.00, 'https://images.unsplash.com/photo-1461023058943-07fcbe16d735?auto=format&fit=crop&w=600&q=80', 1, 1),
(2, 'ម៉ាត់ឆា ឡាតេ', 'Uji Matcha Latte', 'ម្សៅតែបៃតងជប៉ុនសុទ្ធ លាយទឹកដោះគោស្រស់', 'Ceremonial Japanese matcha whisked with creamy milk', 3.25, 'https://images.unsplash.com/photo-1515823064-d6e0c04616a7?auto=format&fit=crop&w=600&q=80', 1, 1),
(2, 'តែក្រូចឆ្មារ ទឹកឃ្មុំ', 'Honey Lemon Iced Tea', 'តែខ្មៅឆុងថ្មីៗ លាយក្រូចឆ្មារស្រស់ និងទឹកឃ្មុំធម្មជាតិ', 'Freshly brewed black tea with wild honey and lime', 2.50, 'https://images.unsplash.com/photo-1556679343-c7306c1976bc?auto=format&fit=crop&w=600&q=80', 1, 0),
(3, 'បាយឡុកឡាក់សាច់គោ', 'Beef Lok Lak Rice', 'សាច់គោផុយឆាពិសេស ជាមួយពងទាចៀន និងទឹកម្រេចកំពត', 'Tender wok-seared beef with fried egg & Kampot pepper lime dip', 5.50, 'https://images.unsplash.com/photo-1544025162-d76694265947?auto=format&fit=crop&w=600&q=80', 1, 1),
(3, 'មីឆាសាច់គោបន្លែ', 'Stir-Fried Beef Noodles', 'មីឆាហុយៗ សាច់គោស្រស់ និងបន្លែខៀវស្រួយ', 'Savory wok-tossed noodles with marinated beef & greens', 4.50, 'https://images.unsplash.com/photo-1585032226651-759b368d7246?auto=format&fit=crop&w=600&q=80', 1, 0),
(3, 'បាយឆាគ្រឿងសមុទ្រ', 'Seafood Fried Rice', 'បាយឆាបង្គា និងមឹកស្រស់ រសជាតិឈ្ងុយឆ្ងាញ់', 'Jasmine fried rice with fresh shrimp, squid, and egg', 5.00, 'https://images.unsplash.com/photo-1603133872878-684f208fb84b?auto=format&fit=crop&w=600&q=80', 1, 0),
(4, 'នំក្រូសង់ ប៊័រស្រស់', 'French Butter Croissant', 'នំដុតថ្មីៗរៀងរាល់ព្រឹក ស្រួយខាងក្រៅ ទន់ខាងក្នុង', 'Flaky golden butter croissant baked fresh daily', 2.50, 'https://images.unsplash.com/photo-1555507036-ab1f4038808a?auto=format&fit=crop&w=600&q=80', 1, 1),
(4, 'នំខេក ឈីសដុត', 'Burnt Basque Cheesecake', 'នំឈីសទន់រលោង មិនផ្អែមពេក ស៊ីគ្នាជាមួយកាហ្វេ', 'Creamy caramelized Basque cheesecake slice', 3.75, 'https://images.unsplash.com/photo-1533134242443-d4fd215305ad?auto=format&fit=crop&w=600&q=80', 1, 0);
