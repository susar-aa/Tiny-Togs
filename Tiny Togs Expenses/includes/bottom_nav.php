<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Floating Bottom Navigation
 * Section A: Dashboard (Standalone Bubble)
 * Section B: Shop, Town, Café (Connected Shared Bubble)
 */

if (!is_authenticated()) {
    return;
}

$currentScript = $_SERVER['PHP_SELF'] ?? '';
$currentDiv = isset($_GET['division']) ? (int)$_GET['division'] : 0;

if (!isset($activeNav)) {
    if (strpos($currentScript, '/dashboard/') !== false) {
        $activeNav = 'dashboard';
    } elseif (strpos($currentScript, '/expenses/') !== false) {
        $activeNav = match($currentDiv) {
            1 => 'division_1',
            2 => 'division_2',
            3 => 'division_3',
            default => 'expenses'
        };
    } else {
        $activeNav = '';
    }
}
?>

<nav class="tte-floating-nav-container" aria-label="Quick Navigation">
    <div class="tte-floating-nav-wrapper">
        <!-- Section A: Dashboard — Separate Floating Bubble -->
        <div class="tte-floating-bubble tte-bubble-single">
            <a href="<?= e(BASE_URL) ?>/dashboard/index.php" class="tte-nav-link <?= ($activeNav === 'dashboard') ? 'active' : '' ?>" title="Dashboard Overview">
                <i class="bi bi-grid-1x2-fill"></i>
                <span>Dashboard</span>
            </a>
        </div>

        <!-- Section B: Shop, Town, Café — Connected Shared Navigation Bubble -->
        <div class="tte-floating-bubble tte-bubble-group">
            <a href="<?= e(BASE_URL) ?>/expenses/shop.php" class="tte-nav-link <?= ($activeNav === 'division_1' || $activeNav === 'shop') ? 'active' : '' ?>" title="Shop Expenses">
                <i class="bi bi-shop"></i>
                <span>Shop</span>
            </a>
            <div class="tte-nav-divider"></div>
            <a href="<?= e(BASE_URL) ?>/expenses/town.php" class="tte-nav-link <?= ($activeNav === 'division_2' || $activeNav === 'town') ? 'active' : '' ?>" title="Town Expenses">
                <i class="bi bi-buildings"></i>
                <span>Town</span>
            </a>
            <div class="tte-nav-divider"></div>
            <a href="<?= e(BASE_URL) ?>/expenses/cafe.php" class="tte-nav-link <?= ($activeNav === 'division_3' || $activeNav === 'cafe') ? 'active' : '' ?>" title="Café Expenses">
                <i class="bi bi-cup-hot"></i>
                <span>Caf&eacute;</span>
            </a>
        </div>
    </div>
</nav>
