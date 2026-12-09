<?php
/**
 * Comprehensive verification test for 3 Independent Petty Cash Funds
 */
require_once __DIR__ . '/../Tiny Togs Expenses/config/config.php';
require_once __DIR__ . '/../Tiny Togs Expenses/config/database.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/session.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/functions.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/auth.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/petty_cash_service.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/expense_service.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/dashboard_data.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/reports_service.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/export_service.php';

$pdo = getDb();
authenticate_user('admin', 'admin123');

function assert_eq($expected, $actual, string $label): void {
    if (abs((float)$expected - (float)$actual) > 0.001) {
        throw new Exception("ASSERTION FAILED [{$label}]: expected {$expected}, got {$actual}");
    }
    echo "  [PASS] {$label}: {$actual}\n";
}

echo "=== INDEPENDENT PETTY CASH TEST SUITE ===\n";

// Capture initial balances
$initial = get_all_divisions_petty_cash_summaries();
$initShop = $initial[1]['current_balance'];
$initTown = $initial[2]['current_balance'];
$initCafe = $initial[3]['current_balance'];
echo "Initial Balances -> Shop: {$initShop}, Town: {$initTown}, Cafe: {$initCafe}\n\n";

// Fetch 1 active category per division
$catShop = (int)$pdo->query("SELECT id FROM expense_categories WHERE division_id = 1 AND is_active = 1 LIMIT 1")->fetchColumn();
$catTown = (int)$pdo->query("SELECT id FROM expense_categories WHERE division_id = 2 AND is_active = 1 LIMIT 1")->fetchColumn();
$catCafe = (int)$pdo->query("SELECT id FROM expense_categories WHERE division_id = 3 AND is_active = 1 LIMIT 1")->fetchColumn();

$createdExpenseIds = [];
$createdTxIds = [];

