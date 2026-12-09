<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Main Application Dashboard (Stage 2)
 */

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/dashboard_data.php';

// Route guard
require_login();

// 1. Resolve Date Filter
$periodFilter = clean_input($_GET['period'] ?? 'this_month');
$customFrom   = clean_input($_GET['from'] ?? null);
$customTo     = clean_input($_GET['to'] ?? null);
$filter       = resolve_date_filter($periodFilter, $customFrom, $customTo);

// 2. Resolve Division Tab for Category Breakdown
$breakdownDivisionId = isset($_GET['breakdown_division']) ? (int)$_GET['breakdown_division'] : 0;
if ($breakdownDivisionId < 0 || $breakdownDivisionId > 3) {
    $breakdownDivisionId = 0;
}

// 3. Database Calculations
$todayTotal     = get_today_expenses_total();
$periodSummary  = get_period_summary($filter['start_date'], $filter['end_date']);
$pettyCashDivisions = get_division_petty_cash_statuses();
$categoriesData = get_category_breakdown($filter['start_date'], $filter['end_date'], $breakdownDivisionId);
$recentExpenses = get_recent_expenses(10, 0);

// Prepare Chart.js datasets
$chartLabels = [];
$chartValues = [];
$chartColors = [
    '#2563eb', '#10b981', '#f59e0b', '#06b6d4', '#8b5cf6', 
    '#ec4899', '#f97316', '#64748b', '#14b8a6', '#6366f1'
];
foreach ($categoriesData as $idx => $cat) {
    $chartLabels[] = $cat['category_name'];
    $chartValues[] = (float)$cat['total_amount'];
}
?>

<!-- Page Header & Filter Toolbar -->
<div class="row align-items-center justify-content-between g-3 mb-4 pb-2 border-bottom">
    <div class="col-12 col-md-6">
        <h1 class="h3 fw-bold text-dark mb-1">
            <i class="bi bi-grid-1x2-fill text-primary me-2"></i>Expense Dashboard
        </h1>
        <p class="text-secondary small mb-0">
            Real-time financial overview for <strong>Shop</strong>, <strong>Town</strong>, and <strong>Caf&eacute;</strong>.
        </p>
    </div>

    <!-- Period Filter Form -->
    <div class="col-12 col-md-6 text-md-end">
        <form method="GET" action="<?= e(BASE_URL) ?>/dashboard/index.php" class="d-flex flex-wrap align-items-center justify-content-md-end gap-2">
            <?php if ($breakdownDivisionId > 0): ?>
                <input type="hidden" name="breakdown_division" value="<?= $breakdownDivisionId ?>">
            <?php endif; ?>

            <div class="btn-group btn-group-sm" role="group" aria-label="Quick Period Filter">
                <a href="?period=today<?= $breakdownDivisionId ? '&breakdown_division=' . $breakdownDivisionId : '' ?>" class="btn <?= $periodFilter === 'today' ? 'btn-primary' : 'btn-outline-secondary' ?>">Today</a>
                <a href="?period=this_week<?= $breakdownDivisionId ? '&breakdown_division=' . $breakdownDivisionId : '' ?>" class="btn <?= $periodFilter === 'this_week' ? 'btn-primary' : 'btn-outline-secondary' ?>">This Week</a>
                <a href="?period=this_month<?= $breakdownDivisionId ? '&breakdown_division=' . $breakdownDivisionId : '' ?>" class="btn <?= $periodFilter === 'this_month' ? 'btn-primary' : 'btn-outline-secondary' ?>">This Month</a>
                <a href="?period=last_month<?= $breakdownDivisionId ? '&breakdown_division=' . $breakdownDivisionId : '' ?>" class="btn <?= $periodFilter === 'last_month' ? 'btn-primary' : 'btn-outline-secondary' ?>">Last Month</a>
                <a href="?period=this_year<?= $breakdownDivisionId ? '&breakdown_division=' . $breakdownDivisionId : '' ?>" class="btn <?= $periodFilter === 'this_year' ? 'btn-primary' : 'btn-outline-secondary' ?>">Year</a>
            </div>

            <!-- Custom Date Dropdown -->
            <div class="dropdown">
                <button class="btn btn-outline-secondary btn-sm dropdown-toggle d-flex align-items-center gap-1" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-calendar3"></i>
                    <span>Custom</span>
                </button>
                <div class="dropdown-menu dropdown-menu-end p-3 shadow-sm border" style="min-width: 280px;">
                    <form method="GET" action="<?= e(BASE_URL) ?>/dashboard/index.php">
                        <input type="hidden" name="period" value="custom">
                        <?php if ($breakdownDivisionId > 0): ?>
                            <input type="hidden" name="breakdown_division" value="<?= $breakdownDivisionId ?>">
                        <?php endif; ?>
                        <div class="mb-2">
                            <label class="form-label small mb-1">From Date</label>
                            <input type="date" name="from" class="form-control form-control-sm" value="<?= e($filter['start_date']) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small mb-1">To Date</label>
                            <input type="date" name="to" class="form-control form-control-sm" value="<?= e($filter['end_date']) ?>" required>
                        </div>
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary btn-sm">Apply Filter</button>
                        </div>
                    </form>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Active Period Badge Alert -->
