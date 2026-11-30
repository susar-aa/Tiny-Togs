-- ========================================================
-- Tiny Togs Production Database Deployment Script
-- Target Domain: tinytogs.trycurtiss.com
-- Database: tiny_togs
-- User: tiny_togs
-- ========================================================

CREATE DATABASE IF NOT EXISTS `tiny_togs`
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE `tiny_togs`;

SET FOREIGN_KEY_CHECKS = 0;

-- --------------------------------------------------------
-- Table: `divisions`
-- --------------------------------------------------------
DROP TABLE IF EXISTS `divisions`;
CREATE TABLE `divisions` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_divisions_name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: `categories`
-- --------------------------------------------------------
DROP TABLE IF EXISTS `categories`;
CREATE TABLE `categories` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `division_id` int(10) unsigned NOT NULL,
  `category_name` varchar(100) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_categories_division_id` (`division_id`),
  KEY `idx_categories_div_active` (`division_id`,`is_active`),
  CONSTRAINT `fk_categories_division` FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=1009 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: `subcategories`
-- --------------------------------------------------------
DROP TABLE IF EXISTS `subcategories`;
CREATE TABLE `subcategories` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `category_id` int(10) unsigned NOT NULL,
  `subcategory_name` varchar(100) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_subcategories_category_id` (`category_id`),
  KEY `idx_subcategories_cat_active` (`category_id`,`is_active`),
  CONSTRAINT `fk_subcategories_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: `expenses`
-- --------------------------------------------------------
DROP TABLE IF EXISTS `expenses`;
CREATE TABLE `expenses` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `division_id` int(10) unsigned NOT NULL,
  `category_id` int(10) unsigned NOT NULL,
  `subcategory_id` int(10) unsigned DEFAULT NULL,
  `expense_date` date NOT NULL,
  `description` text NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `payment_method` enum('Cash','Bank Transfer','Cheque','Petty Cash') NOT NULL,
  `payee_name` varchar(150) DEFAULT NULL,
  `cheque_number` varchar(50) DEFAULT NULL,
  `cheque_bank_name` varchar(100) DEFAULT NULL,
  `cheque_date` date DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_expenses_division` (`division_id`),
  KEY `idx_expenses_category` (`category_id`),
  KEY `idx_expenses_subcategory` (`subcategory_id`),
  KEY `idx_expenses_date` (`expense_date`),
  KEY `idx_expenses_payment_method` (`payment_method`),
  KEY `idx_expenses_deleted_at` (`deleted_at`),
  KEY `idx_expenses_div_date_deleted` (`division_id`,`expense_date`,`deleted_at`),
  KEY `idx_expenses_div_del_date` (`division_id`,`deleted_at`,`expense_date`),
  KEY `idx_expenses_payee` (`payee_name`),
  KEY `idx_expenses_del_date_amount` (`deleted_at`,`expense_date`,`amount`),
  CONSTRAINT `fk_expenses_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_expenses_division` FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_expenses_subcategory` FOREIGN KEY (`subcategory_id`) REFERENCES `subcategories` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=10082 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: `petty_cash_settings`
-- --------------------------------------------------------
DROP TABLE IF EXISTS `petty_cash_settings`;
CREATE TABLE `petty_cash_settings` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `opening_balance` decimal(12,2) NOT NULL DEFAULT 0.00,
  `opening_date` date NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=1001 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: `petty_cash_transactions`
-- --------------------------------------------------------
DROP TABLE IF EXISTS `petty_cash_transactions`;
CREATE TABLE `petty_cash_transactions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `transaction_date` date NOT NULL,
  `transaction_type` enum('Addition','Expense') NOT NULL,
  `division_id` int(10) unsigned DEFAULT NULL,
  `expense_id` bigint(20) unsigned DEFAULT NULL,
  `description` text NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pct_date` (`transaction_date`),
  KEY `idx_pct_type` (`transaction_type`),
  KEY `idx_pct_division` (`division_id`),
  KEY `idx_pct_expense` (`expense_id`),
  KEY `idx_pct_date_type` (`transaction_date`,`transaction_type`),
  KEY `idx_pct_type_date_amount` (`transaction_type`,`transaction_date`,`amount`),
  CONSTRAINT `fk_pct_division` FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_pct_expense` FOREIGN KEY (`expense_id`) REFERENCES `expenses` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=10047 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: `audit_logs`
