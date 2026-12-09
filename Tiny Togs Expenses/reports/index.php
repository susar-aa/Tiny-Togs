<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Stage 8: Reports, Search, Filters and Pagination Module
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reports_service.php';

// Strict Admin Authentication Check
require_login();

$pdo = getDb();
$pageTitle = 'Financial Reports & Analytics';

// -------------------------------------------------------------
// 1. Process Request Parameters & Filters
// -------------------------------------------------------------
$reportType = clean_input($_GET['report'] ?? 'combined');
$validReports = ['combined', 'shop', 'town', 'cafe', 'category', 'payment_method', 'payee', 'petty_cash'];
if (!in_array($reportType, $validReports, true)) {
    $reportType = 'combined';
}

$period = clean_input($_GET['period'] ?? 'this_month');
$customStart = clean_input($_GET['custom_start'] ?? '');
$customEnd = clean_input($_GET['custom_end'] ?? '');

$dateRange = reports_resolve_date_range($period, $customStart, $customEnd);
$startDate = $dateRange['start_date'];
$endDate = $dateRange['end_date'];

// Division Filter synchronization
$divisionId = isset($_GET['division_id']) ? (int)$_GET['division_id'] : 0;
if ($reportType === 'shop') {
    $divisionId = 1;
} elseif ($reportType === 'town') {
    $divisionId = 2;
} elseif ($reportType === 'cafe') {
    $divisionId = 3;
} elseif ($reportType === 'combined') {
    $divisionId = 0;
}

