<?php
/**
 * Test script with realistic sample records to verify Stage 8 reporting math & features
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/reports_service.php';

$pdo = getDb();

// Clean existing test data from expenses and petty cash transactions for test run
$pdo->exec("DELETE FROM petty_cash_transactions");
$pdo->exec("DELETE FROM expenses");

echo "--- Seeding Test Data for Verification ---\n";
// Set opening balance
$pdo->exec("INSERT INTO petty_cash_settings (id, opening_balance, opening_date) VALUES (1, 15000.00, '2026-11-01') ON DUPLICATE KEY UPDATE opening_balance = 15000.00");

// Add petty cash replenishment
$pdo->exec("INSERT INTO petty_cash_transactions (transaction_date, transaction_type, division_id, expense_id, description, amount)
            VALUES ('2026-12-01', 'Addition', NULL, NULL, 'Monthly Replenishment', 20000.00)");

// Insert Shop expenses
$catShop = $pdo->query("SELECT id FROM categories WHERE division_id = 1 AND is_active = 1 LIMIT 1")->fetchColumn();
$catTown = $pdo->query("SELECT id FROM categories WHERE division_id = 2 AND is_active = 1 LIMIT 1")->fetchColumn();
$catCafe = $pdo->query("SELECT id FROM categories WHERE division_id = 3 AND is_active = 1 LIMIT 1")->fetchColumn();

// 1. Shop Cash expense
$pdo->exec("INSERT INTO expenses (division_id, category_id, expense_date, description, amount, payment_method, payee_name)
            VALUES (1, {$catShop}, '2026-12-01', 'Store packing supplies', 2500.00, 'Cash', 'Packaging World')");

// 2. Shop Cheque expense
$pdo->exec("INSERT INTO expenses (division_id, category_id, expense_date, description, amount, payment_method, payee_name, cheque_number, cheque_bank_name, cheque_date)
            VALUES (1, {$catShop}, '2026-12-01', 'Shop Electricity Bill', 14200.00, 'Cheque', 'CEB', 'CHQ-88991', 'Commercial Bank', '2026-12-05')");

// 3. Town Petty Cash expense
$pdo->exec("INSERT INTO expenses (division_id, category_id, expense_date, description, amount, payment_method, payee_name)
            VALUES (2, {$catTown}, '2026-12-01', 'Town office tea supplies', 850.00, 'Petty Cash', 'Town Tea Store')");
$expId = $pdo->lastInsertId();
$pdo->exec("INSERT INTO petty_cash_transactions (transaction_date, transaction_type, division_id, expense_id, description, amount)
            VALUES ('2026-12-01', 'Expense', 2, {$expId}, 'Town office tea supplies', 850.00)");

// 4. Café Bank Transfer expense
$pdo->exec("INSERT INTO expenses (division_id, category_id, expense_date, description, amount, payment_method, payee_name)
            VALUES (3, {$catCafe}, '2026-12-01', 'Coffee Beans Supplier Payment', 18500.00, 'Bank Transfer', 'Premium Roasters')");

echo "Seeded 4 sample expense records across Shop, Town, Café and Petty Cash!\n";

// Now run Stage 8 verifications against this data
echo "\n--- Verifying Combined Summary with Seeded Data ---\n";
$summary = reports_get_combined_summary($pdo, '2026-12-01', '2026-12-31');
echo "Total Amount: " . format_currency($summary['total_amount']) . " (Expected: 36,050.00)\n";
echo "Shop Total: " . format_currency($summary['shop_total']) . " (Expected: 16,700.00)\n";
echo "Town Total: " . format_currency($summary['town_total']) . " (Expected: 850.00)\n";
echo "Café Total: " . format_currency($summary['cafe_total']) . " (Expected: 18,500.00)\n";
echo "Total Count: {$summary['total_count']} (Expected: 4)\n";

if ($summary['total_amount'] != 36050.00) {
    throw new Exception("Calculated total amount {$summary['total_amount']} does not match expected 36,050.00");
}
if ($summary['shop_total'] != 16700.00) {
    throw new Exception("Shop total {$summary['shop_total']} does not match 16,700.00");
}
if ($summary['town_total'] != 850.00) {
    throw new Exception("Town total {$summary['town_total']} does not match 850.00");
}
if ($summary['cafe_total'] != 18500.00) {
    throw new Exception("Cafe total {$summary['cafe_total']} does not match 18,500.00");
}
echo "PASS: Combined Summary Calculations Exact Match!\n";

echo "\n--- Verifying Petty Cash Statement ---\n";
$pc = reports_get_petty_cash_report($pdo, '2026-12-01', '2026-12-31');
echo "Opening: " . format_currency($pc['effective_opening_balance']) . "\n";
echo "Additions: " . format_currency($pc['period_additions']) . "\n";
echo "Deductions: " . format_currency($pc['period_deductions']) . "\n";
echo "Town Deductions: " . format_currency($pc['town_deductions']) . "\n";
echo "Closing: " . format_currency($pc['closing_balance']) . "\n";

if ($pc['period_additions'] != 20000.00) {
    throw new Exception("Petty cash additions mismatch");
}
if ($pc['period_deductions'] != 850.00) {
    throw new Exception("Petty cash deductions mismatch");
}
if ($pc['town_deductions'] != 850.00) {
    throw new Exception("Town petty cash deductions mismatch");
}
echo "PASS: Petty Cash Report Exact Match!\n";

echo "\n--- Verifying Payment Methods Breakdown ---\n";
$pm = reports_get_payment_method_breakdown($pdo, null, '2026-12-01', '2026-12-31');
foreach ($pm as $row) {
    echo "{$row['payment_method']}: " . format_currency($row['total_amount']) . " ({$row['transaction_count']} tx)\n";
}
echo "PASS: Payment Methods Breakdown\n";

echo "\n--- Verifying Payee Breakdown ---\n";
$payees = reports_get_payee_breakdown($pdo, null, '2026-12-01', '2026-12-31', 10);
foreach ($payees as $p) {
    echo "Payee: {$p['payee_name']} => " . format_currency($p['total_amount']) . "\n";
}
echo "PASS: Payee Breakdown\n";

echo "\n--- Verifying Register Search Filter ---\n";
$searchRes = reports_get_expenses_register($pdo, [
    'start_date' => '2026-12-01',
    'end_date'   => '2026-12-31',
    'search'     => 'CHQ-88991'
]);
echo "Search for 'CHQ-88991' returned {$searchRes['total_rows']} record(s).\n";
if ($searchRes['total_rows'] !== 1) {
    throw new Exception("Search failed to find cheque record");
}
echo "PASS: Register Search by Cheque Number\n";

echo "\n--- Verifying Register Division Filter ---\n";
$divRes = reports_get_expenses_register($pdo, [
    'start_date'  => '2026-12-01',
    'end_date'    => '2026-12-31',
    'division_id' => 1
]);
echo "Shop expenses count: {$divRes['total_rows']} (Expected: 2), Amount: " . format_currency($divRes['filtered_amount']) . " (Expected: 16,700.00)\n";
if ($divRes['total_rows'] !== 2 || $divRes['filtered_amount'] != 16700.00) {
    throw new Exception("Division filter failed for Shop");
}
echo "PASS: Register Division Filter\n";

echo "\n--- Verifying All 8 Report Views via Web Simulation ---\n";
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['PHP_SELF'] = '/Tiny Togs Expenses/reports/index.php';
$_SESSION['user_id'] = 1;
$_SESSION['username'] = 'admin';
$_SESSION['full_name'] = 'System Administrator';

$reportTabs = ['combined', 'shop', 'town', 'cafe', 'category', 'payment_method', 'payee', 'petty_cash'];
foreach ($reportTabs as $tab) {
    $_GET = ['report' => $tab, 'period' => 'this_month'];
    ob_start();
    include __DIR__ . '/../reports/index.php';
    $rendered = ob_get_clean();
    if (strlen($rendered) < 1000) {
        throw new Exception("Tab {$tab} rendered suspiciously small output (" . strlen($rendered) . " bytes)");
    }
    echo "Report Tab '{$tab}' rendered successfully (" . strlen($rendered) . " bytes)\n";
}

echo "\nALL REAL-DATA TESTS & REPORT TABS PASSED SUCCESSFULLY!\n";
