<?php
$pdo = new PDO("mysql:host=localhost;dbname=tiny_togs", "tiny_togs", "Susara@200611003614");
$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
echo "Tables in tiny_togs:\n";
print_r($tables);

foreach (['categories', 'subcategories', 'expense_categories', 'products'] as $t) {
    if (in_array($t, $tables)) {
        echo "\nSchema of $t:\n";
        $cols = $pdo->query("DESCRIBE `$t`")->fetchAll(PDO::FETCH_ASSOC);
        print_r($cols);
    }
}
