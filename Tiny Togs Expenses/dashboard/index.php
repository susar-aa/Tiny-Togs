<?php
/**
 * Tiny Togs - Expense Management
 * Dashboard (modern minimal)
 */

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_login();

require __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/dashboard_data.php';

$periodFilter = clean_input($_GET['period'] ?? 'this_month');
$customFrom   = clean_input($_GET['from'] ?? null);
$customTo     = clean_input($_GET['to'] ?? null);
$filter       = resolve_date_filter($periodFilter, $customFrom, $customTo);

$breakdownDivisionId = isset($_GET['breakdown_division']) ? (int)$_GET['breakdown_division'] : 0;
if ($breakdownDivisionId < 0 || $breakdownDivisionId > 3) {
    $breakdownDivisionId = 0;
}

$todayTotal         = get_today_expenses_total();
$periodSummary      = get_period_summary($filter['start_date'], $filter['end_date']);
$pettyCashDivisions = get_division_petty_cash_statuses();
$categoriesData     = get_category_breakdown($filter['start_date'], $filter['end_date'], $breakdownDivisionId);
$recentExpenses     = get_recent_expenses(8, 0);

$chartLabels = [];
$chartValues = [];
$chartColors = ['#6366f1', '#0ea5e9', '#10b981', '#f59e0b', '#f43f5e', '#8b5cf6', '#14b8a6', '#f97316', '#64748b', '#ec4899'];
foreach ($categoriesData as $cat) {
    $chartLabels[] = $cat['category_name'];
    $chartValues[] = (float)$cat['total_amount'];
}

$divSuffix = $breakdownDivisionId ? '&breakdown_division=' . $breakdownDivisionId : '';
$customSuffix = ($periodFilter === 'custom') ? '&from=' . urlencode($filter['start_date']) . '&to=' . urlencode($filter['end_date']) : '';

$shopT = (float)$periodSummary['shop_total'];
$townT = (float)$periodSummary['town_total'];
$cafeT = (float)$periodSummary['cafe_total'];
$sumT  = max($shopT + $townT + $cafeT, 0.01);
$pct = fn($v) => number_format($v / $sumT * 100, 2, '.', '');

$divMeta = [
    1 => ['name' => 'Shop',  'icon' => 'bi-shop',      'color' => '#6366f1', 'url' => '/expenses/shop.php', 'total' => $shopT, 'tint' => 'rgba(99,102,241,0.12)'],
    2 => ['name' => 'Town',  'icon' => 'bi-buildings', 'color' => '#0ea5e9', 'url' => '/expenses/town.php', 'total' => $townT, 'tint' => 'rgba(14,165,233,0.12)'],
    3 => ['name' => 'Café',  'icon' => 'bi-cup-hot',   'color' => '#f43f5e', 'url' => '/expenses/cafe.php', 'total' => $cafeT, 'tint' => 'rgba(244,63,94,0.12)'],
];
?>

