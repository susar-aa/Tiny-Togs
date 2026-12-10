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

$catRes = create_category(1, 'TEST FK Category');
$catId = (int)$catRes['id'];
$expRes = create_shop_expense([
    'expense_date'   => '2026-12-09',
    'category_id'    => $catId,
    'description'    => 'TEST FK Expense',
    'amount'         => 100.00,
    'payment_method' => 'Cash'
], 1);

if (!$expRes['success']) {
    throw new Exception("Expense save failed: " . $expRes['message']);
}
$expId = (int)$expRes['expense_id'];
echo "SUCCESS: Quick category #{$catId} + Expense #{$expId} saved cleanly!\n";

// Cleanup
$pdo->prepare("DELETE FROM expenses WHERE id = ?")->execute([$expId]);
$pdo->prepare("DELETE FROM expense_categories WHERE id = ?")->execute([$catId]);
$pdo->exec("DELETE FROM audit_logs WHERE new_values LIKE '%TEST FK%'");
echo "Cleaned up test records.\n";
