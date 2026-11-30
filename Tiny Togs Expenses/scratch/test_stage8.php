<?php
/**
 * Test script for Stage 8: Reports, Search, Filters and Pagination
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/reports_service.php';

$pdo = getDb();

echo "========================================\n";
echo "STAGE 8 AUTOMATED VERIFICATION SUITE\n";
echo "========================================\n";

// Test 1: Date Range Resolver
echo "\n--- Test 1: Date Range Resolver ---\n";
$presets = ['today', 'yesterday', 'this_week', 'this_month', 'previous_month', 'custom'];
foreach ($presets as $p) {
    if ($p === 'custom') {
        $res = reports_resolve_date_range($p, '2026-01-01', '2026-01-31');
    } else {
        $res = reports_resolve_date_range($p);
    }
    echo "Preset: {$p} => {$res['start_date']} to {$res['end_date']} ({$res['label']})\n";
    if (empty($res['start_date']) || empty($res['end_date'])) {
        throw new Exception("Date resolution failed for {$p}");
    }
}
echo "PASS: Date Range Resolver\n";

// Test 2: Combined Summary
echo "\n--- Test 2: Combined Summary Aggregations ---\n";
$combined = reports_get_combined_summary($pdo, '2020-01-01', '2030-12-31');
echo "Total Amount: " . format_currency($combined['total_amount']) . "\n";
echo "Total Transactions: {$combined['total_count']}\n";
echo "Shop Total: " . format_currency($combined['shop_total']) . " ({$combined['shop_count']} tx)\n";
echo "Town Total: " . format_currency($combined['town_total']) . " ({$combined['town_count']} tx)\n";
echo "Café Total: " . format_currency($combined['cafe_total']) . " ({$combined['cafe_count']} tx)\n";
echo "Avg Expense: " . format_currency($combined['avg_amount']) . "\n";
$sumCheck = $combined['shop_total'] + $combined['town_total'] + $combined['cafe_total'];
if (abs($sumCheck - $combined['total_amount']) > 0.01) {
    throw new Exception("Combined sum mismatch! Shop + Town + Cafe ({$sumCheck}) != Total ({$combined['total_amount']})");
}
echo "PASS: Combined Summary matches sum of divisions\n";

// Test 3: Division Summaries
echo "\n--- Test 3: Division Summaries ---\n";
for ($div = 1; $div <= 3; $div++) {
    $ds = reports_get_division_summary($pdo, $div, '2020-01-01', '2030-12-31');
    echo "Division {$div}: Total " . format_currency($ds['total_amount']) . ", Count {$ds['total_count']}, Avg " . format_currency($ds['avg_amount']) . "\n";
}
echo "PASS: Division Summaries\n";

// Test 4: Category Breakdown
echo "\n--- Test 4: Category Breakdown ---\n";
$cats = reports_get_category_breakdown($pdo, null, '2020-01-01', '2030-12-31');
echo "Categories with expenses: " . count($cats) . "\n";
if (!empty($cats)) {
    echo "Top category: {$cats[0]['category_name']} ({$cats[0]['division_name']}) - " . format_currency($cats[0]['total_amount']) . " ({$cats[0]['transaction_count']} tx)\n";
}
echo "PASS: Category Breakdown\n";

// Test 5: Payment Method Breakdown
echo "\n--- Test 5: Payment Method Breakdown ---\n";
$pm = reports_get_payment_method_breakdown($pdo, null, '2020-01-01', '2030-12-31');
foreach ($pm as $row) {
    echo "Method: {$row['payment_method']} => " . format_currency($row['total_amount']) . " ({$row['transaction_count']} tx)\n";
}
echo "PASS: Payment Method Breakdown\n";

// Test 6: Payee Breakdown
echo "\n--- Test 6: Payee Breakdown ---\n";
$payees = reports_get_payee_breakdown($pdo, null, '2020-01-01', '2030-12-31', 10);
echo "Unique payees found: " . count($payees) . "\n";
if (!empty($payees)) {
    echo "Top payee: {$payees[0]['payee_name']} - " . format_currency($payees[0]['total_amount']) . "\n";
}
echo "PASS: Payee Breakdown\n";

// Test 7: Shared Petty Cash Report
echo "\n--- Test 7: Petty Cash Financial Report ---\n";
$pc = reports_get_petty_cash_report($pdo, '2020-01-01', '2030-12-31');
echo "Effective Opening: " . format_currency($pc['effective_opening_balance']) . "\n";
echo "Period Additions: " . format_currency($pc['period_additions']) . " ({$pc['period_addition_count']} tx)\n";
echo "Period Deductions: " . format_currency($pc['period_deductions']) . " ({$pc['period_deduction_count']} tx)\n";
echo "  - Shop: " . format_currency($pc['shop_deductions']) . " ({$pc['shop_count']} tx)\n";
echo "  - Town: " . format_currency($pc['town_deductions']) . " ({$pc['town_count']} tx)\n";
echo "  - Café: " . format_currency($pc['cafe_deductions']) . " ({$pc['cafe_count']} tx)\n";
echo "Period Net Change: " . format_currency($pc['net_change']) . "\n";
echo "Closing Balance: " . format_currency($pc['closing_balance']) . "\n";

$calcClosing = $pc['effective_opening_balance'] + $pc['period_additions'] - $pc['period_deductions'];
if (abs($calcClosing - $pc['closing_balance']) > 0.01) {
    throw new Exception("Petty cash balance formula failed! Calc: {$calcClosing}, Got: {$pc['closing_balance']}");
}
echo "PASS: Petty Cash Report Balance Consistency\n";

// Test 8: Paginated Expenses Register
echo "\n--- Test 8: Paginated Expenses Register ---\n";
$reg = reports_get_expenses_register($pdo, [
    'start_date' => '2020-01-01',
    'end_date'   => '2030-12-31'
], 1, 10, 'amount', 'DESC');
echo "Total Rows: {$reg['total_rows']}, Total Pages: {$reg['total_pages']}, Filtered Amount: " . format_currency($reg['filtered_amount']) . "\n";
echo "Page 1 Items: " . count($reg['items']) . "\n";
if (!empty($reg['items'])) {
    echo "Highest Amount Item: #{$reg['items'][0]['id']} - " . format_currency($reg['items'][0]['amount']) . " ({$reg['items'][0]['division_name']} - {$reg['items'][0]['category_name']})\n";
}
echo "PASS: Paginated Expenses Register\n";

// Test 9: Reports Index Page Simulation
echo "\n--- Test 9: Reports Index Page Render Simulation ---\n";
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['PHP_SELF'] = '/Tiny Togs Expenses/reports/index.php';
$_SESSION['user_id'] = 1;
$_SESSION['username'] = 'admin';
$_SESSION['full_name'] = 'System Administrator';
$_GET['report'] = 'combined';

ob_start();
include __DIR__ . '/../reports/index.php';
$html = ob_get_clean();

if (strpos($html, 'Financial Reports & Analytics') === false) {
    throw new Exception("Index page did not render title");
}
if (strpos($html, 'Combined Total Expenses') === false) {
    throw new Exception("Index page did not render combined summary");
}
echo "PASS: Reports Index Page Rendered successfully (" . strlen($html) . " bytes)\n";

echo "\nALL TESTS PASSED SUCCESSFULLY!\n";
