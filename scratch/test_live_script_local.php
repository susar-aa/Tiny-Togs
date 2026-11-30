<?php
$pdo = new PDO("mysql:host=localhost;dbname=tiny_togs", "tiny_togs", "Susara@200611003614", [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

$sql = file_get_contents('c:/xampp/htdocs/Tiny Togs/live_server_full_setup.sql');
$pdo->exec($sql);
echo "SUCCESS: live_server_full_setup.sql executed cleanly on local MySQL!\n";

// Verify tables
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
echo "Current tables in tiny_togs:\n";
print_r($tables);

// Verify seeds
$cats = $pdo->query("SELECT COUNT(*) FROM expense_categories")->fetchColumn();
echo "Expense categories count: $cats\n";

$portalUser = $pdo->query("SELECT name, is_admin, allowed_tiles FROM portal_users WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
echo "Portal Admin: " . json_encode($portalUser) . "\n";

$expUser = $pdo->query("SELECT username, full_name FROM expense_users WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
echo "Expense Admin: " . json_encode($expUser) . "\n";
