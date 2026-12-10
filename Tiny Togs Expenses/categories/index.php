<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Unified Expense Category Management (Shared across Shop, Town, and Café)
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/category_service.php';

// Route guard
require_login();

$pageTitle = 'Category Management';
$activeNav = 'categories';

// -------------------------------------------------------------------------
// Handle Form Submissions
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($submittedToken)) {
        set_flash('danger', 'Security token expired or invalid. Please try again.');
        redirect('categories/index.php');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'create_category') {
        $name   = trim($_POST['category_name'] ?? '');
        $result = create_shared_category($name);
        set_flash($result['success'] ? 'success' : 'danger', $result['message']);
        redirect('categories/index.php');
    } elseif ($action === 'update_category') {
        $catId    = (int)($_POST['category_id'] ?? 0);
        $name     = trim($_POST['category_name'] ?? '');
        $isActive = (int)($_POST['is_active'] ?? 1);
        $result   = update_category($catId, $name, $isActive);
        set_flash($result['success'] ? 'success' : 'danger', $result['message']);
        redirect('categories/index.php');
    } elseif ($action === 'toggle_category') {
        $catId  = (int)($_POST['category_id'] ?? 0);
        $result = toggle_category_status($catId);
        set_flash($result['success'] ? 'success' : 'danger', $result['message']);
        redirect('categories/index.php');
    }
}

// -------------------------------------------------------------------------
// Load Unified Categories & Stats
// -------------------------------------------------------------------------
$searchQuery  = clean_input($_GET['search'] ?? '');
$statusFilter = clean_input($_GET['status'] ?? '');
if (!in_array($statusFilter, ['active', 'inactive'], true)) {
    $statusFilter = '';
}

$allForCounts = get_all_categories(false, null, null);
$activeCount  = 0;
$inactiveCount = 0;
foreach ($allForCounts as $c) {
    if ((int)$c['is_active'] === 1) {
        $activeCount++;
    } else {
        $inactiveCount++;
    }
}

$categories = get_all_categories(false, $searchQuery ?: null, $statusFilter ?: null);
$hasFilters = (!empty($searchQuery) || !empty($statusFilter));

require __DIR__ . '/../includes/header.php';
?>

<div class="tte-ws">
    <!-- Top Bar: Title + KPI Pills (Left) & Add Button (Right) -->
    <div class="tte-ws-topbar">
        <div class="d-flex flex-wrap align-items-center gap-2">
            <div class="tte-ws-pill-chip fw-bold">
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle" style="width: 24px; height: 24px; background: rgba(99,102,241,0.12); color: #6366f1;">
                    <i class="bi bi-tags" style="font-size: 0.78rem;"></i>
                </span>
                <span>Expense Categories</span>
            </div>

            <div class="tte-ws-pill-chip text-muted">
                <span>Active</span>
                <strong class="text-success tabular-nums"><?= $activeCount ?></strong>
            </div>

            <div class="tte-ws-pill-chip text-muted">
                <span>Inactive</span>
                <strong class="text-secondary tabular-nums"><?= $inactiveCount ?></strong>
            </div>

            <div class="tte-ws-pill-chip text-muted">
                <span>Total</span>
                <strong class="text-dark tabular-nums"><?= count($allForCounts) ?></strong>
            </div>
        </div>

        <div class="d-flex align-items-center gap-2">
            <button type="button" class="tte-ws-btn-pill dark" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
                <i class="bi bi-plus-lg"></i>
                <span>Add Category</span>
            </button>
        </div>
    </div>

    <!-- Main Rounded Panel -->
    <div class="tte-ws-panel">
        <div class="tte-ws-panel-header">
            <div class="d-flex align-items-center gap-2">
                <h1 class="h6 fw-bold text-dark mb-0">Unified Category List</h1>
                <span class="badge bg-light text-secondary border">Shared across Shop, Town &amp; Caf&eacute;</span>
            </div>

            <form method="GET" action="<?= e(BASE_URL) ?>/categories/index.php" class="tte-ws-filters">
                <label class="tte-ws-filter-pill">
                    <span>STATUS:</span>
                    <select name="status" onchange="this.form.submit()">
                        <option value="">All</option>
                        <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </label>

                <label class="tte-ws-filter-pill">
                    <i class="bi bi-search"></i>
                    <input type="text" name="search" placeholder="Search category..." value="<?= e($searchQuery) ?>">
                </label>

                <button type="submit" class="tte-ws-btn-pill dark py-1 px-3" style="font-size: 0.75rem;">
                    Apply
                </button>

                <?php if ($hasFilters): ?>
                    <a href="<?= e(BASE_URL) ?>/categories/index.php" class="tte-ws-btn-pill py-1 px-2 text-muted" style="font-size: 0.75rem;">
                        <i class="bi bi-arrow-counterclockwise"></i> Reset
                    </a>
                <?php endif; ?>
            </form>
        </div>

        <!-- Internally Scrollable Table -->
        <div class="tte-ws-table-wrap">
            <?php if (empty($categories)): ?>
                <div class="text-center py-5">
                    <div class="text-muted mb-2"><i class="bi bi-tags fs-1"></i></div>
                    <h6 class="fw-semibold text-secondary">No Categories Found</h6>
                    <p class="text-muted small mb-3">No categories match your current filter.</p>
                    <button type="button" class="tte-ws-btn-pill dark" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
                        <i class="bi bi-plus-lg"></i> Add Category
                    </button>
                </div>
            <?php else: ?>
                <table class="table table-hover tte-table-zebra align-middle mb-0">
                    <thead>
                        <tr>
                            <th class="ps-4" style="width: 90px;">ID</th>
                            <th>Category Name</th>
                            <th style="width: 170px;">Expense Usage</th>
                            <th style="width: 130px;">Status</th>
                            <th class="text-end pe-4" style="width: 150px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): ?>
                            <tr class="<?= ($cat['is_active'] == 0) ? 'opacity-75' : '' ?>">
                                <td class="ps-4 text-muted small tabular-nums">#<?= (int)$cat['id'] ?></td>
                                <td>
                                    <span class="fw-semibold text-dark small"><?= e($cat['category_name']) ?></span>
                                </td>
                                <td class="small text-muted tabular-nums">
                                    <?= (int)$cat['expense_usage_count'] ?> record(s)
                                </td>
                                <td>
                                    <?php if ($cat['is_active'] == 1): ?>
                                        <span class="badge bg-success-subtle text-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-4 text-nowrap">
                                    <div class="btn-group btn-group-sm">
                                        <button type="button" class="btn btn-light border btn-sm text-primary"
                                                onclick="openEditCategory(<?= (int)$cat['id'] ?>, '<?= e(addslashes($cat['category_name'])) ?>', <?= (int)$cat['is_active'] ?>)"
                                                title="Edit Category">
                                            <i class="bi bi-pencil-square"></i>
                                        </button>

                                        <form method="POST" action="<?= e(BASE_URL) ?>/categories/index.php" class="d-inline"
                                              onsubmit="return confirm('<?= ($cat['is_active'] == 1) ? 'Deactivate this category? Historical expenses will remain intact.' : 'Reactivate this category?' ?>');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle_category">
                                            <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>">
                                            <button type="submit" class="btn btn-light border btn-sm <?= ($cat['is_active'] == 1) ? 'text-warning' : 'text-success' ?>"
                                                    title="<?= ($cat['is_active'] == 1) ? 'Deactivate' : 'Activate' ?>">
                                                <i class="bi <?= ($cat['is_active'] == 1) ? 'bi-toggle-on' : 'bi-toggle-off' ?>"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>

        <!-- Pinned Summary Footer -->
        <div class="tte-ws-panel-footer">
            <span class="small fw-semibold text-muted">
                Showing <?= count($categories) ?> category(ies) &middot; Used across Shop, Town, and Caf&eacute;
            </span>
            <span class="small text-muted">
                <?= $activeCount ?> active &middot; <?= $inactiveCount ?> inactive
            </span>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL: ADD CATEGORY                                                     -->
