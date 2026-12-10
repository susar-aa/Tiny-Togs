<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Independent Petty Cash Management Page (Shop, Town, Café)
 * Clean Two-Tab Workspace: Overview + Transaction Ledger
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/petty_cash_service.php';

// Route guard
require_login();

$pageTitle = 'Petty Cash Management';
$activeNav = 'petty_cash';

// -------------------------------------------------------------------------
// Handle Form Submissions (Opening Balance Setup/Edit, Add Replenishment)
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($submittedToken)) {
        set_flash('danger', 'Security token expired or invalid. Please refresh and try again.');
        redirect('petty_cash/index.php');
    }

    $action = $_POST['action'] ?? '';
    $returnTab = clean_input($_POST['return_tab'] ?? 'overview');
    if (!in_array($returnTab, ['overview', 'ledger'], true)) {
        $returnTab = 'overview';
    }

    if ($action === 'set_opening_balance') {
        $divisionId = (int)($_POST['division_id'] ?? 0);
        $amount     = (float)str_replace(',', '', trim($_POST['opening_balance'] ?? '0'));
        $date       = trim($_POST['opening_date'] ?? '');
        $reason     = trim($_POST['adjustment_reason'] ?? '');

        $result = set_division_opening_balance($divisionId, $amount, $date, $reason);
        set_flash($result['success'] ? 'success' : 'danger', $result['message']);
        redirect('petty_cash/index.php?tab=' . $returnTab . ($returnTab === 'ledger' && $divisionId > 0 ? '&division_id=' . $divisionId : ''));
    } elseif ($action === 'add_replenishment') {
        $divisionId  = (int)($_POST['division_id'] ?? 0);
        $amount      = (float)str_replace(',', '', trim($_POST['amount'] ?? '0'));
        $date        = trim($_POST['transaction_date'] ?? '');
        $description = trim($_POST['description'] ?? '');

        $result = record_petty_cash_addition($divisionId, $date, $amount, $description);
        set_flash($result['success'] ? 'success' : 'danger', $result['message']);
        redirect('petty_cash/index.php?tab=' . $returnTab . ($returnTab === 'ledger' && $divisionId > 0 ? '&division_id=' . $divisionId : ''));
    }
}

// -------------------------------------------------------------------------
// Load Division Summaries & Legacy Check
// -------------------------------------------------------------------------
$divisionSummaries = get_all_divisions_petty_cash_summaries();
$legacyStats       = get_unassigned_legacy_petty_cash_stats();

$anyConfigured = false;
$unconfiguredNames = [];
foreach ([1, 2, 3] as $dId) {
    if (!empty($divisionSummaries[$dId]['configured'])) {
        $anyConfigured = true;
    } else {
        $unconfiguredNames[] = $divisionSummaries[$dId]['division_name'] ?? get_petty_cash_division_name($dId);
    }
}

// -------------------------------------------------------------------------
// Filters & Active Tab Resolution
// -------------------------------------------------------------------------
$selectedMonth = clean_input($_GET['month'] ?? '');
$fromDate      = clean_input($_GET['from_date'] ?? null);
$toDate        = clean_input($_GET['to_date'] ?? null);
if (!empty($selectedMonth) && preg_match('/^\d{4}-\d{2}$/', $selectedMonth) && empty($fromDate) && empty($toDate)) {
    $fromDate = $selectedMonth . '-01';
    $toDate   = date('Y-m-t', strtotime($fromDate));
}

$filters = [
    'from_date'        => $fromDate,
    'to_date'          => $toDate,
    'transaction_type' => clean_input($_GET['transaction_type'] ?? null),
    'division_id'      => isset($_GET['division_id']) && $_GET['division_id'] !== '' ? clean_input($_GET['division_id']) : null
];

$hasActiveFilters = !empty(array_filter($filters, fn($v) => $v !== null && $v !== ''));
$requestedTab = clean_input($_GET['tab'] ?? '');
if (in_array($requestedTab, ['overview', 'ledger'], true)) {
    $activeTab = $requestedTab;
} elseif ($hasActiveFilters || isset($_GET['page'])) {
    $activeTab = 'ledger';
} else {
    $activeTab = 'overview';
}

$page   = max(1, (int)($_GET['page'] ?? 1));
$limit  = ($activeTab === 'ledger') ? 20 : 6;
$offset = ($activeTab === 'ledger') ? ($page - 1) * $limit : 0;

