<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Stage 7: Dedicated Category & Subcategory Management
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

$db = getDb();

// -------------------------------------------------------------------------
// Resolve Active Division Tab
// -------------------------------------------------------------------------
$currentDiv = isset($_GET['division']) ? (int)$_GET['division'] : 1;
if ($currentDiv < 1 || $currentDiv > 3) {
    $currentDiv = 1;
}

$divisionNames = [
    1 => 'Shop',
    2 => 'Town',
    3 => 'Café'
];
$divisionName = $divisionNames[$currentDiv];

// -------------------------------------------------------------------------
// AJAX Requests: Get Subcategories for a Category
// -------------------------------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] === 'get_subcategories' && !empty($_GET['category_id'])) {
    header('Content-Type: application/json; charset=UTF-8');
    $catId = (int)$_GET['category_id'];
    $subcategories = get_subcategories_for_category($catId, false);
    echo json_encode(['success' => true, 'subcategories' => $subcategories]);
    exit;
}

// -------------------------------------------------------------------------
// Handle POST Requests (Create/Update Category & Subcategory, Toggles)
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($submittedToken)) {
        set_flash('danger', 'Security token expired or invalid. Please refresh the page and try again.');
        redirect('categories/index.php?division=' . $currentDiv);
    }

    $action = $_POST['action'] ?? '';

    // 1. Create Category
    if ($action === 'create_category') {
        $divId = (int)($_POST['division_id'] ?? $currentDiv);
        $name  = trim($_POST['category_name'] ?? '');
        $res   = create_category($divId, $name);
        set_flash($res['success'] ? 'success' : 'danger', $res['message']);
        redirect('categories/index.php?division=' . $divId);
    }

    // 2. Update Category
    elseif ($action === 'update_category') {
        $catId    = (int)($_POST['category_id'] ?? 0);
        $name     = trim($_POST['category_name'] ?? '');
        $isActive = isset($_POST['is_active']) ? (int)$_POST['is_active'] : 1;
        $divId    = (int)($_POST['division_id'] ?? $currentDiv);
        $res      = update_category($catId, $name, $isActive);
        set_flash($res['success'] ? 'success' : 'danger', $res['message']);
        redirect('categories/index.php?division=' . $divId);
    }

    // 3. Toggle Category Status
    elseif ($action === 'toggle_category_status') {
        $catId = (int)($_POST['category_id'] ?? 0);
        $res   = toggle_category_status($catId);
        set_flash($res['success'] ? 'success' : 'danger', $res['message']);
        redirect('categories/index.php?division=' . $currentDiv);
    }

    // 4. Create Subcategory
    elseif ($action === 'create_subcategory') {
        $catId = (int)($_POST['category_id'] ?? 0);
        $name  = trim($_POST['subcategory_name'] ?? '');
        $divId = (int)($_POST['division_id'] ?? $currentDiv);
        $res   = create_subcategory($catId, $name);
        set_flash($res['success'] ? 'success' : 'danger', $res['message']);
        redirect('categories/index.php?division=' . $divId);
    }

    // 5. Update Subcategory
    elseif ($action === 'update_subcategory') {
        $subId    = (int)($_POST['subcategory_id'] ?? 0);
        $name     = trim($_POST['subcategory_name'] ?? '');
        $isActive = isset($_POST['is_active']) ? (int)$_POST['is_active'] : 1;
        $divId    = (int)($_POST['division_id'] ?? $currentDiv);
        $res      = update_subcategory($subId, $name, $isActive);
        set_flash($res['success'] ? 'success' : 'danger', $res['message']);
        redirect('categories/index.php?division=' . $divId);
    }

    // 6. Toggle Subcategory Status
    elseif ($action === 'toggle_subcategory_status') {
        $subId = (int)($_POST['subcategory_id'] ?? 0);
        $res   = toggle_subcategory_status($subId);
        set_flash($res['success'] ? 'success' : 'danger', $res['message']);
        redirect('categories/index.php?division=' . $currentDiv);
    }
}

// -------------------------------------------------------------------------
// Load Categories for Active Division Tab
// -------------------------------------------------------------------------
$searchQuery = clean_input($_GET['search'] ?? null);
$categories = get_categories_for_division($currentDiv, false, $searchQuery);

