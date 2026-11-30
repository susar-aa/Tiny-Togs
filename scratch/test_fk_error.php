<?php
$pdo = new PDO("mysql:host=localhost;dbname=tiny_togs", "tiny_togs", "Susara@200611003614");
try {
    $pdo->exec("DROP TABLE IF EXISTS test_sub");
    $pdo->exec("DROP TABLE IF EXISTS test_parent");
    $pdo->exec("CREATE TABLE test_parent (id INT(11) NOT NULL PRIMARY KEY) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE test_sub (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        parent_id INT UNSIGNED NOT NULL,
        CONSTRAINT fk_test FOREIGN KEY (parent_id) REFERENCES test_parent(id)
    ) ENGINE=InnoDB");
    echo "Success!";
} catch (Exception $e) {
    echo "Caught: " . $e->getMessage() . "\n";
}
