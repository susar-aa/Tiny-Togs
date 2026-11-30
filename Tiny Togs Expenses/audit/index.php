<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Stage 10: Complete Audit History & Activity Trail
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reports_service.php';
require_once __DIR__ . '/../includes/audit_service.php';

// Strict Admin Authentication Check
require_login();

$pdo = getDb();
$pageTitle = 'Audit Trail & Change History';

// -------------------------------------------------------------
// 1. Parse & Sanitize Filters
// -------------------------------------------------------------
$period = clean_input($_GET['period'] ?? 'this_month');
$customStart = clean_input($_GET['custom_start'] ?? '');
$customEnd = clean_input($_GET['custom_end'] ?? '');

$dateRange = reports_resolve_date_range($period, $customStart, $customEnd);
$startDate = $dateRange['start_date'];
$endDate = $dateRange['end_date'];

$actionFilter = clean_input($_GET['action'] ?? '');
$moduleFilter = clean_input($_GET['module'] ?? '');
$divisionFilter = isset($_GET['division_id']) ? (int)$_GET['division_id'] : 0;
$recordIdFilter = isset($_GET['record_id']) && $_GET['record_id'] !== '' ? (int)$_GET['record_id'] : null;
$search = clean_input($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 25;

// Fetch distinct filter options
$distinctModules = get_audit_distinct_modules($pdo);
$distinctActions = get_audit_distinct_actions($pdo);
$divisions = reports_get_divisions($pdo);

// -------------------------------------------------------------
// 2. Fetch Paginated Audit Logs
// -------------------------------------------------------------
$filterCriteria = [
    'start_date'  => $startDate,
    'end_date'    => $endDate,
    'action'      => $actionFilter,
    'module'      => $moduleFilter,
    'division_id' => $divisionFilter,
    'record_id'   => $recordIdFilter,
    'search'      => $search
];

$auditResults = get_audit_logs_paginated($pdo, $filterCriteria, $page, $perPage);
$logs = $auditResults['items'];
$totalCount = $auditResults['total_count'];
$totalPages = $auditResults['total_pages'];

// Overview metrics
$stmtStats = $pdo->query("
    SELECT 
        COUNT(id) AS total_all,
        COUNT(CASE WHEN table_name = 'expenses' THEN 1 END) AS total_expenses,
        COUNT(CASE WHEN table_name IN ('petty_cash_transactions', 'petty_cash_settings') THEN 1 END) AS total_petty_cash,
        COUNT(CASE WHEN table_name IN ('categories', 'subcategories', 'expense_categories', 'expense_subcategories') THEN 1 END) AS total_categories
    FROM audit_logs
");
$stats = $stmtStats->fetch() ?: ['total_all' => 0, 'total_expenses' => 0, 'total_petty_cash' => 0, 'total_categories' => 0];

// Helper to build URL preserving filters
function audit_url(array $overrides = []): string {
    $params = array_merge($_GET, $overrides);
    return '?' . http_build_query($params);
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="row align-items-center mb-4">
    <div class="col-md-7">
        <h2 class="h3 fw-bold mb-1 text-dark">
            <i class="bi bi-shield-check text-primary me-2"></i>Audit Trail & Change History
        </h2>
        <p class="text-muted small mb-0">
            Immutable traceability ledger of all financial edits, category updates, and fund adjustments.
        </p>
    </div>
    <div class="col-md-5 text-md-end mt-3 mt-md-0">
        <span class="badge bg-light text-secondary border px-3 py-2">
            <i class="bi bi-lock-fill text-success me-1"></i> Read-Only System Ledger (Immutable)
        </span>
    </div>
</div>

<!-- Stat Cards Row -->
<div class="row g-3 mb-4">
    <div class="col-md-3 col-sm-6">
        <div class="card border-0 shadow-sm border-start border-primary border-4 h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Total Audit Events</div>
                <h3 class="fw-bold mb-0 text-primary mt-1"><?= number_format($stats['total_all']) ?></h3>
                <div class="small text-muted mt-2">All recorded lifetime events</div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="card border-0 shadow-sm border-start border-info border-3 h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Expense Operations</div>
                <h3 class="fw-bold mb-0 text-dark mt-1"><?= number_format($stats['total_expenses']) ?></h3>
                <div class="small text-muted mt-2">Creates, edits & soft deletes</div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="card border-0 shadow-sm border-start border-warning border-3 h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Petty Cash Events</div>
                <h3 class="fw-bold mb-0 text-dark mt-1"><?= number_format($stats['total_petty_cash']) ?></h3>
                <div class="small text-muted mt-2">Replenishments & adjustments</div>
            </div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="card border-0 shadow-sm border-start border-secondary border-3 h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold text-uppercase">Category Changes</div>
                <h3 class="fw-bold mb-0 text-dark mt-1"><?= number_format($stats['total_categories']) ?></h3>
                <div class="small text-muted mt-2">Names & status updates</div>
            </div>
        </div>
    </div>
</div>

<!-- Filters Bar Card -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-3">
        <form method="GET" action="index.php" class="row g-2 align-items-end" id="filterForm">
            <!-- Period Selector -->
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold text-muted mb-1">Date Range</label>
                <select name="period" id="periodSelect" class="form-select form-select-sm" onchange="toggleCustomDates()">
                    <option value="today" <?= ($period === 'today') ? 'selected' : '' ?>>Today</option>
                    <option value="yesterday" <?= ($period === 'yesterday') ? 'selected' : '' ?>>Yesterday</option>
                    <option value="this_week" <?= ($period === 'this_week') ? 'selected' : '' ?>>This Week</option>
                    <option value="this_month" <?= ($period === 'this_month') ? 'selected' : '' ?>>This Month</option>
                    <option value="previous_month" <?= ($period === 'previous_month') ? 'selected' : '' ?>>Previous Month</option>
                    <option value="custom" <?= ($period === 'custom') ? 'selected' : '' ?>>Custom Range...</option>
                </select>
            </div>

            <!-- Custom Date Inputs -->
            <div class="col-md-2 col-sm-6 <?= ($period === 'custom') ? '' : 'd-none' ?>" id="customStartWrap">
                <label class="form-label small fw-semibold text-muted mb-1">From Date</label>
                <input type="date" name="custom_start" class="form-select form-select-sm" value="<?= e($startDate) ?>">
            </div>
            <div class="col-md-2 col-sm-6 <?= ($period === 'custom') ? '' : 'd-none' ?>" id="customEndWrap">
                <label class="form-label small fw-semibold text-muted mb-1">To Date</label>
                <input type="date" name="custom_end" class="form-select form-select-sm" value="<?= e($endDate) ?>">
            </div>

            <!-- Module Filter -->
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold text-muted mb-1">Module</label>
                <select name="module" class="form-select form-select-sm">
                    <option value="">All Modules</option>
                    <?php foreach ($distinctModules as $mod): ?>
                        <option value="<?= e($mod) ?>" <?= ($moduleFilter === $mod) ? 'selected' : '' ?>>
                            <?= e(ucfirst(str_replace('_', ' ', $mod))) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Action Type Filter -->
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold text-muted mb-1">Action Type</label>
                <select name="action" class="form-select form-select-sm">
                    <option value="">All Actions</option>
                    <?php foreach ($distinctActions as $act): ?>
                        <option value="<?= e($act) ?>" <?= ($actionFilter === $act) ? 'selected' : '' ?>>
                            <?= e($act) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Division Filter -->
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold text-muted mb-1">Division</label>
                <select name="division_id" class="form-select form-select-sm">
                    <option value="0" <?= ($divisionFilter === 0) ? 'selected' : '' ?>>All Divisions</option>
                    <?php foreach ($divisions as $d): ?>
                        <option value="<?= (int)$d['id'] ?>" <?= ($divisionFilter === (int)$d['id']) ? 'selected' : '' ?>>
                            <?= e($d['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Record ID Filter -->
            <div class="col-md-1 col-sm-6">
                <label class="form-label small fw-semibold text-muted mb-1">Record #</label>
                <input type="number" name="record_id" class="form-control form-control-sm" placeholder="ID" value="<?= e($recordIdFilter ?? '') ?>">
            </div>

            <!-- Search Query -->
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold text-muted mb-1">Search Details</label>
                <input type="text" name="search" class="form-control form-control-sm" placeholder="Keywords in summary..." value="<?= e($search) ?>">
            </div>

            <!-- Action buttons -->
            <div class="col-md-auto d-flex gap-1 ms-auto">
                <button type="submit" class="btn btn-primary btn-sm px-3 shadow-sm">
                    <i class="bi bi-funnel-fill me-1"></i> Filter
                </button>
                <a href="index.php" class="btn btn-outline-secondary btn-sm" title="Reset Filters">
                    <i class="bi bi-arrow-counterclockwise"></i>
                </a>
            </div>
        </form>

        <div class="d-flex align-items-center justify-content-between mt-2 pt-2 border-top">
            <span class="badge bg-light text-dark border">
                <i class="bi bi-calendar-event me-1 text-primary"></i> 
                Active Date Range: <strong><?= e($dateRange['label']) ?></strong>
            </span>
            <span class="small text-muted">
                Showing <?= number_format($totalCount) ?> total matching audit events
            </span>
        </div>
    </div>
</div>

<script>
function toggleCustomDates() {
    const val = document.getElementById('periodSelect').value;
    const s = document.getElementById('customStartWrap');
    const e = document.getElementById('customEndWrap');
    if (val === 'custom') {
        s.classList.remove('d-none');
        e.classList.remove('d-none');
    } else {
        s.classList.add('d-none');
        e.classList.add('d-none');
    }
}
</script>

<!-- Audit Logs Table Card -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
        <h5 class="card-title h6 fw-bold mb-0">Audit History Log</h5>
        <span class="badge bg-light text-secondary border">Page <?= $page ?> of <?= $totalPages ?></span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 170px;">Timestamp</th>
                        <th>Action</th>
                        <th>Module</th>
                        <th>Record ID</th>
                        <th>Division</th>
                        <th>Summary of Changes</th>
                        <th class="text-end">Inspect Details</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="bi bi-clock-history fs-2 d-block mb-2 text-secondary"></i>
                                No audit events found matching the specified filters.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($logs as $log): 
                            // Determine badge styles
                            $actionBadge = 'bg-secondary';
                            if (strpos($log['action'], 'CREATE') !== false) {
                                $actionBadge = 'bg-success';
                            } elseif (strpos($log['action'], 'UPDATE') !== false) {
                                $actionBadge = 'bg-primary';
                            } elseif (strpos($log['action'], 'DELETE') !== false) {
                                $actionBadge = 'bg-danger';
                            } elseif (strpos($log['action'], 'REPLENISHMENT') !== false) {
                                $actionBadge = 'bg-info text-dark';
                            } elseif (strpos($log['action'], 'STATUS') !== false) {
                                $actionBadge = 'bg-warning text-dark';
                            }
                        ?>
                        <tr>
                            <td class="small text-nowrap">
                                <div class="fw-semibold text-dark"><?= date('d M Y', strtotime($log['created_at'])) ?></div>
                                <div class="text-muted" style="font-size: 0.75rem;"><?= date('H:i:s A', strtotime($log['created_at'])) ?></div>
                            </td>
                            <td>
                                <span class="badge <?= $actionBadge ?>"><?= e($log['action']) ?></span>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border font-monospace">
                                    <?= e($log['table_name']) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge bg-secondary-subtle text-dark border">
                                    #<?= (int)$log['record_id'] ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($log['division_id']): ?>
                                    <span class="badge <?= ($log['division_id'] == 1) ? 'bg-primary' : (($log['division_id'] == 2) ? 'bg-info' : 'bg-warning text-dark') ?>">
                                        <?= e($log['division_name']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted small">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="small fw-medium text-dark"><?= e($log['summary'] ?? 'Record activity') ?></div>
                                <?php if (!empty($log['changed_fields_array'])): ?>
                                    <div class="mt-1">
                                        <?php foreach ($log['changed_fields_array'] as $f): ?>
                                            <span class="badge bg-light text-secondary border me-1" style="font-size: 0.65rem;">
                                                <?= e($f) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <?php if (!empty($log['old_values']) || !empty($log['new_values'])): ?>
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-1 px-2" 
                                            onclick="openDiffModal(<?= (int)$log['id'] ?>)" 
                                            title="Inspect Old vs New Values">
                                        <i class="bi bi-arrows-angle-expand"></i> Inspect
                                    </button>
                                    <!-- Hidden JSON payload container for this row -->
                                    <div id="diffPayload_<?= (int)$log['id'] ?>" class="d-none"
                                         data-action="<?= e($log['action']) ?>"
                                         data-module="<?= e($log['table_name']) ?>"
                                         data-id="<?= (int)$log['record_id'] ?>"
                                         data-time="<?= e($log['created_at']) ?>"
                                         data-admin="<?= e($log['admin_name']) ?>"
                                         data-summary="<?= e($log['summary'] ?? '') ?>"
                                         data-changed='<?= json_encode($log['changed_fields_array']) ?>'
                                         data-old='<?= json_encode($log['old_values_data'] ?? []) ?>'
                                         data-new='<?= json_encode($log['new_values_data'] ?? []) ?>'>
                                    </div>
                                <?php else: ?>
                                    <span class="text-muted small">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Pagination Footer -->
    <?php if ($totalPages > 1): ?>
    <div class="card-footer bg-white border-0 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span class="small text-muted">
            Page <?= $page ?> of <?= $totalPages ?> (Total <?= number_format($totalCount) ?> records)
        </span>
        <nav aria-label="Audit Pagination">
            <ul class="pagination pagination-sm mb-0">
                <?php if ($page > 1): ?>
                    <li class="page-item"><a class="page-link" href="<?= audit_url(['page' => 1]) ?>">&laquo; First</a></li>
                    <li class="page-item"><a class="page-link" href="<?= audit_url(['page' => $page - 1]) ?>">&lsaquo; Prev</a></li>
                <?php else: ?>
                    <li class="page-item disabled"><span class="page-link">&laquo; First</span></li>
                    <li class="page-item disabled"><span class="page-link">&lsaquo; Prev</span></li>
                <?php endif; ?>

                <?php 
                $startP = max(1, $page - 2);
                $endP = min($totalPages, $page + 2);
                for ($p = $startP; $p <= $endP; $p++): 
                ?>
                    <li class="page-item <?= ($p === $page) ? 'active' : '' ?>">
                        <a class="page-link" href="<?= audit_url(['page' => $p]) ?>"><?= $p ?></a>
                    </li>
                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>
                    <li class="page-item"><a class="page-link" href="<?= audit_url(['page' => $page + 1]) ?>">Next &rsaquo;</a></li>
                    <li class="page-item"><a class="page-link" href="<?= audit_url(['page' => $totalPages]) ?>">Last &raquo;</a></li>
                <?php else: ?>
                    <li class="page-item disabled"><span class="page-link">Next &rsaquo;</span></li>
                    <li class="page-item disabled"><span class="page-link">Last &raquo;</span></li>
                <?php endif; ?>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>

<!-- Modal: Inspect Detailed Differences (Old vs New Values) -->
<div class="modal fade" id="diffModal" tabindex="-1" aria-labelledby="diffModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content shadow border-0">
            <div class="modal-header bg-light">
                <h5 class="modal-title h6 fw-bold" id="diffModalLabel">
                    <i class="bi bi-file-diff text-primary me-2"></i>Audit Change Inspection
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <!-- Meta Banner -->
                <div class="p-3 bg-light rounded-3 border mb-3">
                    <div class="row g-2 small">
                        <div class="col-sm-6">
                            <span class="text-muted">Module:</span> <strong id="modalModule" class="font-monospace"></strong> &bull; 
                            <span class="text-muted">Record:</span> <strong id="modalRecord"></strong>
                        </div>
                        <div class="col-sm-6 text-sm-end">
                            <span class="text-muted">Logged At:</span> <span id="modalTime" class="fw-medium"></span>
                        </div>
                        <div class="col-12 border-top pt-2 mt-2">
                            <span class="text-muted">Action:</span> <span id="modalAction" class="badge bg-primary"></span>
                            <span class="text-muted ms-2">Summary:</span> <strong id="modalSummary" class="text-dark"></strong>
                        </div>
                    </div>
                </div>

                <!-- Differences Table -->
                <h6 class="fw-bold small text-uppercase text-muted mb-2">Field-by-Field Values Comparison</h6>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-0" id="diffTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 25%;">Field Name</th>
                                <th style="width: 37.5%;" class="bg-danger-subtle text-danger">Previous Value (Before)</th>
                                <th style="width: 37.5%;" class="bg-success-subtle text-success">Updated Value (After)</th>
                            </tr>
                        </thead>
                        <tbody id="diffTableBody">
                            <!-- Populated dynamically via JS -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer bg-light py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
function openDiffModal(logId) {
    const el = document.getElementById('diffPayload_' + logId);
    if (!el) return;

    document.getElementById('modalModule').textContent = el.getAttribute('data-module');
    document.getElementById('modalRecord').textContent = '#' + el.getAttribute('data-id');
    document.getElementById('modalTime').textContent = el.getAttribute('data-time');
    document.getElementById('modalAction').textContent = el.getAttribute('data-action');
    document.getElementById('modalSummary').textContent = el.getAttribute('data-summary');

    const changed = JSON.parse(el.getAttribute('data-changed') || '[]');
    const oldVals = JSON.parse(el.getAttribute('data-old') || '{}');
    const newVals = JSON.parse(el.getAttribute('data-new') || '{}');

    // Collect all unique keys
    const allKeys = Array.from(new Set([...Object.keys(oldVals), ...Object.keys(newVals)]));
    const tbody = document.getElementById('diffTableBody');
    tbody.innerHTML = '';

    if (allKeys.length === 0) {
        tbody.innerHTML = '<tr><td colspan="3" class="text-center py-3 text-muted">No state payload recorded.</td></tr>';
    } else {
        allKeys.forEach(k => {
            const isChanged = changed.includes(k);
            const oldStr = (oldVals[k] !== undefined && oldVals[k] !== null) ? String(oldVals[k]) : '—';
            const newStr = (newVals[k] !== undefined && newVals[k] !== null) ? String(newVals[k]) : '—';

            const tr = document.createElement('tr');
            if (isChanged) {
                tr.className = 'table-warning';
            }

            tr.innerHTML = `
                <td class="font-monospace small ${isChanged ? 'fw-bold text-dark' : 'text-muted'}">
                    ${isChanged ? '<i class="bi bi-pencil-fill text-warning me-1"></i>' : ''} ${escapeHtml(k)}
                </td>
                <td class="small ${isChanged ? 'text-danger bg-danger-subtle fw-semibold' : 'text-muted'}">
                    ${escapeHtml(oldStr)}
                </td>
                <td class="small ${isChanged ? 'text-success bg-success-subtle fw-semibold' : 'text-muted'}">
                    ${escapeHtml(newStr)}
                </td>
            `;
            tbody.appendChild(tr);
        });
    }

    const modal = new bootstrap.Modal(document.getElementById('diffModal'));
    modal.show();
}

function escapeHtml(text) {
    if (text === null || text === undefined) return '';
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}
</script>

<?php
require __DIR__ . '/../includes/bottom_nav.php';
require __DIR__ . '/../includes/footer.php';
?>
