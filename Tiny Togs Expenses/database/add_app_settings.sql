-- ========================================================
-- Tiny Togs Shop Expense Management System
-- Stage 11 Migration: Application Settings
-- Database Name: tiny_togs_expenses
-- ========================================================

USE `tiny_togs_expenses`;

-- Table structure for table `app_settings`
CREATE TABLE IF NOT EXISTS `app_settings` (
  `setting_key` VARCHAR(50) NOT NULL,
  `setting_value` TEXT NOT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Initial Settings Seeding
INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES
  ('app_name', 'Shop Expense Management System'),
  ('currency_code', 'LKR'),
  ('currency_symbol', 'Rs.'),
  ('date_format', 'd M Y'),
  ('timezone', 'Asia/Colombo')
ON DUPLICATE KEY UPDATE `setting_key` = `setting_key`;
