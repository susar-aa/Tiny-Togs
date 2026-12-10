<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Shared Header Component with Collapsible Icon-Only Hover Sidebar
 */

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

$appDisplayName = function_exists('get_setting') ? get_setting('app_name', APP_NAME) : APP_NAME;
$pageTitle = $pageTitle ?? $appDisplayName;
$user = current_user();
$isAuth = is_authenticated();
$currentPath = $_SERVER['PHP_SELF'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title><?= e($pageTitle) ?> â€” <?= e(APP_SHORT_NAME) ?></title>
    <link rel="icon" type="image/png" href="<?= e(rtrim(dirname(BASE_URL), '/') . '/icons/icon-192.png') ?>">
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Application CSS -->
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/style.css?v=<?= APP_VERSION ?>">
    <!-- Chart.js CDN -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
</head>
<body class="<?= $isAuth ? 'tte-has-sidebar' : '' ?>">

<?php if ($isAuth): ?>
<!-- Mobile Top Bar (< 768px) -->
<div class="tte-mobile-topbar d-flex d-md-none align-items-center justify-content-between">
    <a class="d-flex align-items-center gap-2 text-decoration-none text-dark fw-bold" href="<?= e(BASE_URL) ?>/dashboard/index.php">
        <span class="tte-sidebar-logo" style="width: 32px; height: 32px; min-width: 32px; background: #ffffff; padding: 4px;">
            <img src="<?= e(rtrim(dirname(BASE_URL), '/') . '/icons/logo.png') ?>" alt="Logo" style="width: 100%; height: 100%; object-fit: contain;">
        </span>
        <span>Tiny Togs <span class="fw-normal text-muted">Expenses</span></span>
    </a>
    <button class="btn btn-light border btn-sm" type="button" id="tteMobileSidebarToggle" aria-label="Toggle Menu">
        <i class="bi bi-list fs-5"></i>
    </button>
</div>

<!-- Mobile Backdrop -->
<div class="tte-sidebar-backdrop" id="tteSidebarBackdrop"></div>

<!-- Collapsible Icon-Only Hover Sidebar -->
<aside class="tte-sidebar" id="tteSidebar" aria-label="Main Navigation">
    <a class="tte-sidebar-brand" href="<?= e(BASE_URL) ?>/dashboard/index.php" title="Tiny Togs Expenses">
        <span class="tte-sidebar-logo" style="background: #ffffff; padding: 6px;">
            <img src="<?= e(rtrim(dirname(BASE_URL), '/') . '/icons/logo.png') ?>" alt="Logo" style="width: 100%; height: 100%; object-fit: contain;">
        </span>
        <div class="tte-sidebar-brand-text">
            <div class="fw-bold tte-brand-title">Tiny Togs</div>
            <div class="tte-brand-sub">Expense System</div>
        </div>
    </a>

    <ul class="tte-sidebar-nav">
        <li>
            <a class="tte-sidebar-link <?= (strpos($currentPath, '/dashboard/') !== false) ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/dashboard/index.php" title="Dashboard">
                <i class="bi bi-grid-1x2-fill"></i>
                <span class="tte-sidebar-label">Dashboard</span>
            </a>
        </li>

        <li class="tte-sidebar-divider"></li>

        <li>
            <a class="tte-sidebar-link <?= (strpos($currentPath, '/expenses/shop.php') !== false) ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/expenses/shop.php" title="Shop Expenses">
                <i class="bi bi-shop"></i>
                <span class="tte-sidebar-label">Shop Expenses</span>
            </a>
        </li>
        <li>
            <a class="tte-sidebar-link <?= (strpos($currentPath, '/expenses/town.php') !== false) ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/expenses/town.php" title="Town Expenses">
                <i class="bi bi-buildings"></i>
                <span class="tte-sidebar-label">Town Expenses</span>
            </a>
        </li>
        <li>
            <a class="tte-sidebar-link <?= (strpos($currentPath, '/expenses/cafe.php') !== false) ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/expenses/cafe.php" title="CafÃ© Expenses">
                <i class="bi bi-cup-hot"></i>
                <span class="tte-sidebar-label">Caf&eacute; Expenses</span>
            </a>
        </li>

        <li class="tte-sidebar-divider"></li>

        <li>
            <a class="tte-sidebar-link <?= (strpos($currentPath, '/petty_cash/') !== false) ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/petty_cash/index.php" title="Petty Cash">
                <i class="bi bi-cash-stack"></i>
                <span class="tte-sidebar-label">Petty Cash</span>
            </a>
        </li>
        <li>
            <a class="tte-sidebar-link <?= (strpos($currentPath, '/categories/') !== false) ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/categories/index.php" title="Categories">
                <i class="bi bi-tags"></i>
                <span class="tte-sidebar-label">Categories</span>
            </a>
        </li>
        <li>
            <a class="tte-sidebar-link <?= (strpos($currentPath, '/reports/') !== false) ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/reports/index.php" title="Reports">
                <i class="bi bi-file-earmark-bar-graph"></i>
                <span class="tte-sidebar-label">Reports</span>
            </a>
        </li>
        <li>
            <a class="tte-sidebar-link <?= (strpos($currentPath, '/audit/') !== false) ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/audit/index.php" title="Audit Trail">
                <i class="bi bi-shield-check"></i>
                <span class="tte-sidebar-label">Audit Trail</span>
            </a>
        </li>
        <li>
            <a class="tte-sidebar-link <?= (strpos($currentPath, '/settings/') !== false) ? 'active' : '' ?>" href="<?= e(BASE_URL) ?>/settings/index.php" title="Settings">
                <i class="bi bi-gear"></i>
                <span class="tte-sidebar-label">Settings</span>
            </a>
        </li>
    </ul>

    <div class="tte-sidebar-footer">
        <div class="tte-sidebar-user" title="<?= e($user['full_name'] ?? 'Admin') ?>">
            <span class="tte-sidebar-avatar">
                <?= strtoupper(substr($user['full_name'] ?? 'A', 0, 1)) ?>
            </span>
            <div class="tte-sidebar-label" style="line-height: 1.2;">
                <div class="fw-semibold tte-user-name"><?= e($user['full_name'] ?? 'Admin') ?></div>
                <div class="tte-user-sub"><?= e($user['username'] ?? '') ?></div>
            </div>
        </div>
        <a class="tte-sidebar-link" href="<?= e(rtrim(dirname(BASE_URL), '/')) ?>/" title="Back to Portal">
            <i class="bi bi-grid-3x3-gap"></i>
            <span class="tte-sidebar-label">Portal Home</span>
        </a>
    </div>
</aside>
<?php endif; ?>

<main class="flex-grow-1 <?= $isAuth ? 'py-3 py-md-4' : '' ?>">
    <div class="container-fluid px-3 px-md-4">
        <?= render_flashes() ?>

