<?php
/**
 * Test CSV export for expenses and petty cash
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/reports_service.php';

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['PHP_SELF'] = '/Tiny Togs Expenses/reports/index.php';
$_SESSION['user_id'] = 1;
$_SESSION['username'] = 'admin';
$_SESSION['full_name'] = 'System Administrator';

// Test 1: Expense CSV Export
$_GET = [
    'report' => 'combined',
    'period' => 'this_month',
    'export' => 'csv'
];

ob_start();
include __DIR__ . '/../reports/index.php';
$csvOut = ob_get_clean();

echo "Expense CSV Length: " . strlen($csvOut) . " bytes\n";
if (strpos($csvOut, 'Tiny Togs - Expense Report') === false) {
    throw new Exception("Expense CSV header missing");
}
if (strpos($csvOut, 'Shop Electricity Bill') === false) {
    throw new Exception("Expense CSV data missing expected record");
}
echo "PASS: Expense CSV Export\n";

// Test 2: Petty Cash CSV Export
$_GET = [
    'report' => 'petty_cash',
    'period' => 'this_month',
    'export' => 'csv'
];

ob_start();
include __DIR__ . '/../reports/index.php';
$pcCsvOut = ob_get_clean();

echo "Petty Cash CSV Length: " . strlen($pcCsvOut) . " bytes\n";
if (strpos($pcCsvOut, 'Tiny Togs - Shared Petty Cash Report') === false) {
    throw new Exception("Petty Cash CSV header missing");
}
if (strpos($pcCsvOut, 'Monthly Replenishment') === false) {
    throw new Exception("Petty Cash CSV data missing expected record");
}
echo "PASS: Petty Cash CSV Export\n";

echo "ALL CSV EXPORT TESTS PASSED!\n";
