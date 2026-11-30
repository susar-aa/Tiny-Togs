-- ========================================================
-- Tiny Togs Shop Expense Management System
-- Initial Town Categories Seed (Division 2)
-- ========================================================

USE `tiny_togs_expenses`;

-- Initial Categories for Division 2 (Town)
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