// Fetch ledger entries (full filtered for ledger tab, or latest 6 for overview)
$ledgerResult = get_petty_cash_ledger_paginated($activeTab === 'ledger' ? $filters : [], $limit, $offset);
$ledgerItems  = $ledgerResult['items'];
$totalCount   = $ledgerResult['total_count'];
$totalPages   = ($limit > 0) ? (int)ceil($totalCount / $limit) : 1;

// Count total all-time entries for tab badge
$allEntriesCount = array_sum(array_map(fn($s) => (int)$s['total_entries'], $divisionSummaries));

// Build export query string preserving active filters
$exportParams = ['report' => 'petty_cash'];
if (!empty($filters['division_id'])) {
    $exportParams['division_id'] = $filters['division_id'];
}
if (!empty($filters['from_date']) || !empty($filters['to_date'])) {
    $exportParams['period'] = 'custom';
    if (!empty($filters['from_date'])) $exportParams['from_date'] = $filters['from_date'];
    if (!empty($filters['to_date'])) $exportParams['to_date'] = $filters['to_date'];
}
$exportQueryStr = http_build_query($exportParams);

require __DIR__ . '/../includes/header.php';
?>

<div class="<?= $activeTab === 'ledger' ? 'tte-ws' : '' ?>">
    <!-- Top Bar: Title + Two Tabs (Left) & Actions (Right) -->
    <div class="tte-ws-topbar <?= $activeTab === 'overview' ? 'mb-3' : '' ?>">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="tte-ws-pill-chip fw-bold">
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle" style="width: 24px; height: 24px; background: rgba(16,185,129,0.14); color: #10b981;">
                    <i class="bi bi-wallet2" style="font-size: 0.78rem;"></i>
                </span>
                <span>Petty Cash Funds</span>
            </div>

            <!-- Two-Tab Switcher -->
            <div class="tte-period-pills" role="tablist" aria-label="Petty Cash Views">
                <a href="?tab=overview" class="tte-period-pill <?= $activeTab === 'overview' ? 'active' : '' ?>">
                    <i class="bi bi-grid-1x2 me-1"></i>Overview
                </a>
                <a href="?tab=ledger" class="tte-period-pill <?= $activeTab === 'ledger' ? 'active' : '' ?>">
                    <i class="bi bi-journal-text me-1"></i>Transaction Ledger
                    <span class="ms-1 opacity-75">(<?= number_format($allEntriesCount) ?>)</span>
                </a>
            </div>
        </div>

        <!-- Top Right Options -->
        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="dropdown">
                <button class="tte-ws-btn-pill dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-download"></i>
                    <span>Export Options</span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow border-0 mt-1" style="border-radius: 0.9rem;">
                    <li><h6 class="dropdown-header small">Export Petty Cash Ledger</h6></li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2 small" href="<?= e(BASE_URL) ?>/reports/export.php?<?= e($exportQueryStr) ?>&format=xlsx">
                            <i class="bi bi-file-earmark-excel text-success"></i> Excel (.xlsx)
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2 small" href="<?= e(BASE_URL) ?>/reports/export.php?<?= e($exportQueryStr) ?>&format=pdf">
                            <i class="bi bi-file-earmark-pdf text-danger"></i> PDF (.pdf)
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item d-flex align-items-center gap-2 small" href="<?= e(BASE_URL) ?>/reports/export.php?<?= e($exportQueryStr) ?>&format=csv">
                            <i class="bi bi-file-earmark-spreadsheet text-primary"></i> CSV (.csv)
                        </a>
                    </li>
                </ul>
            </div>

            <button type="button" class="tte-ws-btn-pill" onclick="openOpeningModal(<?= (int)($filters['division_id'] ?: 1) ?>)">
                <i class="bi bi-sliders"></i>
                <span>Opening Balances</span>
            </button>

            <button type="button" class="tte-ws-btn-pill dark" data-bs-toggle="modal" data-bs-target="#addReplenishmentModal" <?= !$anyConfigured ? 'disabled' : '' ?>>
                <i class="bi bi-plus-lg"></i>
                <span>Add Petty Cash</span>
            </button>
        </div>
    </div>

    <?php if ($legacyStats['has_legacy']): ?>
        <div class="alert alert-danger d-flex align-items-start p-3 mb-3 rounded-4 border-0 shadow-sm" role="alert">
            <i class="bi bi-exclamation-octagon-fill fs-5 me-3 text-danger"></i>
            <div class="small">
                <strong>Unassigned Legacy Shared Petty Cash Records Detected:</strong>
                Found <?= (int)$legacyStats['legacy_settings_count'] ?> legacy opening setting(s) and <?= (int)$legacyStats['legacy_tx_count'] ?> transaction(s) without a division attribution. These are preserved and never auto-distributed.
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($unconfiguredNames)): ?>
        <div class="alert alert-warning d-flex align-items-center p-3 mb-3 rounded-4 border-0 shadow-sm" role="alert">
            <i class="bi bi-exclamation-triangle-fill fs-5 me-3 text-warning"></i>
            <div class="small">
                <strong>Opening Balance Setup Required:</strong>
                <?= e(implode(', ', $unconfiguredNames)) ?> petty cash fund(s) do not have an opening balance configured yet.
            </div>
        </div>
    <?php endif; ?>

    <?php if ($activeTab === 'overview'): ?>
        <!-- =============================================================== -->
        <!-- TAB 1: THREE INDEPENDENT PETTY CASH FUNDS OVERVIEW              -->
        <!-- =============================================================== -->
        <div class="row g-3 mb-3">
            <?php
            $divThemes = [
                1 => ['title' => 'Shop Petty Cash',  'icon' => 'bi-shop',      'color' => '#6366f1', 'tint' => 'rgba(99,102,241,0.12)'],
                2 => ['title' => 'Town Petty Cash',  'icon' => 'bi-buildings', 'color' => '#0ea5e9', 'tint' => 'rgba(14,165,233,0.12)'],
                3 => ['title' => 'Caf&eacute; Petty Cash', 'icon' => 'bi-cup-hot',   'color' => '#f43f5e', 'tint' => 'rgba(244,63,94,0.12)'],
            ];
            foreach ($divThemes as $divId => $theme):
                $s = $divisionSummaries[$divId];
                $funded = (float)$s['opening_balance'] + (float)$s['total_additions'];
                $leftPct = ($s['configured'] && $funded > 0) ? max(0, min(100, $s['current_balance'] / $funded * 100)) : 0;
            ?>
            <div class="col-12 col-lg-4">
                <div class="tte-card h-100 d-flex flex-column">
                    <div class="tte-card-header d-flex justify-content-between align-items-center">
                        <div class="d-flex align-items-center gap-2">
                            <span class="tte-fund-icon" style="width: 30px; height: 30px; background: <?= $theme['tint'] ?>; color: <?= $theme['color'] ?>;">
                                <i class="bi <?= $theme['icon'] ?>" style="font-size: 0.85rem;"></i>
                            </span>
                            <span style="font-size: 0.92rem;"><?= $theme['title'] ?></span>
                        </div>
                        <a href="?tab=ledger&division_id=<?= $divId ?>" class="small text-decoration-none fw-medium" style="color: var(--tte-primary);">
                            View Ledger &rarr;
                        </a>
                    </div>

                    <div class="card-body d-flex flex-column justify-content-between gap-3">
                        <div>
                            <div class="d-flex align-items-center justify-content-between mb-1">
                                <span class="text-muted small">
                                    <?= $s['configured'] ? 'Effective ' . format_date($s['opening_date']) . ' &middot; ' . number_format($s['total_entries']) . ' entries' : 'Fund Status' ?>
                                </span>
                                <?php if ($s['configured']): ?>
                                    <span class="badge bg-light text-secondary border" style="font-size: 0.68rem;">
                                        <?= number_format($leftPct, 0) ?>% remaining
                                    </span>
                                <?php endif; ?>
                            </div>

                            <?php if ($s['configured']): ?>
                                <div class="fs-2 fw-bold tabular-nums <?= $s['current_balance'] >= 0 ? 'text-success' : 'text-danger' ?>" style="letter-spacing: -0.03em;">
                                    Rs. <?= format_currency($s['current_balance']) ?>
                                </div>
                                <div class="tte-progress mt-2">
                                    <span style="width: <?= number_format($leftPct, 1, '.', '') ?>%; background: <?= $theme['color'] ?>;"></span>
                                </div>
                            <?php else: ?>
                                <div class="fs-4 fw-bold text-warning">Not Configured</div>
                                <div class="text-muted small mt-1">Set opening balance to activate.</div>
                            <?php endif; ?>
                        </div>

                        <div class="tte-pc-breakdown small">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="text-muted">Opening Balance</span>
                                <span class="fw-semibold text-dark tabular-nums">Rs. <?= format_currency($s['opening_balance']) ?></span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="text-muted">Total Additions</span>
                                <span class="fw-semibold text-success tabular-nums">+ Rs. <?= format_currency($s['total_additions']) ?></span>
                            </div>
                            <div class="d-flex justify-content-between align-items-center pt-1 border-top" style="border-color: #e6e9f2 !important;">
                                <span class="text-muted">Total Expenses</span>
                                <span class="fw-semibold text-danger tabular-nums">- Rs. <?= format_currency($s['total_expenses']) ?></span>
                            </div>
                        </div>

                        <div class="d-flex gap-2">
                            <?php if (!$s['configured']): ?>
                                <button type="button" class="tte-ws-btn-pill flex-fill justify-content-center" onclick="openOpeningModal(<?= $divId ?>)">
                                    <i class="bi bi-sliders"></i>
                                    <span>Set Opening</span>
                                </button>
                            <?php else: ?>
                                <button type="button" class="tte-ws-btn-pill dark flex-fill justify-content-center" onclick="openAddModal(<?= $divId ?>)">
                                    <i class="bi bi-plus-lg"></i>
                                    <span>Add Cash</span>
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Recent Petty Cash Activity -->
        <div class="tte-card">
            <div class="tte-card-header d-flex justify-content-between align-items-center">
                <span style="font-size: 0.92rem;">Recent Petty Cash Activity</span>
                <a href="?tab=ledger" class="small text-decoration-none fw-medium" style="color: var(--tte-primary);">View Full Ledger &rarr;</a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($ledgerItems)): ?>
                    <div class="text-center py-5 text-muted">
                        <i class="bi bi-wallet2 fs-2 d-block mb-2"></i>
                        <div class="small">No petty cash transactions recorded yet</div>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover tte-table-zebra align-middle mb-0">
                            <thead>
                                <tr>
                                    <th class="ps-4">Date</th>
                                    <th>Fund</th>
                                    <th>Type</th>
                                    <th>Description</th>
                                    <th class="text-end">Amount (Rs.)</th>
                                    <th class="text-end pe-4">Fund Balance</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($ledgerItems as $row): ?>
                                    <tr>
                                        <td class="ps-4 small text-muted text-nowrap"><?= format_date($row['transaction_date']) ?></td>
                                        <td>
                                            <span class="badge <?= match($row['division_name']) {
                                                'Shop' => 'bg-info-subtle text-info',
                                                'Town' => 'bg-primary-subtle text-primary',
                                                'Café' => 'bg-danger-subtle text-danger',
                                                default => 'bg-light text-dark'
                                            } ?>"><?= e($row['division_name'] ?? 'Legacy') ?></span>
                                        </td>
                                        <td>
                                            <?php if ($row['transaction_type'] === 'Addition'): ?>
                                                <span class="badge bg-success-subtle text-success">Addition</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger-subtle text-danger">Expense</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="small text-dark"><?= e($row['description']) ?></td>
                                        <td class="text-end small fw-semibold tabular-nums <?= $row['transaction_type'] === 'Addition' ? 'text-success' : 'text-danger' ?>">
                                            <?= $row['transaction_type'] === 'Addition' ? '+ ' : '- ' ?><?= format_currency($row['amount']) ?>
                                        </td>
                                        <td class="text-end pe-4 small fw-bold text-dark tabular-nums">
                                            Rs. <?= format_currency($row['running_balance']) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    <?php else: ?>
        <!-- =============================================================== -->
        <!-- TAB 2: FULL-HEIGHT SCROLLABLE PETTY CASH LEDGER                 -->
        <!-- =============================================================== -->
        <div class="tte-ws-panel">
            <div class="tte-ws-panel-header">
                <div class="d-flex align-items-center gap-2">
                    <h1 class="h6 fw-bold text-dark mb-0">
                        <?= !empty($filters['division_id']) ? e(get_petty_cash_division_name((int)$filters['division_id'])) . ' Petty Cash Ledger' : 'Petty Cash Ledger' ?>
                    </h1>
                    <span class="badge bg-light text-secondary border"><?= number_format($totalCount) ?> entries</span>
                </div>

                <form method="GET" action="<?= e(BASE_URL) ?>/petty_cash/index.php" class="tte-ws-filters">
                    <input type="hidden" name="tab" value="ledger">

                    <label class="tte-ws-filter-pill">
                        <span>FUND:</span>
                        <select name="division_id">
                            <option value="">All Funds</option>
                            <option value="1" <?= ($filters['division_id'] === '1') ? 'selected' : '' ?>>Shop</option>
                            <option value="2" <?= ($filters['division_id'] === '2') ? 'selected' : '' ?>>Town</option>
                            <option value="3" <?= ($filters['division_id'] === '3') ? 'selected' : '' ?>>Caf&eacute;</option>
                        </select>
                    </label>

                    <label class="tte-ws-filter-pill">
                        <span>TYPE:</span>
                        <select name="transaction_type">
                            <option value="">All</option>
                            <option value="Addition" <?= ($filters['transaction_type'] === 'Addition') ? 'selected' : '' ?>>Additions (+)</option>
                            <option value="Expense" <?= ($filters['transaction_type'] === 'Expense') ? 'selected' : '' ?>>Expenses (-)</option>
                        </select>
                    </label>

                    <label class="tte-ws-filter-pill">
                        <span>MONTH:</span>
                        <input type="month" name="month" value="<?= e($selectedMonth) ?>" onchange="if(this.value){ this.form.from_date.value=''; this.form.to_date.value=''; this.form.submit(); }">
                    </label>

                    <label class="tte-ws-filter-pill">
                        <span>FROM:</span>
                        <input type="date" name="from_date" value="<?= e($filters['from_date']) ?>">
                    </label>

                    <label class="tte-ws-filter-pill">
                        <span>TO:</span>
                        <input type="date" name="to_date" value="<?= e($filters['to_date']) ?>">
                    </label>

                    <button type="submit" class="tte-ws-btn-pill dark py-1 px-3" style="font-size: 0.75rem;">
                        Apply
                    </button>

                    <?php if ($hasActiveFilters): ?>
                        <a href="<?= e(BASE_URL) ?>/petty_cash/index.php?tab=ledger" class="tte-ws-btn-pill py-1 px-2 text-muted" style="font-size: 0.75rem;" title="Reset Filters">
                            <i class="bi bi-arrow-counterclockwise"></i> Reset
                        </a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Internally Scrollable Ledger Table -->
            <div class="tte-ws-table-wrap">
                <?php if (empty($ledgerItems)): ?>
                    <div class="text-center py-5">
                        <div class="text-muted mb-2"><i class="bi bi-wallet2 fs-1"></i></div>
                        <h6 class="fw-semibold text-secondary">No Ledger Transactions Found</h6>
                        <p class="text-muted small mb-3">No petty cash additions or expenses match the active filters.</p>
                        <?php if ($anyConfigured): ?>
                            <button type="button" class="tte-ws-btn-pill dark" data-bs-toggle="modal" data-bs-target="#addReplenishmentModal">
                                <i class="bi bi-plus-lg"></i> Add Petty Cash
                            </button>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <table class="table table-hover tte-table-zebra align-middle mb-0">
                        <thead>
                            <tr>
                                <th class="ps-4" style="width: 115px;">Date</th>
                                <th style="width: 115px;">Type</th>
                                <th style="width: 120px;">Division Fund</th>
                                <th>Description</th>
                                <th class="text-end text-success" style="width: 140px;">Added (+ Rs.)</th>
                                <th class="text-end text-danger" style="width: 140px;">Spent (- Rs.)</th>
                                <th class="text-end pe-4" style="width: 165px;">Division Balance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ledgerItems as $row): ?>
                                <tr>
                                    <td class="ps-4 small fw-medium text-dark text-nowrap">
                                        <?= format_date($row['transaction_date']) ?>
                                    </td>
                                    <td>
                                        <?php if ($row['transaction_type'] === 'Addition'): ?>
                                            <span class="badge bg-success-subtle text-success">
                                                <i class="bi bi-arrow-up-right me-1"></i>Addition
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-danger-subtle text-danger">
                                                <i class="bi bi-arrow-down-left me-1"></i>Expense
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($row['division_name']): ?>
                                            <span class="badge <?= match($row['division_name']) {
                                                'Shop' => 'bg-info-subtle text-info',
                                                'Town' => 'bg-primary-subtle text-primary',
                                                'Café' => 'bg-danger-subtle text-danger',
                                                default => 'bg-light text-dark'
                                            } ?>"><?= e($row['division_name']) ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-warning-subtle text-warning">Unassigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="small fw-medium text-dark"><?= e($row['description']) ?></div>
                                        <?php if (!empty($row['category_name'])): ?>
                                            <div class="text-muted" style="font-size: 0.72rem;"><?= e($row['category_name']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end small text-success fw-semibold text-nowrap tabular-nums">
                                        <?= ($row['transaction_type'] === 'Addition') ? '+ ' . format_currency($row['amount']) : '&mdash;' ?>
                                    </td>
                                    <td class="text-end small text-danger fw-semibold text-nowrap tabular-nums">
                                        <?= ($row['transaction_type'] === 'Expense') ? '- ' . format_currency($row['amount']) : '&mdash;' ?>
                                    </td>
                                    <td class="text-end pe-4 small fw-bold text-dark text-nowrap tabular-nums">
                                        Rs. <?= format_currency($row['running_balance']) ?>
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
                        Filtered Totals
                    </span>
                    <?php if ($totalPages > 1): ?>
                        <nav aria-label="Page navigation">
                            <ul class="pagination pagination-sm mb-0">
                                <?php
                                $queryStr = http_build_query(array_merge(['tab' => 'ledger'], array_filter(array_merge($filters, ['month' => $selectedMonth ?: null]), fn($v) => $v !== null && $v !== '')));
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

                <div class="d-flex align-items-center gap-3 small fw-bold tabular-nums">
                    <span class="text-success">Added: + Rs. <?= format_currency($ledgerResult['filtered_additions']) ?></span>
                    <span class="text-muted">&middot;</span>
                    <span class="text-danger">Spent: - Rs. <?= format_currency($ledgerResult['filtered_expenses']) ?></span>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- ======================================================================= -->
<!-- MODAL: ADD PETTY CASH REPLENISHMENT (CLEAN UI)                          -->
<!-- ======================================================================= -->
<div class="modal fade" id="addReplenishmentModal" tabindex="-1" aria-labelledby="addReplenishmentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-bottom py-3 px-4">
                <h5 class="modal-title fw-bold d-flex align-items-center gap-2 mb-0" id="addReplenishmentModalLabel" style="font-size: 1.05rem;">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary" style="width: 30px; height: 30px; font-size: 0.95rem;">
                        <i class="bi bi-plus-lg"></i>
                    </span>
                    <span>Add Petty Cash Replenishment</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form method="POST" action="<?= e(BASE_URL) ?>/petty_cash/index.php" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_replenishment">
                <input type="hidden" name="return_tab" value="<?= e($activeTab) ?>">

                <div class="modal-body p-4">
                    <div class="row g-3 g-md-4">
                        <div class="col-12 col-sm-6">
                            <label class="form-label" for="add_division_id">Select Division Fund <span class="text-danger">*</span></label>
                            <select class="form-select" id="add_division_id" name="division_id" required>
                                <option value="">-- Choose Division --</option>
                                <?php foreach ([1, 2, 3] as $dId): $s = $divisionSummaries[$dId]; ?>
                                    <option value="<?= $dId ?>" <?= !$s['configured'] ? 'disabled' : '' ?> <?= ((string)$filters['division_id'] === (string)$dId) ? 'selected' : '' ?>>
                                        <?= e($s['division_name']) ?> Petty Cash <?= $s['configured'] ? '(Rs. ' . format_currency($s['current_balance']) . ')' : '(Not Configured)' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label class="form-label" for="add_date">Replenishment Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="add_date" name="transaction_date" value="<?= date('Y-m-d') ?>" required>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label class="form-label" for="add_amount">Amount to Add (Rs.) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">Rs.</span>
                                <input type="number" step="0.01" min="0.01" class="form-control tabular-nums" id="add_amount" name="amount" placeholder="0.00" required>
                            </div>
                        </div>

                        <div class="col-12 col-sm-6 d-flex align-items-end">
                            <div class="small text-muted pb-2">
                                <i class="bi bi-shield-check text-success me-1"></i>Increases only the selected division's petty cash balance.
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label" for="add_desc">Description / Fund Source <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="add_desc" name="description" rows="2" placeholder="e.g. Cash top-up from bank withdrawal" required></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light-subtle px-4 py-3">
                    <button type="button" class="btn btn-light border btn-sm px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-check-circle me-1"></i> Record Replenishment
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL: SET / ADJUST OPENING BALANCE PER DIVISION (CLEAN UI)             -->
<!-- ======================================================================= -->
<div class="modal fade" id="openingBalanceModal" tabindex="-1" aria-labelledby="openingBalanceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-bottom py-3 px-4">
                <h5 class="modal-title fw-bold d-flex align-items-center gap-2 mb-0" id="openingBalanceModalLabel" style="font-size: 1.05rem;">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary" style="width: 30px; height: 30px; font-size: 0.95rem;">
                        <i class="bi bi-sliders"></i>
                    </span>
                    <span>Configure Division Opening Balance</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form method="POST" action="<?= e(BASE_URL) ?>/petty_cash/index.php" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="set_opening_balance">
                <input type="hidden" name="return_tab" value="<?= e($activeTab) ?>">

                <div class="modal-body p-4">
                    <div class="row g-3 g-md-4">
                        <div class="col-12 col-sm-6">
                            <label class="form-label" for="op_division_id">Division Fund <span class="text-danger">*</span></label>
                            <select class="form-select" id="op_division_id" name="division_id" required onchange="syncOpeningFields(this.value)">
                                <option value="1">Shop Petty Cash</option>
                                <option value="2">Town Petty Cash</option>
                                <option value="3">Caf&eacute; Petty Cash</option>
                            </select>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label class="form-label" for="op_date">Effective Opening Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="op_date" name="opening_date" value="<?= date('Y-m-d') ?>" required>
                        </div>

                        <div class="col-12 col-sm-6">
                            <label class="form-label" for="op_amount">Opening Balance Amount (Rs.) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">Rs.</span>
                                <input type="number" step="0.01" min="0.00" class="form-control tabular-nums" id="op_amount" name="opening_balance" placeholder="0.00" required>
                            </div>
                        </div>

                        <div class="col-12 col-sm-6" id="op_reason_group">
                            <label class="form-label" for="op_reason">Reason for Adjustment <span class="text-muted small">(Audit log)</span></label>
                            <input type="text" class="form-control" id="op_reason" name="adjustment_reason" placeholder="e.g. Initial setup or audit adjustment">
                        </div>

                        <div class="col-12">
                            <div class="alert alert-info py-2 small mb-0 border-0">
                                <i class="bi bi-shield-check me-1"></i>Each division's opening balance is stored independently and preserved in the audit trail.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light-subtle px-4 py-3">
                    <button type="button" class="btn btn-light border btn-sm px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-check-circle me-1"></i> Save Opening Balance
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const divisionOpeningData = <?= json_encode([
    1 => [
        'configured'      => $divisionSummaries[1]['configured'],
        'opening_balance' => $divisionSummaries[1]['opening_balance'],
        'opening_date'    => $divisionSummaries[1]['opening_date'] ?: date('Y-m-d')
    ],
    2 => [
        'configured'      => $divisionSummaries[2]['configured'],
        'opening_balance' => $divisionSummaries[2]['opening_balance'],
        'opening_date'    => $divisionSummaries[2]['opening_date'] ?: date('Y-m-d')
    ],
    3 => [
        'configured'      => $divisionSummaries[3]['configured'],
        'opening_balance' => $divisionSummaries[3]['opening_balance'],
        'opening_date'    => $divisionSummaries[3]['opening_date'] ?: date('Y-m-d')
    ],
]) ?>;

function syncOpeningFields(divId) {
    const info = divisionOpeningData[divId];
    if (!info) return;
    document.getElementById('op_amount').value = info.configured ? info.opening_balance : '';
    document.getElementById('op_date').value = info.opening_date;
    document.getElementById('op_reason_group').style.display = info.configured ? 'block' : 'none';
}

function openOpeningModal(divId) {
    const select = document.getElementById('op_division_id');
    select.value = String(divId || 1);
    syncOpeningFields(select.value);
    const modal = new bootstrap.Modal(document.getElementById('openingBalanceModal'));
    modal.show();
}

function openAddModal(divId) {
    const select = document.getElementById('add_division_id');
    if (divId) select.value = String(divId);
    const modal = new bootstrap.Modal(document.getElementById('addReplenishmentModal'));
    modal.show();
}
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
