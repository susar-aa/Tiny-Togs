<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Stage 5: Dedicated Café Expense Management (Division 3)
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/expense_service.php';
require_once __DIR__ . '/../includes/category_service.php';

// Route guard
require_login();

$divisionId = 3; // Café
$pageTitle = 'Café Expenses';
$activeNav = 'division_3';

$db = getDb();

// -------------------------------------------------------------------------
// AJAX Request: Get Expense Data for View / Edit Modal & Audit History
// -------------------------------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] === 'get_expense' && !empty($_GET['id'])) {
    header('Content-Type: application/json; charset=UTF-8');
    $expId = (int)$_GET['id'];
    $item = get_cafe_expense_by_id($expId);
    if ($item) {
        $history = get_expense_edit_history($db, $expId);
        echo json_encode(['success' => true, 'expense' => $item, 'history' => $history]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Expense record not found in Café division.']);
    }
    exit;
}

// -------------------------------------------------------------------------
// Form Submissions (Create, Update, Delete)
// -------------------------------------------------------------------------
$formErrors = [];
$oldFormData = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($submittedToken)) {
        set_flash('danger', 'Security token expired or invalid. Please refresh the page and try again.');
        redirect('expenses/cafe.php');
    }

    $action = $_POST['action'] ?? '';

    // 1. CREATE ACTION
    if ($action === 'create') {
        $result = create_cafe_expense($_POST);
        if ($result['success']) {
            set_flash('success', $result['message']);
            redirect('expenses/cafe.php');
        } else {
            set_flash('danger', $result['message']);
            $formErrors = $result['errors'] ?? [];
            $oldFormData = $_POST;
        }
    }

    // 2. UPDATE ACTION
    elseif ($action === 'update') {
        $expenseId = (int)($_POST['expense_id'] ?? 0);
        $result = update_cafe_expense($expenseId, $_POST);
        if ($result['success']) {
            set_flash('success', $result['message']);
            redirect('expenses/cafe.php');
        } else {
            set_flash('danger', $result['message']);
            $formErrors = $result['errors'] ?? [];
            $oldFormData = $_POST;
        }
    }

    // 3. DELETE (SOFT) ACTION
    elseif ($action === 'delete') {
        $expenseId = (int)($_POST['expense_id'] ?? 0);
        $result = soft_delete_cafe_expense($expenseId);
        if ($result['success']) {
            set_flash('success', $result['message']);
        } else {
            set_flash('danger', $result['message']);
        }
        redirect('expenses/cafe.php');
    }
}

