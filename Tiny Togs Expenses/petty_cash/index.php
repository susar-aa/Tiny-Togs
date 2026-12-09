<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Independent Petty Cash Management Page (Shop, Town, Café)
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

    // 1. Setup or Update Opening Balance for a Division
    if ($action === 'set_opening_balance') {
        $divisionId = (int)($_POST['division_id'] ?? 0);
        $amount     = (float)str_replace(',', '', trim($_POST['opening_balance'] ?? '0'));
        $date       = trim($_POST['opening_date'] ?? '');
        $reason     = trim($_POST['adjustment_reason'] ?? '');

        $result = set_division_opening_balance($divisionId, $amount, $date, $reason);
        set_flash($result['success'] ? 'success' : 'danger', $result['message']);
        redirect('petty_cash/index.php' . ($divisionId > 0 ? '?division_id=' . $divisionId : ''));
    }

    // 2. Add Replenishment (Addition) to a Specific Division
    elseif ($action === 'add_replenishment') {
        $divisionId  = (int)($_POST['division_id'] ?? 0);
        $amount      = (float)str_replace(',', '', trim($_POST['amount'] ?? '0'));
        $date        = trim($_POST['transaction_date'] ?? '');
        $description = trim($_POST['description'] ?? '');

        $result = record_petty_cash_addition($divisionId, $date, $amount, $description);
        set_flash($result['success'] ? 'success' : 'danger', $result['message']);
        redirect('petty_cash/index.php' . ($divisionId > 0 ? '?division_id=' . $divisionId : ''));
    }
}

// -------------------------------------------------------------------------
// Load Division Summaries, Legacy Check & Ledger History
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

// Filter parameters
$filters = [
    'from_date'        => clean_input($_GET['from_date'] ?? null),
    'to_date'          => clean_input($_GET['to_date'] ?? null),
    'transaction_type' => clean_input($_GET['transaction_type'] ?? null),
    'division_id'      => isset($_GET['division_id']) && $_GET['division_id'] !== '' ? clean_input($_GET['division_id']) : null
];

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// Fetch ledger entries
$ledgerResult = get_petty_cash_ledger_paginated($filters, $limit, $offset);
$ledgerItems  = $ledgerResult['items'];
$totalCount   = $ledgerResult['total_count'];
$totalPages   = ceil($totalCount / $limit);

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

<!-- Page Header Toolbar -->
<div class="row align-items-center justify-content-between g-3 mb-4 pb-2 border-bottom">
    <div class="col-12 col-md-6">
        <div class="d-flex align-items-center gap-3">
            <div class="rounded-3 p-3 bg-success-subtle text-success" style="font-size: 1.6rem;">
                <i class="bi bi-wallet2"></i>
            </div>
            <div>
                <h1 class="h3 fw-bold text-dark mb-1">Petty Cash Funds</h1>
                <p class="text-secondary small mb-0">
                    Three independent petty cash accounts for <strong>Shop</strong>, <strong>Town</strong>, and <strong>Caf&eacute;</strong>.
                </p>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-6 text-md-end d-flex flex-wrap align-items-center justify-content-md-end gap-2">
        <!-- Export Dropdown -->
        <div class="dropdown">
            <button class="btn btn-outline-secondary d-inline-flex align-items-center gap-1 dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-download"></i> Export
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                <li><h6 class="dropdown-header">Export Petty Cash Ledger</h6></li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?= e(BASE_URL) ?>/reports/export.php?<?= e($exportQueryStr) ?>&format=xlsx">
                        <i class="bi bi-file-earmark-excel text-success"></i> Excel (.xlsx)
                    </a>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?= e(BASE_URL) ?>/reports/export.php?<?= e($exportQueryStr) ?>&format=pdf">
                        <i class="bi bi-file-earmark-pdf text-danger"></i> PDF (.pdf)
                    </a>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?= e(BASE_URL) ?>/reports/export.php?<?= e($exportQueryStr) ?>&format=csv">
                        <i class="bi bi-file-earmark-spreadsheet text-primary"></i> CSV (.csv)
                    </a>
                </li>
            </ul>
        </div>

        <!-- Add Replenishment Button -->
        <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#addReplenishmentModal" <?= !$anyConfigured ? 'disabled' : '' ?>>
            <i class="bi bi-plus-circle-fill fs-6"></i>
            <span class="fw-medium">Add Petty Cash</span>
        </button>

        <!-- Setup / Adjust Opening Balance Button -->
        <button type="button" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2" onclick="openOpeningModal(<?= (int)($filters['division_id'] ?: 1) ?>)">
            <i class="bi bi-sliders fs-6"></i>
            <span>Opening Balances</span>
        </button>
    </div>
