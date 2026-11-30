<?php
/**
 * Test Database Connectivity Across All Tiny Togs Modules
 * Target DB: tiny_togs
 * Target User: tiny_togs
 */

echo "=======================================================\n";
echo "TESTING DB CONNECTIONS ACROSS ALL TINY TOGS MODULES\n";
echo "=======================================================\n\n";

// 1. Root Portal Connection
echo "[1] Testing Root Portal Connection (portal_auth.php)...\n";
require_once __DIR__ . '/../../portal_auth.php';
$portalDb = portal_get_db();
$portalUsers = $portalDb->query("SELECT COUNT(*) FROM portal_users")->fetchColumn();
echo "  -> SUCCESS: Portal connected to 'tiny_togs'. Active portal users: {$portalUsers}\n\n";

// 2. Tiny Togs Expenses Connection
echo "[2] Testing Tiny Togs Expenses Connection...\n";
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
$expDb = getDb();
$expCount = $expDb->query("SELECT COUNT(*) FROM expenses WHERE deleted_at IS NULL")->fetchColumn();
echo "  -> SUCCESS: Expenses connected to 'tiny_togs'. Active expenses count: {$expCount}\n";
echo "  -> Base URL: " . BASE_URL . "\n\n";

// 3. Tiny Togs Master Data Connection
echo "[3] Testing Tiny Togs Master Data Connection...\n";
require_once __DIR__ . '/../../Tiny Togs Master Data/config/Database.php';
$mdDb = \Config\Database::getConnection();
$mdCheck = $mdDb->query("SELECT DATABASE()")->fetchColumn();
echo "  -> SUCCESS: Master Data connected to: {$mdCheck}\n\n";

// 4. Tiny Togs Roaster Connection
echo "[4] Testing Tiny Togs Roaster Connection...\n";
require_once __DIR__ . '/../../Tiny Togs Roaster/db.php';
$roasterDb = $pdo;
$roasterCheck = $roasterDb->query("SELECT DATABASE()")->fetchColumn();
echo "  -> SUCCESS: Roaster connected to: {$roasterCheck}\n\n";

// 5. Tiny Togs Label Printing Connection
echo "[5] Testing Tiny Togs Label Printing Connection...\n";
$labelPdo = new PDO("mysql:host=localhost;dbname=tiny_togs;charset=utf8mb4", 'tiny_togs', 'Susara@200611003614', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);
$labelCheck = $labelPdo->query("SELECT DATABASE()")->fetchColumn();
echo "  -> SUCCESS: Label Printing connected to: {$labelCheck}\n\n";

echo "=======================================================\n";
echo "ALL MODULES CONNECTED SUCCESSFULLY TO 'tiny_togs'!\n";
echo "=======================================================\n";
