<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Admin Authentication Login View & Controller
 */

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

// If already logged in, redirect to dashboard
require_guest();

$errorMessage = '';
$usernameVal = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($submittedToken)) {
        $errorMessage = 'Invalid or expired session. Please refresh and try again.';
    } else {
        $username = clean_input($_POST['username'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $usernameVal = $username;

        if (empty($username) || empty($password)) {
            $errorMessage = 'Please enter both username and password.';
        } else {
            $authResult = authenticate_user($username, $password);
            if ($authResult['success']) {
                $returnUrl = $_SESSION['return_url'] ?? 'dashboard/index.php';
                unset($_SESSION['return_url']);
                set_flash('success', 'Welcome back, ' . $_SESSION['full_name'] . '!');
                redirect($returnUrl);
            } else {
                $errorMessage = $authResult['message'];
            }
        }
    }
}

$pageTitle = 'Sign In';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e(APP_NAME) ?> — Sign In</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- App CSS -->
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/style.css?v=<?= APP_VERSION ?>">
</head>
<body class="tte-auth-wrapper">

<div class="tte-login-card">
    <div class="tte-login-header">
        <div class="tte-login-logo">
            <i class="bi bi-wallet2"></i>
        </div>
        <h1 class="h4 fw-bold text-dark mb-1">Tiny Togs</h1>
        <p class="text-secondary small mb-0"><?= e(APP_NAME) ?></p>
    </div>

    <div class="tte-login-body">
        <?= render_flashes() ?>

        <?php if (!empty($errorMessage)): ?>
            <div class="alert alert-danger d-flex align-items-center mb-4 py-2 px-3" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2 flex-shrink-0"></i>
                <div class="small"><?= e($errorMessage) ?></div>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?= e(BASE_URL) ?>/auth/login.php" data-prevent-double-submit autocomplete="off">
            <?= csrf_field() ?>

            <div class="mb-3">
                <label for="username" class="form-label">Username</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-person"></i></span>
                    <input 
                        type="text" 
                        class="form-control" 
                        id="username" 
                        name="username" 
                        value="<?= e($usernameVal) ?>" 
                        placeholder="Enter username" 
                        required 
                        autofocus
                    >
                </div>
            </div>

            <div class="mb-4">
                <label for="password" class="form-label">Password</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-lock"></i></span>
                    <input 
                        type="password" 
                        class="form-control" 
                        id="password" 
                        name="password" 
                        placeholder="Enter password" 
                        required
                    >
                    <button 
                        class="btn btn-outline-secondary" 
                        type="button" 
                        data-password-toggle="password" 
                        title="Show/Hide Password"
                    >
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>

            <div class="d-grid mb-3">
                <button type="submit" class="btn btn-primary d-flex align-items-center justify-content-center gap-2">
                    <i class="bi bi-box-arrow-in-right"></i>
                    <span>Sign In</span>
                </button>
            </div>

            <div class="text-center text-muted small mb-3">
                <span>Authorized personnel only &bull; Divisions: Shop, Town, Caf&eacute;</span>
            </div>

            <div class="text-center pt-2 border-top">
                <a href="https://www.trycurtiss.com" target="_blank" rel="noopener noreferrer" class="badge bg-light text-dark border py-2 px-3 text-decoration-none rounded-pill d-inline-flex align-items-center gap-2" style="font-size: 0.78rem;">
                    <i class="bi bi-layers-fill text-primary"></i>
                    <span>Designed &amp; Developed with <strong>CURTISS</strong> &bull; www.trycurtiss.com</span>
                    <i class="bi bi-box-arrow-up-right text-muted" style="font-size: 0.7rem;"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Bootstrap 5 Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<!-- Application Script -->
<script src="<?= e(BASE_URL) ?>/assets/js/app.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>