</div>

<?php if ($legacyStats['has_legacy']): ?>
    <div class="alert alert-danger d-flex align-items-start p-3 mb-4 shadow-sm" role="alert">
        <i class="bi bi-exclamation-octagon-fill fs-4 me-3 text-danger"></i>
        <div>
            <h6 class="fw-bold mb-1">Unassigned Legacy Shared Petty Cash Records Detected</h6>
            <p class="mb-0 small">
                Found <?= (int)$legacyStats['legacy_settings_count'] ?> legacy opening setting(s) and <?= (int)$legacyStats['legacy_tx_count'] ?> transaction(s) without a division attribution.
                These records have been preserved and are not automatically distributed across divisions. Please attribute or settle them manually in the database.
            </p>
        </div>
    </div>
<?php endif; ?>

<?php if (!empty($unconfiguredNames)): ?>
    <div class="alert alert-warning d-flex align-items-center p-3 mb-4 shadow-sm" role="alert">
        <i class="bi bi-exclamation-triangle-fill fs-4 me-3 text-warning"></i>
        <div class="flex-grow-1">
            <h6 class="fw-bold mb-1">Opening Balance Setup Required</h6>
            <p class="mb-0 small">
                The following division petty cash fund(s) do not have an opening balance configured yet:
                <strong><?= e(implode(', ', $unconfiguredNames)) ?></strong>.
            </p>
        </div>
    </div>
<?php endif; ?>

<!-- Three Independent Division Petty Cash Balance Cards -->
<div class="row g-3 mb-4">
    <?php
    $divThemes = [
        1 => ['title' => 'Shop Petty Cash Balance', 'icon' => 'bi-shop', 'accent' => 'info', 'badge' => 'bg-info-subtle text-info border-info-subtle'],
        2 => ['title' => 'Town Petty Cash Balance', 'icon' => 'bi-buildings', 'accent' => 'primary', 'badge' => 'bg-primary-subtle text-primary border-primary-subtle'],
        3 => ['title' => 'Caf&eacute; Petty Cash Balance', 'icon' => 'bi-cup-hot', 'accent' => 'danger', 'badge' => 'bg-danger-subtle text-danger border-danger-subtle'],
    ];
    foreach ($divThemes as $divId => $theme):
        $s = $divisionSummaries[$divId];
        $isActiveFilter = ((string)$filters['division_id'] === (string)$divId);
    ?>
    <div class="col-12 col-lg-4">
        <div class="card tte-card h-100 <?= $isActiveFilter ? 'border border-2 border-' . $theme['accent'] : '' ?>">
            <div class="card-body p-4 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <span class="badge <?= $theme['badge'] ?> border px-2 py-1">
                            <i class="bi <?= $theme['icon'] ?> me-1"></i><?= $theme['title'] ?>
                        </span>
                        <a href="<?= e(BASE_URL) ?>/petty_cash/index.php?division_id=<?= $divId ?>" class="small text-decoration-none">
                            <?= $isActiveFilter ? '<strong>Filtered</strong>' : 'View Ledger &rarr;' ?>
                        </a>
                    </div>

                    <?php if ($s['configured']): ?>
                        <div class="fs-2 fw-bold <?= $s['current_balance'] >= 0 ? 'text-success' : 'text-danger' ?> mb-1">
                            Rs. <?= format_currency($s['current_balance']) ?>
                        </div>
                        <div class="text-muted small mb-3">
                            Effective <?= format_date($s['opening_date']) ?> &bull; <?= number_format($s['total_entries']) ?> entries
                        </div>
                    <?php else: ?>
                        <div class="fs-4 fw-bold text-warning mb-1">Not Configured</div>
                        <div class="text-muted small mb-3">Initialize opening balance to enable Petty Cash for <?= e($s['division_name']) ?>.</div>
                    <?php endif; ?>

                    <div class="border-top pt-3 small">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted">Opening Balance</span>
                            <span class="fw-semibold text-dark">Rs. <?= format_currency($s['opening_balance']) ?></span>
                        </div>
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-muted">Total Additions</span>
                            <span class="fw-semibold text-success">+ Rs. <?= format_currency($s['total_additions']) ?></span>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span class="text-muted">Total Expenses</span>
                            <span class="fw-semibold text-danger">- Rs. <?= format_currency($s['total_expenses']) ?></span>
                        </div>
                    </div>
                </div>

                <div class="d-flex gap-2 mt-3 pt-2 border-top">
                    <button type="button" class="btn btn-sm btn-outline-secondary flex-fill" onclick="openOpeningModal(<?= $divId ?>)">
                        <i class="bi bi-sliders me-1"></i><?= $s['configured'] ? 'Adjust Opening' : 'Set Opening' ?>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-primary flex-fill" onclick="openAddModal(<?= $divId ?>)" <?= !$s['configured'] ? 'disabled' : '' ?>>
                        <i class="bi bi-plus-circle me-1"></i>Add Cash
                    </button>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Search & Filter Card -->