<!-- Header -->
<div class="tte-page-header">
    <div>
        <div class="tte-eyebrow"><?= e($filter['label']) ?></div>
        <h1 class="tte-title">Overview</h1>
        <div class="text-muted small mt-1">
            <?= date('d M', strtotime($filter['start_date'])) ?> &ndash; <?= date('d M Y', strtotime($filter['end_date'])) ?>
            &middot; <?= number_format($periodSummary['total_transactions']) ?> transactions
        </div>
    </div>

    <div class="tte-period-pills" role="group" aria-label="Period">
        <a href="?period=today<?= $divSuffix ?>" class="tte-period-pill <?= $periodFilter === 'today' ? 'active' : '' ?>">Today</a>
        <a href="?period=this_week<?= $divSuffix ?>" class="tte-period-pill <?= $periodFilter === 'this_week' ? 'active' : '' ?>">Week</a>
        <a href="?period=this_month<?= $divSuffix ?>" class="tte-period-pill <?= $periodFilter === 'this_month' ? 'active' : '' ?>">Month</a>
        <a href="?period=last_month<?= $divSuffix ?>" class="tte-period-pill <?= $periodFilter === 'last_month' ? 'active' : '' ?>">Last month</a>
        <a href="?period=this_year<?= $divSuffix ?>" class="tte-period-pill <?= $periodFilter === 'this_year' ? 'active' : '' ?>">Year</a>
        <div class="dropdown d-inline-block">
            <button class="tte-period-pill <?= $periodFilter === 'custom' ? 'active' : '' ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-calendar3 me-1"></i>Custom
            </button>
            <div class="dropdown-menu dropdown-menu-end p-3 border-0 shadow" style="min-width: 270px; border-radius: 1rem;">
                <form method="GET" action="<?= e(BASE_URL) ?>/dashboard/index.php">
                    <input type="hidden" name="period" value="custom">
                    <?php if ($breakdownDivisionId > 0): ?>
                        <input type="hidden" name="breakdown_division" value="<?= $breakdownDivisionId ?>">
                    <?php endif; ?>
                    <label class="form-label small">From</label>
                    <input type="date" name="from" class="form-control form-control-sm mb-2" value="<?= e($filter['start_date']) ?>" required>
                    <label class="form-label small">To</label>
                    <input type="date" name="to" class="form-control form-control-sm mb-3" value="<?= e($filter['end_date']) ?>" required>
                    <button type="submit" class="btn btn-primary btn-sm w-100">Apply</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Hero + Petty Cash -->
<div class="row g-3 mb-3">
    <div class="col-12 col-lg-7">
        <div class="tte-hero">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div>
                    <div class="tte-hero-label">Total spend</div>
                    <div class="tte-hero-value">Rs. <?= format_currency($periodSummary['total_period']) ?></div>
                    <div class="tte-hero-meta"><?= e($filter['label']) ?> &middot; all divisions</div>
                </div>
                <span class="tte-hero-chip"><i class="bi bi-lightning-charge-fill"></i> Today Rs. <?= format_currency($todayTotal) ?></span>
            </div>

            <div class="tte-splitbar" aria-hidden="true">
                <span style="width: <?= $pct($shopT) ?>%; background: #818cf8;"></span>
                <span style="width: <?= $pct($townT) ?>%; background: #38bdf8;"></span>
                <span style="width: <?= $pct($cafeT) ?>%; background: #fb7185;"></span>
            </div>

            <div class="tte-split-legend">
                <?php foreach ($divMeta as $id => $m): $dot = ['#818cf8', '#38bdf8', '#fb7185'][$id - 1]; ?>
                    <a href="<?= e(BASE_URL . $m['url']) ?>" class="tte-split-item">
                        <div class="lbl"><span class="dot" style="background: <?= $dot ?>;"></span><?= e($m['name']) ?></div>
                        <div class="amt">Rs. <?= format_currency($m['total']) ?></div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        <div class="tte-card h-100">
            <div class="tte-card-header d-flex justify-content-between align-items-center">
                <span style="font-size: 0.92rem;">Petty cash</span>
                <a href="<?= e(BASE_URL) ?>/petty_cash/index.php" class="small text-decoration-none fw-medium" style="color: var(--tte-primary);">Manage &rarr;</a>
            </div>
            <?php foreach ($divMeta as $divId => $m):
                $pc = $pettyCashDivisions[$divId] ?? ['configured' => false, 'balance' => 0, 'opening_balance' => 0, 'total_additions' => 0];
                $funded = (float)$pc['opening_balance'] + (float)($pc['total_additions'] ?? 0);
                $left = ($pc['configured'] && $funded > 0) ? max(0, min(100, $pc['balance'] / $funded * 100)) : 0;
            ?>
            <a class="tte-fund" href="<?= e(BASE_URL) ?>/petty_cash/index.php?division_id=<?= $divId ?>">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <div class="d-flex align-items-center gap-2 min-w-0">
                        <span class="tte-fund-icon" style="background: <?= $m['tint'] ?>; color: <?= $m['color'] ?>;"><i class="bi <?= $m['icon'] ?>"></i></span>
                        <div class="min-w-0">
                            <div class="fw-semibold small text-dark"><?= e($m['name']) ?></div>
                            <div class="text-muted" style="font-size: 0.7rem;">
                                <?= $pc['configured'] ? number_format($left, 0) . '% of funds left' : 'Not configured' ?>
                            </div>
                        </div>
                    </div>
                    <div class="text-end fw-bold tabular-nums <?= !$pc['configured'] ? 'text-warning' : ($pc['balance'] >= 0 ? 'text-dark' : 'text-danger') ?>" style="letter-spacing: -0.02em;">
                        <?= $pc['configured'] ? 'Rs. ' . format_currency($pc['balance']) : 'Setup' ?>
                    </div>
                </div>
                <div class="tte-progress"><span style="width: <?= number_format($left, 1, '.', '') ?>%; background: <?= $m['color'] ?>;"></span></div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<!-- Category breakdown + Recent -->
