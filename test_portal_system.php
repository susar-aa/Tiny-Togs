<?php
/**
 * Automated Test Suite for Tiny Togs Portal 5-Digit PIN System
 */

require_once __DIR__ . '/portal_auth.php';

echo "=======================================================\n";
echo "TINY TOGS PORTAL: 5-DIGIT PIN & TILE CONTROL TEST SUITE\n";
echo "=======================================================\n\n";

// Test 1: Verify Default Admin Authentication with PIN 12345
echo "[Test 1] Testing Admin Login with PIN 12345...\n";
$loginRes = portal_verify_pin('12345');
if (!$loginRes['success']) {
    throw new Exception("Test 1 Failed: Login with default PIN 12345 failed: " . $loginRes['message']);
}
echo "  -> SUCCESS: Signed in as '{$loginRes['user']['name']}' (Admin: {$loginRes['user']['is_admin']})\n";
echo "  -> Assigned Tiles: " . implode(', ', $loginRes['user']['allowed_tiles']) . "\n\n";

// Test 2: Verify All 5 Tiles in Catalog
echo "[Test 2] Verifying 5 Tiles Catalog...\n";
$catalog = portal_get_tiles_catalog();
if (count($catalog) !== 5) {
    throw new Exception("Test 2 Failed: Expected 5 tiles, found " . count($catalog));
}
if (!isset($catalog['expenses'])) {
    throw new Exception("Test 2 Failed: 'expenses' tile missing from catalog");
}
echo "  -> SUCCESS: 5 Tiles registered: " . implode(', ', array_keys($catalog)) . "\n";
echo "  -> Expense Tile Name: '{$catalog['expenses']['name']}' | URL: '{$catalog['expenses']['url']}' | Color: '{$catalog['expenses']['color']}'\n\n";

// Test 3: Create User with Restricted Tiles
echo "[Test 3] Creating Cashier User with PIN 22222 and only 'expenses' & 'master_data'...\n";
$pdo = portal_get_db();
$pdo->exec("DELETE FROM portal_users WHERE name = 'Cashier - Main Shop'");
$createRes = portal_create_user('Cashier - Main Shop', '22222', 0, ['expenses', 'master_data']);
if (!$createRes['success']) {
    throw new Exception("Test 3 Failed: User creation failed: " . $createRes['message']);
}
echo "  -> SUCCESS: {$createRes['message']}\n\n";

// Test 4: Test Login with New User PIN 22222
echo "[Test 4] Testing Login with PIN 22222...\n";
portal_logout();
$userLogin = portal_verify_pin('22222');
if (!$userLogin['success']) {
    throw new Exception("Test 4 Failed: Login with PIN 22222 failed: " . $userLogin['message']);
}
echo "  -> SUCCESS: Signed in as '{$userLogin['user']['name']}'\n";
echo "  -> Visible Tiles for this user: " . implode(', ', $userLogin['user']['allowed_tiles']) . "\n";
if (count($userLogin['user']['allowed_tiles']) !== 2 || !in_array('expenses', $userLogin['user']['allowed_tiles'])) {
    throw new Exception("Test 4 Failed: Tile restrictions not enforced");
}
echo "  -> SUCCESS: Strict per-user tile restriction verified!\n\n";

// Test 5: Duplicate PIN Prevention
echo "[Test 5] Testing Duplicate PIN Prevention (re-using 22222)...\n";
$dupRes = portal_create_user('Duplicate Tester', '22222', 0, ['expenses']);
if ($dupRes['success']) {
    throw new Exception("Test 5 Failed: Duplicate PIN was incorrectly accepted!");
}
echo "  -> SUCCESS: Duplicate PIN rejected with message: '{$dupRes['message']}'\n\n";

// Test 6: Invalid PIN Rejection
echo "[Test 6] Testing Invalid PIN Rejection...\n";
$badRes = portal_verify_pin('99999');
if ($badRes['success']) {
    throw new Exception("Test 6 Failed: Invalid PIN was accepted!");
}
echo "  -> SUCCESS: Invalid PIN rejected with message: '{$badRes['message']}'\n\n";

// Test 7: Clean Up Temporary User (Log in as Admin first)
echo "[Test 7] Cleaning Up Temporary User...\n";
portal_logout();
portal_verify_pin('12345'); // Login as Admin to perform deletion
$users = portal_get_users();
$tempUser = null;
foreach ($users as $u) {
    if ($u['name'] === 'Cashier - Main Shop') {
        $tempUser = $u;
        break;
    }
}
if ($tempUser) {
    $delRes = portal_delete_user($tempUser['id']);
    if (!$delRes['success']) {
        throw new Exception("Test 7 Failed: Could not delete temp user: " . $delRes['message']);
    }
    echo "  -> SUCCESS: Temp user cleaned up by Administrator.\n\n";
}

echo "=======================================================\n";
echo "ALL PORTAL PIN & TILE CONTROL TESTS PASSED!\n";
echo "=======================================================\n";