<div class="card tte-card mb-4">
    <div class="tte-card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold text-dark small"><i class="bi bi-funnel-fill text-primary me-2"></i>Filter Transaction History</span>
        <?php if (!empty(array_filter($filters, fn($v) => $v !== null && $v !== ''))): ?>
            <a href="<?= e(BASE_URL) ?>/petty_cash/index.php" class="btn btn-link text-decoration-none p-0 small text-danger">
                <i class="bi bi-x-circle me-1"></i>Reset Filters
            </a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="GET" action="<?= e(BASE_URL) ?>/petty_cash/index.php" class="row g-3">
            <div class="col-12 col-sm-6 col-md-3">
                <label class="form-label small mb-1">Division Fund</label>
                <select name="division_id" class="form-select form-select-sm">
                    <option value="">All Divisions (Independent Ledgers)</option>
                    <option value="1" <?= ($filters['division_id'] === '1') ? 'selected' : '' ?>>Shop Petty Cash</option>
                    <option value="2" <?= ($filters['division_id'] === '2') ? 'selected' : '' ?>>Town Petty Cash</option>
                    <option value="3" <?= ($filters['division_id'] === '3') ? 'selected' : '' ?>>Caf&eacute; Petty Cash</option>
                </select>
            </div>

            <div class="col-12 col-sm-6 col-md-3">
                <label class="form-label small mb-1">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= e($filters['from_date']) ?>">
            </div>

            <div class="col-12 col-sm-6 col-md-3">
                <label class="form-label small mb-1">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= e($filters['to_date']) ?>">
            </div>

            <div class="col-12 col-sm-6 col-md-3">
                <label class="form-label small mb-1">Transaction Type</label>
                <select name="transaction_type" class="form-select form-select-sm">
                    <option value="">All Transactions</option>
                    <option value="Addition" <?= ($filters['transaction_type'] === 'Addition') ? 'selected' : '' ?>>Replenishments (+ Addition)</option>
                    <option value="Expense" <?= ($filters['transaction_type'] === 'Expense') ? 'selected' : '' ?>>Expenses (- Expense)</option>
                </select>
            </div>

            <div class="col-12 text-end pt-1">
                <button type="submit" class="btn btn-primary btn-sm px-3">
                    <i class="bi bi-search me-1"></i> Apply Filters
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Petty Cash Ledger History Table -->
<div class="card tte-card mb-4">
    <div class="tte-card-header d-flex justify-content-between align-items-center">
        <span class="fw-bold text-dark fs-6">
            <i class="bi bi-journal-text text-primary me-2"></i>
            <?= !empty($filters['division_id']) ? e(get_petty_cash_division_name((int)$filters['division_id'])) . ' Petty Cash Ledger' : 'Petty Cash Ledger (Per-Division Running Balances)' ?>
        </span>
        <span class="badge bg-light text-secondary border">Showing <?= count($ledgerItems) ?> of <?= number_format($totalCount) ?> Records</span>
    </div>

    <div class="card-body p-0">
        <?php if (empty($ledgerItems)): ?>
            <div class="text-center py-5">
                <div class="text-muted mb-2"><i class="bi bi-wallet2 fs-1"></i></div>
                <h6 class="fw-semibold text-secondary">No Ledger Transactions Found</h6>
                <p class="text-muted small mb-3">No petty cash additions or expenses match your filter criteria.</p>
                <?php if ($anyConfigured): ?>
                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addReplenishmentModal">
                        <i class="bi bi-plus-circle me-1"></i> Add Petty Cash
                    </button>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3" style="width: 110px;">Date</th>
                            <th style="width: 120px;">Type</th>
                            <th>Division Fund</th>
                            <th>Description</th>
                            <th class="text-end text-success" style="width: 140px;">Added (+ Rs.)</th>
                            <th class="text-end text-danger" style="width: 140px;">Spent (- Rs.)</th>
                            <th class="text-end pe-3 fw-bold" style="width: 170px;">Division Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ledgerItems as $row): ?>
                            <tr>
                                <td class="ps-3 fw-medium text-dark text-nowrap">
                                    <?= format_date($row['transaction_date']) ?>
                                </td>
                                <td>
                                    <?php if ($row['transaction_type'] === 'Addition'): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">
                                            <i class="bi bi-arrow-up-right me-1"></i>Addition
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle">
                                            <i class="bi bi-arrow-down-left me-1"></i>Expense
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($row['division_name']): ?>
                                        <span class="badge <?= match($row['division_name']) {
                                            'Shop' => 'bg-info-subtle text-info border border-info-subtle',
                                            'Town' => 'bg-primary-subtle text-primary border border-primary-subtle',
                                            'Café' => 'bg-danger-subtle text-danger border border-danger-subtle',
                                            default => 'bg-light text-dark'
                                        } ?>">
                                            <?= e($row['division_name']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-warning-subtle text-warning border">Unassigned Legacy</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-medium text-dark small"><?= e($row['description']) ?></div>
                                    <?php if (!empty($row['category_name'])): ?>
                                        <div class="text-muted" style="font-size: 0.75rem;">
                                            Category: <?= e($row['category_name']) ?>
                                            <?= !empty($row['payee_name']) ? ' &bull; Payee: ' . e($row['payee_name']) : '' ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-success fw-semibold text-nowrap">
                                    <?= ($row['transaction_type'] === 'Addition') ? '+ ' . format_currency($row['amount']) : '&mdash;' ?>
                                </td>
                                <td class="text-end text-danger fw-semibold text-nowrap">
                                    <?= ($row['transaction_type'] === 'Expense') ? '- ' . format_currency($row['amount']) : '&mdash;' ?>
                                </td>
                                <td class="text-end pe-3 fw-bold text-dark text-nowrap">
                                    Rs. <?= format_currency($row['running_balance']) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Server-Side Pagination -->
            <?php if ($totalPages > 1): ?>
                <div class="d-flex justify-content-between align-items-center p-3 border-top bg-light-subtle">
                    <span class="text-muted small">
                        Showing page <strong><?= $page ?></strong> of <strong><?= $totalPages ?></strong>
                    </span>
                    <nav aria-label="Page navigation">
                        <ul class="pagination pagination-sm mb-0">
                            <?php 
                            $queryStr = http_build_query(array_filter($filters, fn($v) => $v !== null && $v !== ''));
                            $prevPage = max(1, $page - 1);
                            $nextPage = min($totalPages, $page + 1);
                            ?>
                            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                                <a class="page-link" href="?page=<?= $prevPage ?><?= $queryStr ? '&' . $queryStr : '' ?>">&laquo; Prev</a>
                            </li>

                            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                <li class="page-item <?= ($i === $page) ? 'active' : '' ?>">
                                    <a class="page-link" href="?page=<?= $i ?><?= $queryStr ? '&' . $queryStr : '' ?>"><?= $i ?></a>
                                </li>
                            <?php endfor; ?>

                            <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
                                <a class="page-link" href="?page=<?= $nextPage ?><?= $queryStr ? '&' . $queryStr : '' ?>">Next &raquo;</a>
                            </li>
                        </ul>
                    </nav>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL: ADD PETTY CASH REPLENISHMENT (REQUIRES DIVISION)                 -->
<!-- ======================================================================= -->
<div class="modal fade" id="addReplenishmentModal" tabindex="-1" aria-labelledby="addReplenishmentModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold" id="addReplenishmentModalLabel">
                    <i class="bi bi-plus-circle text-primary me-2"></i>Add Petty Cash Replenishment
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <form method="POST" action="<?= e(BASE_URL) ?>/petty_cash/index.php" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_replenishment">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label" for="add_division_id">Select Division Fund <span class="text-danger">*</span></label>
                        <select class="form-select" id="add_division_id" name="division_id" required>
                            <option value="">-- Choose Division --</option>
                            <?php foreach ([1, 2, 3] as $dId): $s = $divisionSummaries[$dId]; ?>
                                <option value="<?= $dId ?>" <?= !$s['configured'] ? 'disabled' : '' ?> <?= ((string)$filters['division_id'] === (string)$dId) ? 'selected' : '' ?>>
                                    <?= e($s['division_name']) ?> Petty Cash <?= $s['configured'] ? '(Current: Rs. ' . format_currency($s['current_balance']) . ')' : '(Not Configured)' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="add_date">Replenishment Date <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" id="add_date" name="transaction_date" value="<?= date('Y-m-d') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="add_amount">Amount to Add (Rs.) <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">Rs.</span>
                            <input type="number" step="0.01" min="0.01" class="form-control" id="add_amount" name="amount" placeholder="0.00" required>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label" for="add_desc">Description / Fund Source <span class="text-danger">*</span></label>
                        <textarea class="form-control" id="add_desc" name="description" rows="2" placeholder="e.g. Cash top-up from bank withdrawal" required></textarea>
                    </div>

                    <div class="small text-muted mt-2">
                        <i class="bi bi-info-circle me-1"></i>Additions increase only the selected division's petty cash balance.
                    </div>
                </div>

                <div class="modal-footer border-top bg-light py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-check-circle me-1"></i> Record Replenishment
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL: SET / ADJUST OPENING BALANCE PER DIVISION                        -->
<!-- ======================================================================= -->
<div class="modal fade" id="openingBalanceModal" tabindex="-1" aria-labelledby="openingBalanceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold" id="openingBalanceModalLabel">
                    <i class="bi bi-sliders text-primary me-2"></i>Configure Division Opening Balance
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <form method="POST" action="<?= e(BASE_URL) ?>/petty_cash/index.php" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="set_opening_balance">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label" for="op_division_id">Division Fund <span class="text-danger">*</span></label>
                        <select class="form-select" id="op_division_id" name="division_id" required onchange="syncOpeningFields(this.value)">
                            <option value="1">Shop Petty Cash</option>
                            <option value="2">Town Petty Cash</option>
                            <option value="3">Caf&eacute; Petty Cash</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="op_amount">Opening Balance Amount (Rs.) <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">Rs.</span>
                            <input type="number" step="0.01" min="0.00" class="form-control" id="op_amount" name="opening_balance" placeholder="0.00" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="op_date">Effective Opening Date <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" id="op_date" name="opening_date" value="<?= date('Y-m-d') ?>" required>
                    </div>

                    <div class="mb-2" id="op_reason_group">
                        <label class="form-label" for="op_reason">Reason for Correction / Adjustment <span class="text-muted small">(Preserved in audit log)</span></label>
                        <input type="text" class="form-control" id="op_reason" name="adjustment_reason" placeholder="e.g. Initial setup or cash count audit adjustment">
                    </div>

                    <div class="alert alert-info py-2 small mb-0 mt-3">
                        <i class="bi bi-shield-check me-1"></i>Each division's opening balance is stored independently and logged in the audit trail.
                    </div>
                </div>

                <div class="modal-footer border-top bg-light py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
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
