<?php
/**
 * Shared Two-Tab Expense Workspace UI (Overview + Transaction History)
 * Used by expenses/shop.php, expenses/town.php, and expenses/cafe.php
 */
require_once __DIR__ . '/dashboard_data.php';
require_once __DIR__ . '/reports_service.php';

$wsMeta = match ((int)$divisionId) {
    1 => ['name' => 'Shop', 'slug' => 'shop', 'icon' => 'bi-shop',      'color' => '#6366f1', 'tint' => 'rgba(99,102,241,0.12)'],
    2 => ['name' => 'Town', 'slug' => 'town', 'icon' => 'bi-buildings', 'color' => '#0ea5e9', 'tint' => 'rgba(14,165,233,0.12)'],
    3 => ['name' => 'Café', 'slug' => 'cafe', 'icon' => 'bi-cup-hot',   'color' => '#f43f5e', 'tint' => 'rgba(244,63,94,0.12)'],
    default => ['name' => 'Division', 'slug' => 'shop', 'icon' => 'bi-shop', 'color' => '#6366f1', 'tint' => 'rgba(99,102,241,0.12)'],
};

$wsCategories = $shopCategories ?? $townCategories ?? $cafeCategories ?? [];
$hasActiveFilters = !empty(array_filter($filters));

// Determine active tab: 'overview' or 'history'
$requestedTab = clean_input($_GET['tab'] ?? '');
if (in_array($requestedTab, ['overview', 'history'], true)) {
    $activeTab = $requestedTab;
} elseif ($hasActiveFilters || isset($_GET['page'])) {
    $activeTab = 'history';
} else {
    $activeTab = 'overview';
}

// Overview data (only loaded when on Overview tab)
$ovPeriod = clean_input($_GET['period'] ?? 'this_month');
$ovFrom   = clean_input($_GET['from'] ?? null);
$ovTo     = clean_input($_GET['to'] ?? null);
$ovFilter = resolve_date_filter($ovPeriod, $ovFrom, $ovTo);

$ovSummary   = [];
$ovMethods   = [];
$ovCats      = [];
$ovRecent    = [];
$ovPettyCash = null;

if ($activeTab === 'overview') {
    $ovSummary   = reports_get_division_summary($db, (int)$divisionId, $ovFilter['start_date'], $ovFilter['end_date']);
    $ovMethods   = reports_get_payment_method_breakdown($db, (int)$divisionId, $ovFilter['start_date'], $ovFilter['end_date']);
    $ovCats      = get_category_breakdown($ovFilter['start_date'], $ovFilter['end_date'], (int)$divisionId);
    $ovRecentRes = get_shop_expenses_paginated((int)$divisionId, [], 6, 0);
    $ovRecent    = $ovRecentRes['items'] ?? [];
    $allPc       = get_division_petty_cash_statuses();
    $ovPettyCash = $allPc[(int)$divisionId] ?? ['configured' => false, 'balance' => 0, 'opening_balance' => 0, 'total_additions' => 0, 'total_expenses' => 0];
}
?>

