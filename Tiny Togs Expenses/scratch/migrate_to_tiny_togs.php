<?php
$pdo = new PDO('mysql:host=localhost', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");
$pdo->exec("USE `tiny_togs`");

// 1. Export schema/data from tiny_togs_expenses into tiny_togs
$tablesExpenses = $pdo->query("SHOW TABLES FROM `tiny_togs_expenses`")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tablesExpenses as $table) {
    echo "Copying table {$table} from tiny_togs_expenses to tiny_togs...\n";
    $createSql = $pdo->query("SHOW CREATE TABLE `tiny_togs_expenses`.`{$table}`")->fetch(PDO::FETCH_ASSOC)['Create Table'];
    $pdo->exec("DROP TABLE IF EXISTS `tiny_togs`.`{$table}`");
    $pdo->exec($createSql);
    $pdo->exec("INSERT INTO `tiny_togs`.`{$table}` SELECT * FROM `tiny_togs_expenses`.`{$table}`");
}

// 2. Export tables from tiny_togs_portal into tiny_togs
$tablesPortal = $pdo->query("SHOW TABLES FROM `tiny_togs_portal`")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tablesPortal as $table) {
    echo "Copying table {$table} from tiny_togs_portal to tiny_togs...\n";
    $createSql = $pdo->query("SHOW CREATE TABLE `tiny_togs_portal`.`{$table}`")->fetch(PDO::FETCH_ASSOC)['Create Table'];
    $pdo->exec("DROP TABLE IF EXISTS `tiny_togs`.`{$table}`");
    $pdo->exec($createSql);
    $pdo->exec("INSERT INTO `tiny_togs`.`{$table}` SELECT * FROM `tiny_togs_portal`.`{$table}`");
}

$pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
echo "All tables migrated to database 'tiny_togs' successfully.\n";
