<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Secure Session & CSRF Management
 */

require_once __DIR__ . '/../config/config.php';

function init_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || 
                    (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);

        session_set_cookie_params([
            'lifetime' => SESSION_LIFETIME,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isSecure,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);

        session_name('tte_session_id');
        session_start();
    }
}

// Automatically initialize session when this file is included
init_session();

/**
 * Generate or get existing CSRF token
 *
 * @return string
 */
function csrf_token(): string {
    if (empty($_SESSION[CSRF_TOKEN_KEY])) {
        $_SESSION[CSRF_TOKEN_KEY] = bin2hex(random_bytes(32));
    }
    return $_SESSION[CSRF_TOKEN_KEY];
}

/**
 * Output HTML hidden input field with CSRF token
 *
 * @return string
 */
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Verify submitted CSRF token
 *
 * @param string|null $token
 * @return bool
 */
function verify_csrf_token(?string $token): bool {
    if (empty($token) || empty($_SESSION[CSRF_TOKEN_KEY])) {
        return false;
    }
    return hash_equals($_SESSION[CSRF_TOKEN_KEY], $token);
}

/**
 * Regenerate CSRF token (useful after sensitive operations)
 *
 * @return string
 */
function regenerate_csrf_token(): string {
    $_SESSION[CSRF_TOKEN_KEY] = bin2hex(random_bytes(32));
    return $_SESSION[CSRF_TOKEN_KEY];
}