<!-- ======================================================================= -->
<div class="modal fade" id="addCategoryModal" tabindex="-1" aria-labelledby="addCategoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-bottom py-3 px-4">
                <h5 class="modal-title fw-bold d-flex align-items-center gap-2 mb-0" id="addCategoryModalLabel" style="font-size: 1.05rem;">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary" style="width: 30px; height: 30px; font-size: 0.95rem;">
                        <i class="bi bi-plus-lg"></i>
                    </span>
                    <span>Add Expense Category</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form method="POST" action="<?= e(BASE_URL) ?>/categories/index.php" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_category">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label" for="add_cat_name">Category Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="add_cat_name" name="category_name" placeholder="e.g. Packaging & Bags, Electricity & Water" required>
                    </div>
                    <div class="small text-muted">
                        <i class="bi bi-info-circle me-1"></i>This category will be available across <strong>Shop</strong>, <strong>Town</strong>, and <strong>Caf&eacute;</strong>.
                    </div>
                </div>

                <div class="modal-footer border-top bg-light-subtle px-4 py-3">
                    <button type="button" class="btn btn-light border btn-sm px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-check-circle me-1"></i> Save Category
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL: EDIT CATEGORY                                                    -->
<!-- ======================================================================= -->
<div class="modal fade" id="editCategoryModal" tabindex="-1" aria-labelledby="editCategoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-bottom py-3 px-4">
                <h5 class="modal-title fw-bold d-flex align-items-center gap-2 mb-0" id="editCategoryModalLabel" style="font-size: 1.05rem;">
                    <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary" style="width: 30px; height: 30px; font-size: 0.95rem;">
                        <i class="bi bi-pencil-square"></i>
                    </span>
                    <span>Edit Expense Category</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form method="POST" action="<?= e(BASE_URL) ?>/categories/index.php" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_category">
                <input type="hidden" name="category_id" id="edit_cat_id">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label" for="edit_cat_name">Category Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="edit_cat_name" name="category_name" required>
                    </div>
                    <div>
                        <label class="form-label" for="edit_cat_active">Status</label>
                        <select class="form-select" id="edit_cat_active" name="is_active">
                            <option value="1">Active (Available in expense forms)</option>
                            <option value="0">Inactive (Hidden from new entries)</option>
                        </select>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light-subtle px-4 py-3">
                    <button type="button" class="btn btn-light border btn-sm px-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-check-circle me-1"></i> Update Category
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const addModal = document.getElementById('addCategoryModal');
    if (addModal) {
        addModal.addEventListener('shown.bs.modal', () => {
            const inp = document.getElementById('add_cat_name');
            if (inp) inp.focus();
        });
    }
});

function openEditCategory(id, name, isActive) {
    document.getElementById('edit_cat_id').value = id;
    document.getElementById('edit_cat_name').value = name;
    document.getElementById('edit_cat_active').value = isActive;
    const modal = new bootstrap.Modal(document.getElementById('editCategoryModal'));
    modal.show();
}
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
