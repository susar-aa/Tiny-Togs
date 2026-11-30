<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Logout Handler
 */

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

logout_user();

set_flash('info', 'You have been successfully signed out.');
redirect('auth/login.php');
