-- ========================================================
-- Tiny Togs Shop Expense Management System
-- Initial Shop Categories Seed & Index Optimization
-- ========================================================

USE `tiny_togs_expenses`;

-- 1. Index optimization for Division Expense Filtering & Pagination
ALTER TABLE `expenses`
  ADD INDEX IF NOT EXISTS `idx_expenses_div_del_date` (`division_id`, `deleted_at`, `expense_date`),
  ADD INDEX IF NOT EXISTS `idx_expenses_payee` (`payee_name`);

-- 2. Initial Categories for Division 1 (Shop)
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