// Compute counts
$activeCount = 0;
$inactiveCount = 0;
$totalSubcategories = 0;
foreach ($categories as $c) {
    if ($c['is_active'] == 1) {
        $activeCount++;
    } else {
        $inactiveCount++;
    }
    $totalSubcategories += (int)$c['subcategory_count'];
}

require __DIR__ . '/../includes/header.php';
?>

<!-- Page Header Toolbar -->
<div class="row align-items-center justify-content-between g-3 mb-4 pb-2 border-bottom">
    <div class="col-12 col-md-6">
        <div class="d-flex align-items-center gap-3">
            <div class="rounded-3 p-3 bg-primary-subtle text-primary" style="font-size: 1.6rem;">
                <i class="bi bi-tags-fill"></i>
            </div>
            <div>
                <h1 class="h3 fw-bold text-dark mb-1">Category &amp; Subcategory Management</h1>
                <p class="text-secondary small mb-0">
                    Configure operational expense categories and optional subcategories per division.
                </p>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-6 text-md-end">
        <button type="button" class="btn btn-primary d-inline-flex align-items-center gap-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
            <i class="bi bi-plus-circle-fill fs-6"></i>
            <span class="fw-medium">Add <?= e($divisionName) ?> Category</span>
        </button>
    </div>
</div>

<!-- Division Switcher Tabs -->
<ul class="nav nav-pills nav-fill bg-white p-2 rounded-3 border shadow-sm mb-4" role="tablist">
    <li class="nav-item">
        <a class="nav-link py-2 px-3 fw-semibold <?= ($currentDiv === 1) ? 'active bg-primary' : 'text-dark' ?>" href="?division=1">
            <i class="bi bi-shop me-2"></i>Shop Categories
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link py-2 px-3 fw-semibold <?= ($currentDiv === 2) ? 'active bg-primary' : 'text-dark' ?>" href="?division=2">
            <i class="bi bi-buildings me-2"></i>Town Categories
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link py-2 px-3 fw-semibold <?= ($currentDiv === 3) ? 'active bg-primary' : 'text-dark' ?>" href="?division=3">
            <i class="bi bi-cup-hot me-2"></i>Caf&eacute; Categories
        </a>
    </li>
</ul>

<!-- Metrics Cards for Current Division -->
<div class="row g-3 mb-4">
    <div class="col-12 col-sm-4">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Active Categories</div>
                    <div class="stat-value text-success"><?= number_format($activeCount) ?></div>
                    <div class="stat-subtext">Available in expense forms</div>
                </div>
                <div class="stat-icon bg-success-subtle text-success">
                    <i class="bi bi-check-circle-fill"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-4">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Inactive Categories</div>
                    <div class="stat-value text-secondary"><?= number_format($inactiveCount) ?></div>
                    <div class="stat-subtext">Archived from new entries</div>
                </div>
                <div class="stat-icon bg-light text-secondary">
                    <i class="bi bi-pause-circle"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-4">
        <div class="tte-stat-card">
            <div class="d-flex align-items-start justify-content-between">
                <div>
                    <div class="stat-title">Configured Subcategories</div>
                    <div class="stat-value text-primary"><?= number_format($totalSubcategories) ?></div>
                    <div class="stat-subtext">Optional child classifications</div>
                </div>
                <div class="stat-icon bg-primary-subtle text-primary">
                    <i class="bi bi-diagram-2"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Search & Filter Card -->
<div class="card tte-card mb-4">
    <div class="card-body py-3">
        <form method="GET" action="<?= e(BASE_URL) ?>/categories/index.php" class="row g-2 align-items-center">
            <input type="hidden" name="division" value="<?= $currentDiv ?>">
            <div class="col-12 col-md-9">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-light"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="Search <?= e($divisionName) ?> categories..." value="<?= e($searchQuery) ?>">
                </div>
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Search</button>
                <?php if (!empty($searchQuery)): ?>
                    <a href="?division=<?= $currentDiv ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Categories Table -->