<div class="d-flex align-items-center justify-content-between mb-4 bg-white p-2 px-3 rounded-3 border">
    <div class="d-flex align-items-center gap-2 small">
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
            <i class="bi bi-funnel-fill me-1"></i>Active Period
        </span>
        <span class="fw-semibold text-dark"><?= e($filter['label']) ?></span>
        <span class="text-muted">(<?= date('d M Y', strtotime($filter['start_date'])) ?> &mdash; <?= date('d M Y', strtotime($filter['end_date'])) ?>)</span>
    </div>
    <div class="text-muted small">
        <i class="bi bi-receipt me-1"></i><strong><?= number_format($periodSummary['total_transactions']) ?></strong> transactions recorded
    </div>
</div>

<!-- Core Summary Cards (Expenses & Division Spend) -->
<div class="row g-3 mb-3">
    <!-- 1. Today's Total Expenses -->
    <div class="col-12 col-sm-6 col-xl-4">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Today's Total</div>
                    <div class="stat-value text-primary">Rs. <?= format_currency($todayTotal) ?></div>
                    <div class="stat-subtext"><?= date('l, d M Y') ?></div>
                </div>
                <div class="stat-icon bg-primary-subtle text-primary">
                    <i class="bi bi-calendar-event"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. Period / Month Total Expenses -->
    <div class="col-12 col-sm-6 col-xl-8">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title"><?= ($periodFilter === 'this_month') ? 'This Month Total' : 'Period Total' ?></div>
                    <div class="stat-value text-dark">Rs. <?= format_currency($periodSummary['total_period']) ?></div>
                    <div class="stat-subtext"><?= e($filter['label']) ?> &bull; <?= number_format($periodSummary['total_transactions']) ?> transactions across all divisions</div>
                </div>
                <div class="stat-icon bg-dark-subtle text-dark">
                    <i class="bi bi-wallet2"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- 4. Shop Expenses This Month/Period -->
    <div class="col-12 col-sm-6 col-xl-4">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Shop Expenses</div>
                    <div class="stat-value text-indigo">Rs. <?= format_currency($periodSummary['shop_total']) ?></div>
                    <div class="stat-subtext">Division 1 &bull; <?= e($filter['label']) ?></div>
                </div>
                <div class="stat-icon bg-info-subtle text-info">
                    <i class="bi bi-shop"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- 5. Town Expenses This Month/Period -->
    <div class="col-12 col-sm-6 col-xl-4">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Town Expenses</div>
                    <div class="stat-value text-dark">Rs. <?= format_currency($periodSummary['town_total']) ?></div>
                    <div class="stat-subtext">Division 2 &bull; <?= e($filter['label']) ?></div>
                </div>
                <div class="stat-icon bg-primary-subtle text-primary">
                    <i class="bi bi-buildings"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- 6. Café Expenses This Month/Period -->
    <div class="col-12 col-sm-6 col-xl-4">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Caf&eacute; Expenses</div>
                    <div class="stat-value text-danger">Rs. <?= format_currency($periodSummary['cafe_total']) ?></div>
                    <div class="stat-subtext">Division 3 &bull; <?= e($filter['label']) ?></div>
                </div>
                <div class="stat-icon bg-danger-subtle text-danger">
                    <i class="bi bi-cup-hot"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- 3 Independent Petty Cash Fund Cards -->