-- --------------------------------------------------------
DROP TABLE IF EXISTS `audit_logs`;
CREATE TABLE `audit_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `action` varchar(50) NOT NULL,
  `table_name` varchar(50) NOT NULL,
  `record_id` bigint(20) unsigned NOT NULL,
  `division_id` int(10) unsigned DEFAULT NULL,
  `changed_fields` text DEFAULT NULL,
  `summary` varchar(255) DEFAULT NULL,
  `old_values` longtext DEFAULT NULL,
  `new_values` longtext DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_table_record` (`table_name`,`record_id`),
  KEY `idx_audit_created_at` (`created_at`),
  KEY `idx_audit_division` (`division_id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_date_table` (`created_at`,`table_name`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=176 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: `app_settings`
-- --------------------------------------------------------
DROP TABLE IF EXISTS `app_settings`;
CREATE TABLE `app_settings` (
  `setting_key` varchar(50) NOT NULL,
  `setting_value` text NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: `users`
-- --------------------------------------------------------
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_users_username` (`username`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: `login_attempts`
-- --------------------------------------------------------
DROP TABLE IF EXISTS `login_attempts`;
CREATE TABLE `login_attempts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(45) NOT NULL,
  `username` varchar(50) NOT NULL,
  `attempted_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_login_attempts_lookup` (`ip_address`,`attempted_at`)
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: `portal_users`
-- --------------------------------------------------------
DROP TABLE IF EXISTS `portal_users`;
CREATE TABLE `portal_users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `pin_hash` varchar(255) NOT NULL,
  `is_admin` tinyint(1) NOT NULL DEFAULT 0,
  `allowed_tiles` text NOT NULL COMMENT 'JSON array of tile keys e.g. ["master_data","expenses"]',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_portal_users_active` (`is_active`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table: `portal_login_attempts`
-- --------------------------------------------------------
DROP TABLE IF EXISTS `portal_login_attempts`;
CREATE TABLE `portal_login_attempts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(45) NOT NULL,
  `attempted_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_portal_attempts_lookup` (`ip_address`,`attempted_at`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Initial Data Seeding
-- --------------------------------------------------------

-- 1. Divisions
INSERT INTO `divisions` (`id`, `name`) VALUES
  (1, 'Shop'),
  (2, 'Town'),
  (3, 'Café')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 2. Initial Application Settings
INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES
  ('app_name', 'Shop Expense Management System'),
  ('currency_code', 'LKR'),
  ('currency_symbol', 'Rs.'),
  ('date_format', 'd M Y'),
  ('timezone', 'Asia/Colombo')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;

-- 3. Portal Administrator User (PIN: 12345, all 5 tiles enabled)
INSERT INTO `portal_users` (`id`, `name`, `pin_hash`, `is_admin`, `allowed_tiles`, `is_active`)
SELECT 1, 'Administrator', '$2y$10$dRpz2cQOWU4BFQ6H8DK4V./SXl9ZeLgIxF.kYJ1E/p/9QOVjMYywm', 1, '["master_data","staff_roster","standard_labels","importer_labels","expenses"]', 1
WHERE NOT EXISTS (SELECT 1 FROM `portal_users` WHERE `id` = 1);

-- 4. Expenses Administrator User (Username: admin, Password: Admin@TinyTogs2026)
INSERT INTO `users` (`id`, `username`, `password_hash`, `full_name`)
SELECT 1, 'admin', '$2y$10$vO8wQ9x2056pB83P/9iBpeA9kkg7KqRkQ7z6X8qL9p9/m8K.eMv2i', 'Tiny Togs Administrator'
WHERE NOT EXISTS (SELECT 1 FROM `users` WHERE `id` = 1);

SET FOREIGN_KEY_CHECKS = 1;
