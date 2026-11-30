-- ========================================================
-- Tiny Togs Shop Expense Management System
-- Stage 10 Migration: Audit History Enhancements
-- Database Name: tiny_togs_expenses
-- ========================================================

USE `tiny_togs_expenses`;

-- Add division_id, changed_fields, summary, and query indexes
ALTER TABLE `audit_logs` 
  ADD COLUMN `division_id` INT UNSIGNED DEFAULT NULL AFTER `record_id`,
  ADD COLUMN `changed_fields` TEXT DEFAULT NULL AFTER `division_id`,
  ADD COLUMN `summary` VARCHAR(255) DEFAULT NULL AFTER `changed_fields`,
  ADD INDEX `idx_audit_division` (`division_id`),
  ADD INDEX `idx_audit_action` (`action`),
  ADD INDEX `idx_audit_date_table` (`created_at`, `table_name`);