<div class="card tte-card mb-4">
    <div class="tte-card-header d-flex justify-content-between align-items-center">
        <span class="fw-bold text-dark fs-6">
            <i class="bi <?= match($currentDiv) {
                1 => 'bi-shop text-info',
                2 => 'bi-buildings text-primary',
                3 => 'bi-cup-hot text-danger',
                default => 'bi-tags text-primary'
            } ?> me-2"></i><?= e($divisionName) ?> Expense Categories
        </span>
        <span class="badge bg-light text-secondary border">Total: <?= count($categories) ?></span>
    </div>

    <div class="card-body p-0">
        <?php if (empty($categories)): ?>
            <div class="text-center py-5">
                <div class="text-muted mb-2"><i class="bi bi-tags fs-1"></i></div>
                <h6 class="fw-semibold text-secondary">No Categories Found</h6>
                <p class="text-muted small mb-3">No categories exist for <?= e($divisionName) ?> matching your search query.</p>
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
                    <i class="bi bi-plus-circle me-1"></i> Add New Category
                </button>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3" style="width: 70px;">ID</th>
                            <th>Category Name</th>
                            <th>Subcategories</th>
                            <th>Expense Usage</th>
                            <th class="text-center" style="width: 110px;">Status</th>
                            <th class="text-end pe-3" style="width: 170px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($categories as $cat): ?>
                            <tr class="<?= ($cat['is_active'] == 0) ? 'table-light text-muted' : '' ?>">
                                <td class="ps-3 fw-bold text-muted small"><?= (int)$cat['id'] ?></td>
                                <td>
                                    <span class="fw-semibold <?= ($cat['is_active'] == 1) ? 'text-dark' : 'text-secondary text-decoration-line-through' ?>">
                                        <?= e($cat['category_name']) ?>
                                    </span>
                                </td>
                                <td>
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="openSubcategoryManager(<?= (int)$cat['id'] ?>, '<?= e(addslashes($cat['category_name'])) ?>')">
                                        <i class="bi bi-diagram-2 me-1"></i><?= (int)$cat['subcategory_count'] ?> Subcategories
                                    </button>
                                </td>
                                <td>
                                    <?php if ($cat['expense_usage_count'] > 0): ?>
                                        <span class="badge bg-light text-dark border">
                                            <i class="bi bi-receipt me-1 text-primary"></i><?= number_format($cat['expense_usage_count']) ?> record(s)
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted small">0 records</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if ($cat['is_active'] == 1): ?>
                                        <span class="badge bg-success-subtle text-success border border-success-subtle">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary border">Inactive</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end pe-3 text-nowrap">
                                    <div class="btn-group btn-group-sm">
                                        <!-- Quick Add Subcategory -->
                                        <button type="button" class="btn btn-outline-primary" onclick="openAddSubcategory(<?= (int)$cat['id'] ?>, '<?= e(addslashes($cat['category_name'])) ?>')" title="Add Subcategory">
                                            <i class="bi bi-node-plus"></i>
                                        </button>
                                        <!-- Edit Category -->
                                        <button type="button" class="btn btn-outline-secondary" onclick="openEditCategory(<?= (int)$cat['id'] ?>, '<?= e(addslashes($cat['category_name'])) ?>', <?= (int)$cat['is_active'] ?>)" title="Rename / Edit Category">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <!-- Toggle Status Form -->
                                        <form method="POST" action="<?= e(BASE_URL) ?>/categories/index.php?division=<?= $currentDiv ?>" class="d-inline" onsubmit="return confirm('<?= ($cat['is_active'] == 1) ? 'Deactivating this category will hide it from future expense entries while preserving all historical expenses. Proceed?' : 'Reactivate this category?' ?>');">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle_category_status">
                                            <input type="hidden" name="category_id" value="<?= (int)$cat['id'] ?>">
                                            <button type="submit" class="btn <?= ($cat['is_active'] == 1) ? 'btn-outline-warning' : 'btn-outline-success' ?>" title="<?= ($cat['is_active'] == 1) ? 'Deactivate Category' : 'Activate Category' ?>">
                                                <i class="bi <?= ($cat['is_active'] == 1) ? 'bi-toggle-on text-success fs-6' : 'bi-toggle-off text-muted fs-6' ?>"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL: ADD CATEGORY                                                     -->
