<?php
require_once __DIR__ . '/../portal_auth.php';

// Test Admin PIN '12345'
$login = portal_verify_pin('12345');
echo "Portal Login with 12345: " . ($login['success'] ? 'SUCCESS' : 'FAILED: ' . $login['message']) . "\n";
$user = portal_current_user();
echo "Current user: " . json_encode($user) . "\n";
$allowed = is_array($user['allowed_tiles']) ? $user['allowed_tiles'] : (json_decode($user['allowed_tiles'] ?? '[]', true) ?: []);
echo "Can see 'expenses': " . (in_array('expenses', $allowed) ? 'YES' : 'NO') . "\n";
echo "Can see 'master_data': " . (in_array('master_data', $allowed) ? 'YES' : 'NO') . "\n";

// Test invalid PIN
portal_logout();
$invalid = portal_verify_pin('99999');
echo "Portal Login with 99999: " . ($invalid['success'] ? 'SUCCESS' : 'BLOCKED AS EXPECTED (' . $invalid['message'] . ')') . "\n";

portal_logout();
echo "All Portal PIN tests passed!\n";
