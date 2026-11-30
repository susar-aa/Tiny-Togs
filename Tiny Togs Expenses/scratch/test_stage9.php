<?php
/**
 * Test Suite for Stage 9: Excel and PDF Exports
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/reports_service.php';
require_once __DIR__ . '/../includes/export_service.php';

$pdo = getDb();

echo "========================================\n";
echo "STAGE 9 EXCEL & PDF EXPORT TEST SUITE\n";
echo "========================================\n";

// -------------------------------------------------------------
// Test 1: Formula Injection Sanitization
// -------------------------------------------------------------
echo "\n--- Test 1: Formula Injection Prevention ---\n";
$dangerousInputs = [
    '=1+1'        => "'=1+1",
    '+cmd|/C'     => "'+cmd|/C",
    '-100'        => "'-100",
    '@SUM(A1:A5)' => "'@SUM(A1:A5)",
    "\tmalicious" => "'\tmalicious",
    "\rmalicious" => "'\rmalicious",
    'Normal text' => "Normal text",
    'Café Shop'   => "Café Shop"
];
foreach ($dangerousInputs as $input => $expected) {
    $sanitized = export_escape_formula($input);
    if ($sanitized !== $expected) {
        throw new Exception("Formula injection failed for '{$input}'. Expected '{$expected}', got '{$sanitized}'");
    }
}
echo "PASS: Formula Injection Defense verified.\n";

// -------------------------------------------------------------
// Test 2: Seed Test Records with Special Characters
// -------------------------------------------------------------
echo "\n--- Test 2: Seeding Test Data (Special Characters & Diacritics) ---\n";
$pdo->exec("DELETE FROM petty_cash_transactions");
$pdo->exec("DELETE FROM expenses");

$pdo->exec("INSERT INTO petty_cash_settings (id, opening_balance, opening_date) VALUES (1, 25000.00, '2026-11-01') ON DUPLICATE KEY UPDATE opening_balance = 25000.00");
$pdo->exec("INSERT INTO petty_cash_transactions (transaction_date, transaction_type, division_id, expense_id, description, amount)
            VALUES ('2026-12-01', 'Addition', NULL, NULL, 'Monthly Petty Cash Refill', 30000.00)");

$catShop = $pdo->query("SELECT id FROM categories WHERE division_id = 1 AND is_active = 1 LIMIT 1")->fetchColumn();
$catTown = $pdo->query("SELECT id FROM categories WHERE division_id = 2 AND is_active = 1 LIMIT 1")->fetchColumn();
$catCafe = $pdo->query("SELECT id FROM categories WHERE division_id = 3 AND is_active = 1 LIMIT 1")->fetchColumn();

// 1. Shop: Normal with quotes & ampersand
$pdo->exec("INSERT INTO expenses (division_id, category_id, expense_date, description, amount, payment_method, payee_name)
            VALUES (1, {$catShop}, '2026-12-01', 'Store \"Summer Sale\" Display & Banners', 5200.00, 'Cash', 'Design & Print Co.')");

// 2. Shop: Cheque
$pdo->exec("INSERT INTO expenses (division_id, category_id, expense_date, description, amount, payment_method, payee_name, cheque_number, cheque_bank_name, cheque_date)
            VALUES (1, {$catShop}, '2026-12-02', 'Shop Rental for Dec', 45000.00, 'Cheque', 'Landlord Estate Ltd', 'CHQ-1002', 'Sampath Bank', '2026-12-05')");

// 3. Town: Formula injection test description & Petty cash
$pdo->exec("INSERT INTO expenses (division_id, category_id, expense_date, description, amount, payment_method, payee_name)
            VALUES (2, {$catTown}, '2026-12-03', '=SUM(1,2) Coffee & Refreshments', 1250.00, 'Petty Cash', 'Town Refreshment Hub')");
$townExpId = $pdo->lastInsertId();
$pdo->exec("INSERT INTO petty_cash_transactions (transaction_date, transaction_type, division_id, expense_id, description, amount)
            VALUES ('2026-12-03', 'Expense', 2, {$townExpId}, '=SUM(1,2) Coffee & Refreshments', 1250.00)");

// 4. Café: Diacritics & Bank Transfer
$pdo->exec("INSERT INTO expenses (division_id, category_id, expense_date, description, amount, payment_method, payee_name)
            VALUES (3, {$catCafe}, '2026-12-04', 'Special Gourmet Espresso Beans — Café Roast', 22500.00, 'Bank Transfer', 'Café Roasters Ltd')");

echo "Seeded 4 test expenses (Total: 73,950.00) and 2 petty cash transactions.\n";

// -------------------------------------------------------------
// Test 3: Excel & PDF for Combined Reports
// -------------------------------------------------------------
echo "\n--- Test 3: Combined Report Exports ---\n";
$metadata = [
    'title'    => 'Combined Business Expenses Report',
    'period'   => '01 Dec 2026 to 31 Dec 2026',
    'division' => 'All Divisions',
    'filters'  => ''
];
$reg = reports_get_expenses_register($pdo, ['start_date' => '2026-12-01', 'end_date' => '2026-12-31'], 1, 1000);
$items = $reg['items'];
$total = (float)$reg['filtered_amount'];

if ($total != 73950.00) {
    throw new Exception("Seeded total mismatch: Expected 73,950.00, got {$total}");
}

// Generate XLSX
$xlsxData = ExpenseExportService::exportExpensesExcel($metadata, $items, $total);
echo "Combined XLSX Size: " . strlen($xlsxData) . " bytes\n";
if (strlen($xlsxData) < 2000) {
    throw new Exception("Combined XLSX is unexpectedly small");
}

// Generate PDF
$pdfData = ExpenseExportService::exportExpensesPdf($metadata, $items, $total);
echo "Combined PDF Size: " . strlen($pdfData) . " bytes\n";
if (strlen($pdfData) < 2000) {
    throw new Exception("Combined PDF is unexpectedly small");
}
echo "PASS: Combined Report Excel & PDF generated cleanly.\n";

// -------------------------------------------------------------
// Test 4: Excel & PDF for Each Division (Shop, Town, Café)
// -------------------------------------------------------------
echo "\n--- Test 4: Division-Specific Exports ---\n";
$divs = [
    ['name' => 'Shop', 'id' => 1, 'expected' => 50200.00],
    ['name' => 'Town', 'id' => 2, 'expected' => 1250.00],
    ['name' => 'Café', 'id' => 3, 'expected' => 22500.00],
];
foreach ($divs as $d) {
    $divReg = reports_get_expenses_register($pdo, [
        'start_date'  => '2026-12-01',
        'end_date'    => '2026-12-31',
        'division_id' => $d['id']
    ], 1, 1000);

    if ($divReg['filtered_amount'] != $d['expected']) {
        throw new Exception("{$d['name']} total mismatch: Expected {$d['expected']}, got {$divReg['filtered_amount']}");
    }

    $divMeta = [
        'title'    => $d['name'] . ' Expenses Report',
        'period'   => 'December 2026',
        'division' => $d['name'],
        'filters'  => ''
    ];

    $divXlsx = ExpenseExportService::exportExpensesExcel($divMeta, $divReg['items'], $divReg['filtered_amount']);
    $divPdf = ExpenseExportService::exportExpensesPdf($divMeta, $divReg['items'], $divReg['filtered_amount']);

    echo "{$d['name']} -> XLSX: " . strlen($divXlsx) . " bytes | PDF: " . strlen($divPdf) . " bytes (Total: " . format_currency($d['expected']) . ")\n";
}
echo "PASS: Shop, Town, and Café individual exports match expected totals.\n";

// -------------------------------------------------------------
// Test 5: Category-Wise Report Exports
// -------------------------------------------------------------
echo "\n--- Test 5: Category-Wise Exports ---\n";
$catBreakdown = reports_get_category_breakdown($pdo, null, '2026-12-01', '2026-12-31');
$catTotal = array_sum(array_column($catBreakdown, 'total_amount'));
$catMeta = [
    'title'    => 'Category Breakdown',
    'period'   => 'December 2026',
    'division' => 'All Divisions'
];
$catXlsx = ExpenseExportService::exportCategoryExcel($catMeta, $catBreakdown, $catTotal);
$catPdf = ExpenseExportService::exportCategoryPdf($catMeta, $catBreakdown, $catTotal);
echo "Category -> XLSX: " . strlen($catXlsx) . " bytes | PDF: " . strlen($catPdf) . " bytes (Total: " . format_currency($catTotal) . ")\n";
if ($catTotal != 73950.00) {
    throw new Exception("Category total mismatch");
}
echo "PASS: Category-wise exports generated.\n";

// -------------------------------------------------------------
// Test 6: Payment-Method-Wise Report Exports
// -------------------------------------------------------------
echo "\n--- Test 6: Payment-Method-Wise Exports ---\n";
$pmBreakdown = reports_get_payment_method_breakdown($pdo, null, '2026-12-01', '2026-12-31');
$pmTotal = array_sum(array_column($pmBreakdown, 'total_amount'));
$pmMeta = [
    'title'    => 'Payment Methods Analysis',
    'period'   => 'December 2026',
    'division' => 'All Divisions'
];
$pmXlsx = ExpenseExportService::exportPaymentMethodExcel($pmMeta, $pmBreakdown, $pmTotal);
$pmPdf = ExpenseExportService::exportPaymentMethodPdf($pmMeta, $pmBreakdown, $pmTotal);
echo "Payment Method -> XLSX: " . strlen($pmXlsx) . " bytes | PDF: " . strlen($pmPdf) . " bytes (Total: " . format_currency($pmTotal) . ")\n";
if ($pmTotal != 73950.00) {
    throw new Exception("Payment method total mismatch");
}
echo "PASS: Payment-method-wise exports generated.\n";

// -------------------------------------------------------------
// Test 7: Shared Petty Cash Report Exports
// -------------------------------------------------------------
echo "\n--- Test 7: Shared Petty Cash Exports ---\n";
$pcReport = reports_get_petty_cash_report($pdo, '2026-12-01', '2026-12-31');
$pcMeta = [
    'title'      => 'Shared Petty Cash Report',
    'period'     => 'December 2026',
    'start_date' => '2026-12-01',
    'end_date'   => '2026-12-31',
    'division'   => 'Shared Fund'
];
$pcXlsx = ExpenseExportService::exportPettyCashExcel($pcMeta, $pcReport['ledger'], $pcReport);
$pcPdf = ExpenseExportService::exportPettyCashPdf($pcMeta, $pcReport['ledger'], $pcReport);
echo "Petty Cash -> XLSX: " . strlen($pcXlsx) . " bytes | PDF: " . strlen($pcPdf) . " bytes\n";
echo "Effective Opening: " . format_currency($pcReport['effective_opening_balance']) . " | Additions: " . format_currency($pcReport['period_additions']) . " | Deductions: " . format_currency($pcReport['period_deductions']) . " | Closing: " . format_currency($pcReport['closing_balance']) . "\n";
if ($pcReport['closing_balance'] != 53750.00) {
    throw new Exception("Petty cash closing balance mismatch: Expected 53,750.00, got {$pcReport['closing_balance']}");
}
echo "PASS: Shared Petty Cash Excel & PDF verified.\n";

// -------------------------------------------------------------
// Test 8: Empty Report Graceful Handling (0 records)
// -------------------------------------------------------------
echo "\n--- Test 8: Empty Report Handling (0 records) ---\n";
$emptyMeta = [
    'title'    => 'Empty Report',
    'period'   => '01 Jan 2025 to 31 Jan 2025',
    'division' => 'All Divisions',
    'filters'  => ''
];
$emptyXlsx = ExpenseExportService::exportExpensesExcel($emptyMeta, [], 0.00);
$emptyPdf = ExpenseExportService::exportExpensesPdf($emptyMeta, [], 0.00);
echo "Empty Report -> XLSX: " . strlen($emptyXlsx) . " bytes | PDF: " . strlen($emptyPdf) . " bytes\n";
if (strlen($emptyXlsx) < 1000 || strlen($emptyPdf) < 1000) {
    throw new Exception("Empty report output corrupted");
}
echo "PASS: Empty report generated gracefully with 0 records.\n";

// -------------------------------------------------------------
// Test 9: Large Multi-Page Report (100 rows)
// -------------------------------------------------------------
echo "\n--- Test 9: Large Multi-Page Report (100 records) ---\n";
$largeRows = [];
for ($k = 1; $k <= 100; $k++) {
    $largeRows[] = [
        'id'               => 1000 + $k,
        'expense_date'     => '2026-12-' . str_pad(($k % 28) + 1, 2, '0', STR_PAD_LEFT),
        'division_name'    => ($k % 3 == 0) ? 'Café' : (($k % 3 == 1) ? 'Shop' : 'Town'),
        'category_name'    => 'Operational Expense ' . $k,
        'subcategory_name' => 'Subcategory ' . $k,
        'description'      => 'Automated test bulk transaction item #' . $k,
        'payee_name'       => 'Vendor Entity ' . $k,
        'payment_method'   => ($k % 4 == 0) ? 'Petty Cash' : (($k % 4 == 1) ? 'Cash' : (($k % 4 == 2) ? 'Cheque' : 'Bank Transfer')),
        'amount'           => 1500.00 + ($k * 10)
    ];
}
$largeTotal = array_sum(array_column($largeRows, 'amount'));
$largeMeta = [
    'title'    => 'Large Multi-Page Audit Report',
    'period'   => '01 Dec 2026 to 31 Dec 2026',
    'division' => 'All Divisions',
    'filters'  => ''
];
$largeXlsx = ExpenseExportService::exportExpensesExcel($largeMeta, $largeRows, $largeTotal);
$largePdf = ExpenseExportService::exportExpensesPdf($largeMeta, $largeRows, $largeTotal);
echo "Large Report (100 rows) -> XLSX: " . strlen($largeXlsx) . " bytes | PDF: " . strlen($largePdf) . " bytes\n";
echo "PASS: Large multi-page PDF & XLSX generated without memory or overflow issues.\n";

// -------------------------------------------------------------
// Test 10: End-to-End HTTP Simulation via export.php
// -------------------------------------------------------------
echo "\n--- Test 10: End-to-End export.php HTTP Controller Simulation ---\n";
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['PHP_SELF'] = '/Tiny Togs Expenses/reports/export.php';
$_SESSION['user_id'] = 1;
$_SESSION['username'] = 'admin';
$_SESSION['full_name'] = 'System Administrator';

$testScenarios = [
    ['format' => 'xlsx', 'report' => 'combined', 'period' => 'this_month'],
    ['format' => 'pdf',  'report' => 'combined', 'period' => 'this_month'],
    ['format' => 'csv',  'report' => 'combined', 'period' => 'this_month'],
    ['format' => 'xlsx', 'report' => 'shop',     'period' => 'this_month'],
    ['format' => 'pdf',  'report' => 'shop',     'period' => 'this_month'],
    ['format' => 'xlsx', 'report' => 'town',     'period' => 'this_month'],
    ['format' => 'pdf',  'report' => 'town',     'period' => 'this_month'],
    ['format' => 'xlsx', 'report' => 'cafe',     'period' => 'this_month'],
    ['format' => 'pdf',  'report' => 'cafe',     'period' => 'this_month'],
    ['format' => 'xlsx', 'report' => 'category', 'period' => 'this_month'],
    ['format' => 'pdf',  'report' => 'category', 'period' => 'this_month'],
    ['format' => 'xlsx', 'report' => 'payment_method', 'period' => 'this_month'],
    ['format' => 'pdf',  'report' => 'payment_method', 'period' => 'this_month'],
    ['format' => 'xlsx', 'report' => 'petty_cash', 'period' => 'this_month'],
    ['format' => 'pdf',  'report' => 'petty_cash', 'period' => 'this_month'],
];

foreach ($testScenarios as $sc) {
    $_GET = $sc;
    ob_start();
    // Simulate export controller
    include __DIR__ . '/../reports/export.php';
    $stream = ob_get_clean();
    echo "Endpoint [{$sc['report']} => {$sc['format']}] Output: " . strlen($stream) . " bytes\n";
    if (strlen($stream) < 500) {
        throw new Exception("Endpoint returned empty or truncated stream for {$sc['report']} / {$sc['format']}");
    }
}

echo "\nALL STAGE 9 TESTS PASSED SUCCESSFULLY!\n";
