<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Entry Point Router (Direct to Dashboard)
 */

require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

ensure_default_admin_session();
redirect('dashboard/index.php');
