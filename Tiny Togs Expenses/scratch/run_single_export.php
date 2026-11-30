<?php
/**
 * Single export runner for CLI testing
 */

$qs = $argv[1] ?? 'format=xlsx&report=combined';
parse_str($qs, $_GET);

$_SESSION['user_id'] = 1;
$_SESSION['username'] = 'admin';
$_SESSION['full_name'] = 'Administrator';

ob_start();
include __DIR__ . '/../reports/export.php';
$out = ob_get_clean();

echo strlen($out);
