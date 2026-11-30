-- ========================================================
-- Tiny Togs Shop Expense Management System
-- Initial Café Categories Seed (Division 3)
-- ========================================================

USE `tiny_togs_expenses`;

-- Initial Categories for Division 3 (Café)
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
