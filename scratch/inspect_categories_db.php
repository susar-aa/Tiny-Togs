<?php
$pdo = new PDO("mysql:host=localhost;dbname=tiny_togs", "tiny_togs", "Susara@200611003614", [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

echo "=== expense_categories count by division ===\n";
print_r($pdo->query("SELECT division_id, COUNT(*) as cnt FROM expense_categories GROUP BY division_id")->fetchAll(PDO::FETCH_ASSOC));

echo "\n=== duplicate category_name across divisions ===\n";
print_r($pdo->query("SELECT LOWER(category_name) as lname, GROUP_CONCAT(CONCAT(id, ':', division_id, ':', category_name) ORDER BY id) as entries, COUNT(*) as cnt FROM expense_categories GROUP BY LOWER(category_name) HAVING cnt > 1")->fetchAll(PDO::FETCH_ASSOC));

echo "\n=== expenses referencing categories ===\n";
print_r($pdo->query("SELECT e.division_id as exp_div, c.division_id as cat_div, COUNT(*) as cnt FROM expenses e INNER JOIN expense_categories c ON e.category_id = c.id GROUP BY e.division_id, c.division_id")->fetchAll(PDO::FETCH_ASSOC));
