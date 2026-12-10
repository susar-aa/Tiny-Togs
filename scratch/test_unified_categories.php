<?php
require_once __DIR__ . '/../Tiny Togs Expenses/config/config.php';
require_once __DIR__ . '/../Tiny Togs Expenses/config/database.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/session.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/functions.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/auth.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/category_service.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/expense_service.php';

$pdo = getDb();
authenticate_user('admin', 'admin123');

// 1. Create unified category
$catRes = create_shared_category('TEST Unified Cat');
if (!$catRes['success']) throw new Exception($catRes['message']);
$catId = (int)$catRes['id'];
echo "[PASS] Created unified category #{$catId}\n";

// 2. Duplicate check across divisions
$dupRes = create_category(2, 'test unified cat');
if ($dupRes['success']) throw new Exception("Duplicate category should have been rejected!");
echo "[PASS] Duplicate unified category rejected: {$dupRes['message']}\n";

// 3. Use same category in Shop (1), Town (2), and Café (3)
$expIds = [];
foreach ([1 => 'Shop', 2 => 'Town', 3 => 'Café'] as $divId => $name) {
    $res = create_shop_expense([
        'expense_date'   => '2026-12-10',
        'category_id'    => $catId,
        'description'    => "TEST Unified {$name} Expense",
        'amount'         => 100.00,
        'payment_method' => 'Cash'
    ], $divId);
    if (!$res['success']) throw new Exception("{$name} failed: " . $res['message']);
    $expIds[] = (int)$res['expense_id'];
    echo "[PASS] Saved {$name} expense #{$res['expense_id']} with unified category #{$catId}\n";
}

// Cleanup
foreach ($expIds as $eid) {
    $pdo->prepare("DELETE FROM expenses WHERE id = ?")->execute([$eid]);
}
$pdo->prepare("DELETE FROM expense_categories WHERE id = ?")->execute([$catId]);
$pdo->exec("DELETE FROM audit_logs WHERE new_values LIKE '%TEST Unified%'");
echo "Cleaned up test records.\n";
