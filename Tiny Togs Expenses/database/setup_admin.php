<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Administrator Account Setup Utility
 * 
 * Usage via CLI:
 *   php database/setup_admin.php [username] [password] [full_name]
 * 
 * Usage via Web:
 *   Navigate to /database/setup_admin.php
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';

$isCli = (php_sapi_name() === 'cli');

$db = getDb();

// Check if any admin already exists
$stmt = $db->query("SELECT id, username, full_name, created_at FROM expense_users LIMIT 1");
$existingUser = $stmt->fetch();

$message = '';
$error = '';
$success = false;

// Handle CLI execution
if ($isCli) {
    global $argv;
    $username = $argv[1] ?? 'admin';
    $password = $argv[2] ?? '';
    $fullName = $argv[3] ?? 'System Administrator';

    if (empty($password)) {
        // Generate random secure 12-char password
        $password = bin2hex(random_bytes(6)) . '!A9';
        echo "\n[INFO] No password provided. Generated secure password: {$password}\n";
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    if ($existingUser) {
        $update = $db->prepare("UPDATE expense_users SET username = :username, password_hash = :hash, full_name = :name WHERE id = :id");
        $update->execute([
            ':username' => $username,
            ':hash'     => $hash,
            ':name'     => $fullName,
            ':id'       => $existingUser['id']
        ]);
        echo "[SUCCESS] Existing administrator updated.\n";
    } else {
        $insert = $db->prepare("INSERT INTO expense_users (username, password_hash, full_name) VALUES (:username, :hash, :name)");
        $insert->execute([
            ':username' => $username,
            ':hash'     => $hash,
            ':name'     => $fullName
        ]);
        echo "[SUCCESS] Administrator account created.\n";
    }

    echo "Username:  {$username}\n";
    echo "Password:  {$password}\n";
    echo "Full Name: {$fullName}\n\n";
    exit(0);
}

// Handle Web execution
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please refresh.';
    } else {
        $username = clean_input($_POST['username'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $fullName = clean_input($_POST['full_name'] ?? '');

        if (empty($username) || empty($password) || empty($fullName)) {
            $error = 'All fields are required.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters long.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);

            if ($existingUser) {
                $update = $db->prepare("UPDATE expense_users SET username = :username, password_hash = :hash, full_name = :name WHERE id = :id");
                $update->execute([
                    ':username' => $username,
                    ':hash'     => $hash,
                    ':name'     => $fullName,
                    ':id'       => $existingUser['id']
                ]);
                $message = "Administrator '{$username}' updated successfully! You may now sign in.";
            } else {
                $insert = $db->prepare("INSERT INTO expense_users (username, password_hash, full_name) VALUES (:username, :hash, :name)");
                $insert->execute([
                    ':username' => $username,
                    ':hash'     => $hash,
                    ':name'     => $fullName
                ]);
                $message = "Administrator '{$username}' created successfully! You may now sign in.";
            }
            $success = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administrator Setup — <?= e(APP_SHORT_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/style.css">
</head>
<body class="tte-auth-wrapper">

<div class="tte-login-card" style="max-width: 500px;">
    <div class="tte-login-header">
        <div class="tte-login-logo">
            <i class="bi bi-shield-lock-fill"></i>
        </div>
        <h1 class="h4 fw-bold text-dark mb-1">Administrator Setup</h1>
        <p class="text-secondary small mb-0">Initialize or update the primary administrator credentials</p>
    </div>

    <div class="tte-login-body">
        <?php if ($success): ?>
            <div class="alert alert-success d-flex align-items-center mb-4">
                <i class="bi bi-check-circle-fill me-2 fs-5"></i>
                <div><?= e($message) ?></div>
            </div>
            <div class="d-grid">
                <a href="<?= e(BASE_URL) ?>/auth/login.php" class="btn btn-primary">
                    <i class="bi bi-box-arrow-in-right me-1"></i> Proceed to Login
                </a>
            </div>
        <?php else: ?>
            <?php if (!empty($error)): ?>
                <div class="alert alert-danger d-flex align-items-center mb-4">
                    <i class="bi bi-exclamation-triangle-fill me-2 fs-5"></i>
                    <div><?= e($error) ?></div>
                </div>
            <?php endif; ?>

            <?php if ($existingUser): ?>
                <div class="alert alert-info py-2 small mb-3">
                    <i class="bi bi-info-circle me-1"></i> An administrator account (<strong><?= e($existingUser['username']) ?></strong>) already exists. Submitting will reset its credentials.
                </div>
            <?php endif; ?>

            <form method="POST" autocomplete="off">
                <?= csrf_field() ?>

                <div class="mb-3">
                    <label for="full_name" class="form-label">Full Name</label>
                    <input type="text" class="form-control" id="full_name" name="full_name" value="<?= e($existingUser['full_name'] ?? 'System Administrator') ?>" required>
                </div>

                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <input type="text" class="form-control" id="username" name="username" value="<?= e($existingUser['username'] ?? 'admin') ?>" required>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label">Password (Minimum 8 characters)</label>
                    <div class="input-group">
                        <input type="password" class="form-control" id="password" name="password" minlength="8" required placeholder="Enter strong password">
                        <button class="btn btn-outline-secondary" type="button" data-password-toggle="password">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="d-grid mb-3">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i> <?= $existingUser ? 'Update Administrator' : 'Create Administrator' ?>
                    </button>
                </div>

                <div class="text-center">
                    <a href="<?= e(BASE_URL) ?>/auth/login.php" class="text-decoration-none small text-muted">
                        <i class="bi bi-arrow-left me-1"></i> Back to Login
                    </a>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(BASE_URL) ?>/assets/js/app.js"></script>
</body>
</html>
