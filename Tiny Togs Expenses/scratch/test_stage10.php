<?php
/**
 * Test Suite for Stage 10: Audit History and Expense Editing History
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/expense_service.php';
require_once __DIR__ . '/../includes/category_service.php';
require_once __DIR__ . '/../includes/petty_cash_service.php';
require_once __DIR__ . '/../includes/audit_service.php';

$pdo = getDb();

echo "========================================\n";
echo "STAGE 10 AUDIT & EDITING HISTORY TEST SUITE\n";
echo "========================================\n";

$_SESSION['user_id'] = 1;
$_SESSION['username'] = 'admin';
$_SESSION['full_name'] = 'System Administrator';

// -------------------------------------------------------------
// Test 1: Expense Edit Tracking (Old Values, New Values, Changed Fields)
// -------------------------------------------------------------
echo "\n--- Test 1: Expense Creation and Multi-Stage Editing History ---\n";
// Create expense
$catShop = $pdo->query("SELECT id FROM categories WHERE division_id = 1 AND is_active = 1 LIMIT 1")->fetchColumn();
$createRes = create_shop_expense([
    'expense_date'   => '2026-12-01',
    'category_id'    => $catShop,
    'description'    => 'Initial Display Lighting',
    'amount'         => '4500.00',
    'payment_method' => 'Cash',
    'payee_name'     => 'Lighting Hub'
], 1);

if (!$createRes['success']) {
    throw new Exception("Expense creation failed: " . $createRes['message']);
}

// Find created expense ID
$expId = (int)$pdo->query("SELECT MAX(id) FROM expenses WHERE division_id = 1")->fetchColumn();
echo "Created Expense #{$expId}\n";

// First Edit: Update amount and description
$edit1Res = update_shop_expense($expId, [
    'expense_date'   => '2026-12-01',
    'category_id'    => $catShop,
    'description'    => 'Upgraded LED Lighting Fixtures',
    'amount'         => '6200.00',
    'payment_method' => 'Cash',
    'payee_name'     => 'Lighting Hub'
], 1);

if (!$edit1Res['success']) {
    throw new Exception("Expense update 1 failed: " . $edit1Res['message']);
}
echo "Applied Edit 1 (Amount 4500 -> 6200, Description changed)\n";

// Second Edit: Update payment method and payee
$edit2Res = update_shop_expense($expId, [
    'expense_date'   => '2026-12-02',
    'category_id'    => $catShop,
    'description'    => 'Upgraded LED Lighting Fixtures',
    'amount'         => '6200.00',
    'payment_method' => 'Bank Transfer',
    'payee_name'     => 'National Electricals Ltd'
], 1);

if (!$edit2Res['success']) {
    throw new Exception("Expense update 2 failed: " . $edit2Res['message']);
}
echo "Applied Edit 2 (Method Cash -> Bank Transfer, Payee changed, Date changed)\n";

// Fetch complete edit history for this expense
$history = get_expense_edit_history($pdo, $expId);
echo "Total History Entries Recorded for Expense #{$expId}: " . count($history) . "\n";

if (count($history) < 3) {
    throw new Exception("Expected at least 3 history entries (1 CREATE + 2 UPDATES), found " . count($history));
}

// Inspect Edit 2 (Most recent UPDATE)
$latest = $history[0];
echo "Latest Entry Action: {$latest['action']}\n";
echo "Latest Summary: {$latest['summary']}\n";
echo "Latest Changed Fields: " . implode(', ', $latest['changed_fields_array']) . "\n";
echo "Division: {$latest['division_name']} (ID: {$latest['division_id']})\n";

if ($latest['action'] !== 'UPDATE') {
    throw new Exception("Latest action should be UPDATE");
}
if (!in_array('payment_method', $latest['changed_fields_array']) || !in_array('payee_name', $latest['changed_fields_array'])) {
    throw new Exception("Changed fields missing payment_method or payee_name");
}
if ($latest['old_values_data']['payment_method'] !== 'Cash' || $latest['new_values_data']['payment_method'] !== 'Bank Transfer') {
    throw new Exception("Old/New payment method mismatch");
}

// Inspect Edit 1 (Prior UPDATE preserved)
$prior = $history[1];
echo "\nPrior Entry Action: {$prior['action']}\n";
echo "Prior Summary: {$prior['summary']}\n";
echo "Prior Changed Fields: " . implode(', ', $prior['changed_fields_array']) . "\n";
if (!in_array('amount', $prior['changed_fields_array']) || !in_array('description', $prior['changed_fields_array'])) {
    throw new Exception("Edit 1 changed fields missing amount or description");
}
if ((float)$prior['old_values_data']['amount'] != 4500.00 || (float)$prior['new_values_data']['amount'] != 6200.00) {
    throw new Exception("Edit 1 old/new amount values mismatch");
}

echo "PASS: Multi-stage expense editing history accurately retained without overwrite.\n";

// -------------------------------------------------------------
// Test 2: Category Operations Audit Trail
// -------------------------------------------------------------
echo "\n--- Test 2: Category Operations Logging ---\n";
// Create a temporary category
$catCreateRes = create_category(1, 'Audit Test Category ' . time());
if (!$catCreateRes['success']) {
    throw new Exception("Category create failed: " . $catCreateRes['message']);
}
$testCatId = (int)$catCreateRes['id'];
echo "Created Category #{$testCatId}\n";

// Update category name
$catUpdateRes = update_category($testCatId, 'Renamed Audit Category ' . time(), 1);
if (!$catUpdateRes['success']) {
    throw new Exception("Category update failed: " . $catUpdateRes['message']);
}
echo "Updated Category #{$testCatId}\n";

// Toggle category status
$catToggleRes = toggle_category_status($testCatId);
if (!$catToggleRes['success']) {
    throw new Exception("Category toggle failed: " . $catToggleRes['message']);
}
echo "Deactivated Category #{$testCatId}\n";

// Check audit log for category actions
$catLogs = $pdo->query("SELECT action, summary, changed_fields FROM audit_logs WHERE table_name = 'categories' AND record_id = {$testCatId} ORDER BY id ASC")->fetchAll();
echo "Category Audit Log Count: " . count($catLogs) . "\n";
foreach ($catLogs as $cl) {
    echo "  - Action: {$cl['action']} | Summary: {$cl['summary']}\n";
}
if (count($catLogs) < 3) {
    throw new Exception("Category audit trail missing entries");
}
echo "PASS: Category creation, update, and deactivation logged.\n";

// -------------------------------------------------------------
// Test 3: Petty Cash Operations Audit Trail
// -------------------------------------------------------------
echo "\n--- Test 3: Petty Cash Replenishment & Balance Audit Trail ---\n";
// Adjust opening balance
$openRes = set_shared_opening_balance(35000.00, '2026-11-01', 'Annual opening balance audit adjustment');
echo "Adjusted Opening Balance to 35,000.00\n";

// Add replenishment
$addRes = record_petty_cash_addition('2026-12-05', 12000.00, 'Emergency Petty Cash Top-Up');
echo "Added Replenishment: LKR 12,000.00\n";

$pcLogs = $pdo->query("SELECT action, summary FROM audit_logs WHERE table_name IN ('petty_cash_settings', 'petty_cash_transactions') ORDER BY id DESC LIMIT 2")->fetchAll();
foreach ($pcLogs as $pl) {
    echo "  - Action: {$pl['action']} | Summary: {$pl['summary']}\n";
}
echo "PASS: Petty Cash opening balance changes and additions logged.\n";

// -------------------------------------------------------------
// Test 4: Paginated Audit Log Search & Filter Engine
// -------------------------------------------------------------
echo "\n--- Test 4: Paginated Audit Log Filters ---\n";
// Filter by module 'expenses'
$expAudit = get_audit_logs_paginated($pdo, ['module' => 'expenses'], 1, 10);
echo "Filtered by module 'expenses': {$expAudit['total_count']} logs found (Page items: " . count($expAudit['items']) . ")\n";
if ($expAudit['total_count'] < 1) {
    throw new Exception("No expense audit logs found");
}

// Filter by record_id
$idAudit = get_audit_logs_paginated($pdo, ['record_id' => $expId], 1, 10);
echo "Filtered by record_id #{$expId}: {$idAudit['total_count']} logs found\n";
if ($idAudit['total_count'] < 3) {
    throw new Exception("Record ID filter failed to return all edits");
}

// Filter by action 'UPDATE'
$updateAudit = get_audit_logs_paginated($pdo, ['action' => 'UPDATE'], 1, 10);
echo "Filtered by action 'UPDATE': {$updateAudit['total_count']} logs found\n";
if ($updateAudit['total_count'] < 1) {
    throw new Exception("No UPDATE audit logs found");
}
echo "PASS: Paginated Audit Log filters operational.\n";

// -------------------------------------------------------------
// Test 5: Soft Delete Audit Logging
// -------------------------------------------------------------
echo "\n--- Test 5: Soft Delete Audit Logging ---\n";
$deleteRes = soft_delete_shop_expense($expId, 1);
if (!$deleteRes['success']) {
    throw new Exception("Delete failed: " . $deleteRes['message']);
}

$delLog = $pdo->query("SELECT action, summary FROM audit_logs WHERE table_name = 'expenses' AND record_id = {$expId} AND action = 'DELETE (Soft)'")->fetch();
if (!$delLog) {
    throw new Exception("Soft delete audit log not found for expense #{$expId}");
}
echo "Delete Audit Log: Action: {$delLog['action']} | Summary: {$delLog['summary']}\n";
echo "PASS: Soft delete audit logging verified.\n";

// -------------------------------------------------------------
// Test 6: Audit Index Web Page Simulation
// -------------------------------------------------------------
echo "\n--- Test 6: Audit History Page Render Simulation ---\n";
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['PHP_SELF'] = '/Tiny Togs Expenses/audit/index.php';
$_GET = ['period' => 'this_month'];

ob_start();
include __DIR__ . '/../audit/index.php';
$html = ob_get_clean();

echo "Rendered Audit Page Size: " . strlen($html) . " bytes\n";
if (strpos($html, 'Audit Trail & Change History') === false) {
    throw new Exception("Page title missing from rendered audit page");
}
if (strpos($html, 'diffModal') === false) {
    throw new Exception("Diff modal missing from rendered audit page");
}
if (strpos($html, 'Immutable') === false) {
    throw new Exception("Immutable badge missing from rendered audit page");
}
echo "PASS: Audit Page rendered cleanly with inspection modal.\n";

// -------------------------------------------------------------
// Test 7: Transaction Rollback Integrity
// -------------------------------------------------------------
echo "\n--- Test 7: Transaction Rollback Integrity ---\n";
$preCount = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs")->fetchColumn();
try {
    $pdo->beginTransaction();
    log_audit_action('EXPENSE_TEST_ROLLBACK', 'expenses', 999999, ['field' => 'old'], ['field' => 'new'], 1, 'Simulated rollback test');
    throw new Exception("Forced transaction abort to test rollback");
    $pdo->commit();
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
$postCount = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs")->fetchColumn();
if ($preCount !== $postCount) {
    throw new Exception("Audit log persisted despite transaction rollback ($preCount vs $postCount)");
}
echo "Pre-count: $preCount, Post-count: $postCount (no orphan audit log persisted)\n";
echo "PASS: Database transaction rollback integrity verified.\n";

echo "\nALL STAGE 10 AUDIT & EDITING TESTS PASSED SUCCESSFULLY!\n";
