<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Division Expenses Overview (Stage 2 Navigation Target)
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

// Route guard
require_login();

$db = getDb();

// Resolve requested division
$divisionId = isset($_GET['division']) ? (int)$_GET['division'] : 1;
if ($divisionId === 1) {
    redirect('expenses/shop.php');
} elseif ($divisionId === 2) {
    redirect('expenses/town.php');
} elseif ($divisionId === 3) {
    redirect('expenses/cafe.php');
}
if ($divisionId < 1 || $divisionId > 3) {
    $divisionId = 1;
}

// Fetch division record
$stmtDiv = $db->prepare("SELECT id, name FROM divisions WHERE id = :id LIMIT 1");
$stmtDiv->execute([':id' => $divisionId]);
$division = $stmtDiv->fetch();
if (!$division) {
    redirect('dashboard/index.php');
}

$divisionName = $division['name'];
$pageTitle = $divisionName . ' Expenses';
$activeNav = 'division_' . $divisionId;

// Calculate Division Totals from Database
$today = date('Y-m-d');
$monthStart = date('Y-m-01');
$monthEnd = date('Y-m-t');

// Today total for this division
$stmtToday = $db->prepare("
    SELECT COALESCE(SUM(amount), 0.00) AS total_today 
    FROM expenses 
    WHERE division_id = :div AND expense_date = :today AND deleted_at IS NULL
");
$stmtToday->execute([':div' => $divisionId, ':today' => $today]);
$todayTotal = (float)($stmtToday->fetch()['total_today'] ?? 0.00);

// Month total for this division
$stmtMonth = $db->prepare("
    SELECT 
        COALESCE(SUM(amount), 0.00) AS total_month,
        COUNT(id) AS transaction_count
    FROM expenses 
    WHERE division_id = :div 
      AND expense_date BETWEEN :start_date AND :end_date 
      AND deleted_at IS NULL
");
$stmtMonth->execute([
    ':div'        => $divisionId,
    ':start_date' => $monthStart,
    ':end_date'   => $monthEnd
]);
$monthSummary = $stmtMonth->fetch();
$monthTotal = (float)($monthSummary['total_month'] ?? 0.00);
$txCount = (int)($monthSummary['transaction_count'] ?? 0);

// Recent expenses for this division (Paginated)
$stmtExpenses = $db->prepare("
    SELECT 
        e.id, 
        e.expense_date, 
        e.description, 
        e.amount, 
        e.payment_method, 
        e.payee_name,
        c.category_name,
        s.subcategory_name
    FROM expenses e
    INNER JOIN expense_categories c ON c.id = e.category_id
    LEFT JOIN expense_subcategories s ON s.id = e.subcategory_id
    WHERE e.division_id = :div AND e.deleted_at IS NULL
    ORDER BY e.expense_date DESC, e.id DESC
    LIMIT 10 OFFSET 0
");
$stmtExpenses->execute([':div' => $divisionId]);
$recentDivisionExpenses = $stmtExpenses->fetchAll();

require __DIR__ . '/../includes/header.php';
?>

<!-- Division Page Header -->
<div class="row align-items-center justify-content-between g-3 mb-4 pb-2 border-bottom">
    <div class="col-12 col-md-7">
        <div class="d-flex align-items-center gap-3">
            <div class="rounded-3 p-3 <?= match($divisionId) {
                1 => 'bg-info-subtle text-info',
                2 => 'bg-primary-subtle text-primary',
                3 => 'bg-danger-subtle text-danger',
                default => 'bg-light text-dark'
            } ?>" style="font-size: 1.5rem;">
                <i class="bi <?= match($divisionId) {
                    1 => 'bi-shop',
                    2 => 'bi-buildings',
                    3 => 'bi-cup-hot',
                    default => 'bi-wallet2'
                } ?>"></i>
            </div>
            <div>
                <h1 class="h3 fw-bold text-dark mb-1"><?= e($divisionName) ?> Expenses</h1>
                <p class="text-secondary small mb-0">
                    Division <?= $divisionId ?> &bull; Filtered records and analytics for <?= e($divisionName) ?>.
                </p>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-5 text-md-end">
        <a href="<?= e(BASE_URL) ?>/dashboard/index.php" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Dashboard
        </a>
    </div>
</div>

<!-- Summary Cards for Division -->
<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-4">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Today's Expenses</div>
                    <div class="stat-value text-primary">Rs. <?= format_currency($todayTotal) ?></div>
                    <div class="stat-subtext"><?= date('d M Y') ?></div>
                </div>
                <div class="stat-icon bg-primary-subtle text-primary">
                    <i class="bi bi-calendar-check"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-4">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">This Month's Total</div>
                    <div class="stat-value text-dark">Rs. <?= format_currency($monthTotal) ?></div>
                    <div class="stat-subtext"><?= date('F Y') ?></div>
                </div>
                <div class="stat-icon bg-success-subtle text-success">
                    <i class="bi bi-wallet2"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-4">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Recorded Entries</div>
                    <div class="stat-value text-secondary"><?= number_format($txCount) ?></div>
                    <div class="stat-subtext">Active transactions</div>
                </div>
                <div class="stat-icon bg-secondary-subtle text-secondary">
                    <i class="bi bi-receipt"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Recent Division Expenses List -->
<div class="card tte-card">
    <div class="tte-card-header d-flex justify-content-between align-items-center">
        <span class="fw-bold text-dark fs-6"><i class="bi bi-clock-history me-2 text-primary"></i>Recent <?= e($divisionName) ?> Expenses</span>
        <span class="badge bg-light text-secondary border">Latest Entries</span>
    </div>

    <div class="card-body p-0">
        <?php if (empty($recentDivisionExpenses)): ?>
            <div class="text-center py-5">
                <div class="text-muted mb-2"><i class="bi bi-receipt-cutoff fs-1"></i></div>
                <h6 class="fw-semibold text-secondary">No Expenses for <?= e($divisionName) ?></h6>
                <p class="text-muted small mb-0">Expense entry forms will be implemented in subsequent stages. Records added will appear here.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Date</th>
                            <th>Category</th>
                            <th>Description</th>
                            <th>Payment Method</th>
                            <th class="text-end pe-3">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentDivisionExpenses as $exp): ?>
                            <tr>
                                <td class="ps-3 fw-medium text-dark text-nowrap"><?= format_date($exp['expense_date']) ?></td>
                                <td>
                                    <span class="fw-semibold text-dark"><?= e($exp['category_name']) ?></span>
                                    <?php if (!empty($exp['subcategory_name'])): ?>
                                        <span class="text-muted small d-block"><?= e($exp['subcategory_name']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="text-secondary small"><?= e($exp['description']) ?></span>
                                    <?php if (!empty($exp['payee_name'])): ?>
                                        <span class="d-block text-muted" style="font-size: 0.75rem;">Payee: <?= e($exp['payee_name']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border"><?= e($exp['payment_method']) ?></span>
                                </td>
                                <td class="text-end pe-3 fw-bold text-dark text-nowrap">
                                    Rs. <?= format_currency($exp['amount']) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