<div class="row g-3">
    <div class="col-12 col-xl-5">
        <div class="tte-card h-100">
            <div class="tte-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span style="font-size: 0.92rem;">Categories</span>
                <div class="nav nav-pills bg-light p-1 rounded-3" style="font-size: 0.74rem;">
                    <a class="nav-link py-1 px-2 <?= $breakdownDivisionId === 0 ? 'active' : '' ?>" href="?period=<?= urlencode($periodFilter) ?>&breakdown_division=0<?= $customSuffix ?>">All</a>
                    <a class="nav-link py-1 px-2 <?= $breakdownDivisionId === 1 ? 'active' : '' ?>" href="?period=<?= urlencode($periodFilter) ?>&breakdown_division=1<?= $customSuffix ?>">Shop</a>
                    <a class="nav-link py-1 px-2 <?= $breakdownDivisionId === 2 ? 'active' : '' ?>" href="?period=<?= urlencode($periodFilter) ?>&breakdown_division=2<?= $customSuffix ?>">Town</a>
                    <a class="nav-link py-1 px-2 <?= $breakdownDivisionId === 3 ? 'active' : '' ?>" href="?period=<?= urlencode($periodFilter) ?>&breakdown_division=3<?= $customSuffix ?>">Caf&eacute;</a>
                </div>
            </div>
            <div class="card-body">
                <?php if (empty($categoriesData)): ?>
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                        <div class="small">No expenses for this selection</div>
                    </div>
                <?php else: ?>
                    <?php $grandSum = array_sum(array_column($categoriesData, 'total_amount')); ?>
                    <!-- Centered Donut Chart with Single-Line Total -->
                    <div class="d-flex justify-content-center mb-3">
                        <div style="width: 156px; height: 156px; position: relative;">
                            <canvas id="categoryChart"></canvas>
                            <div class="position-absolute top-50 start-50 translate-middle text-center" style="pointer-events: none; width: 112px;">
                                <div class="text-muted text-uppercase" style="font-size: 0.58rem; letter-spacing: 0.08em; font-weight: 600;">Total</div>
                                <div class="fw-bold text-dark tabular-nums text-nowrap" style="font-size: 0.76rem; letter-spacing: -0.02em;">Rs. <?= format_currency($grandSum) ?></div>
                            </div>
                        </div>
                    </div>

                    <!-- Full-Width Clean Category Breakdown List -->
                    <div class="tte-cat-list">
                        <?php
                        foreach (array_slice($categoriesData, 0, 6) as $idx => $row):
                            $p = ($grandSum > 0) ? ($row['total_amount'] / $grandSum * 100) : 0;
                            $catColor = $chartColors[$idx % count($chartColors)];
                        ?>
                        <div class="tte-cat-item">
                            <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <span class="rounded-circle flex-shrink-0" style="width: 8px; height: 8px; background: <?= $catColor ?>;"></span>
                                    <span class="small fw-semibold text-dark text-truncate" title="<?= e($row['category_name']) ?>">
                                        <?= e($row['category_name']) ?>
                                    </span>
                                    <span class="badge bg-light text-secondary border flex-shrink-0" style="font-size: 0.65rem; padding: 0.2em 0.5em;">
                                        <?= e($row['division_name']) ?> &middot; <?= (int)$row['expense_count'] ?>
                                    </span>
                                </div>
                                <div class="text-end tabular-nums flex-shrink-0">
                                    <span class="small fw-bold text-dark">Rs. <?= format_currency($row['total_amount']) ?></span>
                                    <span class="text-muted ms-1" style="font-size: 0.7rem;"><?= number_format($p, 1) ?>%</span>
                                </div>
                            </div>
                            <div class="tte-cat-bar">
                                <span style="width: <?= number_format($p, 1, '.', '') ?>%; background: <?= $catColor ?>;"></span>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-7">
        <div class="tte-card h-100">
            <div class="tte-card-header d-flex justify-content-between align-items-center">
                <span style="font-size: 0.92rem;">Recent expenses</span>
                <a href="<?= e(BASE_URL) ?>/reports/index.php" class="small text-decoration-none fw-medium" style="color: var(--tte-primary);">View all &rarr;</a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($recentExpenses)): ?>
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-receipt-cutoff fs-2 d-block mb-2"></i>
                        <div class="small">No expenses recorded yet</div>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th class="ps-4">Date</th>
                                    <th>Details</th>
                                    <th>Method</th>
                                    <th class="text-end pe-4">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentExpenses as $exp):
                                    $dc = match($exp['division_name']) { 'Shop' => '#6366f1', 'Town' => '#0ea5e9', default => '#f43f5e' };
                                ?>
                                    <tr>
                                        <td class="ps-4 small text-muted text-nowrap"><?= format_date($exp['expense_date']) ?></td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <span class="rounded-circle flex-shrink-0" style="width: 7px; height: 7px; background: <?= $dc ?>;" title="<?= e($exp['division_name']) ?>"></span>
                                                <div class="min-w-0">
                                                    <div class="small fw-semibold text-dark text-truncate" style="max-width: 260px;"><?= e($exp['category_name']) ?></div>
                                                    <div class="text-muted text-truncate" style="max-width: 260px; font-size: 0.72rem;"><?= e($exp['division_name']) ?> &middot; <?= e($exp['description']) ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge <?= match($exp['payment_method']) {
                                                'Cash' => 'bg-success-subtle text-success',
                                                'Bank Transfer' => 'bg-primary-subtle text-primary',
                                                'Cheque' => 'bg-warning-subtle text-warning',
                                                default => 'bg-secondary-subtle text-secondary'
                                            } ?>"><?= e($exp['payment_method']) ?></span>
                                        </td>
                                        <td class="text-end pe-4 small fw-semibold text-dark text-nowrap tabular-nums">Rs. <?= format_currency($exp['amount']) ?></td>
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
    if (!ctx) return;
    new Chart(ctx, {
        type: 'doughnut',
        data: {
            labels: <?= json_encode($chartLabels) ?>,
            datasets: [{
                data: <?= json_encode($chartValues) ?>,
                backgroundColor: <?= json_encode(array_slice($chartColors, 0, count($chartValues))) ?>,
                borderWidth: 3, borderColor: '#ffffff', hoverOffset: 4, borderRadius: 6
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false, cutout: '74%',
            plugins: {
                legend: { display: false },
                tooltip: { callbacks: { label: c => c.label + ': Rs. ' + Number(c.parsed || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2}) } }
            }
        }
    });
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
