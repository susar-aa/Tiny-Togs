<?php
require_once __DIR__ . '/../Tiny Togs Expenses/config/config.php';
require_once __DIR__ . '/../Tiny Togs Expenses/config/database.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/session.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/functions.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/auth.php';
require_once __DIR__ . '/../Tiny Togs Expenses/includes/category_service.php';

$pdo = getDb();
authenticate_user('admin', 'admin123');

$res = create_category(1, 'TEST Quick Create Cat');
if (!$res['success'] || empty($res['id'])) {
    throw new Exception("Quick create failed: " . ($res['message'] ?? 'unknown'));
}
echo "Quick create category succeeded! ID: {$res['id']}\n";

// Cleanup
$pdo->prepare("DELETE FROM expense_categories WHERE id = ?")->execute([$res['id']]);
$pdo->prepare("DELETE FROM audit_logs WHERE table_name = 'categories' AND record_id = ?")->execute([$res['id']]);
echo "Cleaned up test category.\n";
