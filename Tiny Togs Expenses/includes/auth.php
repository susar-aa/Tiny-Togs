<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Authentication & Security Functions
 */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../config/database.php';

/**
 * Auto-initialize default admin session when Expense System login is disabled
 * (Access is gated by the root Tiny Togs PIN Portal)
 *
 * @return void
 */
function ensure_default_admin_session(): void {
    if (empty($_SESSION['user_id']) || empty($_SESSION['username'])) {
        $_SESSION['user_id']      = 1;
        $_SESSION['username']     = 'admin';
        $_SESSION['full_name']    = 'Tiny Togs Administrator';
        $_SESSION['logged_in_at'] = $_SESSION['logged_in_at'] ?? time();
    }
}

/**
 * Check if current visitor is authenticated
 *
 * @return bool
 */
function is_authenticated(): bool {
    ensure_default_admin_session();
    return true;
}

/**
 * Get current authenticated user details from session
 *
 * @return array|null
 */
function current_user(): ?array {
    ensure_default_admin_session();
    return [
        'id'        => (int)$_SESSION['user_id'],
        'username'  => (string)$_SESSION['username'],
        'full_name' => (string)($_SESSION['full_name'] ?? 'Administrator'),
        'logged_in' => $_SESSION['logged_in_at'] ?? null,
    ];
}

/**
 * Ensure session is initialized (no separate Expense login required)
 *
 * @return void
 */
function require_login(): void {
    ensure_default_admin_session();
}

/**
 * Redirect already authenticated users (e.g. from login page to dashboard)
 *
 * @return void
 */
function require_guest(): void {
    if (is_authenticated()) {
        redirect('dashboard/index.php');
    }
}

/**
 * Check rate limit / brute-force protection for login attempts
 *
 * @param string $ip
 * @return array ['allowed' => bool, 'remaining_seconds' => int, 'attempts' => int]
 */
function check_login_rate_limit(string $ip): array {
    $db = getDb();
    $cutoff = date('Y-m-d H:i:s', time() - LOGIN_LOCKOUT_TIME);

    // Explicit column selection & indexed composite query
    $stmt = $db->prepare("
        SELECT COUNT(id) AS attempt_count, MAX(attempted_at) AS last_attempt 
        FROM expense_login_attempts 
        WHERE ip_address = :ip AND attempted_at >= :cutoff
    ");
    $stmt->execute([
        ':ip'     => $ip,
        ':cutoff' => $cutoff
    ]);
    $result = $stmt->fetch();

    $attempts = (int)($result['attempt_count'] ?? 0);

    if ($attempts >= LOGIN_MAX_ATTEMPTS) {
        $lastAttemptTime = strtotime($result['last_attempt']);
        $elapsed = time() - $lastAttemptTime;
        $remaining = max(1, LOGIN_LOCKOUT_TIME - $elapsed);
        return [
            'allowed'           => false,
            'remaining_seconds' => $remaining,
            'attempts'          => $attempts
        ];
    }

    return [
        'allowed'           => true,
        'remaining_seconds' => 0,
        'attempts'          => $attempts
    ];
}

/**
 * Record a failed login attempt
 *
 * @param string $ip
 * @param string $username
 * @return void
 */
function record_failed_login(string $ip, string $username): void {
    $db = getDb();
    $stmt = $db->prepare("
        INSERT INTO expense_login_attempts (ip_address, username, attempted_at) 
        VALUES (:ip, :username, NOW())
    ");
    $stmt->execute([
        ':ip'       => $ip,
        ':username' => substr($username, 0, 50)
    ]);
}

/**
 * Clear failed login attempts for this IP after successful login
 *
 * @param string $ip
 * @return void
 */
function clear_login_attempts(string $ip): void {
    $db = getDb();
    $stmt = $db->prepare("DELETE FROM expense_login_attempts WHERE ip_address = :ip");
    $stmt->execute([':ip' => $ip]);
}

/**
 * Attempt user authentication
 *
 * @param string $username
 * @param string $password
 * @return array ['success' => bool, 'message' => string]
 */
function authenticate_user(string $username, string $password): array {
    $ip = get_client_ip();

    // 1. Check rate limit
    $rateCheck = check_login_rate_limit($ip);
    if (!$rateCheck['allowed']) {
        $minutes = ceil($rateCheck['remaining_seconds'] / 60);
        return [
            'success' => false,
            'message' => "Too many failed login attempts. Please wait {$minutes} minute(s) before trying again."
        ];
    }

    $db = getDb();

    // 2. Query user by username (Explicit columns)
    $stmt = $db->prepare("
        SELECT id, username, password_hash, full_name 
        FROM expense_users 
        WHERE username = :username 
        LIMIT 1
    ");
    $stmt->execute([':username' => $username]);
    $user = $stmt->fetch();

    // 3. Verify user and password hash
    if (!$user || !password_verify($password, $user['password_hash'])) {
        record_failed_login($ip, $username);
        $attemptsLeft = LOGIN_MAX_ATTEMPTS - ($rateCheck['attempts'] + 1);
        $warning = $attemptsLeft > 0 
            ? " ($attemptsLeft attempt(s) remaining before lockout)" 
            : " (Account locked for 10 minutes)";

        return [
            'success' => false,
            'message' => "Invalid username or password." . ($attemptsLeft <= 2 ? $warning : "")
        ];
    }

    // 4. Successful login: Clear failed attempts and regenerate session
    clear_login_attempts($ip);
    if (!headers_sent()) {
        session_regenerate_id(true);
    }

    $_SESSION['user_id']      = (int)$user['id'];
    $_SESSION['username']     = (string)$user['username'];
    $_SESSION['full_name']    = (string)$user['full_name'];
    $_SESSION['logged_in_at'] = time();

    // Re-seed CSRF token
    regenerate_csrf_token();

    return [
        'success' => true,
        'message' => 'Login successful.'
    ];
}

/**
 * Terminate user session and logout
 *
 * @return void
 */
function logout_user(): void {
    $_SESSION = [];

    if (ini_get("session.use_cookies") && !headers_sent()) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();
}
