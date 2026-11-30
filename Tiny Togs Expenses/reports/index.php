<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Reports Module (Scheduled for Future Stage)
 */

$pageTitle = 'Reports';
require_once __DIR__ . '/../includes/header.php';
require_login();
?>
<div class="card tte-card p-4 text-center my-4">
    <div class="text-muted mb-2"><i class="bi bi-bar-chart-line fs-1"></i></div>
    <h3 class="h5 fw-bold">Reports & Analytics</h3>
    <p class="text-secondary small mb-3">Reports module will be implemented in future stages.</p>
    <div>
        <a href="<?= e(BASE_URL) ?>/dashboard/index.php" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Return to Dashboard
        </a>
    </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
