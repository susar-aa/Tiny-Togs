-- ========================================================
-- Tiny Togs Shop Expense Management System
-- Database Schema for MySQL / MariaDB (XAMPP & Production)
-- Database Name: tiny_togs_expenses
-- ========================================================

CREATE DATABASE IF NOT EXISTS `tiny_togs_expenses` 
CHARACTER SET utf8mb4 
COLLATE utf8mb4_unicode_ci;

USE `tiny_togs_expenses`;

-- --------------------------------------------------------
-- 1. Table structure for table `users`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(100) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 2. Table structure for table `login_attempts`
-- For rate limiting & brute-force defense
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip_address` VARCHAR(45) NOT NULL,
  `username` VARCHAR(50) NOT NULL,
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_login_attempts_lookup` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 3. Table structure for table `divisions`
-- Shop, Town, Café
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `divisions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(50) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_divisions_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 4. Table structure for table `categories`
-- Configurable per division
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `division_id` INT UNSIGNED NOT NULL,
  `category_name` VARCHAR(100) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_categories_division_id` (`division_id`),
  KEY `idx_categories_div_active` (`division_id`, `is_active`),
  CONSTRAINT `fk_categories_division` FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 5. Table structure for table `subcategories`
-- Optional under category
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `subcategories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `subcategory_name` VARCHAR(100) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_subcategories_category_id` (`category_id`),
  KEY `idx_subcategories_cat_active` (`category_id`, `is_active`),
  CONSTRAINT `fk_subcategories_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 6. Table structure for table `expenses`
-- Core expense records with soft deletion capability
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `expenses` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `division_id` INT UNSIGNED NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `subcategory_id` INT UNSIGNED DEFAULT NULL,
  `expense_date` DATE NOT NULL,
  `description` TEXT NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `payment_method` ENUM('Cash', 'Bank Transfer', 'Cheque', 'Petty Cash') NOT NULL,
  `payee_name` VARCHAR(150) DEFAULT NULL,
  `cheque_number` VARCHAR(50) DEFAULT NULL,
  `cheque_bank_name` VARCHAR(100) DEFAULT NULL,
  `cheque_date` DATE DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_expenses_division` (`division_id`),
  KEY `idx_expenses_category` (`category_id`),
  KEY `idx_expenses_subcategory` (`subcategory_id`),
  KEY `idx_expenses_date` (`expense_date`),
  KEY `idx_expenses_payment_method` (`payment_method`),
  KEY `idx_expenses_deleted_at` (`deleted_at`),
  KEY `idx_expenses_div_date_deleted` (`division_id`, `expense_date`, `deleted_at`),
  KEY `idx_expenses_div_del_date` (`division_id`, `deleted_at`, `expense_date`),
  KEY `idx_expenses_payee` (`payee_name`),
  CONSTRAINT `fk_expenses_division` FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_expenses_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_expenses_subcategory` FOREIGN KEY (`subcategory_id`) REFERENCES `subcategories` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 7. Table structure for table `petty_cash_settings`
-- Shared fund configuration across all 3 divisions
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `petty_cash_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `opening_balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `opening_date` DATE NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 8. Table structure for table `petty_cash_transactions`
-- Additions and Linked Expense deductions
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `petty_cash_transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `transaction_date` DATE NOT NULL,
  `transaction_type` ENUM('Addition', 'Expense') NOT NULL,
  `division_id` INT UNSIGNED DEFAULT NULL,
  `expense_id` BIGINT UNSIGNED DEFAULT NULL,
  `description` TEXT NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pct_date` (`transaction_date`),
  KEY `idx_pct_type` (`transaction_type`),
  KEY `idx_pct_division` (`division_id`),
  KEY `idx_pct_expense` (`expense_id`),
  KEY `idx_pct_date_type` (`transaction_date`, `transaction_type`),
  CONSTRAINT `fk_pct_division` FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_pct_expense` FOREIGN KEY (`expense_id`) REFERENCES `expenses` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 9. Table structure for table `audit_logs`
-- Audit trail for modifications and deletes
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(50) NOT NULL,
  `table_name` VARCHAR(50) NOT NULL,
  `record_id` BIGINT UNSIGNED NOT NULL,
  `old_values` LONGTEXT DEFAULT NULL,
  `new_values` LONGTEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_table_record` (`table_name`, `record_id`),
  KEY `idx_audit_created_at` (`created_at`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 10. Initial Divisions Seeding
-- --------------------------------------------------------
INSERT INTO `divisions` (`id`, `name`) VALUES
  (1, 'Shop'),
  (2, 'Town'),
  (3, 'Café')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- --------------------------------------------------------
-- 11. Initial Shop Categories Seeding
-- --------------------------------------------------------
INSERT INTO `categories` (`id`, `division_id`, `category_name`, `is_active`) VALUES
  (101, 1, 'Salaries & Wages', 1),
  (102, 1, 'Rent', 1),
  (103, 1, 'Electricity & Water', 1),
  (104, 1, 'Packaging & Bags', 1),
  (105, 1, 'Advertising & Promotion', 1),
  (106, 1, 'Shop Maintenance & Repairs', 1),
  (107, 1, 'Office Supplies & Stationery', 1),
  (108, 1, 'Tea & Staff Refreshments', 1),
  (109, 1, 'Transport & Delivery', 1),
  (110, 1, 'Supplier Settlements', 1),
  (111, 1, 'Miscellaneous', 1)
ON DUPLICATE KEY UPDATE 
  `category_name` = VALUES(`category_name`),
  `is_active` = VALUES(`is_active`);

-- --------------------------------------------------------
-- 12. Initial Town Categories Seeding (Division 2)
-- --------------------------------------------------------
INSERT INTO `categories` (`id`, `division_id`, `category_name`, `is_active`) VALUES
  (201, 2, 'Salaries & Wages', 1),
  (202, 2, 'Rent & Lease', 1),
  (203, 2, 'Electricity & Water', 1),
  (204, 2, 'Building Maintenance & Repairs', 1),
  (205, 2, 'Office Supplies & Stationery', 1),
  (206, 2, 'Telephone & Internet', 1),
  (207, 2, 'Transportation & Fuel', 1),
  (208, 2, 'Security & Janitorial', 1),
  (209, 2, 'Advertising & Signage', 1),
  (210, 2, 'Supplier Settlements', 1),
  (211, 2, 'Miscellaneous', 1)
ON DUPLICATE KEY UPDATE 
  `category_name` = VALUES(`category_name`),
  `is_active` = VALUES(`is_active`);

-- --------------------------------------------------------
-- 13. Initial Café Categories Seeding (Division 3)
-- --------------------------------------------------------
INSERT INTO `categories` (`id`, `division_id`, `category_name`, `is_active`) VALUES
  (301, 3, 'Coffee Beans & Beverage Ingredients', 1),
  (302, 3, 'Dairy, Milk & Cream', 1),
  (303, 3, 'Bakery & Fresh Food Supplies', 1),
  (304, 3, 'Packaging, Cups & Straws', 1),
  (305, 3, 'Café Equipment & Utensils', 1),
  (306, 3, 'Gas, Water & Electricity', 1),
  (307, 3, 'Staff Salaries & Daily Wages', 1),
  (308, 3, 'Cleaning & Janitorial Supplies', 1),
  (309, 3, 'Café Maintenance & Repairs', 1),
  (310, 3, 'Supplier Settlements', 1),
  (311, 3, 'Miscellaneous', 1)
ON DUPLICATE KEY UPDATE 
  `category_name` = VALUES(`category_name`),
  `is_active` = VALUES(`is_active`);
