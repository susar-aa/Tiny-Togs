<?php
/**
 * Tiny Togs Portal - Authentication & User Management Engine
 * 5-Digit PIN System with Per-User Tile Visibility Control
 */

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_name('tt_portal_session');
    session_start();
}

// Database Connection
function portal_get_db(): PDO {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $host = getenv('DB_HOST') ?: 'localhost';
    $user = getenv('DB_USER') ?: 'tiny_togs';
    $pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : 'Susara@200611003614';
    $dbname = getenv('DB_NAME') ?: 'tiny_togs';

    try {
        $pdo = new PDO("mysql:host={$host};dbname={$dbname};charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false
        ]);
    } catch (PDOException $e) {
        // Fallback: try connecting without dbname and auto-create database if missing
        try {
            $rootPdo = new PDO("mysql:host={$host};charset=utf8mb4", $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
            ]);
            $rootPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbname}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo = new PDO("mysql:host={$host};dbname={$dbname};charset=utf8mb4", $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false
            ]);
            portal_bootstrap_schema($pdo);
        } catch (PDOException $ex) {
            die("Portal Database Connection Error: " . htmlspecialchars($ex->getMessage()));
        }
    }

    return $pdo;
}

// Bootstrap schema and seed default admin if empty
function portal_bootstrap_schema(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `portal_users` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `name` VARCHAR(100) NOT NULL,
          `pin_hash` VARCHAR(255) NOT NULL,
          `is_admin` TINYINT(1) NOT NULL DEFAULT 0,
          `allowed_tiles` TEXT NOT NULL,
          `is_active` TINYINT(1) NOT NULL DEFAULT 1,
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_portal_users_active` (`is_active`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

        CREATE TABLE IF NOT EXISTS `portal_login_attempts` (
          `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `ip_address` VARCHAR(45) NOT NULL,
          `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_portal_attempts_lookup` (`ip_address`, `attempted_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");

    // Seed default admin if table is empty
    $count = (int)$pdo->query("SELECT COUNT(*) FROM portal_users")->fetchColumn();
    if ($count === 0) {
        $defaultPinHash = password_hash('12345', PASSWORD_DEFAULT);
        $allTiles = json_encode(['master_data', 'staff_roster', 'standard_labels', 'importer_labels', 'expenses']);
        $stmt = $pdo->prepare("
            INSERT INTO portal_users (name, pin_hash, is_admin, allowed_tiles, is_active)
            VALUES ('Administrator', :hash, 1, :tiles, 1)
        ");
        $stmt->execute([':hash' => $defaultPinHash, ':tiles' => $allTiles]);
    }
}

// IP Rate Limiter
function portal_check_rate_limit(string $ip): array {
    $pdo = portal_get_db();
    $cutoff = date('Y-m-d H:i:s', time() - 600); // 10 minutes window

    $stmt = $pdo->prepare("
        SELECT COUNT(id) AS attempt_count, MAX(attempted_at) AS last_attempt 
        FROM portal_login_attempts 
        WHERE ip_address = :ip AND attempted_at >= :cutoff
    ");
    $stmt->execute([':ip' => $ip, ':cutoff' => $cutoff]);
    $res = $stmt->fetch();

    $attempts = (int)($res['attempt_count'] ?? 0);
    if ($attempts >= 5) {
        $lastTime = strtotime($res['last_attempt']);
        $remaining = max(1, 600 - (time() - $lastTime));
        return ['allowed' => false, 'remaining_seconds' => $remaining, 'attempts' => $attempts];
    }

    return ['allowed' => true, 'remaining_seconds' => 0, 'attempts' => $attempts];
}

function portal_record_failed_attempt(string $ip): void {
    $pdo = portal_get_db();
    $stmt = $pdo->prepare("INSERT INTO portal_login_attempts (ip_address, attempted_at) VALUES (:ip, NOW())");
    $stmt->execute([':ip' => $ip]);
}

function portal_clear_attempts(string $ip): void {
    $pdo = portal_get_db();
    $stmt = $pdo->prepare("DELETE FROM portal_login_attempts WHERE ip_address = :ip");
    $stmt->execute([':ip' => $ip]);
}

function portal_get_client_ip(): string {
    $ipKeys = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
    foreach ($ipKeys as $key) {
        if (!empty($_SERVER[$key])) {
            $ipList = explode(',', $_SERVER[$key]);
            $ip = trim($ipList[0]);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }
    return '127.0.0.1';
}

// Authentication
function portal_current_user(): ?array {
    return $_SESSION['portal_user'] ?? null;
}

function portal_is_logged_in(): bool {
    return !empty($_SESSION['portal_user']['id']);
}

function portal_logout(): void {
    unset($_SESSION['portal_user']);
}

function portal_verify_pin(string $pin): array {
    $pin = trim($pin);
    if (!preg_match('/^[0-9]{5}$/', $pin)) {
        return ['success' => false, 'message' => 'PIN must be exactly 5 digits.'];
    }

    $ip = portal_get_client_ip();
    $rate = portal_check_rate_limit($ip);
    if (!$rate['allowed']) {
        $mins = ceil($rate['remaining_seconds'] / 60);
        return ['success' => false, 'message' => "Too many incorrect attempts. Please wait {$mins} minute(s) before retrying."];
    }

    $pdo = portal_get_db();
    $stmt = $pdo->query("SELECT id, name, pin_hash, is_admin, allowed_tiles FROM portal_users WHERE is_active = 1");
    $users = $stmt->fetchAll();

    foreach ($users as $u) {
        if (password_verify($pin, $u['pin_hash'])) {
            portal_clear_attempts($ip);

            $allowed = json_decode($u['allowed_tiles'], true);
            if (!is_array($allowed)) {
                $allowed = [];
            }

            $_SESSION['portal_user'] = [
                'id'            => (int)$u['id'],
                'name'          => (string)$u['name'],
                'is_admin'      => (int)$u['is_admin'],
                'allowed_tiles' => $allowed,
                'logged_in_at'  => time()
            ];

            return ['success' => true, 'user' => $_SESSION['portal_user']];
        }
    }

    portal_record_failed_attempt($ip);
    $attemptsLeft = 5 - ($rate['attempts'] + 1);
    $warn = $attemptsLeft > 0 ? " ({$attemptsLeft} attempt(s) remaining)" : " (Account locked for 10 minutes)";

    return ['success' => false, 'message' => 'Invalid 5-digit PIN.' . ($attemptsLeft <= 2 ? $warn : '')];
}

// Available Systems / Tiles Registry
function portal_get_tiles_catalog(): array {
    return [
        'master_data' => [
            'id'          => 'master_data',
            'name'        => 'Master Data',
            'description' => 'Manage products, categories, suppliers, and inventory classification.',
            'url'         => 'Tiny%20Togs%20Master%20Data/',
            'icon'        => 'fa-solid fa-database',
            'color'       => 'blue',
            'hex'         => '#007aff',
            'bg_light'    => '#e8f3ff',
            'delay'       => 'd1'
        ],
        'staff_roster' => [
            'id'          => 'staff_roster',
            'name'        => 'Staff Roster',
            'description' => 'Manage employee shifts, schedules, leaves, and generate monthly rosters.',
            'url'         => 'Tiny%20Togs%20Roaster/',
            'icon'        => 'fa-solid fa-calendar-days',
            'color'       => 'green',
            'hex'         => '#34c759',
            'bg_light'    => '#e6f9ed',
            'delay'       => 'd2'
        ],
        'standard_labels' => [
            'id'          => 'standard_labels',
            'name'        => 'Standard Labels',
            'description' => 'Decode batch codes and print product & expiry stickers for Zebra ZD230.',
            'url'         => 'Tiny%20Togs%20Label%20Printing/',
            'icon'        => 'fa-solid fa-tags',
            'color'       => 'purple',
            'hex'         => '#af52de',
            'bg_light'    => '#f3eafb',
            'delay'       => 'd3'
        ],
        'importer_labels' => [
            'id'          => 'importer_labels',
            'name'        => 'Importer Label Printing',
            'description' => 'Print importer name, address, contact details, and SLS certification stickers.',
            'url'         => 'Tiny%20Togs%20Label%20Printing/manufacturer.php',
            'icon'        => 'fa-solid fa-truck-ramp-box',
            'color'       => 'orange',
            'hex'         => '#ff9500',
            'bg_light'    => '#fff5e6',
            'delay'       => 'd4'
        ],
        'expenses' => [
            'id'          => 'expenses',
            'name'        => 'Expense Management',
            'description' => 'Manage Shop, Town & Café expenditures, shared petty cash, and financial analytics.',
            'url'         => 'Tiny%20Togs%20Expenses/',
            'icon'        => 'fa-solid fa-wallet',
            'color'       => 'rose',
            'hex'         => '#ff2d55',
            'bg_light'    => '#ffe6eb',
            'delay'       => 'd5'
        ]
    ];
}

// User Management CRUD Functions
function portal_get_users(): array {
    $pdo = portal_get_db();
    $stmt = $pdo->query("SELECT id, name, is_admin, allowed_tiles, is_active, created_at, updated_at FROM portal_users ORDER BY id ASC");
    $users = $stmt->fetchAll();
    foreach ($users as &$u) {
        $tiles = json_decode($u['allowed_tiles'], true);
        $u['allowed_tiles_array'] = is_array($tiles) ? $tiles : [];
    }
    return $users;
}

function portal_create_user(string $name, string $pin, int $isAdmin, array $allowedTiles): array {
    $name = trim($name);
    $pin = trim($pin);

    if (empty($name)) {
        return ['success' => false, 'message' => 'User name is required.'];
    }
    if (!preg_match('/^[0-9]{5}$/', $pin)) {
        return ['success' => false, 'message' => 'PIN must be exactly 5 digits.'];
    }

    $pdo = portal_get_db();

    // Check PIN uniqueness across active users
    $allUsers = $pdo->query("SELECT id, name, pin_hash FROM portal_users WHERE is_active = 1")->fetchAll();
    foreach ($allUsers as $u) {
        if (password_verify($pin, $u['pin_hash'])) {
            return ['success' => false, 'message' => "This 5-digit PIN is already assigned to user '{$u['name']}'. Please choose a unique PIN."];
        }
    }

    $validCatalog = array_keys(portal_get_tiles_catalog());
    $sanitizedTiles = array_values(array_intersect($validCatalog, $allowedTiles));

    $hash = password_hash($pin, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("
        INSERT INTO portal_users (name, pin_hash, is_admin, allowed_tiles, is_active)
        VALUES (:name, :hash, :is_admin, :tiles, 1)
    ");
    $stmt->execute([
        ':name'     => $name,
        ':hash'     => $hash,
        ':is_admin' => $isAdmin ? 1 : 0,
        ':tiles'    => json_encode($sanitizedTiles)
    ]);

    return ['success' => true, 'message' => "User '{$name}' created successfully."];
}

function portal_update_user(int $id, string $name, ?string $pin, int $isAdmin, array $allowedTiles): array {
    $name = trim($name);
    if (empty($name)) {
        return ['success' => false, 'message' => 'User name is required.'];
    }

    $pdo = portal_get_db();
    $stmtUser = $pdo->prepare("SELECT id, name, pin_hash, is_admin FROM portal_users WHERE id = :id");
    $stmtUser->execute([':id' => $id]);
    $user = $stmtUser->fetch();
    if (!$user) {
        return ['success' => false, 'message' => 'User not found.'];
    }

    $newPinHash = null;
    if ($pin !== null && trim($pin) !== '') {
        $pin = trim($pin);
        if (!preg_match('/^[0-9]{5}$/', $pin)) {
            return ['success' => false, 'message' => 'PIN must be exactly 5 digits.'];
        }

        // Check PIN uniqueness against OTHER users
        $allUsers = $pdo->prepare("SELECT id, name, pin_hash FROM portal_users WHERE is_active = 1 AND id != :id");
        $allUsers->execute([':id' => $id]);
        foreach ($allUsers->fetchAll() as $u) {
            if (password_verify($pin, $u['pin_hash'])) {
                return ['success' => false, 'message' => "This PIN is already assigned to '{$u['name']}'. Please choose another PIN."];
            }
        }
        $newPinHash = password_hash($pin, PASSWORD_DEFAULT);
    }

    // Protect against removing last admin
    if ($user['is_admin'] && !$isAdmin) {
        $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM portal_users WHERE is_admin = 1 AND is_active = 1 AND id != {$id}")->fetchColumn();
        if ($adminCount < 1) {
            return ['success' => false, 'message' => 'Cannot revoke admin status from the only active administrator.'];
        }
    }

    $validCatalog = array_keys(portal_get_tiles_catalog());
    $sanitizedTiles = array_values(array_intersect($validCatalog, $allowedTiles));

    if ($newPinHash !== null) {
        $stmt = $pdo->prepare("
            UPDATE portal_users 
            SET name = :name, pin_hash = :hash, is_admin = :is_admin, allowed_tiles = :tiles 
            WHERE id = :id
        ");
        $stmt->execute([
            ':name'     => $name,
            ':hash'     => $newPinHash,
            ':is_admin' => $isAdmin ? 1 : 0,
            ':tiles'    => json_encode($sanitizedTiles),
            ':id'       => $id
        ]);
    } else {
        $stmt = $pdo->prepare("
            UPDATE portal_users 
            SET name = :name, is_admin = :is_admin, allowed_tiles = :tiles 
            WHERE id = :id
        ");
        $stmt->execute([
            ':name'     => $name,
            ':is_admin' => $isAdmin ? 1 : 0,
            ':tiles'    => json_encode($sanitizedTiles),
            ':id'       => $id
        ]);
    }

    // If current session is this user, refresh their session data
    if (!empty($_SESSION['portal_user']) && $_SESSION['portal_user']['id'] === $id) {
        $_SESSION['portal_user']['name'] = $name;
        $_SESSION['portal_user']['is_admin'] = $isAdmin ? 1 : 0;
        $_SESSION['portal_user']['allowed_tiles'] = $sanitizedTiles;
    }

    return ['success' => true, 'message' => "User '{$name}' updated successfully."];
}

function portal_delete_user(int $id): array {
    $pdo = portal_get_db();

    // Prevent deleting self
    if (!empty($_SESSION['portal_user']) && $_SESSION['portal_user']['id'] === $id) {
        return ['success' => false, 'message' => 'You cannot delete your own currently active account.'];
    }

    // Prevent deleting last admin
    $user = $pdo->query("SELECT id, is_admin, name FROM portal_users WHERE id = {$id}")->fetch();
    if (!$user) {
        return ['success' => false, 'message' => 'User not found.'];
    }
    if ($user['is_admin']) {
        $otherAdmins = (int)$pdo->query("SELECT COUNT(*) FROM portal_users WHERE is_admin = 1 AND is_active = 1 AND id != {$id}")->fetchColumn();
        if ($otherAdmins < 1) {
            return ['success' => false, 'message' => 'Cannot delete the only remaining administrator account.'];
        }
    }

    $stmt = $pdo->prepare("DELETE FROM portal_users WHERE id = :id");
    $stmt->execute([':id' => $id]);

    return ['success' => true, 'message' => "User '{$user['name']}' has been removed."];
}
