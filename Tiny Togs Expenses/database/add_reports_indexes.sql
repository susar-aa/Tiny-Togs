-- ========================================================
-- Tiny Togs Shop Expense Management System
-- Stage 8 Migration: Performance Indexes for Reporting
-- Database Name: tiny_togs_expenses
-- ========================================================

USE `tiny_togs_expenses`;

-- Index covering deleted_at IS NULL + date range + amount sum
ALTER TABLE `expenses` 
  ADD INDEX `idx_expenses_del_date_amount` (`deleted_at`, `expense_date`, `amount`);

-- Index covering petty cash aggregations by type, date and amount
ALTER TABLE `petty_cash_transactions` 
  ADD INDEX `idx_pct_type_date_amount` (`transaction_type`, `transaction_date`, `amount`);