// -------------------------------------------------------------------------
// Load Active Categories for Café (Division 3 Only)
// -------------------------------------------------------------------------
$stmtCats = $db->prepare("
    SELECT id, category_name 
    FROM expense_categories 
    WHERE division_id = :div AND is_active = 1 
    ORDER BY category_name ASC
");
$stmtCats->execute([':div' => $divisionId]);
$cafeCategories = $stmtCats->fetchAll();

// -------------------------------------------------------------------------
// Filters & Pagination Handling (Restricted to Café)
// -------------------------------------------------------------------------
$filters = [
    'from_date'      => clean_input($_GET['from_date'] ?? null),
    'to_date'        => clean_input($_GET['to_date'] ?? null),
    'category_id'    => isset($_GET['category_id']) && $_GET['category_id'] !== '' ? (int)$_GET['category_id'] : null,
    'payment_method' => clean_input($_GET['payment_method'] ?? null),
    'search_desc'    => clean_input($_GET['search_desc'] ?? null),
    'search_payee'   => clean_input($_GET['search_payee'] ?? null)
];

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 15;
$offset = ($page - 1) * $limit;

// Fetch Paginated Expenses & Aggregates
$expenseListing = get_cafe_expenses_paginated($filters, $limit, $offset);
$expenses = $expenseListing['items'];
$totalCount = $expenseListing['total_count'];
$filteredTotalAmount = $expenseListing['total_amount'];
$totalPages = ceil($totalCount / $limit);

// Café Top Metrics (Today & Month)
$metrics = get_cafe_summary_metrics();

// Café Petty Cash Balance Status
$pettyCashStatus = get_available_petty_cash_balance($divisionId, null);

$exportQueryStr = '?' . http_build_query(array_merge(['report' => 'cafe'], array_filter($filters)));

require __DIR__ . '/../includes/header.php';
?>

<!-- Café Header Toolbar -->
<div class="row align-items-center justify-content-between g-3 mb-4 pb-2 border-bottom">
    <div class="col-12 col-md-6">
        <div class="d-flex align-items-center gap-3">
            <div class="rounded-3 p-3 bg-danger-subtle text-danger" style="font-size: 1.6rem;">
                <i class="bi bi-cup-hot"></i>
            </div>
            <div>
                <h1 class="h3 fw-bold text-dark mb-1">Caf&eacute; Expense Management</h1>
                <p class="text-secondary small mb-0">
                    Record and manage daily operating expenses exclusively for the <strong>Caf&eacute;</strong> division.
                </p>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-6 text-md-end d-flex justify-content-md-end gap-2">
        <div class="dropdown">
            <button class="btn btn-outline-secondary d-inline-flex align-items-center gap-1 shadow-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-download"></i> Export
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                <li><h6 class="dropdown-header">Export Filtered Records</h6></li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?= e(BASE_URL) ?>/reports/export.php<?= $exportQueryStr ?>&format=xlsx">
                        <i class="bi bi-file-earmark-excel text-success"></i> Excel (.xlsx)
                    </a>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?= e(BASE_URL) ?>/reports/export.php<?= $exportQueryStr ?>&format=pdf">
                        <i class="bi bi-file-earmark-pdf text-danger"></i> PDF (.pdf)
                    </a>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2" href="<?= e(BASE_URL) ?>/reports/export.php<?= $exportQueryStr ?>&format=csv">
                        <i class="bi bi-file-earmark-spreadsheet text-primary"></i> CSV (.csv)
                    </a>
                </li>
            </ul>
        </div>
        <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#addExpenseModal">
            <i class="bi bi-plus-circle-fill fs-6"></i>
            <span class="fw-medium">Record New Expense</span>
        </button>
    </div>
</div>

<!-- Café Summary Cards -->
<div class="row g-3 mb-4">
    <!-- Today's Total -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Caf&eacute; Today</div>
                    <div class="stat-value text-primary">Rs. <?= format_currency($metrics['today_total']) ?></div>
                    <div class="stat-subtext"><?= date('l, d M Y') ?></div>
                </div>
                <div class="stat-icon bg-primary-subtle text-primary">
                    <i class="bi bi-calendar-event"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Monthly Total -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Caf&eacute; This Month</div>
                    <div class="stat-value text-danger">Rs. <?= format_currency($metrics['month_total']) ?></div>
                    <div class="stat-subtext"><?= date('F Y') ?></div>
                </div>
                <div class="stat-icon bg-danger-subtle text-danger">
                    <i class="bi bi-calendar-check"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Filtered Results Total -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Filtered Expenses</div>
                    <div class="stat-value text-dark">Rs. <?= format_currency($filteredTotalAmount) ?></div>
                    <div class="stat-subtext"><?= number_format($totalCount) ?> transaction(s) found</div>
                </div>
                <div class="stat-icon bg-dark-subtle text-dark">
                    <i class="bi bi-receipt"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Available Shared Petty Cash -->
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Caf&eacute; Petty Cash</div>
                    <?php if ($pettyCashStatus['configured']): ?>
                        <div class="stat-value <?= $pettyCashStatus['balance'] > 1000 ? 'text-success' : 'text-warning' ?>">
                            Rs. <?= format_currency($pettyCashStatus['balance']) ?>
                        </div>
                        <div class="stat-subtext">Independent Caf&eacute; fund</div>
                    <?php else: ?>
                        <div class="stat-value fs-6 text-warning">Not Configured</div>
                        <div class="stat-subtext text-warning">Setup required</div>
                    <?php endif; ?>
                </div>
                <div class="stat-icon <?= $pettyCashStatus['configured'] ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' ?>">
                    <i class="bi bi-cash-stack"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Search & Filter Card -->
<div class="card tte-card mb-4">
    <div class="tte-card-header d-flex justify-content-between align-items-center">
        <span class="fw-semibold text-dark small"><i class="bi bi-funnel-fill text-primary me-2"></i>Filter Caf&eacute; Expenses</span>
        <?php if (!empty(array_filter($filters))): ?>
            <a href="<?= e(BASE_URL) ?>/expenses/cafe.php" class="btn btn-link text-decoration-none p-0 small text-danger">
                <i class="bi bi-x-circle me-1"></i>Reset Filters
            </a>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <form method="GET" action="<?= e(BASE_URL) ?>/expenses/cafe.php" class="row g-3">
            <div class="col-12 col-sm-6 col-md-3 col-xl-2">
                <label class="form-label small mb-1">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= e($filters['from_date']) ?>">
            </div>

            <div class="col-12 col-sm-6 col-md-3 col-xl-2">
                <label class="form-label small mb-1">To Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= e($filters['to_date']) ?>">
            </div>

            <div class="col-12 col-sm-6 col-md-3 col-xl-2">
                <label class="form-label small mb-1">Category</label>
                <select name="category_id" class="form-select form-select-sm">
                    <option value="">All Caf&eacute; Categories</option>
                    <?php foreach ($cafeCategories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>" <?= ((int)$filters['category_id'] === (int)$cat['id']) ? 'selected' : '' ?>>
                            <?= e($cat['category_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12 col-sm-6 col-md-3 col-xl-2">
                <label class="form-label small mb-1">Payment Method</label>
                <select name="payment_method" class="form-select form-select-sm">
                    <option value="">All Methods</option>
                    <option value="Cash" <?= ($filters['payment_method'] === 'Cash') ? 'selected' : '' ?>>Cash</option>
                    <option value="Bank Transfer" <?= ($filters['payment_method'] === 'Bank Transfer') ? 'selected' : '' ?>>Bank Transfer</option>
                    <option value="Cheque" <?= ($filters['payment_method'] === 'Cheque') ? 'selected' : '' ?>>Cheque</option>
                    <option value="Petty Cash" <?= ($filters['payment_method'] === 'Petty Cash') ? 'selected' : '' ?>>Petty Cash</option>
                </select>
            </div>

            <div class="col-12 col-sm-6 col-md-4 col-xl-2">
                <label class="form-label small mb-1">Description</label>
                <input type="text" name="search_desc" class="form-control form-control-sm" placeholder="Search description..." value="<?= e($filters['search_desc']) ?>">
            </div>

            <div class="col-12 col-sm-6 col-md-4 col-xl-2">
                <label class="form-label small mb-1">Supplier / Payee</label>
                <input type="text" name="search_payee" class="form-control form-control-sm" placeholder="Search payee..." value="<?= e($filters['search_payee']) ?>">
            </div>

            <div class="col-12 text-end pt-1">
                <button type="submit" class="btn btn-primary btn-sm px-3">
                    <i class="bi bi-search me-1"></i> Apply Filters
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Café Expenses Table Card -->
<div class="card tte-card mb-4">
    <div class="tte-card-header d-flex justify-content-between align-items-center">
        <span class="fw-bold text-dark fs-6"><i class="bi bi-list-check text-primary me-2"></i>Caf&eacute; Expense Records</span>
        <span class="badge bg-light text-secondary border">Showing <?= count($expenses) ?> of <?= number_format($totalCount) ?> Records</span>
    </div>

    <div class="card-body p-0">
        <?php if (empty($expenses)): ?>
            <div class="text-center py-5">
                <div class="text-muted mb-2"><i class="bi bi-receipt-cutoff fs-1"></i></div>
                <h6 class="fw-semibold text-secondary">No Caf&eacute; Expenses Found</h6>
                <p class="text-muted small mb-3">No expense records match the specified filters or no Caf&eacute; expenses have been recorded yet.</p>
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addExpenseModal">
                    <i class="bi bi-plus-circle me-1"></i> Add First Expense
                </button>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3" style="width: 110px;">Date</th>
                            <th>Category</th>
                            <th>Description</th>
                            <th>Payee / Supplier</th>
                            <th>Method</th>
                            <th class="text-end">Amount</th>
                            <th class="text-end pe-3" style="width: 140px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($expenses as $row): ?>
                            <tr>
                                <td class="ps-3 fw-medium text-dark text-nowrap">
                                    <?= format_date($row['expense_date']) ?>
                                </td>
                                <td>
                                    <span class="fw-semibold text-dark"><?= e($row['category_name']) ?></span>
                                    <?php if (!empty($row['subcategory_name'])): ?>
                                        <span class="text-muted small d-block"><?= e($row['subcategory_name']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="text-secondary small d-inline-block text-truncate" style="max-width: 280px;" title="<?= e($row['description']) ?>">
                                        <?= e($row['description']) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($row['payee_name'])): ?>
                                        <span class="text-dark small"><i class="bi bi-person me-1 text-muted"></i><?= e($row['payee_name']) ?></span>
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
                                        <span class="d-block text-muted" style="font-size: 0.72rem;">#<?= e($row['cheque_number']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-bold text-dark text-nowrap">
                                    Rs. <?= format_currency($row['amount']) ?>
                                </td>
                                <td class="text-end pe-3 text-nowrap">
                                    <div class="btn-group btn-group-sm">
                                        <!-- View Button -->
                                        <button type="button" class="btn btn-outline-secondary btn-sm" onclick="viewExpense(<?= (int)$row['id'] ?>)" title="View Details">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                        <!-- Edit Button -->
                                        <button type="button" class="btn btn-outline-primary btn-sm" onclick="editExpense(<?= (int)$row['id'] ?>)" title="Edit Expense">
                                            <i class="bi bi-pencil-square"></i>
                                        </button>
                                        <!-- Delete Button -->
                                        <button type="button" class="btn btn-outline-danger btn-sm" onclick="confirmDeleteExpense(<?= (int)$row['id'] ?>, '<?= e(addslashes($row['description'])) ?>', '<?= format_currency($row['amount']) ?>')" title="Remove Expense">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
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
<!-- MODAL: ADD CAFÉ EXPENSE                                                 -->
<!-- ======================================================================= -->
<div class="modal fade" id="addExpenseModal" tabindex="-1" aria-labelledby="addExpenseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold" id="addExpenseModalLabel">
                    <i class="bi bi-plus-circle text-primary me-2"></i>Record Caf&eacute; Expense
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <form method="POST" action="<?= e(BASE_URL) ?>/expenses/cafe.php" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create">

                <div class="modal-body p-4">
                    <div class="row g-3">
                        <!-- Expense Date -->
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="add_expense_date">Expense Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="add_expense_date" name="expense_date" value="<?= date('Y-m-d') ?>" required>
                        </div>

                        <!-- Category (Café active categories only) -->
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="add_category_id">Category <span class="text-danger">*</span></label>
                            <select class="form-select" id="add_category_id" name="category_id" required onchange="handleCategoryChange(this.value, 'add')">
                                <option value="" disabled selected>-- Select Caf&eacute; Category --</option>
                                <?php foreach ($cafeCategories as $cat): ?>
                                    <option value="<?= (int)$cat['id'] ?>"><?= e($cat['category_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Subcategory (Optional) -->
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="add_subcategory_id">Subcategory <span class="text-muted small">(Optional)</span></label>
                            <select class="form-select" id="add_subcategory_id" name="subcategory_id">
                                <option value="">-- None / Optional --</option>
                            </select>
                        </div>

                        <!-- Description -->
                        <div class="col-12">
                            <label class="form-label" for="add_description">Description <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="add_description" name="description" rows="2" placeholder="e.g. Fresh milk 20L delivery, premium Arabica coffee beans, etc." required></textarea>
                        </div>

                        <!-- Amount -->
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="add_amount">Amount (Rs.) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">Rs.</span>
                                <input type="number" step="0.01" min="0.01" class="form-control" id="add_amount" name="amount" placeholder="0.00" required>
                            </div>
                        </div>

                        <!-- Payment Method -->
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="add_payment_method">Payment Method <span class="text-danger">*</span></label>
                            <select class="form-select" id="add_payment_method" name="payment_method" required onchange="toggleChequeFields(this.value, 'add')">
                                <option value="Cash" selected>Cash</option>
                                <option value="Bank Transfer">Bank Transfer</option>
                                <option value="Cheque">Cheque</option>
                                <option value="Petty Cash">Petty Cash</option>
                            </select>
                            
                            <!-- Live Petty Cash helper hint -->
                            <div id="add_petty_cash_hint" class="small mt-1 text-muted" style="display: none;">
                                <i class="bi bi-info-circle me-1"></i>Available Caf&eacute; Petty Cash: 
                                <strong class="<?= $pettyCashStatus['balance'] > 0 ? 'text-success' : 'text-danger' ?>">
                                    Rs. <?= format_currency($pettyCashStatus['balance']) ?>
                                </strong>
                            </div>
                        </div>

                        <!-- Payee Name -->
                        <div class="col-12">
                            <label class="form-label" for="add_payee_name">Supplier / Payee Name <span class="text-muted small">(Optional)</span></label>
                            <input type="text" class="form-control" id="add_payee_name" name="payee_name" placeholder="e.g. Kotmale Dairy, Colombo Roasters Ltd">
                        </div>

                        <!-- Cheque Details Container (Dynamically toggled) -->
                        <div class="col-12" id="add_cheque_container" style="display: none;">
                            <div class="p-3 bg-light rounded-3 border">
                                <h6 class="fw-bold text-dark mb-2 small"><i class="bi bi-credit-card-2-front me-1 text-primary"></i>Cheque Details</h6>
                                <div class="row g-2">
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small" for="add_cheque_number">Cheque Number <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control form-control-sm" id="add_cheque_number" name="cheque_number" placeholder="e.g. CHQ-331902">
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small" for="add_cheque_bank_name">Bank Name <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control form-control-sm" id="add_cheque_bank_name" name="cheque_bank_name" placeholder="e.g. Hatton National Bank">
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small" for="add_cheque_date">Cheque Date <span class="text-danger">*</span></label>
                                        <input type="date" class="form-control form-control-sm" id="add_cheque_date" name="cheque_date">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-check-circle me-1"></i> Save Expense
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL: EDIT CAFÉ EXPENSE                                                -->
<!-- ======================================================================= -->
<div class="modal fade" id="editExpenseModal" tabindex="-1" aria-labelledby="editExpenseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold" id="editExpenseModalLabel">
                    <i class="bi bi-pencil-square text-primary me-2"></i>Edit Caf&eacute; Expense
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <form method="POST" action="<?= e(BASE_URL) ?>/expenses/cafe.php" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="expense_id" id="edit_expense_id">

                <div class="modal-body p-4">
                    <div class="row g-3">
                        <!-- Expense Date -->
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="edit_expense_date">Expense Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="edit_expense_date" name="expense_date" required>
                        </div>

                        <!-- Category -->
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="edit_category_id">Category <span class="text-danger">*</span></label>
                            <select class="form-select" id="edit_category_id" name="category_id" required onchange="handleCategoryChange(this.value, 'edit')">
                                <option value="" disabled>-- Select Caf&eacute; Category --</option>
                                <?php foreach ($cafeCategories as $cat): ?>
                                    <option value="<?= (int)$cat['id'] ?>"><?= e($cat['category_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Subcategory (Optional) -->
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="edit_subcategory_id">Subcategory <span class="text-muted small">(Optional)</span></label>
                            <select class="form-select" id="edit_subcategory_id" name="subcategory_id">
                                <option value="">-- None / Optional --</option>
                            </select>
                        </div>

                        <!-- Description -->
                        <div class="col-12">
                            <label class="form-label" for="edit_description">Description <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="edit_description" name="description" rows="2" required></textarea>
                        </div>

                        <!-- Amount -->
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="edit_amount">Amount (Rs.) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text">Rs.</span>
                                <input type="number" step="0.01" min="0.01" class="form-control" id="edit_amount" name="amount" required>
                            </div>
                        </div>

                        <!-- Payment Method -->
                        <div class="col-12 col-md-6">
                            <label class="form-label" for="edit_payment_method">Payment Method <span class="text-danger">*</span></label>
                            <select class="form-select" id="edit_payment_method" name="payment_method" required onchange="toggleChequeFields(this.value, 'edit')">
                                <option value="Cash">Cash</option>
                                <option value="Bank Transfer">Bank Transfer</option>
                                <option value="Cheque">Cheque</option>
                                <option value="Petty Cash">Petty Cash</option>
                            </select>

                            <div id="edit_petty_cash_hint" class="small mt-1 text-muted" style="display: none;">
                                <i class="bi bi-info-circle me-1"></i>Caf&eacute; Petty Cash Balance: 
                                <strong class="text-success">Rs. <?= format_currency($pettyCashStatus['balance']) ?></strong>
                            </div>
                        </div>

                        <!-- Payee Name -->
                        <div class="col-12">
                            <label class="form-label" for="edit_payee_name">Supplier / Payee Name <span class="text-muted small">(Optional)</span></label>
                            <input type="text" class="form-control" id="edit_payee_name" name="payee_name">
                        </div>

                        <!-- Cheque Details Container -->
                        <div class="col-12" id="edit_cheque_container" style="display: none;">
                            <div class="p-3 bg-light rounded-3 border">
                                <h6 class="fw-bold text-dark mb-2 small"><i class="bi bi-credit-card-2-front me-1 text-primary"></i>Cheque Details</h6>
                                <div class="row g-2">
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small" for="edit_cheque_number">Cheque Number <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control form-control-sm" id="edit_cheque_number" name="cheque_number">
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small" for="edit_cheque_bank_name">Bank Name <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control form-control-sm" id="edit_cheque_bank_name" name="cheque_bank_name">
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label class="form-label small" for="edit_cheque_date">Cheque Date <span class="text-danger">*</span></label>
                                        <input type="date" class="form-control form-control-sm" id="edit_cheque_date" name="cheque_date">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-check-circle me-1"></i> Update Expense
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL: VIEW EXPENSE DETAILS                                             -->
<!-- ======================================================================= -->
<div class="modal fade" id="viewExpenseModal" tabindex="-1" aria-labelledby="viewExpenseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold" id="viewExpenseModalLabel">
                    <i class="bi bi-info-circle text-primary me-2"></i>Caf&eacute; Expense Details
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4" id="viewExpenseBody">
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status"></div>
                </div>
            </div>
            <div class="modal-footer border-top bg-light py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL: CONFIRM SOFT DELETE                                              -->
<!-- ======================================================================= -->
<div class="modal fade" id="deleteExpenseModal" tabindex="-1" aria-labelledby="deleteExpenseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold text-danger" id="deleteExpenseModalLabel">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>Remove Caf&eacute; Expense
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form method="POST" action="<?= e(BASE_URL) ?>/expenses/cafe.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="expense_id" id="delete_expense_id">

                <div class="modal-body p-4">
                    <p class="mb-2">Are you sure you want to remove this Caf&eacute; expense record?</p>
                    <div class="p-3 bg-light rounded-3 border mb-3 small">
                        <div><strong>Description:</strong> <span id="delete_desc"></span></div>
                        <div><strong>Amount:</strong> Rs. <span id="delete_amount"></span></div>
                    </div>
                    <div class="alert alert-info py-2 small mb-0">
                        <i class="bi bi-shield-check me-1"></i>This action is an audit-friendly soft delete. If paid by Petty Cash, the fund deduction will be automatically restored.
                    </div>
                </div>

                <div class="modal-footer border-top bg-light py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm px-3">
                        <i class="bi bi-trash me-1"></i> Yes, Remove Record
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const divisionCategoriesTree = <?= json_encode(get_division_categories_tree($divisionId)) ?>;

function handleCategoryChange(catId, prefix, selectedSubId = null) {
    const subSelect = document.getElementById(prefix + '_subcategory_id');
    if (!subSelect) return;

    subSelect.innerHTML = '<option value="">-- None / Optional --</option>';

    const categoryObj = divisionCategoriesTree.find(c => c.id == catId);
    if (categoryObj && categoryObj.subcategories && categoryObj.subcategories.length > 0) {
        categoryObj.subcategories.forEach(sub => {
            const opt = document.createElement('option');
            opt.value = sub.id;
            opt.textContent = sub.name;
            if (selectedSubId && selectedSubId == sub.id) {
                opt.selected = true;
            }
            subSelect.appendChild(opt);
        });
        subSelect.disabled = false;
    } else {
        subSelect.disabled = false;
    }
}

// Dynamic Cheque Fields Toggle
function toggleChequeFields(method, prefix) {
    const container = document.getElementById(prefix + '_cheque_container');
    const chqNo = document.getElementById(prefix + '_cheque_number');
    const chqBank = document.getElementById(prefix + '_cheque_bank_name');
    const chqDate = document.getElementById(prefix + '_cheque_date');
    const pcHint = document.getElementById(prefix + '_petty_cash_hint');

    if (method === 'Cheque') {
        container.style.display = 'block';
        chqNo.required = true;
        chqBank.required = true;
        chqDate.required = true;
    } else {
        container.style.display = 'none';
        chqNo.required = false;
        chqBank.required = false;
        chqDate.required = false;
    }

    if (pcHint) {
        pcHint.style.display = (method === 'Petty Cash') ? 'block' : 'none';
    }
}

// Open View Expense Modal
function viewExpense(id) {
    const modal = new bootstrap.Modal(document.getElementById('viewExpenseModal'));
    const body = document.getElementById('viewExpenseBody');
    body.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary" role="status"></div></div>';
    modal.show();

    fetch('<?= e(BASE_URL) ?>/expenses/cafe.php?action=get_expense&id=' + id)
        .then(response => response.json())
        .then(data => {
            if (data.success && data.expense) {
                const e = data.expense;
                let chequeHtml = '';
                if (e.payment_method === 'Cheque') {
                    chequeHtml = `
                        <div class="mt-3 p-3 bg-light rounded-3 border">
                            <h6 class="fw-bold small text-muted mb-2">Cheque Information</h6>
                            <div class="row g-2 small">
                                <div class="col-6"><strong>Number:</strong> ${e.cheque_number || '-'}</div>
                                <div class="col-6"><strong>Bank:</strong> ${e.cheque_bank_name || '-'}</div>
                                <div class="col-12"><strong>Cheque Date:</strong> ${e.cheque_date || '-'}</div>
                            </div>
                        </div>
                    `;
                }

                let historyHtml = '';
                if (data.history && data.history.length > 0) {
                    historyHtml = `
                        <div class="mt-3 pt-3 border-top">
                            <h6 class="fw-bold small text-dark mb-2">
                                <i class="bi bi-clock-history text-primary me-1"></i> Audit & Edit History (${data.history.length})
                            </h6>
                            <div class="timeline small" style="max-height: 180px; overflow-y: auto;">
                    `;
                    data.history.forEach(h => {
                        let badgeClass = h.action === 'CREATE' ? 'bg-success' : (h.action === 'UPDATE' ? 'bg-primary' : 'bg-danger');
                        historyHtml += `
                            <div class="p-2 mb-2 bg-light rounded border">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="badge ${badgeClass}" style="font-size: 0.7rem;">${h.action}</span>
                                    <span class="text-muted" style="font-size: 0.72rem;">${h.created_at}</span>
                                </div>
                                <div class="fw-medium text-dark small">${h.summary || 'Record modified'}</div>
                                <div class="text-muted" style="font-size: 0.7rem;">By: ${h.admin_name}</div>
                            </div>
                        `;
                    });
                    historyHtml += '</div></div>';
                }

                body.innerHTML = `
                    <div class="d-flex justify-content-between align-items-start mb-3 pb-2 border-bottom">
                        <div>
                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle mb-1">Division 3 &bull; Caf&eacute;</span>
                            <h5 class="fw-bold mb-0 text-dark">${e.category_name}</h5>
                        </div>
                        <div class="text-end">
                            <span class="fs-5 fw-bold text-dark">Rs. ${Number(e.amount).toLocaleString(undefined, {minimumFractionDigits: 2})}</span>
                            <span class="badge bg-light text-dark border d-block mt-1">${e.payment_method}</span>
                        </div>
                    </div>
                    <div class="small">
                        <div class="mb-2"><strong>Expense Date:</strong> ${e.expense_date}</div>
                        <div class="mb-2"><strong>Description:</strong> <span class="text-secondary">${e.description}</span></div>
                        <div class="mb-2"><strong>Supplier / Payee:</strong> ${e.payee_name ? e.payee_name : '<span class="text-muted">Not specified</span>'}</div>
                        <div class="mb-1 text-muted" style="font-size: 0.75rem;">Created: ${e.created_at}</div>
                        ${e.updated_at ? `<div class="text-muted" style="font-size: 0.75rem;">Last Modified: ${e.updated_at}</div>` : ''}
                    </div>
                    ${chequeHtml}
                    ${historyHtml}
                `;
            } else {
                body.innerHTML = '<div class="alert alert-danger py-2 small">' + (data.message || 'Error loading expense details') + '</div>';
            }
        })
        .catch(err => {
            body.innerHTML = '<div class="alert alert-danger py-2 small">Failed to retrieve record.</div>';
        });
}

// Open Edit Expense Modal
function editExpense(id) {
    fetch('<?= e(BASE_URL) ?>/expenses/cafe.php?action=get_expense&id=' + id)
        .then(response => response.json())
        .then(data => {
            if (data.success && data.expense) {
                const exp = data.expense;
                document.getElementById('edit_expense_id').value = exp.id;
                document.getElementById('edit_expense_date').value = exp.expense_date;
                document.getElementById('edit_category_id').value = exp.category_id;
                handleCategoryChange(exp.category_id, 'edit', exp.subcategory_id);
                document.getElementById('edit_description').value = exp.description;
                document.getElementById('edit_amount').value = exp.amount;
                document.getElementById('edit_payment_method').value = exp.payment_method;
                document.getElementById('edit_payee_name').value = exp.payee_name || '';

                if (exp.payment_method === 'Cheque') {
                    document.getElementById('edit_cheque_number').value = exp.cheque_number || '';
                    document.getElementById('edit_cheque_bank_name').value = exp.cheque_bank_name || '';
                    document.getElementById('edit_cheque_date').value = exp.cheque_date || '';
                } else {
                    document.getElementById('edit_cheque_number').value = '';
                    document.getElementById('edit_cheque_bank_name').value = '';
                    document.getElementById('edit_cheque_date').value = '';
                }

                toggleChequeFields(exp.payment_method, 'edit');

                const modal = new bootstrap.Modal(document.getElementById('editExpenseModal'));
                modal.show();
            } else {
                alert(data.message || 'Error loading record for edit.');
            }
        })
        .catch(err => {
            alert('Failed to connect to server.');
        });
}

// Open Delete Confirmation Modal
function confirmDeleteExpense(id, description, amount) {
    document.getElementById('delete_expense_id').value = id;
    document.getElementById('delete_desc').textContent = description;
    document.getElementById('delete_amount').textContent = amount;
    const modal = new bootstrap.Modal(document.getElementById('deleteExpenseModal'));
    modal.show();
}
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