<div class="row g-3 mb-4">
    <?php
    $pcCardMeta = [
        1 => ['title' => 'Shop Petty Cash Balance', 'icon' => 'bi-shop', 'badge' => 'bg-info-subtle text-info'],
        2 => ['title' => 'Town Petty Cash Balance', 'icon' => 'bi-buildings', 'badge' => 'bg-primary-subtle text-primary'],
        3 => ['title' => 'Caf&eacute; Petty Cash Balance', 'icon' => 'bi-cup-hot', 'badge' => 'bg-danger-subtle text-danger'],
    ];
    foreach ($pcCardMeta as $divId => $meta):
        $pc = $pettyCashDivisions[$divId] ?? ['configured' => false, 'balance' => 0, 'opening_balance' => 0, 'opening_date' => null];
    ?>
    <div class="col-12 col-sm-6 col-xl-4">
        <a href="<?= e(BASE_URL) ?>/petty_cash/index.php?division_id=<?= $divId ?>" class="text-decoration-none">
            <div class="tte-stat-card">
                <div class="d-flex align-items-start justify-content-between">
                    <div>
                        <div class="stat-title"><?= $meta['title'] ?> <i class="bi bi-arrow-up-right-square ms-1 text-muted" style="font-size: 0.75rem;"></i></div>
                        <?php if ($pc['configured']): ?>
                            <div class="stat-value <?= $pc['balance'] >= 0 ? 'text-success' : 'text-danger' ?>">Rs. <?= format_currency($pc['balance']) ?></div>
                            <div class="stat-subtext">
                                Opening: Rs. <?= format_currency($pc['opening_balance']) ?> (<?= format_date($pc['opening_date']) ?>)
                            </div>
                        <?php else: ?>
                            <div class="stat-value fs-5 text-warning">Not Configured</div>
                            <div class="stat-subtext text-warning">
                                <i class="bi bi-exclamation-triangle-fill me-1"></i>Setup required for <?= $meta['title'] ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="stat-icon <?= $pc['configured'] ? $meta['badge'] : 'bg-warning-subtle text-warning' ?>">
                        <i class="bi <?= $meta['icon'] ?>"></i>
                    </div>
                </div>
            </div>
        </a>
    </div>
    <?php endforeach; ?>
</div>

<!-- Category Breakdown Section -->
<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card tte-card">
            <div class="tte-card-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                <div>
                    <span class="fw-bold text-dark fs-6"><i class="bi bi-pie-chart-fill text-primary me-2"></i>Category-wise Breakdown</span>
                    <span class="text-muted small ms-2 d-none d-sm-inline">&bull; <?= e($filter['label']) ?></span>
                </div>

                <!-- Division Switcher Tabs -->
                <div class="nav nav-pills nav-fill bg-light p-1 rounded-3 border" style="font-size: 0.8rem;">
                    <a class="nav-link py-1 px-3 <?= ($breakdownDivisionId === 0) ? 'active' : '' ?>" href="?period=<?= urlencode($periodFilter) ?>&breakdown_division=0<?= ($periodFilter === 'custom') ? '&from=' . urlencode($filter['start_date']) . '&to=' . urlencode($filter['end_date']) : '' ?>">All Divisions</a>
                    <a class="nav-link py-1 px-3 <?= ($breakdownDivisionId === 1) ? 'active' : '' ?>" href="?period=<?= urlencode($periodFilter) ?>&breakdown_division=1<?= ($periodFilter === 'custom') ? '&from=' . urlencode($filter['start_date']) . '&to=' . urlencode($filter['end_date']) : '' ?>">Shop</a>
                    <a class="nav-link py-1 px-3 <?= ($breakdownDivisionId === 2) ? 'active' : '' ?>" href="?period=<?= urlencode($periodFilter) ?>&breakdown_division=2<?= ($periodFilter === 'custom') ? '&from=' . urlencode($filter['start_date']) . '&to=' . urlencode($filter['end_date']) : '' ?>">Town</a>
                    <a class="nav-link py-1 px-3 <?= ($breakdownDivisionId === 3) ? 'active' : '' ?>" href="?period=<?= urlencode($periodFilter) ?>&breakdown_division=3<?= ($periodFilter === 'custom') ? '&from=' . urlencode($filter['start_date']) . '&to=' . urlencode($filter['end_date']) : '' ?>">Caf&eacute;</a>
                </div>
            </div>

            <div class="card-body">
                <?php if (empty($categoriesData)): ?>
                    <div class="text-center py-5">
                        <div class="text-muted mb-2"><i class="bi bi-inbox fs-1"></i></div>
                        <h6 class="fw-semibold text-secondary">No Expenses Recorded</h6>
                        <p class="text-muted small mb-0">No expense records exist for <?= ($breakdownDivisionId > 0) ? 'the selected division in' : '' ?> this period.</p>
                    </div>
                <?php else: ?>
                    <div class="row align-items-center g-4">
                        <!-- Chart Area -->
                        <div class="col-12 col-lg-5 text-center">
                            <div style="max-width: 320px; margin: 0 auto; height: 260px; position: relative;">
                                <canvas id="categoryChart"></canvas>
                            </div>
                        </div>

                        <!-- Data Table Area -->
                        <div class="col-12 col-lg-7">
                            <div class="table-responsive" style="max-height: 280px;">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light sticky-top">
                                        <tr>
                                            <th>Category</th>
                                            <th>Division</th>
                                            <th class="text-center">Count</th>
                                            <th class="text-end">Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php 
                                        $grandSum = array_sum(array_column($categoriesData, 'total_amount'));
                                        foreach ($categoriesData as $idx => $row): 
                                            $pct = ($grandSum > 0) ? ($row['total_amount'] / $grandSum * 100) : 0;
                                        ?>
                                            <tr>
                                                <td class="fw-semibold">
                                                    <span class="d-inline-block rounded-circle me-2" style="width: 10px; height: 10px; background-color: <?= $chartColors[$idx % count($chartColors)] ?>;"></span>
                                                    <?= e($row['category_name']) ?>
                                                </td>
                                                <td><span class="badge bg-light text-dark border"><?= e($row['division_name']) ?></span></td>
                                                <td class="text-center text-muted small"><?= (int)$row['expense_count'] ?></td>
                                                <td class="text-end fw-bold text-dark">
                                                    Rs. <?= format_currency($row['total_amount']) ?>
                                                    <span class="text-muted fw-normal small d-block" style="font-size: 0.72rem;"><?= number_format($pct, 1) ?>%</span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Recent Expenses Section -->