<!-- ======================================================================= -->
<div class="modal fade" id="addCategoryModal" tabindex="-1" aria-labelledby="addCategoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold" id="addCategoryModalLabel">
                    <i class="bi bi-plus-circle text-primary me-2"></i>Add <?= e($divisionName) ?> Category
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <form method="POST" action="<?= e(BASE_URL) ?>/categories/index.php" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_category">
                <input type="hidden" name="division_id" value="<?= $currentDiv ?>">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label" for="add_cat_name">Category Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="add_cat_name" name="category_name" placeholder="e.g. Electricity &amp; Utilities, Delivery Costs" required autofocus>
                    </div>

                    <div class="alert alert-info py-2 small mb-0">
                        <i class="bi bi-info-circle me-1"></i>This category will be uniquely added to the <strong><?= e($divisionName) ?></strong> division.
                    </div>
                </div>

                <div class="modal-footer border-top bg-light py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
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
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold" id="editCategoryModalLabel">
                    <i class="bi bi-pencil-square text-primary me-2"></i>Edit Category
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <form method="POST" action="<?= e(BASE_URL) ?>/categories/index.php" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_category">
                <input type="hidden" name="division_id" value="<?= $currentDiv ?>">
                <input type="hidden" name="category_id" id="edit_category_id">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label" for="edit_cat_name">Category Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="edit_cat_name" name="category_name" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="edit_cat_status">Status</label>
                        <select class="form-select" id="edit_cat_status" name="is_active">
                            <option value="1">Active (Available for entry)</option>
                            <option value="0">Inactive (Hidden from entry, historical data preserved)</option>
                        </select>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-check-circle me-1"></i> Update Category
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL: ADD SUBCATEGORY                                                  -->
<!-- ======================================================================= -->
<div class="modal fade" id="addSubcategoryModal" tabindex="-1" aria-labelledby="addSubcategoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold" id="addSubcategoryModalLabel">
                    <i class="bi bi-node-plus text-primary me-2"></i>Add Subcategory
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <form method="POST" action="<?= e(BASE_URL) ?>/categories/index.php" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_subcategory">
                <input type="hidden" name="division_id" value="<?= $currentDiv ?>">
                <input type="hidden" name="category_id" id="add_sub_cat_id">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small text-muted">Parent Category</label>
                        <input type="text" class="form-control form-control-sm bg-light" id="add_sub_parent_name" readonly>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="add_sub_name">Subcategory Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="add_sub_name" name="subcategory_name" placeholder="e.g. Courier Charges, Colombo City Delivery" required autofocus>
                    </div>

                    <div class="alert alert-info py-2 small mb-0">
                        <i class="bi bi-info-circle me-1"></i>Subcategories are optional classifications in expense entry forms.
                    </div>
                </div>

                <div class="modal-footer border-top bg-light py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-check-circle me-1"></i> Save Subcategory
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL: MANAGE SUBCATEGORIES FOR PARENT CATEGORY                         -->
<!-- ======================================================================= -->
<div class="modal fade" id="manageSubcategoriesModal" tabindex="-1" aria-labelledby="manageSubcategoriesModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold" id="manageSubcategoriesModalLabel">
                    <i class="bi bi-diagram-2 text-primary me-2"></i>Subcategories for <span id="manage_parent_title" class="text-dark"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <div class="modal-body p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="small text-muted">Manage child classifications under this category</span>
                    <button type="button" class="btn btn-primary btn-sm" onclick="openAddSubcategoryFromManager()">
                        <i class="bi bi-plus-circle me-1"></i> Add New Subcategory
                    </button>
                </div>

                <div id="subcategories_list_container">
                    <div class="text-center py-4">
                        <div class="spinner-border text-primary" role="status"></div>
                    </div>
                </div>
            </div>

            <div class="modal-footer border-top bg-light py-2">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- ======================================================================= -->