try {
    // 1. Add money to Shop, Town, Cafe independently
    echo "1. Testing independent additions...\n";
    $r1 = record_petty_cash_addition(1, '2026-12-09', 1000.00, 'TEST Shop Topup');
    if (!$r1['success']) throw new Exception($r1['message']);
    $createdTxIds[] = (int)$pdo->lastInsertId();
    $s = get_all_divisions_petty_cash_summaries();
    assert_eq($initShop + 1000.00, $s[1]['current_balance'], 'Shop balance after +1000');
    assert_eq($initTown, $s[2]['current_balance'], 'Town unchanged after Shop +1000');
    assert_eq($initCafe, $s[3]['current_balance'], 'Cafe unchanged after Shop +1000');

    $r2 = record_petty_cash_addition(2, '2026-12-09', 2000.00, 'TEST Town Topup');
    if (!$r2['success']) throw new Exception($r2['message']);
    $createdTxIds[] = (int)$pdo->lastInsertId();
    $s = get_all_divisions_petty_cash_summaries();
    assert_eq($initTown + 2000.00, $s[2]['current_balance'], 'Town balance after +2000');
    assert_eq($initShop + 1000.00, $s[1]['current_balance'], 'Shop unchanged after Town +2000');

    $r3 = record_petty_cash_addition(3, '2026-12-09', 500.00, 'TEST Cafe Topup');
    if (!$r3['success']) throw new Exception($r3['message']);
    $createdTxIds[] = (int)$pdo->lastInsertId();
    $s = get_all_divisions_petty_cash_summaries();
    assert_eq($initCafe + 500.00, $s[3]['current_balance'], 'Cafe balance after +500');
    assert_eq($initTown + 2000.00, $s[2]['current_balance'], 'Town unchanged after Cafe +500');

    // 2. Petty cash expenses per division
    echo "\n2. Testing division petty cash expenses...\n";
    $eShop = create_shop_expense(['expense_date' => '2026-12-09', 'category_id' => $catShop, 'description' => 'TEST Shop PC', 'amount' => 300.00, 'payment_method' => 'Petty Cash'], 1);
    if (!$eShop['success']) throw new Exception($eShop['message']);
    $createdExpenseIds[] = $eShop['expense_id'];

    $eTown = create_shop_expense(['expense_date' => '2026-12-09', 'category_id' => $catTown, 'description' => 'TEST Town PC', 'amount' => 400.00, 'payment_method' => 'Petty Cash'], 2);
    if (!$eTown['success']) throw new Exception($eTown['message']);
    $createdExpenseIds[] = $eTown['expense_id'];

    $eCafe = create_shop_expense(['expense_date' => '2026-12-09', 'category_id' => $catCafe, 'description' => 'TEST Cafe PC', 'amount' => 200.00, 'payment_method' => 'Petty Cash'], 3);
    if (!$eCafe['success']) throw new Exception($eCafe['message']);
    $createdExpenseIds[] = $eCafe['expense_id'];

    $s = get_all_divisions_petty_cash_summaries();
    assert_eq($initShop + 700.00, $s[1]['current_balance'], 'Shop balance after -300');
    assert_eq($initTown + 1600.00, $s[2]['current_balance'], 'Town balance after -400');
    assert_eq($initCafe + 300.00, $s[3]['current_balance'], 'Cafe balance after -200');

    // 3. Insufficient balance rejected for the specific division (even though other divisions have funds)
    echo "\n3. Testing insufficient balance rejection per division...\n";
    $tooMuchCafe = $s[3]['current_balance'] + 100.00;
    $failCafe = create_shop_expense(['expense_date' => '2026-12-09', 'category_id' => $catCafe, 'description' => 'TEST Overdraw Cafe', 'amount' => $tooMuchCafe, 'payment_method' => 'Petty Cash'], 3);
    if ($failCafe['success']) {
        throw new Exception("FAIL: Cafe overdraw should have been rejected!");
    }
    echo "  [PASS] Cafe overdraw rejected: {$failCafe['message']}\n";

    // 4. Editing expense amount & date adjusts only that division
    echo "\n4. Testing expense editing & payment method transitions...\n";
    $updShop = update_shop_expense($eShop['expense_id'], ['expense_date' => '2026-12-08', 'category_id' => $catShop, 'description' => 'TEST Shop PC Edited', 'amount' => 500.00, 'payment_method' => 'Petty Cash'], 1);
    if (!$updShop['success']) throw new Exception($updShop['message']);
    $s = get_all_divisions_petty_cash_summaries();
    assert_eq($initShop + 500.00, $s[1]['current_balance'], 'Shop balance after edit 300->500');
    assert_eq($initTown + 1600.00, $s[2]['current_balance'], 'Town unchanged after Shop edit');

    // Verify tx date updated too
    $txDate = $pdo->query("SELECT transaction_date FROM petty_cash_transactions WHERE expense_id = {$eShop['expense_id']}")->fetchColumn();
    if ($txDate !== '2026-12-08') throw new Exception("Expected tx_date 2026-12-08, got {$txDate}");
    echo "  [PASS] Petty cash transaction date synced to 2026-12-08\n";

    // Cafe Petty Cash -> Cash (restores 200 to Cafe)
    $updCafe = update_shop_expense($eCafe['expense_id'], ['expense_date' => '2026-12-09', 'category_id' => $catCafe, 'description' => 'TEST Cafe Now Cash', 'amount' => 200.00, 'payment_method' => 'Cash'], 3);
    if (!$updCafe['success']) throw new Exception($updCafe['message']);
    $s = get_all_divisions_petty_cash_summaries();
    assert_eq($initCafe + 500.00, $s[3]['current_balance'], 'Cafe restored +200 when switched to Cash');

    // Town Cash -> Petty Cash
    $eTownCash = create_shop_expense(['expense_date' => '2026-12-09', 'category_id' => $catTown, 'description' => 'TEST Town Cash->PC', 'amount' => 100.00, 'payment_method' => 'Cash'], 2);
    $createdExpenseIds[] = $eTownCash['expense_id'];
    $updTownCash = update_shop_expense($eTownCash['expense_id'], ['expense_date' => '2026-12-09', 'category_id' => $catTown, 'description' => 'TEST Town Cash->PC', 'amount' => 100.00, 'payment_method' => 'Petty Cash'], 2);
    if (!$updTownCash['success']) throw new Exception($updTownCash['message']);
    $s = get_all_divisions_petty_cash_summaries();
    assert_eq($initTown + 1500.00, $s[2]['current_balance'], 'Town deducted 100 when Cash switched to Petty Cash');

    // 5. Dashboard balances match
    echo "\n5. Testing dashboard balances & reports...\n";
    $dash = get_division_petty_cash_statuses();
    assert_eq($s[1]['current_balance'], $dash[1]['balance'], 'Dashboard Shop balance');
    assert_eq($s[2]['current_balance'], $dash[2]['balance'], 'Dashboard Town balance');
    assert_eq($s[3]['current_balance'], $dash[3]['balance'], 'Dashboard Cafe balance');

    // 6. Reports (Single division + Overview)
    $repShop = reports_get_petty_cash_report($pdo, '2026-12-01', '2026-12-31', 1);
    $repOv   = reports_get_petty_cash_report($pdo, '2026-12-01', '2026-12-31', null);
    assert_eq($s[1]['current_balance'], $repShop['closing_balance'], 'Shop Report closing balance');
    assert_eq($s[2]['current_balance'], $repOv['divisions'][2]['closing_balance'], 'Overview Report Town closing balance');
    assert_eq($s[3]['current_balance'], $repOv['divisions'][3]['closing_balance'], 'Overview Report Cafe closing balance');

    // 7. Export generation (Excel & PDF)
    $meta = ['title' => 'Test', 'period' => '2026-12-01 to 2026-12-31', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31'];
    $xlsxSingle = ExpenseExportService::exportPettyCashExcel($meta, $repShop['ledger'], $repShop);
    $pdfSingle  = ExpenseExportService::exportPettyCashPdf($meta, $repShop['ledger'], $repShop);
    $xlsxOv     = ExpenseExportService::exportPettyCashExcel($meta, $repOv['ledger'], $repOv);
    $pdfOv      = ExpenseExportService::exportPettyCashPdf($meta, $repOv['ledger'], $repOv);
    if (substr($xlsxSingle, 0, 2) !== 'PK' || substr($xlsxOv, 0, 2) !== 'PK') throw new Exception("Invalid XLSX output");
    if (substr($pdfSingle, 0, 4) !== '%PDF' || substr($pdfOv, 0, 4) !== '%PDF') throw new Exception("Invalid PDF output");
    echo "  [PASS] Excel & PDF exports generated cleanly for both single-division and overview modes\n";

    echo "\nALL TESTS PASSED!\n";
} finally {
    // Cleanup test records so local DB remains clean
    foreach ($createdExpenseIds as $eid) {
        $pdo->prepare("DELETE FROM petty_cash_transactions WHERE expense_id = ?")->execute([$eid]);
        $pdo->prepare("DELETE FROM expenses WHERE id = ?")->execute([$eid]);
    }
    $pdo->exec("DELETE FROM petty_cash_transactions WHERE description LIKE 'TEST %'");
    $pdo->exec("DELETE FROM audit_logs WHERE new_values LIKE '%TEST %' OR summary LIKE '%TEST %'");
    echo "Cleaned up test records.\n";
}
