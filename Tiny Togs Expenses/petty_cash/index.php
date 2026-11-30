<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Stage 6: Dedicated Shared Petty Cash Management Page
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/petty_cash_service.php';

// Route guard
require_login();

$pageTitle = 'Shared Petty Cash';
$activeNav = 'petty_cash';

$db = getDb();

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

    // 1. Setup or Update Opening Balance
    if ($action === 'set_opening_balance') {
        $amount = (float)str_replace(',', '', trim($_POST['opening_balance'] ?? '0'));
        $date   = trim($_POST['opening_date'] ?? '');
        $reason = trim($_POST['adjustment_reason'] ?? '');

        $result = set_shared_opening_balance($amount, $date, $reason);
        if ($result['success']) {
            set_flash('success', $result['message']);
        } else {
            set_flash('danger', $result['message']);
        }
        redirect('petty_cash/index.php');
    }

    // 2. Add Replenishment (Addition)
    elseif ($action === 'add_replenishment') {
        $amount      = (float)str_replace(',', '', trim($_POST['amount'] ?? '0'));
        $date        = trim($_POST['transaction_date'] ?? '');
        $description = trim($_POST['description'] ?? '');

        $result = record_petty_cash_addition($date, $amount, $description);
        if ($result['success']) {
            set_flash('success', $result['message']);
        } else {
            set_flash('danger', $result['message']);
        }
        redirect('petty_cash/index.php');
    }
}

// -------------------------------------------------------------------------
// Load Summary and Ledger History
// -------------------------------------------------------------------------
$summary = get_petty_cash_summary();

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
                <h1 class="h3 fw-bold text-dark mb-1">Shared Petty Cash Fund</h1>
                <p class="text-secondary small mb-0">
                    One unified fund serving <strong>Shop</strong>, <strong>Town</strong>, and <strong>Caf&eacute;</strong> divisions.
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
                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?= e(BASE_URL) ?>/reports/export.php?report=petty_cash&format=xlsx">
                        <i class="bi bi-file-earmark-excel text-success"></i> Excel (.xlsx)
                    </a>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?= e(BASE_URL) ?>/reports/export.php?report=petty_cash&format=pdf">
                        <i class="bi bi-file-earmark-pdf text-danger"></i> PDF (.pdf)
                    </a>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?= e(BASE_URL) ?>/reports/export.php?report=petty_cash&format=csv">
                        <i class="bi bi-file-earmark-spreadsheet text-primary"></i> CSV (.csv)
                    </a>
                </li>
            </ul>
        </div>

        <!-- Add Replenishment Button -->
        <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#addReplenishmentModal" <?= !$summary['configured'] ? 'disabled' : '' ?>>
            <i class="bi bi-plus-circle-fill fs-6"></i>
            <span class="fw-medium">Add Replenishment</span>
        </button>

        <!-- Setup / Adjust Opening Balance Button -->
        <button type="button" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#openingBalanceModal">
            <i class="bi bi-sliders fs-6"></i>
            <span><?= $summary['configured'] ? 'Adjust Opening' : 'Set Opening Balance' ?></span>
        </button>
    </div>
</div>

<?php if (!$summary['configured']): ?>
    <!-- Notice: Opening Balance Not Configured -->
    <div class="alert alert-warning d-flex align-items-center p-3 mb-4 shadow-sm" role="alert">
        <i class="bi bi-exclamation-triangle-fill fs-3 me-3 text-warning"></i>
        <div class="flex-grow-1">
            <h5 class="alert-heading fw-bold mb-1">Shared Petty Cash Opening Balance Not Set</h5>
            <p class="mb-0 small">The shared petty cash fund has not been initialized. Please configure the starting opening balance and opening date to enable petty cash transactions across all divisions.</p>
        </div>
        <button type="button" class="btn btn-warning btn-sm ms-3 text-nowrap fw-semibold" data-bs-toggle="modal" data-bs-target="#openingBalanceModal">
            <i class="bi bi-gear-fill me-1"></i> Setup Opening Balance
        </button>
    </div>
