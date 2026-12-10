<?php
$pdo = new PDO("mysql:host=localhost;dbname=tiny_togs", "tiny_togs", "Susara@200611003614", [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);
$res = $pdo->query("SHOW CREATE TABLE expenses")->fetch(PDO::FETCH_ASSOC);
echo $res['Create Table'] . "\n";
