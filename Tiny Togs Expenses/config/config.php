<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Global Application Configuration
 */

// Prevent direct script access
if (!defined('APP_INIT') && basename($_SERVER['PHP_SELF']) === basename(__FILE__)) {
    header('HTTP/1.0 403 Forbidden');
    exit('Direct access forbidden.');
}

// Environment: 'development' or 'production'
defined('APP_ENV') or define('APP_ENV', 'development');

// Error Reporting
if (APP_ENV === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(0);
    ini_set('display_errors', '0');
}

// Timezone
date_default_timezone_set('Asia/Colombo');

// Application Details
define('APP_NAME', 'Shop Expense Management System');
define('APP_SHORT_NAME', 'Tiny Togs Expenses');
define('APP_VERSION', '1.0.0');

// Base Paths
define('ROOT_PATH', dirname(__DIR__));
define('CONFIG_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'config');
define('INCLUDES_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'includes');

// Dynamic Base URL detection for Production & XAMPP
define('APP_DOMAIN', 'tinytogs.trycurtiss.com');
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443)) ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST'] ?? APP_DOMAIN;

// Detect project base folder path relative to web root
// Support both local XAMPP (/Tiny Togs/Tiny Togs Expenses) and production domain (tinytogs.trycurtiss.com)
$appSubdir = '/Tiny Togs/Tiny Togs Expenses';
if (php_sapi_name() === 'cli') {
    $appSubdir = '/Tiny Togs/Tiny Togs Expenses';
} elseif (isset($_SERVER['SCRIPT_NAME']) && strpos($_SERVER['SCRIPT_NAME'], 'Tiny Togs Expenses') !== false) {
    $pos = strpos($_SERVER['SCRIPT_NAME'], 'Tiny Togs Expenses');
    $appSubdir = substr($_SERVER['SCRIPT_NAME'], 0, $pos + strlen('Tiny Togs Expenses'));
} elseif ($host === APP_DOMAIN) {
    // If hosted at domain root or relative subfolder on tinytogs.trycurtiss.com
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    if (strpos($scriptDir, '/expenses') !== false) {
        $appSubdir = substr($scriptDir, 0, strpos($scriptDir, '/expenses') + strlen('/expenses'));
    } elseif (strpos($scriptDir, '/Tiny Togs Expenses') !== false) {
        $appSubdir = substr($scriptDir, 0, strpos($scriptDir, '/Tiny Togs Expenses') + strlen('/Tiny Togs Expenses'));
    } else {
        $appSubdir = ($scriptDir === '/' || $scriptDir === '.') ? '' : $scriptDir;
    }
}
define('BASE_URL', rtrim($protocol . $host . $appSubdir, '/'));

// Database Credentials
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'tiny_togs');
define('DB_USER', getenv('DB_USER') ?: 'tiny_togs');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : 'Susara@200611003614');
define('DB_CHARSET', 'utf8mb4');

// Authentication & Security Settings
define('SESSION_LIFETIME', 7200); // 2 hours
define('LOGIN_MAX_ATTEMPTS', 5);   // Max failed attempts before throttle
define('LOGIN_LOCKOUT_TIME', 600); // 10 minutes lockout window (seconds)
define('CSRF_TOKEN_KEY', 'csrf_token_tte');