$categoryId = isset($_GET['category_id']) ? (int)$_GET['category_id'] : 0;
$paymentMethod = clean_input($_GET['payment_method'] ?? '');
$search = clean_input($_GET['search'] ?? '');
$sortBy = clean_input($_GET['sort_by'] ?? 'expense_date');
$sortDir = strtoupper(clean_input($_GET['sort_dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

// Load divisions and categories for filter dropdowns
$divisions = reports_get_divisions($pdo);
$categoriesStmt = $pdo->prepare("SELECT id, division_id, category_name FROM expense_categories WHERE is_active = 1 ORDER BY category_name ASC");
$categoriesStmt->execute();
$allCategories = $categoriesStmt->fetchAll();

// -------------------------------------------------------------
// 2. CSV Export Handler
// -------------------------------------------------------------
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $exportFilename = 'TinyTogs_' . ucfirst($reportType) . '_Report_' . $startDate . '_to_' . $endDate . '.csv';
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $exportFilename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    // Output UTF-8 BOM for MS Excel compatibility
    echo "\xEF\xBB\xBF";
    $output = fopen('php://output', 'w');

    if ($reportType === 'petty_cash') {
        // Petty Cash CSV
        $pcReport = reports_get_petty_cash_report($pdo, $startDate, $endDate, $divisionId ?: null);
        $pcTitle = !empty($pcReport['is_overview'])
            ? 'Tiny Togs - Petty Cash Overview (Independent Funds)'
            : 'Tiny Togs - ' . $pcReport['division_name'] . ' Petty Cash Report';
        fputcsv($output, [$pcTitle]);
        fputcsv($output, ['Period:', $startDate . ' to ' . $endDate]);
        fputcsv($output, []);
        fputcsv($output, ['ID', 'Date', 'Type', 'Division', 'Description', 'Amount (LKR)', 'Division Running Balance (LKR)']);

        foreach ($pcReport['ledger'] as $t) {
            fputcsv($output, [
                $t['id'],
                $t['transaction_date'],
                $t['transaction_type'],
                $t['division_name'] ?? 'Unassigned',
                $t['description'],
                number_format($t['amount'], 2, '.', ''),
                number_format($t['running_balance'] ?? 0, 2, '.', '')
            ]);
        }
    } else {
        // Expenses Register CSV
        fputcsv($output, ['Tiny Togs - Expense Report (' . ucfirst($reportType) . ')']);
        fputcsv($output, ['Period:', $startDate . ' to ' . $endDate]);
        fputcsv($output, []);
        fputcsv($output, ['ID', 'Date', 'Division', 'Category', 'Subcategory', 'Description', 'Amount (LKR)', 'Payment Method', 'Payee', 'Cheque No', 'Cheque Bank', 'Cheque Date']);

        $filterParams = [
            'start_date'     => $startDate,
            'end_date'       => $endDate,
            'division_id'    => $divisionId,
            'category_id'    => $categoryId,
            'payment_method' => $paymentMethod,
            'search'         => $search
        ];
        // Fetch up to 5000 rows for CSV
        $exportData = reports_get_expenses_register($pdo, $filterParams, 1, 5000, $sortBy, $sortDir);
        foreach ($exportData['items'] as $item) {
            fputcsv($output, [
                $item['id'],
                $item['expense_date'],
                $item['division_name'],
                $item['category_name'],
                $item['subcategory_name'] ?? '—',
                $item['description'],
                number_format($item['amount'], 2, '.', ''),
                $item['payment_method'],
                $item['payee_name'] ?? '—',
                $item['cheque_number'] ?? '—',
                $item['cheque_bank_name'] ?? '—',
                $item['cheque_date'] ?? '—'
            ]);
        }
    }

    fclose($output);
    exit;
}

// -------------------------------------------------------------
// 3. Load Data Based on Active Report Type
// -------------------------------------------------------------
$combinedSummary = null;
$divisionSummary = null;
$categoryBreakdown = [];
$paymentBreakdown = [];
$payeeBreakdown = [];
$pettyCashReport = null;
$timeline = [];

if ($reportType === 'combined') {
    $combinedSummary = reports_get_combined_summary($pdo, $startDate, $endDate);
    $categoryBreakdown = reports_get_category_breakdown($pdo, null, $startDate, $endDate);
    $paymentBreakdown = reports_get_payment_method_breakdown($pdo, null, $startDate, $endDate);
    $timeline = reports_get_daily_timeline($pdo, null, $startDate, $endDate);
} elseif (in_array($reportType, ['shop', 'town', 'cafe'], true)) {
    $divisionSummary = reports_get_division_summary($pdo, $divisionId, $startDate, $endDate);
    $categoryBreakdown = reports_get_category_breakdown($pdo, $divisionId, $startDate, $endDate);
    $paymentBreakdown = reports_get_payment_method_breakdown($pdo, $divisionId, $startDate, $endDate);
    $payeeBreakdown = reports_get_payee_breakdown($pdo, $divisionId, $startDate, $endDate, 10);
    $timeline = reports_get_daily_timeline($pdo, $divisionId, $startDate, $endDate);
} elseif ($reportType === 'category') {
    $categoryBreakdown = reports_get_category_breakdown($pdo, $divisionId ?: null, $startDate, $endDate);
} elseif ($reportType === 'payment_method') {
    $paymentBreakdown = reports_get_payment_method_breakdown($pdo, $divisionId ?: null, $startDate, $endDate);
} elseif ($reportType === 'payee') {
    $payeeBreakdown = reports_get_payee_breakdown($pdo, $divisionId ?: null, $startDate, $endDate, 50);
} elseif ($reportType === 'petty_cash') {
    $pettyCashReport = reports_get_petty_cash_report($pdo, $startDate, $endDate, $divisionId ?: null);
}

// -------------------------------------------------------------
// 4. Fetch Paginated Register for Expense-Based Reports
// -------------------------------------------------------------
$expensesRegister = null;
if ($reportType !== 'petty_cash') {
    $registerFilters = [
        'start_date'     => $startDate,
        'end_date'       => $endDate,
        'division_id'    => $divisionId,
        'category_id'    => $categoryId,
        'payment_method' => $paymentMethod,
        'search'         => $search
    ];
    $expensesRegister = reports_get_expenses_register($pdo, $registerFilters, $page, $perPage, $sortBy, $sortDir);
}

// Helper to build URL preserving existing GET parameters
if (!function_exists('report_url')) {
    function report_url(array $overrides = []): string {
        $params = array_merge($_GET, $overrides);
        return '?' . http_build_query($params);
    }
}

// Helper to build export link for Excel/PDF/CSV
if (!function_exists('export_link')) {
    function export_link(string $format): string {
        $params = $_GET;
        $params['format'] = $format;
        return 'export.php?' . http_build_query($params);
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row align-items-center mb-4">
    <div class="col-md-7">
        <h2 class="h3 fw-bold mb-1 text-dark">
            <i class="bi bi-file-earmark-bar-graph text-primary me-2"></i>Financial Reports & Analytics
        </h2>
        <p class="text-muted small mb-0">
            Comprehensive business analytics, divisional breakdowns, and expense auditing.
        </p>
    </div>
    <div class="col-md-5 text-md-end mt-3 mt-md-0 d-flex gap-2 justify-content-md-end">
        <div class="dropdown">
            <button class="btn btn-outline-primary btn-sm dropdown-toggle d-inline-flex align-items-center gap-1 shadow-sm" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-download"></i> Export Data
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                <li><h6 class="dropdown-header">Choose Export Format</h6></li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="<?= export_link('xlsx') ?>">
                        <i class="bi bi-file-earmark-excel text-success fs-5"></i>
                        <div>
                            <div class="fw-semibold">Excel Spreadsheet (.xlsx)</div>
                            <small class="text-muted">Formatted workbook with formulas & totals</small>
                        </div>
                    </a>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="<?= export_link('pdf') ?>">
                        <i class="bi bi-file-earmark-pdf text-danger fs-5"></i>
                        <div>
                            <div class="fw-semibold">PDF Document (.pdf)</div>
                            <small class="text-muted">Printable multi-page formatted statement</small>
                        </div>
                    </a>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <a class="dropdown-item d-flex align-items-center gap-2 py-2" href="<?= export_link('csv') ?>">
                        <i class="bi bi-file-earmark-spreadsheet text-primary fs-5"></i>
                        <div>
                            <div class="fw-semibold">CSV Spreadsheet (.csv)</div>
                            <small class="text-muted">Universal UTF-8 data export</small>
                        </div>
                    </a>
                </li>
            </ul>
        </div>
        <button onclick="window.print()" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1 shadow-sm">
            <i class="bi bi-printer"></i> Print Report
        </button>
    </div>
</div>

<!-- Report Navigation Tabs -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-2">
        <ul class="nav nav-pills nav-fill flex-column flex-sm-row gap-1">
            <li class="nav-item">
                <a class="nav-link text-truncate <?= ($reportType === 'combined') ? 'active fw-semibold' : 'text-dark' ?>" 
                   href="<?= report_url(['report' => 'combined', 'division_id' => 0, 'page' => 1]) ?>">
                    <i class="bi bi-grid-1x2-fill me-1"></i> Combined Summary
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-truncate <?= ($reportType === 'shop') ? 'active fw-semibold' : 'text-dark' ?>" 
                   href="<?= report_url(['report' => 'shop', 'division_id' => 1, 'page' => 1]) ?>">
                    <i class="bi bi-shop me-1 text-primary"></i> Shop Report
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-truncate <?= ($reportType === 'town') ? 'active fw-semibold' : 'text-dark' ?>" 
                   href="<?= report_url(['report' => 'town', 'division_id' => 2, 'page' => 1]) ?>">
                    <i class="bi bi-building me-1 text-info"></i> Town Report
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-truncate <?= ($reportType === 'cafe') ? 'active fw-semibold' : 'text-dark' ?>" 
                   href="<?= report_url(['report' => 'cafe', 'division_id' => 3, 'page' => 1]) ?>">
                    <i class="bi bi-cup-hot me-1 text-warning"></i> Caf&eacute; Report
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-truncate <?= ($reportType === 'category') ? 'active fw-semibold' : 'text-dark' ?>" 
                   href="<?= report_url(['report' => 'category', 'page' => 1]) ?>">
                    <i class="bi bi-tags me-1"></i> Category-wise
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-truncate <?= ($reportType === 'payment_method') ? 'active fw-semibold' : 'text-dark' ?>" 
                   href="<?= report_url(['report' => 'payment_method', 'page' => 1]) ?>">
                    <i class="bi bi-credit-card-2-front me-1"></i> Payment Methods
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-truncate <?= ($reportType === 'payee') ? 'active fw-semibold' : 'text-dark' ?>" 
                   href="<?= report_url(['report' => 'payee', 'page' => 1]) ?>">
                    <i class="bi bi-people me-1"></i> Suppliers & Payees
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link text-truncate <?= ($reportType === 'petty_cash') ? 'active fw-semibold' : 'text-dark' ?>" 
                   href="<?= report_url(['report' => 'petty_cash', 'page' => 1]) ?>">
                    <i class="bi bi-wallet2 me-1"></i> Petty Cash Report
                </a>
            </li>
        </ul>
    </div>
</div>

<!-- Filters Bar Card -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-3">
        <form method="GET" action="index.php" class="row g-2 align-items-end" id="filterForm">
            <input type="hidden" name="report" value="<?= e($reportType) ?>">

            <!-- Date Preset -->
            <div class="col-md-3 col-sm-6">
                <label class="form-label small fw-semibold text-muted mb-1">Time Period</label>
                <select name="period" id="periodSelect" class="form-select form-select-sm" onchange="toggleCustomDates()">
                    <option value="today" <?= ($period === 'today') ? 'selected' : '' ?>>Today</option>
                    <option value="yesterday" <?= ($period === 'yesterday') ? 'selected' : '' ?>>Yesterday</option>
                    <option value="this_week" <?= ($period === 'this_week') ? 'selected' : '' ?>>This Week</option>
                    <option value="this_month" <?= ($period === 'this_month') ? 'selected' : '' ?>>This Month</option>
                    <option value="previous_month" <?= ($period === 'previous_month') ? 'selected' : '' ?>>Previous Month</option>
                    <option value="custom" <?= ($period === 'custom') ? 'selected' : '' ?>>Custom Range...</option>
                </select>
            </div>

            <!-- Custom Date Range Inputs -->
            <div class="col-md-2 col-sm-6 <?= ($period === 'custom') ? '' : 'd-none' ?>" id="customStartWrap">
                <label class="form-label small fw-semibold text-muted mb-1">From Date</label>
                <input type="date" name="custom_start" class="form-select form-select-sm" value="<?= e($startDate) ?>">
            </div>
            <div class="col-md-2 col-sm-6 <?= ($period === 'custom') ? '' : 'd-none' ?>" id="customEndWrap">
                <label class="form-label small fw-semibold text-muted mb-1">To Date</label>
                <input type="date" name="custom_end" class="form-select form-select-sm" value="<?= e($endDate) ?>">
            </div>

            <!-- Division Filter (where relevant) -->
            <?php if (in_array($reportType, ['category', 'payment_method', 'payee'])): ?>
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold text-muted mb-1">Division</label>
                <select name="division_id" class="form-select form-select-sm">
                    <option value="0" <?= ($divisionId === 0) ? 'selected' : '' ?>>All Divisions</option>
                    <?php foreach ($divisions as $d): ?>
                        <option value="<?= (int)$d['id'] ?>" <?= ($divisionId === (int)$d['id']) ? 'selected' : '' ?>>
                            <?= e($d['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php elseif (in_array($reportType, ['shop', 'town', 'cafe'])): ?>
                <input type="hidden" name="division_id" value="<?= (int)$divisionId ?>">
            <?php endif; ?>

            <!-- Payment Method Filter (for category/combined/division reports) -->
            <?php if (in_array($reportType, ['combined', 'shop', 'town', 'cafe', 'category'])): ?>
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold text-muted mb-1">Payment Method</label>
                <select name="payment_method" class="form-select form-select-sm">
                    <option value="">All Methods</option>
                    <option value="Cash" <?= ($paymentMethod === 'Cash') ? 'selected' : '' ?>>Cash</option>
                    <option value="Bank Transfer" <?= ($paymentMethod === 'Bank Transfer') ? 'selected' : '' ?>>Bank Transfer</option>
                    <option value="Cheque" <?= ($paymentMethod === 'Cheque') ? 'selected' : '' ?>>Cheque</option>
                    <option value="Petty Cash" <?= ($paymentMethod === 'Petty Cash') ? 'selected' : '' ?>>Petty Cash</option>
                </select>
            </div>
            <?php endif; ?>

            <!-- Search box -->
            <?php if ($reportType !== 'petty_cash'): ?>
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold text-muted mb-1">Search Records</label>
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Payee, Cheque, Desc..." value="<?= e($search) ?>">
            </div>
            <?php endif; ?>

            <!-- Action buttons -->
            <div class="col-md-auto d-flex gap-1 ms-auto">
                <button type="submit" class="btn btn-primary btn-sm px-3 shadow-sm">
                    <i class="bi bi-funnel-fill me-1"></i> Filter
                </button>
                <a href="index.php?report=<?= e($reportType) ?>" class="btn btn-outline-secondary btn-sm" title="Reset Filters">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>

        <div class="d-flex align-items-center justify-content-between mt-2 pt-2 border-top">
            <span class="badge bg-light text-dark border">
                <i class="bi bi-calendar-event me-1 text-primary"></i> 
                Active Date Range: <strong><?= e($dateRange['label']) ?></strong>
            </span>
            <?php if (!empty($search) || !empty($paymentMethod) || ($divisionId > 0 && in_array($reportType, ['category', 'payment_method', 'payee']))): ?>
                <span class="small text-muted">
                    <i class="bi bi-info-circle me-1"></i> Custom filters applied
                </span>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
function toggleCustomDates() {
    const val = document.getElementById('periodSelect').value;
    const startWrap = document.getElementById('customStartWrap');
    const endWrap = document.getElementById('customEndWrap');
    if (val === 'custom') {
        startWrap.classList.remove('d-none');
        endWrap.classList.remove('d-none');
    } else {
        startWrap.classList.add('d-none');
        endWrap.classList.add('d-none');
    }
}
</script>

<!-- ============================================================= -->
<!-- TAB CONTENT: COMBINED SUMMARY                                  -->
<!-- ============================================================= -->
<?php if ($reportType === 'combined' && $combinedSummary): ?>
    <!-- Metric Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-4 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-primary border-4 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Combined Total Expenses</div>
                    <h3 class="fw-bold mb-0 text-primary mt-1"><?= format_currency($combinedSummary['total_amount']) ?></h3>
                    <div class="small text-muted mt-2">
                        <i class="bi bi-receipt me-1"></i> <?= number_format($combinedSummary['total_count']) ?> total transactions
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-2 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-info border-3 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold">Shop Total</div>
                    <h4 class="fw-bold mb-0 text-dark mt-1"><?= format_currency($combinedSummary['shop_total']) ?></h4>
                    <div class="small text-muted mt-1"><?= number_format($combinedSummary['shop_count']) ?> records</div>
                </div>
            </div>
        </div>
        <div class="col-md-2 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-warning border-3 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold">Town Total</div>
                    <h4 class="fw-bold mb-0 text-dark mt-1"><?= format_currency($combinedSummary['town_total']) ?></h4>
                    <div class="small text-muted mt-1"><?= number_format($combinedSummary['town_count']) ?> records</div>
                </div>
            </div>
        </div>
        <div class="col-md-2 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-danger border-3 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold">Caf&eacute; Total</div>
                    <h4 class="fw-bold mb-0 text-dark mt-1"><?= format_currency($combinedSummary['cafe_total']) ?></h4>
                    <div class="small text-muted mt-1"><?= number_format($combinedSummary['cafe_count']) ?> records</div>
                </div>
            </div>
        </div>
        <div class="col-md-2 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-secondary border-3 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold">Average Expense</div>
                    <h4 class="fw-bold mb-0 text-dark mt-1"><?= format_currency($combinedSummary['avg_amount']) ?></h4>
                    <div class="small text-muted mt-1">Max: <?= format_currency($combinedSummary['max_amount']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts & Divisional Breakdown -->
    <div class="row g-3 mb-4">
        <!-- Division Share Donut Chart -->
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-0 py-3">
                    <h5 class="card-title h6 fw-bold mb-0">Divisional Expense Share</h5>
                </div>
                <div class="card-body">
                    <div style="height: 220px; position: relative;">
                        <canvas id="divisionPieChart"></canvas>
                    </div>
                    <table class="table table-sm table-borderless mt-3 mb-0">
                        <tbody>
                            <tr>
                                <td><span class="badge bg-primary me-1">&bull;</span> Shop</td>
                                <td class="text-end fw-semibold"><?= format_currency($combinedSummary['shop_total']) ?></td>
                                <td class="text-end text-muted small">
                                    <?= ($combinedSummary['total_amount'] > 0) ? number_format(($combinedSummary['shop_total'] / $combinedSummary['total_amount']) * 100, 1) : 0 ?>%
                                </td>
                            </tr>
                            <tr>
                                <td><span class="badge bg-info me-1">&bull;</span> Town</td>
                                <td class="text-end fw-semibold"><?= format_currency($combinedSummary['town_total']) ?></td>
                                <td class="text-end text-muted small">
                                    <?= ($combinedSummary['total_amount'] > 0) ? number_format(($combinedSummary['town_total'] / $combinedSummary['total_amount']) * 100, 1) : 0 ?>%
                                </td>
                            </tr>
                            <tr>
                                <td><span class="badge bg-warning me-1">&bull;</span> Caf&eacute;</td>
                                <td class="text-end fw-semibold"><?= format_currency($combinedSummary['cafe_total']) ?></td>
                                <td class="text-end text-muted small">
                                    <?= ($combinedSummary['total_amount'] > 0) ? number_format(($combinedSummary['cafe_total'] / $combinedSummary['total_amount']) * 100, 1) : 0 ?>%
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Daily Expense Trend Bar Chart -->
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-0 py-3">
                    <h5 class="card-title h6 fw-bold mb-0">Daily Expense Trend</h5>
                </div>
                <div class="card-body">
                    <div style="height: 280px; position: relative;">
                        <canvas id="timelineChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Category Breakdown Summary Table -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
            <h5 class="card-title h6 fw-bold mb-0">Top Expense Categories (Combined)</h5>
            <a href="<?= report_url(['report' => 'category']) ?>" class="btn btn-sm btn-outline-primary">View All Categories &rarr;</a>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Category</th>
                            <th>Division</th>
                            <th class="text-center">Count</th>
                            <th class="text-end">Total Amount</th>
                            <th class="text-end">% Share</th>
                            <th class="text-end">Average</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $topCategories = array_slice($categoryBreakdown, 0, 8);
                        if (empty($topCategories)): 
                        ?>
                            <tr><td colspan="6" class="text-center py-4 text-muted">No expenses recorded for this date range.</td></tr>
                        <?php else: ?>
                            <?php foreach ($topCategories as $cat): 
                                $catShare = ($combinedSummary['total_amount'] > 0) ? ($cat['total_amount'] / $combinedSummary['total_amount']) * 100 : 0;
                            ?>
                            <tr>
                                <td class="fw-semibold"><?= e($cat['category_name']) ?></td>
                                <td>
                                    <span class="badge <?= ($cat['division_id'] == 1) ? 'bg-primary' : (($cat['division_id'] == 2) ? 'bg-info' : 'bg-warning text-dark') ?>">
                                        <?= e($cat['division_name']) ?>
                                    </span>
                                </td>
                                <td class="text-center"><?= number_format($cat['transaction_count']) ?></td>
                                <td class="text-end fw-bold text-dark"><?= format_currency($cat['total_amount']) ?></td>
                                <td class="text-end">
                                    <span class="badge bg-light text-dark border"><?= number_format($catShare, 1) ?>%</span>
                                </td>
                                <td class="text-end text-muted"><?= format_currency($cat['avg_amount']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ============================================================= -->
<!-- TAB CONTENT: DIVISION-SPECIFIC REPORT (SHOP / TOWN / CAFE)     -->
<!-- ============================================================= -->
<?php if (in_array($reportType, ['shop', 'town', 'cafe']) && $divisionSummary): 
    $divName = ($reportType === 'shop') ? 'Shop' : (($reportType === 'town') ? 'Town' : 'Café');
    $badgeClass = ($reportType === 'shop') ? 'bg-primary' : (($reportType === 'town') ? 'bg-info' : 'bg-warning text-dark');
?>
    <!-- Division Metrics -->
    <div class="row g-3 mb-4">
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-primary border-4 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase"><?= e($divName) ?> Total Expenses</div>
                    <h3 class="fw-bold mb-0 text-primary mt-1"><?= format_currency($divisionSummary['total_amount']) ?></h3>
                    <div class="small text-muted mt-2">Active in selected period</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-info border-3 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Transactions Count</div>
                    <h3 class="fw-bold mb-0 text-dark mt-1"><?= number_format($divisionSummary['total_count']) ?></h3>
                    <div class="small text-muted mt-2">Total records logged</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-success border-3 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Average Expense</div>
                    <h3 class="fw-bold mb-0 text-dark mt-1"><?= format_currency($divisionSummary['avg_amount']) ?></h3>
                    <div class="small text-muted mt-2">Per transaction average</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-secondary border-3 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Highest Single Expense</div>
                    <h3 class="fw-bold mb-0 text-dark mt-1"><?= format_currency($divisionSummary['max_amount']) ?></h3>
                    <div class="small text-muted mt-2">Lowest: <?= format_currency($divisionSummary['min_amount']) ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Charts & Category Split -->
    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-0 py-3">
                    <h5 class="card-title h6 fw-bold mb-0"><?= e($divName) ?> Daily Expense Trend</h5>
                </div>
                <div class="card-body">
                    <div style="height: 280px; position: relative;">
                        <canvas id="timelineChart"></canvas>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white border-0 py-3">
                    <h5 class="card-title h6 fw-bold mb-0">Payment Methods Breakdown</h5>
                </div>
                <div class="card-body">
                    <div style="height: 200px; position: relative;">
                        <canvas id="paymentPieChart"></canvas>
                    </div>
                    <table class="table table-sm table-borderless mt-2 mb-0">
                        <tbody>
                            <?php foreach ($paymentBreakdown as $pb): ?>
                            <tr>
                                <td><?= e($pb['payment_method']) ?></td>
                                <td class="text-end fw-semibold"><?= format_currency($pb['total_amount']) ?></td>
                                <td class="text-end text-muted small"><?= number_format($pb['transaction_count']) ?> tx</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Category Breakdown Table for this Division -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white border-0 py-3">
            <h5 class="card-title h6 fw-bold mb-0"><?= e($divName) ?> Category Breakdown</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Category</th>
                            <th class="text-center">Count</th>
                            <th class="text-end">Total Amount</th>
                            <th class="text-end">% of <?= e($divName) ?> Total</th>
                            <th class="text-end">Average Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($categoryBreakdown)): ?>
                            <tr><td colspan="5" class="text-center py-4 text-muted">No expenses found for this division in the selected date range.</td></tr>
                        <?php else: ?>
                            <?php foreach ($categoryBreakdown as $cb): 
                                $share = ($divisionSummary['total_amount'] > 0) ? ($cb['total_amount'] / $divisionSummary['total_amount']) * 100 : 0;
                            ?>
                            <tr>
                                <td class="fw-semibold"><?= e($cb['category_name']) ?></td>
                                <td class="text-center"><?= number_format($cb['transaction_count']) ?></td>
                                <td class="text-end fw-bold"><?= format_currency($cb['total_amount']) ?></td>
                                <td class="text-end">
                                    <div class="d-inline-flex align-items-center gap-2">
                                        <div class="progress" style="width: 60px; height: 6px;">
                                            <div class="progress-bar bg-primary" style="width: <?= min(100, $share) ?>%"></div>
                                        </div>
                                        <span class="small"><?= number_format($share, 1) ?>%</span>
                                    </div>
                                </td>
                                <td class="text-end text-muted"><?= format_currency($cb['avg_amount']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ============================================================= -->
<!-- TAB CONTENT: CATEGORY-WISE REPORT                              -->
<!-- ============================================================= -->
<?php if ($reportType === 'category'): 
    $totalCatSpend = array_sum(array_column($categoryBreakdown, 'total_amount'));
    $totalCatCount = array_sum(array_column($categoryBreakdown, 'transaction_count'));
?>
    <div class="row g-3 mb-4">
        <div class="col-md-4 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-primary border-4 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Total Category Spend</div>
                    <h3 class="fw-bold mb-0 text-primary mt-1"><?= format_currency($totalCatSpend) ?></h3>
                    <div class="small text-muted mt-2"><?= number_format($totalCatCount) ?> total expense items</div>
                </div>
            </div>
        </div>
        <div class="col-md-4 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-info border-3 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Active Categories with Spend</div>
                    <h3 class="fw-bold mb-0 text-dark mt-1"><?= count($categoryBreakdown) ?></h3>
                    <div class="small text-muted mt-2">Across selected divisions</div>
                </div>
            </div>
        </div>
        <div class="col-md-4 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-success border-3 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Top Category</div>
                    <h4 class="fw-bold mb-0 text-dark mt-1 text-truncate">
                        <?= !empty($categoryBreakdown) ? e($categoryBreakdown[0]['category_name']) : 'None' ?>
                    </h4>
                    <div class="small text-muted mt-2">
                        <?= !empty($categoryBreakdown) ? format_currency($categoryBreakdown[0]['total_amount']) : '—' ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Category Table -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white border-0 py-3">
            <h5 class="card-title h6 fw-bold mb-0">Detailed Category Breakdown</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Category Name</th>
                            <th>Division</th>
                            <th class="text-center">Transactions</th>
                            <th class="text-end">Total Amount</th>
                            <th class="text-end">% of Total</th>
                            <th class="text-end">Average / Tx</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($categoryBreakdown)): ?>
                            <tr><td colspan="7" class="text-center py-4 text-muted">No expense records found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($categoryBreakdown as $i => $cat): 
                                $share = ($totalCatSpend > 0) ? ($cat['total_amount'] / $totalCatSpend) * 100 : 0;
                            ?>
                            <tr>
                                <td class="text-muted small"><?= $i + 1 ?></td>
                                <td class="fw-semibold text-dark"><?= e($cat['category_name']) ?></td>
                                <td>
                                    <span class="badge <?= ($cat['division_id'] == 1) ? 'bg-primary' : (($cat['division_id'] == 2) ? 'bg-info' : 'bg-warning text-dark') ?>">
                                        <?= e($cat['division_name']) ?>
                                    </span>
                                </td>
                                <td class="text-center"><?= number_format($cat['transaction_count']) ?></td>
                                <td class="text-end fw-bold"><?= format_currency($cat['total_amount']) ?></td>
                                <td class="text-end">
                                    <span class="badge bg-light text-dark border"><?= number_format($share, 1) ?>%</span>
                                </td>
                                <td class="text-end text-muted"><?= format_currency($cat['avg_amount']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ============================================================= -->
<!-- TAB CONTENT: PAYMENT METHOD REPORT                             -->
<!-- ============================================================= -->
<?php if ($reportType === 'payment_method'): 
    $totalPaySpend = array_sum(array_column($paymentBreakdown, 'total_amount'));
    $totalPayCount = array_sum(array_column($paymentBreakdown, 'transaction_count'));
?>
    <div class="row g-3 mb-4">
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-primary border-4 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Total Amount Paid</div>
                    <h3 class="fw-bold mb-0 text-primary mt-1"><?= format_currency($totalPaySpend) ?></h3>
                    <div class="small text-muted mt-2"><?= number_format($totalPayCount) ?> total payments</div>
                </div>
            </div>
        </div>
        <?php foreach ($paymentBreakdown as $pb): ?>
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-info border-3 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase"><?= e($pb['payment_method']) ?></div>
                    <h4 class="fw-bold mb-0 text-dark mt-1"><?= format_currency($pb['total_amount']) ?></h4>
                    <div class="small text-muted mt-2">
                        <?= number_format($pb['transaction_count']) ?> payments &bull; 
                        <?= ($totalPaySpend > 0) ? number_format(($pb['total_amount'] / $totalPaySpend) * 100, 1) : 0 ?>%
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white border-0 py-3">
            <h5 class="card-title h6 fw-bold mb-0">Payment Methods Summary</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Payment Method</th>
                            <th class="text-center">Count</th>
                            <th class="text-end">Total Amount</th>
                            <th class="text-end">% Share</th>
                            <th class="text-end">Average / Payment</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($paymentBreakdown)): ?>
                            <tr><td colspan="5" class="text-center py-4 text-muted">No records found.</td></tr>
                        <?php else: ?>
                            <?php foreach ($paymentBreakdown as $pb): 
                                $share = ($totalPaySpend > 0) ? ($pb['total_amount'] / $totalPaySpend) * 100 : 0;
                            ?>
                            <tr>
                                <td class="fw-semibold">
                                    <i class="bi bi-credit-card me-2 text-primary"></i><?= e($pb['payment_method']) ?>
                                </td>
                                <td class="text-center"><?= number_format($pb['transaction_count']) ?></td>
                                <td class="text-end fw-bold"><?= format_currency($pb['total_amount']) ?></td>
                                <td class="text-end">
                                    <span class="badge bg-light text-dark border"><?= number_format($share, 1) ?>%</span>
                                </td>
                                <td class="text-end text-muted"><?= format_currency($pb['avg_amount']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ============================================================= -->
<!-- TAB CONTENT: SUPPLIERS & PAYEES REPORT                         -->
<!-- ============================================================= -->
<?php if ($reportType === 'payee'): 
    $totalPayeeSpend = array_sum(array_column($payeeBreakdown, 'total_amount'));
    $totalPayeeCount = array_sum(array_column($payeeBreakdown, 'transaction_count'));
?>
    <div class="row g-3 mb-4">
        <div class="col-md-4 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-primary border-4 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Total Paid to Named Payees</div>
                    <h3 class="fw-bold mb-0 text-primary mt-1"><?= format_currency($totalPayeeSpend) ?></h3>
                    <div class="small text-muted mt-2"><?= number_format($totalPayeeCount) ?> payments recorded</div>
                </div>
            </div>
        </div>
        <div class="col-md-4 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-info border-3 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Unique Payees / Suppliers</div>
                    <h3 class="fw-bold mb-0 text-dark mt-1"><?= count($payeeBreakdown) ?></h3>
                    <div class="small text-muted mt-2">Active in date range</div>
                </div>
            </div>
        </div>
        <div class="col-md-4 col-sm-6">
            <div class="card border-0 shadow-sm border-start border-success border-3 h-100">
                <div class="card-body">
                    <div class="text-muted small fw-semibold text-uppercase">Top Supplier / Payee</div>
                    <h4 class="fw-bold mb-0 text-dark mt-1 text-truncate">
                        <?= !empty($payeeBreakdown) ? e($payeeBreakdown[0]['payee_name']) : 'None' ?>
                    </h4>
                    <div class="small text-muted mt-2">
                        <?= !empty($payeeBreakdown) ? format_currency($payeeBreakdown[0]['total_amount']) : '—' ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Payee Breakdown Table -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white border-0 py-3">
            <h5 class="card-title h6 fw-bold mb-0">Supplier / Payee Expenditure Register</h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Payee / Supplier Name</th>
                            <th class="text-center">Transactions</th>
                            <th class="text-end">Total Amount</th>
                            <th class="text-end">% Share</th>
                            <th class="text-end">Average / Payment</th>
                            <th class="text-end">Last Payment Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($payeeBreakdown)): ?>
                            <tr><td colspan="7" class="text-center py-4 text-muted">No payee records logged for this period.</td></tr>
                        <?php else: ?>
                            <?php foreach ($payeeBreakdown as $i => $payee): 
                                $share = ($totalPayeeSpend > 0) ? ($payee['total_amount'] / $totalPayeeSpend) * 100 : 0;
                            ?>
                            <tr>
                                <td class="text-muted small"><?= $i + 1 ?></td>
                                <td class="fw-semibold text-dark">
                                    <i class="bi bi-person-badge me-2 text-primary"></i><?= e($payee['payee_name']) ?>
                                </td>
                                <td class="text-center"><?= number_format($payee['transaction_count']) ?></td>
                                <td class="text-end fw-bold"><?= format_currency($payee['total_amount']) ?></td>
                                <td class="text-end">
                                    <span class="badge bg-light text-dark border"><?= number_format($share, 1) ?>%</span>
                                </td>
                                <td class="text-end text-muted"><?= format_currency($payee['avg_amount']) ?></td>
                                <td class="text-end small text-muted"><?= format_date($payee['last_payment_date']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ============================================================= -->
<!-- TAB CONTENT: INDEPENDENT PETTY CASH REPORTS                     -->
<!-- ============================================================= -->
<?php if ($reportType === 'petty_cash' && $pettyCashReport): ?>
    <!-- Division Selector Bar -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <div class="btn-group btn-group-sm" role="group" aria-label="Petty Cash Division Filter">
            <a href="<?= report_url(['report' => 'petty_cash', 'division_id' => 0]) ?>" class="btn <?= ($divisionId === 0) ? 'btn-primary' : 'btn-outline-secondary' ?>">
                All Funds (Separate Overview)
            </a>
            <a href="<?= report_url(['report' => 'petty_cash', 'division_id' => 1]) ?>" class="btn <?= ($divisionId === 1) ? 'btn-primary' : 'btn-outline-secondary' ?>">
                Shop Petty Cash
            </a>
            <a href="<?= report_url(['report' => 'petty_cash', 'division_id' => 2]) ?>" class="btn <?= ($divisionId === 2) ? 'btn-primary' : 'btn-outline-secondary' ?>">
                Town Petty Cash
            </a>
            <a href="<?= report_url(['report' => 'petty_cash', 'division_id' => 3]) ?>" class="btn <?= ($divisionId === 3) ? 'btn-primary' : 'btn-outline-secondary' ?>">
                Caf&eacute; Petty Cash
            </a>
        </div>
        <span class="small text-muted">
            <i class="bi bi-shield-lock me-1"></i>Each division maintains an independent petty cash balance.
        </span>
    </div>

    <?php if (!empty($pettyCashReport['is_overview'])): ?>
        <!-- Combined Overview: Three Separate Division Balance Cards -->
        <div class="row g-3 mb-4">
            <?php
            $ovBadges = [
                1 => 'bg-info text-white',
                2 => 'bg-primary text-white',
                3 => 'bg-danger text-white',
            ];
            foreach ([1, 2, 3] as $dId):
                $ds = $pettyCashReport['divisions'][$dId];
            ?>
            <div class="col-md-4">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="badge <?= $ovBadges[$dId] ?>"><?= e($ds['division_name']) ?> Petty Cash</span>
                            <a href="<?= report_url(['report' => 'petty_cash', 'division_id' => $dId]) ?>" class="small text-decoration-none">Details &rarr;</a>
                        </div>
                        <div class="small text-muted">Closing Balance (as of <?= format_date($endDate) ?>)</div>
                        <h3 class="fw-bold <?= $ds['closing_balance'] >= 0 ? 'text-success' : 'text-danger' ?> mb-3">
                            Rs. <?= format_currency($ds['closing_balance']) ?>
                        </h3>
                        <div class="border-top pt-2 small">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Opening (<?= format_date($startDate) ?>)</span>
                                <span class="fw-semibold"><?= format_currency($ds['effective_opening_balance']) ?></span>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted">Additions (<?= number_format($ds['period_addition_count']) ?>)</span>
                                <span class="text-success fw-semibold">+ <?= format_currency($ds['period_additions']) ?></span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="text-muted">Expenses (<?= number_format($ds['period_deduction_count']) ?>)</span>
                                <span class="text-danger fw-semibold">- <?= format_currency($ds['period_deductions']) ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <!-- Single Division Petty Cash Metrics -->
        <div class="row g-3 mb-4">
            <div class="col-md-2 col-sm-6">
                <div class="card border-0 shadow-sm border-start border-secondary border-3 h-100">
                    <div class="card-body">
                        <div class="text-muted small fw-semibold"><?= e($pettyCashReport['division_name']) ?> Opening</div>
                        <h4 class="fw-bold mb-0 text-dark mt-1"><?= format_currency($pettyCashReport['effective_opening_balance']) ?></h4>
                        <div class="small text-muted mt-1">As of <?= format_date($startDate) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-2 col-sm-6">
                <div class="card border-0 shadow-sm border-start border-success border-3 h-100">
                    <div class="card-body">
                        <div class="text-muted small fw-semibold">Additions (+)</div>
                        <h4 class="fw-bold mb-0 text-success mt-1"><?= format_currency($pettyCashReport['period_additions']) ?></h4>
                        <div class="small text-muted mt-1"><?= number_format($pettyCashReport['period_addition_count']) ?> deposits</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="card border-0 shadow-sm border-start border-danger border-3 h-100">
                    <div class="card-body">
                        <div class="text-muted small fw-semibold">Total Deductions (-)</div>
                        <h4 class="fw-bold mb-0 text-danger mt-1"><?= format_currency($pettyCashReport['period_deductions']) ?></h4>
                        <div class="small text-muted mt-1"><?= number_format($pettyCashReport['period_deduction_count']) ?> expenses</div>
                    </div>
                </div>
            </div>
            <div class="col-md-2 col-sm-6">
                <div class="card border-0 shadow-sm border-start <?= ($pettyCashReport['net_change'] >= 0) ? 'border-primary' : 'border-warning' ?> border-3 h-100">
                    <div class="card-body">
                        <div class="text-muted small fw-semibold">Period Net Change</div>
                        <h4 class="fw-bold mb-0 <?= ($pettyCashReport['net_change'] >= 0) ? 'text-primary' : 'text-warning' ?> mt-1">
                            <?= ($pettyCashReport['net_change'] >= 0 ? '+' : '') . format_currency($pettyCashReport['net_change']) ?>
                        </h4>
                        <div class="small text-muted mt-1">Additions &minus; Expenses</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="card border-0 shadow-sm border-start border-primary border-4 h-100 bg-light">
                    <div class="card-body">
                        <div class="text-muted small fw-semibold"><?= e($pettyCashReport['division_name']) ?> Closing</div>
                        <h3 class="fw-bold mb-0 text-primary mt-1"><?= format_currency($pettyCashReport['closing_balance']) ?></h3>
                        <div class="small text-muted mt-1">As of <?= format_date($endDate) ?></div>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Petty Cash Ledger Table -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white border-0 py-3">
            <h5 class="card-title h6 fw-bold mb-0">
                <?= !empty($pettyCashReport['is_overview']) ? 'Petty Cash Chronological Ledger (Per-Division Running Balances)' : e($pettyCashReport['division_name']) . ' Petty Cash Chronological Ledger (Period)' ?>
            </h5>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Division Fund</th>
                            <th>Description</th>
                            <th class="text-end text-success">Addition (+)</th>
                            <th class="text-end text-danger">Expense (&minus;)</th>
                            <th class="text-end">Division Running Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($pettyCashReport['ledger'])): ?>
                            <tr><td colspan="7" class="text-center py-4 text-muted">No petty cash transactions occurred during this period.</td></tr>
                        <?php else: ?>
                            <?php if (empty($pettyCashReport['is_overview'])): ?>
                                <tr class="table-light">
                                    <td colspan="6" class="fw-semibold text-muted">
                                        <i class="bi bi-clock-history me-1"></i> <?= e($pettyCashReport['division_name']) ?> Starting Balance as of <?= format_date($startDate) ?>
                                    </td>
                                    <td class="text-end fw-bold"><?= format_currency($pettyCashReport['effective_opening_balance']) ?></td>
                                </tr>
                            <?php endif; ?>
                            <?php foreach ($pettyCashReport['ledger'] as $t): ?>
                            <tr>
                                <td><?= format_date($t['transaction_date']) ?></td>
                                <td>
                                    <?php if ($t['transaction_type'] === 'Addition'): ?>
                                        <span class="badge bg-success"><i class="bi bi-plus-circle me-1"></i> Addition</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger"><i class="bi bi-dash-circle me-1"></i> Expense</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($t['division_id']): ?>
                                        <span class="badge <?= ($t['division_id'] == 1) ? 'bg-info' : (($t['division_id'] == 2) ? 'bg-primary' : 'bg-danger') ?>">
                                            <?= e($t['division_name']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Unassigned</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($t['description']) ?></td>
                                <td class="text-end fw-semibold text-success">
                                    <?= ($t['transaction_type'] === 'Addition') ? format_currency($t['amount']) : '—' ?>
                                </td>
                                <td class="text-end fw-semibold text-danger">
                                    <?= ($t['transaction_type'] === 'Expense') ? format_currency($t['amount']) : '—' ?>
                                </td>
                                <td class="text-end fw-bold text-dark"><?= format_currency($t['running_balance'] ?? 0) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- ============================================================= -->
<!-- PAGINATED EXPENSE REGISTER TABLE (FOR ALL EXPENSE REPORTS)     -->
<!-- ============================================================= -->
<?php if ($expensesRegister !== null): ?>
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white border-0 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h5 class="card-title h6 fw-bold mb-0">Filtered Expense Register</h5>
                <span class="small text-muted">
                    Showing <?= number_format(min($expensesRegister['total_rows'], $expensesRegister['offset'] + 1)) ?> 
                    to <?= number_format(min($expensesRegister['total_rows'], $expensesRegister['offset'] + count($expensesRegister['items']))) ?> 
                    of <?= number_format($expensesRegister['total_rows']) ?> records 
                    &bull; Subtotal: <strong class="text-primary"><?= format_currency($expensesRegister['filtered_amount']) ?></strong>
                </span>
            </div>
            <div class="small text-muted">
                Sorted by: <strong><?= e($sortBy) ?> (<?= e($sortDir) ?>)</strong>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>
                                <a href="<?= report_url(['sort_by' => 'id', 'sort_dir' => ($sortBy === 'id' && $sortDir === 'ASC') ? 'DESC' : 'ASC', 'page' => 1]) ?>" class="text-dark text-decoration-none">
                                    ID <?= ($sortBy === 'id') ? ($sortDir === 'ASC' ? '▲' : '▼') : '' ?>
                                </a>
                            </th>
                            <th>
                                <a href="<?= report_url(['sort_by' => 'expense_date', 'sort_dir' => ($sortBy === 'expense_date' && $sortDir === 'ASC') ? 'DESC' : 'ASC', 'page' => 1]) ?>" class="text-dark text-decoration-none">
                                    Date <?= ($sortBy === 'expense_date') ? ($sortDir === 'ASC' ? '▲' : '▼') : '' ?>
                                </a>
                            </th>
                            <th>
                                <a href="<?= report_url(['sort_by' => 'division_name', 'sort_dir' => ($sortBy === 'division_name' && $sortDir === 'ASC') ? 'DESC' : 'ASC', 'page' => 1]) ?>" class="text-dark text-decoration-none">
                                    Division <?= ($sortBy === 'division_name') ? ($sortDir === 'ASC' ? '▲' : '▼') : '' ?>
                                </a>
                            </th>
                            <th>
                                <a href="<?= report_url(['sort_by' => 'category_name', 'sort_dir' => ($sortBy === 'category_name' && $sortDir === 'ASC') ? 'DESC' : 'ASC', 'page' => 1]) ?>" class="text-dark text-decoration-none">
                                    Category <?= ($sortBy === 'category_name') ? ($sortDir === 'ASC' ? '▲' : '▼') : '' ?>
                                </a>
                            </th>
                            <th>Description</th>
                            <th>
                                <a href="<?= report_url(['sort_by' => 'payee_name', 'sort_dir' => ($sortBy === 'payee_name' && $sortDir === 'ASC') ? 'DESC' : 'ASC', 'page' => 1]) ?>" class="text-dark text-decoration-none">
                                    Payee <?= ($sortBy === 'payee_name') ? ($sortDir === 'ASC' ? '▲' : '▼') : '' ?>
                                </a>
                            </th>
                            <th>Method</th>
                            <th class="text-end">
                                <a href="<?= report_url(['sort_by' => 'amount', 'sort_dir' => ($sortBy === 'amount' && $sortDir === 'ASC') ? 'DESC' : 'ASC', 'page' => 1]) ?>" class="text-dark text-decoration-none">
                                    Amount (LKR) <?= ($sortBy === 'amount') ? ($sortDir === 'ASC' ? '▲' : '▼') : '' ?>
                                </a>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($expensesRegister['items'])): ?>
                            <tr>
                                <td colspan="8" class="text-center py-5 text-muted">
                                    <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                                    No expense records match the specified filters.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($expensesRegister['items'] as $item): ?>
                            <tr>
                                <td class="text-muted small">#<?= (int)$item['id'] ?></td>
                                <td class="small fw-semibold"><?= format_date($item['expense_date']) ?></td>
                                <td>
                                    <span class="badge <?= ($item['division_id'] == 1) ? 'bg-primary' : (($item['division_id'] == 2) ? 'bg-info' : 'bg-warning text-dark') ?>">
                                        <?= e($item['division_name']) ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e($item['category_name']) ?></div>
                                    <?php if (!empty($item['subcategory_name'])): ?>
                                        <div class="small text-muted"><i class="bi bi-arrow-return-right"></i> <?= e($item['subcategory_name']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="small text-dark"><?= e($item['description']) ?></div>
                                    <?php if ($item['payment_method'] === 'Cheque' && !empty($item['cheque_number'])): ?>
                                        <div class="badge bg-light text-dark border small mt-1">
                                            Chq #<?= e($item['cheque_number']) ?> &bull; <?= e($item['cheque_bank_name']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td class="small"><?= !empty($item['payee_name']) ? e($item['payee_name']) : '<span class="text-muted">—</span>' ?></td>
                                <td>
                                    <span class="badge bg-light text-dark border">
                                        <?= e($item['payment_method']) ?>
                                    </span>
                                </td>
                                <td class="text-end fw-bold text-dark"><?= format_currency($item['amount']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Pagination Controls -->
        <?php if ($expensesRegister['total_pages'] > 1): ?>
        <div class="card-footer bg-white border-0 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="small text-muted">
                Page <?= $expensesRegister['current_page'] ?> of <?= $expensesRegister['total_pages'] ?>
            </span>
            <nav aria-label="Report Pagination">
                <ul class="pagination pagination-sm mb-0">
                    <!-- First & Previous -->
                    <?php if ($expensesRegister['current_page'] > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="<?= report_url(['page' => 1]) ?>" aria-label="First">&laquo; First</a>
                        </li>
                        <li class="page-item">
                            <a class="page-link" href="<?= report_url(['page' => $expensesRegister['current_page'] - 1]) ?>" aria-label="Previous">&lsaquo; Prev</a>
                        </li>
                    <?php else: ?>
                        <li class="page-item disabled"><span class="page-link">&laquo; First</span></li>
                        <li class="page-item disabled"><span class="page-link">&lsaquo; Prev</span></li>
                    <?php endif; ?>

                    <!-- Numbered Pages Window -->
                    <?php 
                    $startP = max(1, $expensesRegister['current_page'] - 2);
                    $endP = min($expensesRegister['total_pages'], $expensesRegister['current_page'] + 2);
                    for ($p = $startP; $p <= $endP; $p++): 
                    ?>
                        <li class="page-item <?= ($p === $expensesRegister['current_page']) ? 'active' : '' ?>">
                            <a class="page-link" href="<?= report_url(['page' => $p]) ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>

                    <!-- Next & Last -->
                    <?php if ($expensesRegister['current_page'] < $expensesRegister['total_pages']): ?>
                        <li class="page-item">
                            <a class="page-link" href="<?= report_url(['page' => $expensesRegister['current_page'] + 1]) ?>" aria-label="Next">Next &rsaquo;</a>
                        </li>
                        <li class="page-item">
                            <a class="page-link" href="<?= report_url(['page' => $expensesRegister['total_pages']]) ?>" aria-label="Last">Last &raquo;</a>
                        </li>
                    <?php else: ?>
                        <li class="page-item disabled"><span class="page-link">Next &rsaquo;</span></li>
                        <li class="page-item disabled"><span class="page-link">Last &raquo;</span></li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- ============================================================= -->
<!-- CHART.JS SCRIPTS                                               -->
<!-- ============================================================= -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    <?php if ($reportType === 'combined' && $combinedSummary): ?>
    // Division Donut Chart
    const divCtx = document.getElementById('divisionPieChart');
    if (divCtx) {
        new Chart(divCtx, {
            type: 'doughnut',
            data: {
                labels: ['Shop', 'Town', 'Café'],
                datasets: [{
                    data: [
                        <?= (float)$combinedSummary['shop_total'] ?>,
                        <?= (float)$combinedSummary['town_total'] ?>,
                        <?= (float)$combinedSummary['cafe_total'] ?>
                    ],
                    backgroundColor: ['#0d6efd', '#0dcaf0', '#ffc107'],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });
    }
    <?php endif; ?>

    <?php if (!empty($timeline)): ?>
    // Daily Timeline Chart
    const timeCtx = document.getElementById('timelineChart');
    if (timeCtx) {
        new Chart(timeCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode(array_column($timeline, 'expense_date')) ?>,
                datasets: [{
                    label: 'Daily Expenses (LKR)',
                    data: <?= json_encode(array_map('floatval', array_column($timeline, 'daily_total'))) ?>,
                    backgroundColor: 'rgba(13, 110, 253, 0.7)',
                    borderColor: '#0d6efd',
                    borderWidth: 1,
                    borderRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function(val) { return 'Rs. ' + Number(val).toLocaleString(); }
                        }
                    }
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: function(ctx) { return 'Total: Rs. ' + Number(ctx.raw).toLocaleString(); }
                        }
                    }
                }
            }
        });
    }
    <?php endif; ?>

    <?php if (in_array($reportType, ['shop', 'town', 'cafe']) && !empty($paymentBreakdown)): ?>
    // Division Payment Breakdown Donut Chart
    const payCtx = document.getElementById('paymentPieChart');
    if (payCtx) {
        new Chart(payCtx, {
            type: 'pie',
            data: {
                labels: <?= json_encode(array_column($paymentBreakdown, 'payment_method')) ?>,
                datasets: [{
                    data: <?= json_encode(array_map('floatval', array_column($paymentBreakdown, 'total_amount'))) ?>,
                    backgroundColor: ['#198754', '#0d6efd', '#ffc107', '#dc3545'],
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });
    }
    <?php endif; ?>
});
</script>

<?php
require __DIR__ . '/../includes/bottom_nav.php';
require __DIR__ . '/../includes/footer.php';
?>