<?php endif; ?>

<!-- 4 Core Metric Cards -->
<div class="row g-3 mb-4">
    <!-- 1. Current Shared Balance -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Current Shared Balance</div>
                    <div class="stat-value <?= $summary['current_balance'] >= 0 ? 'text-success' : 'text-danger' ?>">
                        Rs. <?= format_currency($summary['current_balance']) ?>
                    </div>
                    <div class="stat-subtext">Available for all divisions</div>
                </div>
                <div class="stat-icon bg-success-subtle text-success">
                    <i class="bi bi-cash-stack"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. Opening Balance -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Opening Balance</div>
                    <div class="stat-value text-dark">Rs. <?= format_currency($summary['opening_balance']) ?></div>
                    <div class="stat-subtext">
                        <?= $summary['configured'] ? 'Effective ' . format_date($summary['opening_date']) : 'Not configured' ?>
                    </div>
                </div>
                <div class="stat-icon bg-light text-secondary">
                    <i class="bi bi-bookmark-check"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. Total Additions -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Total Replenishments</div>
                    <div class="stat-value text-primary">+ Rs. <?= format_currency($summary['total_additions']) ?></div>
                    <div class="stat-subtext">Funds added to petty cash</div>
                </div>
                <div class="stat-icon bg-primary-subtle text-primary">
                    <i class="bi bi-arrow-up-circle"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- 4. Total Expenses -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Total Paid Out</div>
                    <div class="stat-value text-danger">- Rs. <?= format_currency($summary['total_expenses']) ?></div>
                    <div class="stat-subtext">All divisions combined</div>
                </div>
                <div class="stat-icon bg-danger-subtle text-danger">
                    <i class="bi bi-arrow-down-circle"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Division Expense Breakdown Bar -->
<div class="card tte-card p-3 mb-4">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
        <div class="d-flex align-items-center gap-2 small">
            <span class="badge bg-light text-dark border"><i class="bi bi-pie-chart me-1"></i>Division Petty Cash Utilization</span>
            <span class="text-muted">Total Paid Out: <strong>Rs. <?= format_currency($summary['total_expenses']) ?></strong></span>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-3 small">
            <div>
                <span class="badge bg-info-subtle text-info border border-info-subtle me-1">Shop</span>
                <strong>Rs. <?= format_currency($summary['shop_expenses']) ?></strong>
            </div>
            <div>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle me-1">Town</span>
                <strong>Rs. <?= format_currency($summary['town_expenses']) ?></strong>
            </div>
            <div>
                <span class="badge bg-danger-subtle text-danger border border-danger-subtle me-1">Caf&eacute;</span>
                <strong>Rs. <?= format_currency($summary['cafe_expenses']) ?></strong>
            </div>
        </div>
    </div>
</div>

