-- =========================================================================
-- MIGRATION: Replace Shared Petty Cash with 3 Independent Division Funds
-- Target Database: tiny_togs
-- Safe for existing data: preserves all expenses, audit logs, and legacy rows.
-- =========================================================================

-- 1. Add division_id and unique constraint to petty_cash_settings (nullable for legacy inspection)
ALTER TABLE `petty_cash_settings`
  ADD COLUMN `division_id` INT UNSIGNED DEFAULT NULL AFTER `id`,
  ADD UNIQUE KEY `uk_pcs_division` (`division_id`),
  ADD CONSTRAINT `fk_pcs_division` FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`) ON UPDATE CASCADE;

-- 2. Add unique constraint on expense_id and division composite index to petty_cash_transactions
ALTER TABLE `petty_cash_transactions`
  ADD UNIQUE KEY `uk_pct_expense` (`expense_id`),
  ADD KEY `idx_pct_division` (`division_id`),
  ADD KEY `idx_pct_div_date_type` (`division_id`, `transaction_date`, `transaction_type`);

-- 3. Inspect any legacy shared rows that lack division attribution (DO NOT GUESS OR AUTO-DISTRIBUTE):
--    SELECT * FROM petty_cash_settings WHERE division_id IS NULL;
--    SELECT * FROM petty_cash_transactions WHERE division_id IS NULL;
--
--    Note: Expense-linked transactions already have division_id populated from their parent expense.
--    If any legacy shared opening balance or shared Addition exists with division_id IS NULL,
--    review and either assign division_id = 1/2/3 manually or remove the legacy shared setting
--    after confirming balances, then configure Shop, Town, and Café opening balances in the UI.
