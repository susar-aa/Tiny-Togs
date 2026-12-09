-- =========================================================================
-- TINY TOGS - LIVE SERVER DATABASE SETUP SCRIPT (UNIFIED `tiny_togs` DATABASE)
-- Execute in phpMyAdmin SQL tab with database `tiny_togs` selected.
-- Avoids table collisions with Master Data (`categories`) and Roster (`users`).
-- =========================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- --------------------------------------------------------
-- Table structure for table `divisions`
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
-- Table structure for table `expense_categories`
-- (Isolated from Master Data product categories)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `expense_categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `division_id` INT UNSIGNED NOT NULL,
  `category_name` VARCHAR(100) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_exp_categories_div_id` (`division_id`),
  KEY `idx_exp_categories_div_active` (`division_id`, `is_active`),
  CONSTRAINT `fk_exp_categories_division` FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `expense_subcategories`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `expense_subcategories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `subcategory_name` VARCHAR(100) NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_exp_subcategories_cat_id` (`category_id`),
  KEY `idx_exp_subcategories_cat_active` (`category_id`, `is_active`),
  CONSTRAINT `fk_exp_subcategories_category` FOREIGN KEY (`category_id`) REFERENCES `expense_categories` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `expenses`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `expenses` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `division_id` INT UNSIGNED NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `subcategory_id` INT UNSIGNED DEFAULT NULL,
  `expense_date` DATE NOT NULL,
  `description` TEXT NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `payment_method` ENUM('Cash','Bank Transfer','Cheque','Petty Cash') NOT NULL,
  `payee_name` VARCHAR(150) DEFAULT NULL,
  `cheque_number` VARCHAR(50) DEFAULT NULL,
  `cheque_bank_name` VARCHAR(100) DEFAULT NULL,
  `cheque_date` DATE DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_expenses_div_date_deleted` (`division_id`, `expense_date`, `deleted_at`),
  KEY `idx_expenses_date_deleted` (`expense_date`, `deleted_at`),
  KEY `idx_expenses_category` (`category_id`),
  KEY `idx_expenses_payment_method` (`payment_method`),
  CONSTRAINT `fk_expenses_division` FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_expenses_category` FOREIGN KEY (`category_id`) REFERENCES `expense_categories` (`id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_expenses_subcategory` FOREIGN KEY (`subcategory_id`) REFERENCES `expense_subcategories` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `petty_cash_settings`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `petty_cash_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `division_id` INT UNSIGNED NOT NULL,
  `opening_balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `opening_date` DATE NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_pcs_division` (`division_id`),
  CONSTRAINT `fk_pcs_division` FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `petty_cash_transactions`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `petty_cash_transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `transaction_date` DATE NOT NULL,
  `transaction_type` ENUM('Addition','Expense') NOT NULL,
  `division_id` INT UNSIGNED DEFAULT NULL,
  `expense_id` BIGINT UNSIGNED DEFAULT NULL,
  `description` TEXT NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_pct_expense` (`expense_id`),
  KEY `idx_pct_date` (`transaction_date`),
  KEY `idx_pct_type` (`transaction_type`),
  KEY `idx_pct_division` (`division_id`),
  KEY `idx_pct_date_type` (`transaction_date`, `transaction_type`),
  KEY `idx_pct_div_date_type` (`division_id`, `transaction_date`, `transaction_type`),
  CONSTRAINT `fk_pct_division` FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`) ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_pct_expense` FOREIGN KEY (`expense_id`) REFERENCES `expenses` (`id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `audit_logs`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `action` VARCHAR(50) NOT NULL,
  `table_name` VARCHAR(50) NOT NULL,
  `record_id` BIGINT UNSIGNED NOT NULL,
  `division_id` INT UNSIGNED DEFAULT NULL,
  `changed_fields` TEXT DEFAULT NULL,
  `summary` VARCHAR(255) DEFAULT NULL,
  `old_values` LONGTEXT DEFAULT NULL,
  `new_values` LONGTEXT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_division` (`division_id`),
  KEY `idx_audit_action` (`action`),
  KEY `idx_audit_date_table` (`created_at`, `table_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `app_settings`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `app_settings` (
  `setting_key` VARCHAR(50) NOT NULL,
  `setting_value` TEXT NOT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `portal_users` (5-Digit PIN System)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `portal_users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `pin_hash` VARCHAR(255) NOT NULL,
  `is_admin` TINYINT(1) NOT NULL DEFAULT 0,
  `allowed_tiles` TEXT NOT NULL COMMENT 'JSON array of tile keys e.g. ["master_data","expenses"]',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_portal_users_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `portal_login_attempts`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `portal_login_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip_address` VARCHAR(45) NOT NULL,
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_portal_attempts_lookup` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `expense_users` (Expense System)
-- (Isolated from Roster shift users)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `expense_users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(100) NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_expense_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `expense_login_attempts`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `expense_login_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip_address` VARCHAR(45) NOT NULL,
  `username` VARCHAR(50) NOT NULL,
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_exp_login_attempts_lookup` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ========================================================
-- INITIAL SEED DATA
-- ========================================================

-- 1. Operational Divisions
INSERT INTO `divisions` (`id`, `name`) VALUES
  (1, 'Shop'),
  (2, 'Town'),
  (3, 'Café')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 2. Shop Categories (Division 1)
INSERT INTO `expense_categories` (`id`, `division_id`, `category_name`, `is_active`) VALUES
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
ON DUPLICATE KEY UPDATE `category_name` = VALUES(`category_name`), `is_active` = VALUES(`is_active`);

-- 3. Town Categories (Division 2)
INSERT INTO `expense_categories` (`id`, `division_id`, `category_name`, `is_active`) VALUES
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
ON DUPLICATE KEY UPDATE `category_name` = VALUES(`category_name`), `is_active` = VALUES(`is_active`);

-- 4. Café Categories (Division 3)
INSERT INTO `expense_categories` (`id`, `division_id`, `category_name`, `is_active`) VALUES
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
ON DUPLICATE KEY UPDATE `category_name` = VALUES(`category_name`), `is_active` = VALUES(`is_active`);

-- 5. Application Settings
INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES
  ('app_name', 'Shop Expense Management System'),
  ('currency_code', 'LKR'),
  ('currency_symbol', 'Rs.'),
  ('date_format', 'd M Y'),
  ('timezone', 'Asia/Colombo')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;

-- 6. Portal Administrator (Name: Admin | PIN: 12345 | All 5 Tiles Enabled)
INSERT INTO `portal_users` (`id`, `name`, `pin_hash`, `is_admin`, `allowed_tiles`, `is_active`)
VALUES (
  1, 
  'Admin', 
  '$2y$10$hRIXdIZFMGY9HyRPRq6bjeG1X7FDhKsRa0ZHhwYFYUtdxAa35BGPO', 
  1, 
  '["master_data","staff_roster","standard_labels","importer_labels","expenses"]', 
  1
)
ON DUPLICATE KEY UPDATE 
  `name` = VALUES(`name`), 
  `pin_hash` = VALUES(`pin_hash`), 
  `is_admin` = 1, 
  `allowed_tiles` = VALUES(`allowed_tiles`),
  `is_active` = 1;

-- 7. Expense System Administrator (Username: admin | Password: admin123)
INSERT INTO `expense_users` (`id`, `username`, `password_hash`, `full_name`)
VALUES (
  1, 
  'admin', 
  '$2y$10$qw7iNxIV.JOZJjcBS8KY3e7GihAr86icq3nJ9Fm0f7t/mAPd/C5Lm', 
  'Tiny Togs Administrator'
)
ON DUPLICATE KEY UPDATE 
  `username` = VALUES(`username`), 
  `password_hash` = VALUES(`password_hash`), 
  `full_name` = VALUES(`full_name`);

SET FOREIGN_KEY_CHECKS = 1;
