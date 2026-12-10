<?php
$pdo = new PDO("mysql:host=localhost;dbname=tiny_togs", "tiny_togs", "Susara@200611003614", [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

$rows = $pdo->query("SELECT id, name, pin_hash, is_admin, allowed_tiles, is_active FROM portal_users ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
print_r($rows);