<div class="<?= $activeTab === 'history' ? 'tte-ws' : '' ?>">
    <!-- Top Bar: Division Chip + Tabs (Left) & Actions (Right) -->
    <div class="tte-ws-topbar <?= $activeTab === 'overview' ? 'mb-3' : '' ?>">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="tte-ws-pill-chip fw-bold">
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle" style="width: 24px; height: 24px; background: <?= $wsMeta['tint'] ?>; color: <?= $wsMeta['color'] ?>;">
                    <i class="bi <?= $wsMeta['icon'] ?>" style="font-size: 0.78rem;"></i>
                </span>
                <span><?= e($wsMeta['name']) ?> Expenses</span>
            </div>

            <!-- Two-Tab Switcher -->
            <div class="tte-period-pills" role="tablist" aria-label="<?= e($wsMeta['name']) ?> Views">
                <a href="?tab=overview" class="tte-period-pill <?= $activeTab === 'overview' ? 'active' : '' ?>">
                    <i class="bi bi-grid-1x2 me-1"></i>Overview
                </a>
                <a href="?tab=history" class="tte-period-pill <?= $activeTab === 'history' ? 'active' : '' ?>">
                    <i class="bi bi-list-ul me-1"></i>Transaction History
                    <span class="ms-1 opacity-75">(<?= number_format($totalCount) ?>)</span>
                </a>
            </div>
        </div>

        <!-- Top Right Options -->
        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php if ($activeTab === 'overview'): ?>
                <div class="tte-period-pills" role="group" aria-label="Period">
                    <a href="?tab=overview&period=today" class="tte-period-pill <?= $ovPeriod === 'today' ? 'active' : '' ?>">Today</a>
                    <a href="?tab=overview&period=this_week" class="tte-period-pill <?= $ovPeriod === 'this_week' ? 'active' : '' ?>">Week</a>
                    <a href="?tab=overview&period=this_month" class="tte-period-pill <?= $ovPeriod === 'this_month' ? 'active' : '' ?>">Month</a>
                    <a href="?tab=overview&period=last_month" class="tte-period-pill <?= $ovPeriod === 'last_month' ? 'active' : '' ?>">Last month</a>
                    <a href="?tab=overview&period=this_year" class="tte-period-pill <?= $ovPeriod === 'this_year' ? 'active' : '' ?>">Year</a>
                    <div class="dropdown d-inline-block">
                        <button class="tte-period-pill <?= $ovPeriod === 'custom' ? 'active' : '' ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-calendar3 me-1"></i>Custom
                        </button>
                        <div class="dropdown-menu dropdown-menu-end p-3 border-0 shadow" style="min-width: 260px; border-radius: 1rem;">
                            <form method="GET" action="<?= e(BASE_URL) ?>/expenses/<?= e($wsMeta['slug']) ?>.php">
                                <input type="hidden" name="tab" value="overview">
                                <input type="hidden" name="period" value="custom">
                                <label class="form-label small">From</label>
                                <input type="date" name="from" class="form-control form-control-sm mb-2" value="<?= e($ovFilter['start_date']) ?>" required>
                                <label class="form-label small">To</label>
                                <input type="date" name="to" class="form-control form-control-sm mb-3" value="<?= e($ovFilter['end_date']) ?>" required>
                                <button type="submit" class="btn btn-primary btn-sm w-100">Apply</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="dropdown">
                <button class="tte-ws-btn-pill dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-download"></i>
                    <span>Export Options</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow border-0 mt-1" style="border-radius: 0.9rem;">
                    <li><h6 class="dropdown-header small">Export <?= e($wsMeta['name']) ?> Records</h6></li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2 small" href="<?= e(BASE_URL) ?>/reports/export.php<?= $exportQueryStr ?>&format=xlsx">
                            <i class="bi bi-file-earmark-excel text-success"></i> Excel (.xlsx)
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2 small" href="<?= e(BASE_URL) ?>/reports/export.php<?= $exportQueryStr ?>&format=pdf">
                            <i class="bi bi-file-earmark-pdf text-danger"></i> PDF (.pdf)
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2 small" href="<?= e(BASE_URL) ?>/reports/export.php<?= $exportQueryStr ?>&format=csv">
                            <i class="bi bi-file-earmark-spreadsheet text-primary"></i> CSV (.csv)
                        </a>
                    </li>
                </ul>
            </div>

            <button type="button" class="tte-ws-btn-pill dark" data-bs-toggle="modal" data-bs-target="#addExpenseModal">
                <i class="bi bi-plus-lg"></i>
                <span>Record Expense</span>
            </button>
        </div>
    </div>

    <?php if ($activeTab === 'overview'): ?>
        <!-- =============================================================== -->
        <!-- TAB 1: DIVISION OVERVIEW (DASHBOARD SUMMARY)                    -->
        <!-- =============================================================== -->
        <?php
        $ovTotal = (float)($ovSummary['total_amount'] ?? 0);
        $ovCount = (int)($ovSummary['total_count'] ?? 0);
        $methodTotals = ['Cash' => 0.0, 'Bank Transfer' => 0.0, 'Cheque' => 0.0, 'Petty Cash' => 0.0];
        foreach ($ovMethods as $mRow) {
            if (isset($methodTotals[$mRow['payment_method']])) {
                $methodTotals[$mRow['payment_method']] = (float)$mRow['total_amount'];
            }
        }
        $mSum = max(array_sum($methodTotals), 0.01);
        $mColors = ['Cash' => '#10b981', 'Bank Transfer' => '#38bdf8', 'Cheque' => '#f59e0b', 'Petty Cash' => '#a78bfa'];

        $pcFunded = (float)$ovPettyCash['opening_balance'] + (float)($ovPettyCash['total_additions'] ?? 0);
        $pcLeftPct = ($ovPettyCash['configured'] && $pcFunded > 0) ? max(0, min(100, $ovPettyCash['balance'] / $pcFunded * 100)) : 0;

        $chartLabels = [];
        $chartValues = [];
        $chartColors = ['#6366f1', '#0ea5e9', '#10b981', '#f59e0b', '#f43f5e', '#8b5cf6', '#14b8a6', '#f97316'];
        foreach ($ovCats as $cat) {
            $chartLabels[] = $cat['category_name'];
            $chartValues[] = (float)$cat['total_amount'];
        }
        ?>

        <!-- Row 1: Division Hero Spend + Division Petty Cash Card -->
        <div class="row g-3 mb-3">
            <div class="col-12 col-lg-7">
                <div class="tte-hero">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div>
                            <div class="tte-hero-label"><?= e($wsMeta['name']) ?> Spend &middot; <?= e($ovFilter['label']) ?></div>
                            <div class="tte-hero-value">Rs. <?= format_currency($ovTotal) ?></div>
                            <div class="tte-hero-meta">
                                <?= date('d M', strtotime($ovFilter['start_date'])) ?> &ndash; <?= date('d M Y', strtotime($ovFilter['end_date'])) ?>
                                &middot; <?= number_format($ovCount) ?> transactions
                            </div>
                        </div>
                        <span class="tte-hero-chip">
                            <i class="bi bi-lightning-charge-fill"></i> Today Rs. <?= format_currency($metrics['today_total']) ?>
                        </span>
                    </div>

                    <div class="tte-splitbar" aria-hidden="true">
                        <?php foreach ($methodTotals as $mName => $mAmt): ?>
                            <span style="width: <?= number_format($mAmt / $mSum * 100, 2, '.', '') ?>%; background: <?= $mColors[$mName] ?>;"></span>
                        <?php endforeach; ?>
                    </div>

                    <div class="row g-2">
                        <?php foreach ($methodTotals as $mName => $mAmt): ?>
                            <div class="col-6 col-sm-3">
                                <a href="?tab=history&payment_method=<?= urlencode($mName) ?>" class="tte-split-item d-block">
                                    <div class="lbl"><span class="dot" style="background: <?= $mColors[$mName] ?>;"></span><?= e($mName) ?></div>
                                    <div class="amt">Rs. <?= format_currency($mAmt) ?></div>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-5">
                <div class="tte-card h-100 d-flex flex-column">
                    <div class="tte-card-header d-flex justify-content-between align-items-center">
                        <div class="d-flex align-items-center gap-2">
                            <span class="tte-fund-icon" style="width: 30px; height: 30px; background: <?= $wsMeta['tint'] ?>; color: <?= $wsMeta['color'] ?>;">
                                <i class="bi bi-wallet2" style="font-size: 0.85rem;"></i>
                            </span>
                            <span style="font-size: 0.92rem;"><?= e($wsMeta['name']) ?> Petty Cash Fund</span>
                        </div>
                        <a href="<?= e(BASE_URL) ?>/petty_cash/index.php?division_id=<?= (int)$divisionId ?>" class="small text-decoration-none fw-medium" style="color: var(--tte-primary);">Manage &rarr;</a>
                    </div>
                    <div class="card-body d-flex flex-column justify-content-between gap-3">
                        <div>
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <span class="text-muted small">Current Available Balance</span>
                                <?php if ($ovPettyCash['configured']): ?>
                                    <span class="badge bg-light text-secondary border" style="font-size: 0.68rem;">
                                        <?= number_format($pcLeftPct, 0) ?>% remaining
                                    </span>
                                <?php endif; ?>
                            </div>
                            <?php if ($ovPettyCash['configured']): ?>
                                <div class="fs-2 fw-bold tabular-nums <?= $ovPettyCash['balance'] >= 0 ? 'text-success' : 'text-danger' ?>" style="letter-spacing: -0.03em;">
                                    Rs. <?= format_currency($ovPettyCash['balance']) ?>
                                </div>
                                <div class="tte-progress mt-2">
                                    <span style="width: <?= number_format($pcLeftPct, 1, '.', '') ?>%; background: <?= $wsMeta['color'] ?>;"></span>
                                </div>
                            <?php else: ?>
                                <div class="fs-4 fw-bold text-warning">Not Configured</div>
                            <?php endif; ?>
                        </div>

                        <div class="tte-pc-breakdown small">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="text-muted">Opening Balance</span>
                                <span class="fw-semibold text-dark tabular-nums">Rs. <?= format_currency($ovPettyCash['opening_balance']) ?></span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="text-muted">Total Additions</span>
                                <span class="fw-semibold text-success tabular-nums">+ Rs. <?= format_currency($ovPettyCash['total_additions'] ?? 0) ?></span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center pt-1 border-top" style="border-color: #e6e9f2 !important;">
                                <span class="text-muted">Total Petty Cash Expenses</span>
                                <span class="fw-semibold text-danger tabular-nums">- Rs. <?= format_currency($ovPettyCash['total_expenses'] ?? 0) ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Row 2: Category Breakdown + Recent Division Expenses -->
        <div class="row g-3">
            <div class="col-12 col-xl-5">
                <div class="tte-card h-100">
                    <div class="tte-card-header d-flex justify-content-between align-items-center">
                        <span style="font-size: 0.92rem;"><?= e($wsMeta['name']) ?> Categories</span>
                        <span class="text-muted small"><?= e($ovFilter['label']) ?></span>
                    </div>
                    <div class="card-body">
                        <?php if (empty($ovCats)): ?>
                            <div class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                                <div class="small">No expenses for this period</div>
                            </div>
                        <?php else: ?>
                            <?php $grandSum = array_sum(array_column($ovCats, 'total_amount')); ?>
                            <div class="d-flex justify-content-center mb-3">
                                <div style="width: 156px; height: 156px; position: relative;">
                                    <canvas id="divCategoryChart"></canvas>
                                    <div class="position-absolute top-50 start-50 translate-middle text-center" style="pointer-events: none; width: 112px;">
                                        <div class="text-muted text-uppercase" style="font-size: 0.58rem; letter-spacing: 0.08em; font-weight: 600;">Total</div>
                                        <div class="fw-bold text-dark tabular-nums text-nowrap" style="font-size: 0.76rem;">Rs. <?= format_currency($grandSum) ?></div>
                                    </div>
                                </div>
                            </div>
                            <div class="tte-cat-list">
                                <?php foreach (array_slice($ovCats, 0, 5) as $idx => $row):
                                    $p = ($grandSum > 0) ? ($row['total_amount'] / $grandSum * 100) : 0;
                                    $catColor = $chartColors[$idx % count($chartColors)];
                                ?>
                                <div class="tte-cat-item">
                                    <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                        <div class="d-flex align-items-center gap-2 min-w-0">
                                            <span class="rounded-circle flex-shrink-0" style="width: 8px; height: 8px; background: <?= $catColor ?>;"></span>
                                            <span class="small fw-semibold text-dark text-truncate" title="<?= e($row['category_name']) ?>"><?= e($row['category_name']) ?></span>
                                            <span class="badge bg-light text-secondary border flex-shrink-0" style="font-size: 0.65rem;"><?= (int)$row['expense_count'] ?> tx</span>
                                        </div>
                                        <div class="text-end tabular-nums flex-shrink-0">
                                            <span class="small fw-bold text-dark">Rs. <?= format_currency($row['total_amount']) ?></span>
                                            <span class="text-muted ms-1" style="font-size: 0.7rem;"><?= number_format($p, 1) ?>%</span>
                                        </div>
                                    </div>
                                    <div class="tte-cat-bar"><span style="width: <?= number_format($p, 1, '.', '') ?>%; background: <?= $catColor ?>;"></span></div>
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
                        <span style="font-size: 0.92rem;">Recent <?= e($wsMeta['name']) ?> Transactions</span>
                        <a href="?tab=history" class="small text-decoration-none fw-medium" style="color: var(--tte-primary);">View All History &rarr;</a>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($ovRecent)): ?>
                            <div class="text-center py-5 text-muted">
                                <i class="bi bi-receipt-cutoff fs-2 d-block mb-2"></i>
                                <div class="small">No expenses recorded yet</div>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover tte-table-zebra align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th class="ps-4">Date</th>
                                            <th>Category &amp; Details</th>
                                            <th>Method</th>
                                            <th class="text-end pe-4">Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($ovRecent as $exp): ?>
                                            <tr>
                                                <td class="ps-4 small text-muted text-nowrap"><?= format_date($exp['expense_date']) ?></td>
                                                <td>
                                                    <div class="small fw-semibold text-dark"><?= e($exp['category_name']) ?></div>
                                                    <div class="text-muted text-truncate" style="max-width: 260px; font-size: 0.72rem;"><?= e($exp['description']) ?></div>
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

        <?php if (!empty($ovCats)): ?>
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            const ctx = document.getElementById('divCategoryChart');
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

    <?php else: ?>
        <!-- =============================================================== -->
        <!-- TAB 2: TRANSACTION HISTORY (FULL HEIGHT SCROLLABLE TABLE)       -->
        <!-- =============================================================== -->
        <div class="tte-ws-panel">
            <!-- Panel Header: Title + Inline Filters Above Table -->
            <div class="tte-ws-panel-header">
                <div class="d-flex align-items-center gap-2">
                    <h1 class="h6 fw-bold text-dark mb-0"><?= e($wsMeta['name']) ?> Transaction History</h1>
                    <span class="badge bg-light text-secondary border"><?= number_format($totalCount) ?> records</span>
                </div>

                <form method="GET" action="<?= e(BASE_URL) ?>/expenses/<?= e($wsMeta['slug']) ?>.php" class="tte-ws-filters">
                    <input type="hidden" name="tab" value="history">

                    <label class="tte-ws-filter-pill">
                        <span>MONTH:</span>
                        <input type="month" name="month" value="<?= e($selectedMonth ?? '') ?>" onchange="if(this.value){ this.form.from_date.value=''; this.form.to_date.value=''; this.form.submit(); }">
                    </label>

                    <label class="tte-ws-filter-pill">
                        <span>CAT:</span>
                        <select name="category_id">
                            <option value="">All Categories</option>
                            <?php foreach ($wsCategories as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>" <?= ((int)$filters['category_id'] === (int)$cat['id']) ? 'selected' : '' ?>>
                                    <?= e($cat['category_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>

                    <label class="tte-ws-filter-pill">
                        <span>METHOD:</span>
                        <select name="payment_method">
                            <option value="">All</option>
                            <option value="Cash" <?= ($filters['payment_method'] === 'Cash') ? 'selected' : '' ?>>Cash</option>
                            <option value="Bank Transfer" <?= ($filters['payment_method'] === 'Bank Transfer') ? 'selected' : '' ?>>Bank Transfer</option>
                            <option value="Cheque" <?= ($filters['payment_method'] === 'Cheque') ? 'selected' : '' ?>>Cheque</option>
                            <option value="Petty Cash" <?= ($filters['payment_method'] === 'Petty Cash') ? 'selected' : '' ?>>Petty Cash</option>
                        </select>
                    </label>

                    <label class="tte-ws-filter-pill">
                        <span>FROM:</span>
                        <input type="date" name="from_date" value="<?= e($filters['from_date']) ?>">
                    </label>

                    <label class="tte-ws-filter-pill">
                        <span>TO:</span>
                        <input type="date" name="to_date" value="<?= e($filters['to_date']) ?>">
                    </label>

                    <label class="tte-ws-filter-pill">
                        <i class="bi bi-search"></i>
                        <input type="text" name="search_desc" placeholder="Description..." value="<?= e($filters['search_desc']) ?>">
                    </label>

                    <label class="tte-ws-filter-pill">
                        <i class="bi bi-person"></i>
                        <input type="text" name="search_payee" placeholder="Payee..." value="<?= e($filters['search_payee']) ?>" style="max-width: 105px;">
                    </label>

                    <button type="submit" class="tte-ws-btn-pill dark py-1 px-3" style="font-size: 0.75rem;">
                        Apply
                    </button>

                    <?php if ($hasActiveFilters): ?>
                        <a href="<?= e(BASE_URL) ?>/expenses/<?= e($wsMeta['slug']) ?>.php?tab=history" class="tte-ws-btn-pill py-1 px-2 text-muted" style="font-size: 0.75rem;" title="Reset Filters">
                            <i class="bi bi-arrow-counterclockwise"></i> Reset
                        </a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Internally Scrollable Table Expanded to Bottom -->
            <div class="tte-ws-table-wrap">
                <?php if (empty($expenses)): ?>
                    <div class="text-center py-5">
                        <div class="text-muted mb-2"><i class="bi bi-receipt-cutoff fs-1"></i></div>
                        <h6 class="fw-semibold text-secondary">No <?= e($wsMeta['name']) ?> Expenses Found</h6>
                        <p class="text-muted small mb-3">No expense records match the active filters.</p>
                        <button type="button" class="tte-ws-btn-pill dark" data-bs-toggle="modal" data-bs-target="#addExpenseModal">
                            <i class="bi bi-plus-lg"></i> Add Expense
                        </button>
                    </div>
                <?php else: ?>
                    <table class="table table-hover tte-table-zebra align-middle mb-0">
                        <thead>
                            <tr>
                                <th class="ps-4" style="width: 115px;">Date</th>
                                <th>Category</th>
                                <th>Description</th>
                                <th>Payee / Supplier</th>
                                <th>Method</th>
                                <th class="text-end">Amount (Rs.)</th>
                                <th class="text-end pe-4" style="width: 125px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($expenses as $row): ?>
                                <tr>
                                    <td class="ps-4 small fw-medium text-dark text-nowrap">
                                        <?= format_date($row['expense_date']) ?>
                                    </td>
                                    <td>
                                        <div class="small fw-semibold text-dark"><?= e($row['category_name']) ?></div>
                                        <?php if (!empty($row['subcategory_name'])): ?>
                                            <div class="text-muted" style="font-size: 0.72rem;"><?= e($row['subcategory_name']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="text-secondary small d-inline-block text-truncate" style="max-width: 280px;" title="<?= e($row['description']) ?>">
                                            <?= e($row['description']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['payee_name'])): ?>
                                            <span class="text-dark small"><?= e($row['payee_name']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted small">&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= match($row['payment_method']) {
                                            'Cash' => 'bg-success-subtle text-success',
                                            'Bank Transfer' => 'bg-primary-subtle text-primary',
                                            'Cheque' => 'bg-warning-subtle text-warning',
                                            'Petty Cash' => 'bg-secondary-subtle text-secondary',
                                            default => 'bg-light text-dark'
                                        } ?>">
                                            <?= e($row['payment_method']) ?>
                                        </span>
                                        <?php if ($row['payment_method'] === 'Cheque' && !empty($row['cheque_number'])): ?>
                                            <span class="d-block text-muted" style="font-size: 0.7rem;">#<?= e($row['cheque_number']) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end fw-bold text-dark small text-nowrap tabular-nums">
                                        <?= format_currency($row['amount']) ?>
                                    </td>
                                    <td class="text-end pe-4 text-nowrap">
                                        <div class="btn-group btn-group-sm">
                                            <button type="button" class="btn btn-light border btn-sm" onclick="viewExpense(<?= (int)$row['id'] ?>)" title="View Details">
                                                <i class="bi bi-eye"></i>
                                            </button>
                                            <button type="button" class="btn btn-light border btn-sm text-primary" onclick="editExpense(<?= (int)$row['id'] ?>)" title="Edit Expense">
                                                <i class="bi bi-pencil-square"></i>
                                            </button>
                                            <button type="button" class="btn btn-light border btn-sm text-danger" onclick="confirmDeleteExpense(<?= (int)$row['id'] ?>, '<?= e(addslashes($row['description'])) ?>', '<?= format_currency($row['amount']) ?>')" title="Remove Expense">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- Pinned Summary & Pagination Footer -->
            <div class="tte-ws-panel-footer">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="small fw-bold text-uppercase text-dark" style="letter-spacing: 0.04em;">
                        Total Filtered <?= e($wsMeta['name']) ?> Expenses
                    </span>
                    <?php if ($totalPages > 1): ?>
                        <nav aria-label="Page navigation">
                            <ul class="pagination pagination-sm mb-0">
                                <?php
                                $queryStr = http_build_query(array_merge(['tab' => 'history'], array_filter(array_merge($filters, ['month' => $selectedMonth ?? null]))));
                                $prevPage = max(1, $page - 1);
                                $nextPage = min($totalPages, $page + 1);
                                ?>
                                <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?page=<?= $prevPage ?>&<?= $queryStr ?>">&laquo;</a>
                                </li>
                                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                    <li class="page-item <?= ($i === $page) ? 'active' : '' ?>">
                                        <a class="page-link" href="?page=<?= $i ?>&<?= $queryStr ?>"><?= $i ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
                                    <a class="page-link" href="?page=<?= $nextPage ?>&<?= $queryStr ?>">&raquo;</a>
                                </li>
                            </ul>
                        </nav>
                    <?php endif; ?>
                </div>

                <div class="fw-bold text-dark fs-6 tabular-nums">
                    Rs. <?= format_currency($filteredTotalAmount) ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
