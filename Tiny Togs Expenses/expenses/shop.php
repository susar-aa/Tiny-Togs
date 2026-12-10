<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Stage 3: Dedicated Shop Expense Management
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

$divisionId = 1; // Shop
$pageTitle = 'Shop Expenses';
$activeNav = 'division_1';

$db = getDb();

// -------------------------------------------------------------------------
// AJAX Request: Get Expense Data for View / Edit Modal & Audit History
// -------------------------------------------------------------------------
if (isset($_GET['action']) && $_GET['action'] === 'get_expense' && !empty($_GET['id'])) {
    header('Content-Type: application/json; charset=UTF-8');
    $expId = (int)$_GET['id'];
    $item = get_shop_expense_by_id($expId, $divisionId);
    if ($item) {
        $history = get_expense_edit_history($db, $expId);
        echo json_encode(['success' => true, 'expense' => $item, 'history' => $history]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Expense record not found.']);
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
    $action = $_POST['action'] ?? '';

    if ($action === 'quick_create_category') {
        header('Content-Type: application/json; charset=UTF-8');
        if (!verify_csrf_token($submittedToken)) {
            echo json_encode(['success' => false, 'message' => 'Security token expired. Please refresh.']);
            exit;
        }
        $catName = trim($_POST['category_name'] ?? '');
        $res = create_category($divisionId, $catName);
        if ($res['success']) {
            echo json_encode(['success' => true, 'category' => ['id' => (int)$res['id'], 'category_name' => clean_input($catName)]]);
        } else {
            echo json_encode(['success' => false, 'message' => $res['message']]);
        }
        exit;
    }

    if (!verify_csrf_token($submittedToken)) {
        set_flash('danger', 'Security token expired or invalid. Please refresh the page and try again.');
        redirect('expenses/shop.php');
    }

    // 1. CREATE ACTION
    if ($action === 'create') {
        $result = create_shop_expense($_POST, $divisionId);
        if ($result['success']) {
            set_flash('success', $result['message']);
            redirect('expenses/shop.php');
        } else {
            set_flash('danger', $result['message']);
            $formErrors = $result['errors'] ?? [];
            $oldFormData = $_POST;
        }
    }

    // 2. UPDATE ACTION
    elseif ($action === 'update') {
        $expenseId = (int)($_POST['expense_id'] ?? 0);
        $result = update_shop_expense($expenseId, $_POST, $divisionId);
        if ($result['success']) {
            set_flash('success', $result['message']);
            redirect('expenses/shop.php');
        } else {
            set_flash('danger', $result['message']);
            $formErrors = $result['errors'] ?? [];
            $oldFormData = $_POST;
        }
    }

    // 3. DELETE (SOFT) ACTION
    elseif ($action === 'delete') {
        $expenseId = (int)($_POST['expense_id'] ?? 0);
        $result = soft_delete_shop_expense($expenseId, $divisionId);
        if ($result['success']) {
            set_flash('success', $result['message']);
        } else {
            set_flash('danger', $result['message']);
        }
        redirect('expenses/shop.php');
    }
}

// -------------------------------------------------------------------------
// Load Active Unified Categories
// -------------------------------------------------------------------------
$stmtCats = $db->query("
    SELECT id, category_name 
    FROM expense_categories 
    WHERE is_active = 1 
    ORDER BY category_name ASC
");
$shopCategories = $stmtCats->fetchAll();

// -------------------------------------------------------------------------
// Filters & Pagination Handling
// -------------------------------------------------------------------------
$selectedMonth = clean_input($_GET['month'] ?? '');
$fromDate = clean_input($_GET['from_date'] ?? null);
$toDate = clean_input($_GET['to_date'] ?? null);
if (!empty($selectedMonth) && preg_match('/^\d{4}-\d{2}$/', $selectedMonth) && empty($fromDate) && empty($toDate)) {
    $fromDate = $selectedMonth . '-01';
    $toDate = date('Y-m-t', strtotime($fromDate));
}

$filters = [
    'from_date'      => $fromDate,
    'to_date'        => $toDate,
    'category_id'    => isset($_GET['category_id']) && $_GET['category_id'] !== '' ? (int)$_GET['category_id'] : null,
    'payment_method' => clean_input($_GET['payment_method'] ?? null),
    'search_desc'    => clean_input($_GET['search_desc'] ?? null),
    'search_payee'   => clean_input($_GET['search_payee'] ?? null)
];

$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 15;
$offset = ($page - 1) * $limit;

// Fetch Paginated Expenses & Aggregates
$expenseListing = get_shop_expenses_paginated($divisionId, $filters, $limit, $offset);
$expenses = $expenseListing['items'];
$totalCount = $expenseListing['total_count'];
$filteredTotalAmount = $expenseListing['total_amount'];
$totalPages = ceil($totalCount / $limit);

// Shop Top Metrics (Today & Month)
$metrics = get_shop_summary_metrics($divisionId);

// Shop Petty Cash Balance Status
$pettyCashStatus = get_available_petty_cash_balance($divisionId, null);

$exportQueryStr = '?' . http_build_query(array_merge(['report' => 'shop'], array_filter($filters)));

require __DIR__ . '/../includes/header.php';
?>

<?php require __DIR__ . '/../includes/division_workspace_view.php'; ?>

<?php require __DIR__ . '/../includes/division_modals_view.php'; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>