<!-- Search & Filter Card -->
<div class="card tte-card mb-4">
    <div class="tte-card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold text-dark small"><i class="bi bi-funnel-fill text-primary me-2"></i>Filter Transaction History</span>
        <?php if (!empty(array_filter($filters))): ?>
            <a href="<?= e(BASE_URL) ?>/petty_cash/index.php" class="btn btn-link text-decoration-none p-0 small text-danger">
                <i class="bi bi-x-circle me-1"></i>Reset Filters
            </a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="GET" action="<?= e(BASE_URL) ?>/petty_cash/index.php" class="row g-3">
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

            <div class="col-12 col-sm-6 col-md-3">
                <label class="form-label small mb-1">Division Attribution</label>
                <select name="division_id" class="form-select form-select-sm">
                    <option value="">All Divisions &amp; Additions</option>
                    <option value="1" <?= ($filters['division_id'] === '1') ? 'selected' : '' ?>>Shop (Division 1)</option>
                    <option value="2" <?= ($filters['division_id'] === '2') ? 'selected' : '' ?>>Town (Division 2)</option>
                    <option value="3" <?= ($filters['division_id'] === '3') ? 'selected' : '' ?>>Caf&eacute; (Division 3)</option>
                    <option value="none" <?= ($filters['division_id'] === 'none') ? 'selected' : '' ?>>Shared Fund (Additions only)</option>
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
        <span class="fw-bold text-dark fs-6"><i class="bi bi-journal-text text-primary me-2"></i>Petty Cash Ledger</span>
        <span class="badge bg-light text-secondary border">Showing <?= count($ledgerItems) ?> of <?= number_format($totalCount) ?> Records</span>
    </div>

    <div class="card-body p-0">
        <?php if (empty($ledgerItems)): ?>
            <div class="text-center py-5">
                <div class="text-muted mb-2"><i class="bi bi-wallet2 fs-1"></i></div>
                <h6 class="fw-semibold text-secondary">No Ledger Transactions Found</h6>
                <p class="text-muted small mb-3">No petty cash additions or expenses match your filter criteria.</p>
                <?php if ($summary['configured']): ?>
                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addReplenishmentModal">
                        <i class="bi bi-plus-circle me-1"></i> Add Fund Replenishment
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
                            <th>Division</th>
                            <th>Description</th>
                            <th class="text-end text-success" style="width: 140px;">Added (+ Rs.)</th>
                            <th class="text-end text-danger" style="width: 140px;">Spent (- Rs.)</th>
                            <th class="text-end pe-3 fw-bold" style="width: 160px;">Running Balance</th>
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
                                            'Café', 'Café' => 'bg-danger-subtle text-danger border border-danger-subtle',
                                            default => 'bg-light text-dark'
                                        } ?>">
                                            <?= e($row['division_name']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-light text-secondary border">Shared Fund</span>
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
                            $queryStr = http_build_query(array_filter($filters));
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
<!-- MODAL: ADD PETTY CASH REPLENISHMENT                                     -->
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
                        <textarea class="form-control" id="add_desc" name="description" rows="2" placeholder="e.g. Bank withdrawal from Commercial Bank current account to top up shared petty cash fund" required></textarea>
                    </div>

                    <div class="small text-muted mt-2">
                        <i class="bi bi-info-circle me-1"></i>This addition will increase the shared fund available to Shop, Town, and Caf&eacute;.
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
<!-- MODAL: SET / ADJUST OPENING BALANCE                                     -->
<!-- ======================================================================= -->
<div class="modal fade" id="openingBalanceModal" tabindex="-1" aria-labelledby="openingBalanceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold" id="openingBalanceModalLabel">
                    <i class="bi bi-sliders text-primary me-2"></i><?= $summary['configured'] ? 'Adjust Opening Balance' : 'Set Initial Opening Balance' ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <form method="POST" action="<?= e(BASE_URL) ?>/petty_cash/index.php" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="set_opening_balance">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label" for="op_amount">Opening Balance Amount (Rs.) <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <span class="input-group-text">Rs.</span>
                            <input type="number" step="0.01" min="0.00" class="form-control" id="op_amount" name="opening_balance" value="<?= $summary['configured'] ? $summary['opening_balance'] : '' ?>" placeholder="0.00" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="op_date">Effective Opening Date <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" id="op_date" name="opening_date" value="<?= $summary['configured'] ? $summary['opening_date'] : date('Y-m-d') ?>" required>
                    </div>

                    <?php if ($summary['configured']): ?>
                        <div class="mb-2">
                            <label class="form-label" for="op_reason">Reason for Correction / Adjustment <span class="text-muted small">(Preserved in audit log)</span></label>
                            <input type="text" class="form-control" id="op_reason" name="adjustment_reason" placeholder="e.g. Opening cash count audit adjustment">
                        </div>
                    <?php endif; ?>

                    <div class="alert alert-info py-2 small mb-0 mt-3">
                        <i class="bi bi-shield-check me-1"></i>Changes to the opening balance are securely logged in the audit trail.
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

<?php require __DIR__ . '/../includes/footer.php'; ?>
