<?php
$pdo = new PDO("mysql:host=localhost;dbname=tiny_togs", "tiny_togs", "Susara@200611003614", [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

$pdo->exec("SET FOREIGN_KEY_CHECKS = 0");
$pdo->exec("ALTER TABLE `expenses` DROP FOREIGN KEY `fk_expenses_category`");
$pdo->exec("ALTER TABLE `expenses` DROP FOREIGN KEY `fk_expenses_subcategory`");
$pdo->exec("ALTER TABLE `expenses`
    ADD CONSTRAINT `fk_expenses_category` FOREIGN KEY (`category_id`) REFERENCES `expense_categories` (`id`) ON UPDATE CASCADE,
    ADD CONSTRAINT `fk_expenses_subcategory` FOREIGN KEY (`subcategory_id`) REFERENCES `expense_subcategories` (`id`) ON DELETE SET NULL ON UPDATE CASCADE");
$pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

echo "Foreign keys updated!\n";
$res = $pdo->query("SHOW CREATE TABLE expenses")->fetch(PDO::FETCH_ASSOC);
echo $res['Create Table'] . "\n";
