<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Return to Root Portal
 */

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';

$portalUrl = rtrim(dirname(BASE_URL), '/') . '/';
redirect($portalUrl);
