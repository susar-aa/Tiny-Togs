<?php
$pdo = new PDO("mysql:host=localhost;dbname=tiny_togs", "tiny_togs", "Susara@200611003614", [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

echo "=== petty_cash_settings ===\n";
print_r($pdo->query("SELECT * FROM petty_cash_settings")->fetchAll(PDO::FETCH_ASSOC));

echo "\n=== petty_cash_transactions summary ===\n";
print_r($pdo->query("SELECT transaction_type, division_id, COUNT(*) as cnt, SUM(amount) as total FROM petty_cash_transactions GROUP BY transaction_type, division_id")->fetchAll(PDO::FETCH_ASSOC));

echo "\n=== petty_cash_transactions without division_id ===\n";
print_r($pdo->query("SELECT id, transaction_date, transaction_type, division_id, expense_id, description, amount FROM petty_cash_transactions WHERE division_id IS NULL")->fetchAll(PDO::FETCH_ASSOC));

echo "\n=== SHOW CREATE TABLE petty_cash_settings ===\n";
print_r($pdo->query("SHOW CREATE TABLE petty_cash_settings")->fetch(PDO::FETCH_ASSOC));

echo "\n=== SHOW CREATE TABLE petty_cash_transactions ===\n";
print_r($pdo->query("SHOW CREATE TABLE petty_cash_transactions")->fetch(PDO::FETCH_ASSOC));
