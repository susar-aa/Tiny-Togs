<?php
$pdo = new PDO('mysql:host=localhost', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

// 1. Create database tiny_togs
$pdo->exec("CREATE DATABASE IF NOT EXISTS `tiny_togs` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

// 2. Create user tiny_togs with password Susara@200611003614 and grant permissions
$pdo->exec("CREATE USER IF NOT EXISTS 'tiny_togs'@'localhost' IDENTIFIED BY 'Susara@200611003614'");
$pdo->exec("ALTER USER 'tiny_togs'@'localhost' IDENTIFIED BY 'Susara@200611003614'");
$pdo->exec("GRANT ALL PRIVILEGES ON `tiny_togs`.* TO 'tiny_togs'@'localhost'");
$pdo->exec("GRANT ALL PRIVILEGES ON `tiny_togs_%`.* TO 'tiny_togs'@'localhost'");
$pdo->exec("FLUSH PRIVILEGES");

echo "Local user 'tiny_togs' and database 'tiny_togs' configured successfully.\n";