<div class="row g-4">
    <div class="col-12">
        <div class="card tte-card">
            <div class="tte-card-header d-flex justify-content-between align-items-center">
                <span class="fw-bold text-dark fs-6"><i class="bi bi-clock-history text-primary me-2"></i>Recent Expenses</span>
                <span class="badge bg-light text-secondary border">Latest <?= count($recentExpenses) ?> Records</span>
            </div>

            <div class="card-body p-0">
                <?php if (empty($recentExpenses)): ?>
                    <div class="text-center py-5">
                        <div class="text-muted mb-2"><i class="bi bi-receipt-cutoff fs-1"></i></div>
                        <h6 class="fw-semibold text-secondary">No Expenses Found</h6>
                        <p class="text-muted small mb-0">No expense records exist in the database yet. Recorded expenses will appear here automatically.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3">Date</th>
                                    <th>Division</th>
                                    <th>Category</th>
                                    <th>Description</th>
                                    <th>Payment Method</th>
                                    <th class="text-end pe-3">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentExpenses as $exp): ?>
                                    <tr>
                                        <td class="ps-3 fw-medium text-dark text-nowrap"><?= format_date($exp['expense_date']) ?></td>
                                        <td>
                                            <span class="badge <?= match($exp['division_name']) {
                                                'Shop' => 'bg-info-subtle text-info border border-info-subtle',
                                                'Town' => 'bg-primary-subtle text-primary border border-primary-subtle',
                                                'Café', 'Café' => 'bg-danger-subtle text-danger border border-danger-subtle',
                                                default => 'bg-light text-dark border'
                                            } ?>">
                                                <?= e($exp['division_name']) ?>
                                            </span>
                                        </td>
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
                                            <span class="badge <?= match($exp['payment_method']) {
                                                'Cash' => 'bg-success-subtle text-success',
                                                'Bank Transfer' => 'bg-primary-subtle text-primary',
                                                'Cheque' => 'bg-warning-subtle text-warning',
                                                'Petty Cash' => 'bg-secondary-subtle text-secondary',
                                                default => 'bg-light text-dark'
                                            } ?>">
                                                <?= e($exp['payment_method']) ?>
                                            </span>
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
    </div>
</div>

<?php if (!empty($categoriesData)): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const ctx = document.getElementById('categoryChart');
    if (ctx) {
        new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($chartLabels) ?>,
                datasets: [{
                    data: <?= json_encode($chartValues) ?>,
                    backgroundColor: <?= json_encode(array_slice($chartColors, 0, count($chartValues))) ?>,
                    borderWidth: 2,
                    borderColor: '#ffffff',
                    hoverOffset: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                let label = context.label || '';
                                let value = context.parsed || 0;
                                return label + ': Rs. ' + Number(value).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
                            }
                        }
                    }
                },
                cutout: '68%'
            }
        });
    }
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
