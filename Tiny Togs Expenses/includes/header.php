<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Shared Header Component
 */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

$appDisplayName = function_exists('get_setting') ? get_setting('app_name', APP_NAME) : APP_NAME;
$pageTitle = $pageTitle ?? $appDisplayName;
$user = current_user();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title><?= e($pageTitle) ?> — <?= e(APP_SHORT_NAME) ?></title>
    
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Application CSS -->
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/style.css?v=<?= APP_VERSION ?>">
    <!-- Chart.js CDN for clean responsive financial visualizations -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
</head>
<body>

<?php if (is_authenticated()): ?>
<nav class="navbar navbar-expand-lg tte-navbar sticky-top">
    <div class="container-fluid px-3">
        <a class="tte-brand" href="<?= e(BASE_URL) ?>/dashboard/index.php">
            <span class="tte-login-logo d-inline-flex mb-0" style="width: 34px; height: 34px; font-size: 1.1rem; border-radius: 0.5rem;">
                <i class="bi bi-wallet2"></i>
            </span>
            <span>Tiny Togs <span class="fw-normal text-muted">Expenses</span></span>
        </a>

        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navbarContent" aria-controls="navbarContent" aria-expanded="false" aria-label="Toggle navigation">
            <i class="bi bi-list fs-4"></i>
        </button>

        <div class="collapse navbar-collapse" id="navbarContent">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-3">
                <li class="nav-item">
                    <a class="nav-link <?= (strpos($_SERVER['PHP_SELF'], '/dashboard/') !== false) ? 'active fw-semibold text-primary' : '' ?>" href="<?= e(BASE_URL) ?>/dashboard/index.php">
                        <i class="bi bi-speedometer2 me-1"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= (strpos($_SERVER['PHP_SELF'], '/petty_cash/') !== false) ? 'active fw-semibold text-primary' : '' ?>" href="<?= e(BASE_URL) ?>/petty_cash/index.php">
                        <i class="bi bi-wallet2 me-1"></i> Shared Petty Cash
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= (strpos($_SERVER['PHP_SELF'], '/categories/') !== false) ? 'active fw-semibold text-primary' : '' ?>" href="<?= e(BASE_URL) ?>/categories/index.php">
                        <i class="bi bi-tags me-1"></i> Categories
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= (strpos($_SERVER['PHP_SELF'], '/reports/') !== false) ? 'active fw-semibold text-primary' : '' ?>" href="<?= e(BASE_URL) ?>/reports/index.php">
                        <i class="bi bi-file-earmark-bar-graph me-1"></i> Reports
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= (strpos($_SERVER['PHP_SELF'], '/audit/') !== false) ? 'active fw-semibold text-primary' : '' ?>" href="<?= e(BASE_URL) ?>/audit/index.php">
                        <i class="bi bi-shield-check me-1"></i> Audit Trail
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= (strpos($_SERVER['PHP_SELF'], '/settings/') !== false) ? 'active fw-semibold text-primary' : '' ?>" href="<?= e(BASE_URL) ?>/settings/index.php">
                        <i class="bi bi-gear me-1"></i> Settings
                    </a>
                </li>
            </ul>

            <div class="d-flex align-items-center gap-3">
                <span class="badge bg-light text-dark border py-2 px-3 d-none d-sm-inline-flex align-items-center">
                    <i class="bi bi-diagram-3-fill text-primary me-2"></i>
                    <span>Shop &bull; Town &bull; Caf&eacute;</span>
                </span>

                <div class="dropdown">
                    <button class="btn btn-light border btn-sm dropdown-toggle d-flex align-items-center gap-2 py-1 px-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="rounded-circle bg-primary text-white d-inline-flex align-items-center justify-content-center" style="width: 26px; height: 26px; font-size: 0.75rem;">
                            <i class="bi bi-person-fill"></i>
                        </span>
                        <span class="fw-medium text-dark small"><?= e($user['full_name'] ?? 'Admin') ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border mt-1">
                        <li><h6 class="dropdown-header">Signed in as <strong><?= e($user['username'] ?? '') ?></strong></h6></li>
                        <li>
                            <a class="dropdown-item d-flex align-items-center gap-2" href="<?= e(BASE_URL) ?>/settings/index.php">
                                <i class="bi bi-gear"></i> Settings
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item text-danger d-flex align-items-center gap-2" href="<?= e(BASE_URL) ?>/auth/logout.php">
                                <i class="bi bi-box-arrow-right"></i> Sign Out
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</nav>
<?php endif; ?>

<main class="flex-grow-1 <?= is_authenticated() ? 'py-4' : '' ?>">
    <div class="container-fluid px-3 px-md-4">
        <?= render_flashes() ?>
