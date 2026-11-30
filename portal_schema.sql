-- ========================================================
-- Tiny Togs Systems Portal
-- Database Schema: tiny_togs_portal
-- ========================================================

CREATE DATABASE IF NOT EXISTS `tiny_togs_portal`
CHARACTER SET utf8mb4 
COLLATE utf8mb4_unicode_ci;

USE `tiny_togs_portal`;

-- 1. Table structure for table `portal_users`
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

-- 2. Table structure for table `portal_login_attempts`
CREATE TABLE IF NOT EXISTS `portal_login_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `ip_address` VARCHAR(45) NOT NULL,
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_portal_attempts_lookup` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Initial Administrator User (PIN: 12345, all tiles enabled)
INSERT INTO `portal_users` (`id`, `name`, `pin_hash`, `is_admin`, `allowed_tiles`, `is_active`)
SELECT 1, 'Administrator', '$2y$10$dRpz2cQOWU4BFQ6H8DK4V./SXl9ZeLgIxF.kYJ1E/p/9QOVjMYywm', 1, '["master_data","staff_roster","standard_labels","importer_labels","expenses"]', 1
WHERE NOT EXISTS (SELECT 1 FROM `portal_users` WHERE `id` = 1);