<!-- MODAL: EDIT SUBCATEGORY                                                 -->
<!-- ======================================================================= -->
<div class="modal fade" id="editSubcategoryModal" tabindex="-1" aria-labelledby="editSubcategoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header border-bottom py-3">
                <h5 class="modal-title fw-bold" id="editSubcategoryModalLabel">
                    <i class="bi bi-pencil-square text-primary me-2"></i>Edit Subcategory
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            
            <form method="POST" action="<?= e(BASE_URL) ?>/categories/index.php" data-prevent-double-submit>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_subcategory">
                <input type="hidden" name="division_id" value="<?= $currentDiv ?>">
                <input type="hidden" name="subcategory_id" id="edit_sub_id">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label" for="edit_sub_name">Subcategory Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="edit_sub_name" name="subcategory_name" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="edit_sub_status">Status</label>
                        <select class="form-select" id="edit_sub_status" name="is_active">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="modal-footer border-top bg-light py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-check-circle me-1"></i> Update Subcategory
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let currentManagerCatId = 0;
let currentManagerCatName = '';

// Open Edit Category Modal
function openEditCategory(id, name, isActive) {
    document.getElementById('edit_category_id').value = id;
    document.getElementById('edit_cat_name').value = name;
    document.getElementById('edit_cat_status').value = isActive;
    const modal = new bootstrap.Modal(document.getElementById('editCategoryModal'));
    modal.show();
}

// Open Add Subcategory Modal
function openAddSubcategory(catId, catName) {
    document.getElementById('add_sub_cat_id').value = catId;
    document.getElementById('add_sub_parent_name').value = catName;
    document.getElementById('add_sub_name').value = '';
    const modal = new bootstrap.Modal(document.getElementById('addSubcategoryModal'));
    modal.show();
}

function openAddSubcategoryFromManager() {
    openAddSubcategory(currentManagerCatId, currentManagerCatName);
}

// Open Manage Subcategories Modal & Load via AJAX
function openSubcategoryManager(catId, catName) {
    currentManagerCatId = catId;
    currentManagerCatName = catName;
    document.getElementById('manage_parent_title').textContent = catName;
    const container = document.getElementById('subcategories_list_container');
    container.innerHTML = '<div class="text-center py-4"><div class="spinner-border text-primary" role="status"></div></div>';

    const modal = new bootstrap.Modal(document.getElementById('manageSubcategoriesModal'));
    modal.show();

    fetch('<?= e(BASE_URL) ?>/categories/index.php?action=get_subcategories&category_id=' + catId)
        .then(response => response.json())
        .then(data => {
            if (data.success && data.subcategories) {
                if (data.subcategories.length === 0) {
                    container.innerHTML = `
                        <div class="text-center py-4 bg-light rounded-3 border">
                            <i class="bi bi-diagram-2 text-muted fs-3 d-block mb-2"></i>
                            <span class="text-muted small">No subcategories created yet under <strong>${catName}</strong>.</span>
                        </div>
                    `;
                } else {
                    let html = `
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width: 50px;">ID</th>
                                        <th>Subcategory Name</th>
                                        <th>Usage</th>
                                        <th class="text-center">Status</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                    `;
                    data.subcategories.forEach(sub => {
                        const activeBadge = (sub.is_active == 1) 
                            ? '<span class="badge bg-success-subtle text-success">Active</span>' 
                            : '<span class="badge bg-secondary-subtle text-secondary">Inactive</span>';
                        
                        html += `
                            <tr>
                                <td class="text-muted small">${sub.id}</td>
                                <td class="fw-semibold text-dark">${sub.subcategory_name}</td>
                                <td class="small text-muted">${sub.expense_usage_count} record(s)</td>
                                <td class="text-center">${activeBadge}</td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="openEditSubcategory(${sub.id}, '${sub.subcategory_name.replace(/'/g, "\\'")}', ${sub.is_active})">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                </td>
                            </tr>
                        `;
                    });
                    html += `
                                </tbody>
                            </table>
                        </div>
                    `;
                    container.innerHTML = html;
                }
            } else {
                container.innerHTML = '<div class="alert alert-danger py-2 small">Failed to load subcategories.</div>';
            }
        })
        .catch(err => {
            container.innerHTML = '<div class="alert alert-danger py-2 small">Error loading subcategories.</div>';
        });
}

// Open Edit Subcategory Modal
function openEditSubcategory(subId, name, isActive) {
    document.getElementById('edit_sub_id').value = subId;
    document.getElementById('edit_sub_name').value = name;
    document.getElementById('edit_sub_status').value = isActive;
    const modal = new bootstrap.Modal(document.getElementById('editSubcategoryModal'));
    modal.show();
}
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
