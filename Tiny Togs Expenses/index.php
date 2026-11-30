<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Entry Point Router
 */

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

if (is_authenticated()) {
    redirect('dashboard/index.php');
} else {
    redirect('auth/login.php');
}
