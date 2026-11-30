<?php
try {
    $pdo = new PDO('mysql:host=localhost;dbname=tiny_togs;charset=utf8mb4', 'tiny_togs', 'Susara@200611003614', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
    ]);
    echo "SUCCESS: Connected to database 'tiny_togs' with user 'tiny_togs'!\n";
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
