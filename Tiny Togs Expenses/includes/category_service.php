<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Stage 7: Category & Subcategory Management Service
 * Strict per-division separation, duplicate checks, and audit trails
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/expense_service.php';

/**
 * Fetch all unified categories (shared across Shop, Town, and Café) with usage counts
 *
 * @param bool $activeOnly
 * @param string|null $search
 * @param string|null $statusFilter ('active'|'inactive'|null)
 * @return array
 */
function get_all_categories(bool $activeOnly = false, ?string $search = null, ?string $statusFilter = null): array {
    $db = getDb();

    $where = ["1 = 1"];
    $params = [];

    if ($activeOnly || $statusFilter === 'active') {
        $where[] = "c.is_active = 1";
    } elseif ($statusFilter === 'inactive') {
        $where[] = "c.is_active = 0";
    }

    if (!empty($search)) {
        $where[] = "c.category_name LIKE :search";
        $params[':search'] = trim($search) . '%';
        // Fallback to substring match only when needed, or allow full search:
        $params[':search'] = '%' . trim($search) . '%';
    }

    $whereSql = implode(' AND ', $where);

    $sql = "
        SELECT 
            c.id, 
            c.division_id, 
            c.category_name, 
            c.is_active, 
            c.created_at, 
            c.updated_at,
            COUNT(DISTINCT s.id) AS subcategory_count,
            COUNT(DISTINCT e.id) AS expense_usage_count
        FROM expense_categories c
        LEFT JOIN expense_subcategories s ON s.category_id = c.id
        LEFT JOIN expenses e ON e.category_id = c.id AND e.deleted_at IS NULL
        WHERE {$whereSql}
        GROUP BY c.id, c.division_id, c.category_name, c.is_active, c.created_at, c.updated_at
        ORDER BY c.is_active DESC, c.category_name ASC
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * Backwards-compatible wrapper returning unified categories
 */
function get_categories_for_division(int $divisionId, bool $activeOnly = false, ?string $search = null): array {
    return get_all_categories($activeOnly, $search);
}

/**
 * Add a new unified category (shared across Shop, Town, and Café)
 *
 * @param int $divisionId (optional, kept for backwards compatibility; stored as NULL)
 * @param string $categoryName
 * @return array ['success' => bool, 'id' => int|null, 'message' => string]
 */
function create_category(int $divisionId, string $categoryName): array {
    $name = clean_input($categoryName);
    if (empty($name)) {
        return ['success' => false, 'message' => 'Category name cannot be empty.'];
    }

    if (mb_strlen($name) < 2) {
        return ['success' => false, 'message' => 'Category name must be at least 2 characters long.'];
    }

    $db = getDb();

    // Check for duplicate category name globally across all divisions
    $stmtDup = $db->prepare("
        SELECT id FROM expense_categories 
        WHERE LOWER(category_name) = LOWER(:name) AND is_active = 1
        LIMIT 1
    ");
    $stmtDup->execute([':name' => $name]);
    if ($stmtDup->fetch()) {
        return ['success' => false, 'message' => "An active category named '{$name}' already exists."];
    }

    $db->beginTransaction();
    try {
        $stmt = $db->prepare("
            INSERT INTO expense_categories (division_id, category_name, is_active, created_at) 
            VALUES (NULL, :name, 1, NOW())
        ");
        $stmt->execute([':name' => $name]);
        $newId = (int)$db->lastInsertId();

        log_audit_action('CREATE_CATEGORY', 'categories', $newId, null, [
            'division_id'   => null,
            'category_name' => $name,
            'is_active'     => 1
        ]);

        $db->commit();
        return ['success' => true, 'id' => $newId, 'message' => "Category '{$name}' created successfully."];
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Error creating category: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
    }
}

function create_shared_category(string $categoryName): array {
    return create_category(0, $categoryName);
}

/**
 * Update an existing category
 *
 * @param int $categoryId
 * @param string $categoryName
 * @param int $isActive
 * @return array ['success' => bool, 'message' => string]
 */
function update_category(int $categoryId, string $categoryName, int $isActive): array {
    $name = clean_input($categoryName);
    if (empty($name)) {
        return ['success' => false, 'message' => 'Category name cannot be empty.'];
    }

    $activeVal = ($isActive == 1) ? 1 : 0;
    $db = getDb();

    // Fetch existing category
    $stmtExist = $db->prepare("SELECT id, division_id, category_name, is_active FROM expense_categories WHERE id = :id LIMIT 1");
    $stmtExist->execute([':id' => $categoryId]);
    $old = $stmtExist->fetch();

    if (!$old) {
        return ['success' => false, 'message' => 'Category record not found.'];
    }

    $divisionId = (int)$old['division_id'];

    // Check duplicate name globally if active
    if ($activeVal === 1) {
        $stmtDup = $db->prepare("
            SELECT id FROM expense_categories 
            WHERE LOWER(category_name) = LOWER(:name) AND id != :id AND is_active = 1
            LIMIT 1
        ");
        $stmtDup->execute([':name' => $name, ':id' => $categoryId]);
        if ($stmtDup->fetch()) {
            return ['success' => false, 'message' => "Another active category named '{$name}' already exists."];
        }
    }

    $db->beginTransaction();
    try {
        $stmtUpdate = $db->prepare("
            UPDATE expense_categories 
            SET category_name = :name, is_active = :active, updated_at = NOW() 
            WHERE id = :id
        ");
        $stmtUpdate->execute([
            ':name'   => $name,
            ':active' => $activeVal,
            ':id'     => $categoryId
        ]);

        log_audit_action('UPDATE_CATEGORY', 'categories', $categoryId, $old, [
            'category_name' => $name,
            'is_active'     => $activeVal
        ]);

        $db->commit();
        return ['success' => true, 'message' => "Category '{$name}' updated successfully."];
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Error updating category: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
    }
}

/**
 * Toggle category active / inactive status
 *
 * @param int $categoryId
 * @return array ['success' => bool, 'is_active' => int, 'message' => string]
 */
function toggle_category_status(int $categoryId): array {
    $db = getDb();

    $stmt = $db->prepare("SELECT id, category_name, is_active, division_id FROM expense_categories WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $categoryId]);
    $cat = $stmt->fetch();

    if (!$cat) {
        return ['success' => false, 'message' => 'Category not found.'];
    }

    $newStatus = ($cat['is_active'] == 1) ? 0 : 1;
    $statusLabel = ($newStatus == 1) ? 'activated' : 'deactivated';

    // If activating, check duplicate active category name globally
    if ($newStatus === 1) {
        $stmtDup = $db->prepare("
            SELECT id FROM expense_categories 
            WHERE LOWER(category_name) = LOWER(:name) AND id != :id AND is_active = 1
            LIMIT 1
        ");
        $stmtDup->execute([':name' => $cat['category_name'], ':id' => $categoryId]);
        if ($stmtDup->fetch()) {
            return ['success' => false, 'message' => "Cannot activate: another active category with this name already exists."];
        }
    }

    $db->beginTransaction();
    try {
        $stmtUpdate = $db->prepare("UPDATE expense_categories SET is_active = :status, updated_at = NOW() WHERE id = :id");
        $stmtUpdate->execute([':status' => $newStatus, ':id' => $categoryId]);

        log_audit_action('TOGGLE_CATEGORY_STATUS', 'categories', $categoryId, $cat, [
            'is_active' => $newStatus
        ]);

        $db->commit();
        return [
            'success'   => true, 
            'is_active' => $newStatus, 
            'message'   => "Category '{$cat['category_name']}' has been {$statusLabel}."
        ];
    } catch (Exception $e) {
        $db->rollBack();
        return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
    }
}

/**
 * Fetch subcategories under a specific parent category
 *
 * @param int $categoryId
 * @param bool $activeOnly
 * @return array
 */
function get_subcategories_for_category(int $categoryId, bool $activeOnly = false): array {
    $db = getDb();

    $where = ["s.category_id = :cat_id"];
    $params = [':cat_id' => $categoryId];

    if ($activeOnly) {
        $where[] = "s.is_active = 1";
    }

    $whereSql = implode(' AND ', $where);

    $sql = "
        SELECT 
            s.id, 
            s.category_id, 
            s.subcategory_name, 
            s.is_active, 
            s.created_at, 
            s.updated_at,
            COUNT(e.id) AS expense_usage_count
        FROM expense_subcategories s
        LEFT JOIN expenses e ON e.subcategory_id = s.id AND e.deleted_at IS NULL
        WHERE {$whereSql}
        GROUP BY s.id, s.category_id, s.subcategory_name, s.is_active, s.created_at, s.updated_at
        ORDER BY s.is_active DESC, s.subcategory_name ASC
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * Add a new subcategory under an existing parent category
 *
 * @param int $categoryId
 * @param string $subcategoryName
 * @return array ['success' => bool, 'id' => int|null, 'message' => string]
 */
function create_subcategory(int $categoryId, string $subcategoryName): array {
    $name = clean_input($subcategoryName);
    if (empty($name)) {
        return ['success' => false, 'message' => 'Subcategory name cannot be empty.'];
    }

    $db = getDb();

    // Verify parent category exists
    $stmtCat = $db->prepare("SELECT id, division_id, category_name FROM expense_categories WHERE id = :id LIMIT 1");
    $stmtCat->execute([':id' => $categoryId]);
    $cat = $stmtCat->fetch();
    if (!$cat) {
        return ['success' => false, 'message' => 'Parent category does not exist.'];
    }

    // Check duplicate subcategory name under the same parent category
    $stmtDup = $db->prepare("
        SELECT id FROM expense_subcategories 
        WHERE category_id = :cat_id AND LOWER(subcategory_name) = LOWER(:name) AND is_active = 1
        LIMIT 1
    ");
    $stmtDup->execute([':cat_id' => $categoryId, ':name' => $name]);
    if ($stmtDup->fetch()) {
        return ['success' => false, 'message' => "An active subcategory named '{$name}' already exists under this category."];
    }

    $db->beginTransaction();
    try {
        $stmt = $db->prepare("
            INSERT INTO expense_subcategories (category_id, subcategory_name, is_active, created_at) 
            VALUES (:cat_id, :name, 1, NOW())
        ");
        $stmt->execute([':cat_id' => $categoryId, ':name' => $name]);
        $subId = (int)$db->lastInsertId();

        log_audit_action('CREATE_SUBCATEGORY', 'subcategories', $subId, null, [
            'category_id'      => $categoryId,
            'subcategory_name' => $name,
            'is_active'        => 1
        ]);

        $db->commit();
        return ['success' => true, 'id' => $subId, 'message' => "Subcategory '{$name}' added to '{$cat['category_name']}'."];
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Error creating subcategory: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
    }
}

/**
 * Update an existing subcategory
 *
 * @param int $subcategoryId
 * @param string $subcategoryName
 * @param int $isActive
 * @return array
 */
function update_subcategory(int $subcategoryId, string $subcategoryName, int $isActive): array {
    $name = clean_input($subcategoryName);
    if (empty($name)) {
        return ['success' => false, 'message' => 'Subcategory name cannot be empty.'];
    }

    $activeVal = ($isActive == 1) ? 1 : 0;
    $db = getDb();

    $stmtExist = $db->prepare("SELECT id, category_id, subcategory_name, is_active FROM expense_subcategories WHERE id = :id LIMIT 1");
    $stmtExist->execute([':id' => $subcategoryId]);
    $old = $stmtExist->fetch();
    if (!$old) {
        return ['success' => false, 'message' => 'Subcategory not found.'];
    }

    $catId = (int)$old['category_id'];

    if ($activeVal === 1) {
        $stmtDup = $db->prepare("
            SELECT id FROM expense_subcategories 
            WHERE category_id = :cat_id AND LOWER(subcategory_name) = LOWER(:name) AND id != :id AND is_active = 1
            LIMIT 1
        ");
        $stmtDup->execute([':cat_id' => $catId, ':name' => $name, ':id' => $subcategoryId]);
        if ($stmtDup->fetch()) {
            return ['success' => false, 'message' => "Another active subcategory named '{$name}' already exists under this category."];
        }
    }

    $db->beginTransaction();
    try {
        $stmtUpdate = $db->prepare("
            UPDATE expense_subcategories 
            SET subcategory_name = :name, is_active = :active, updated_at = NOW() 
            WHERE id = :id
        ");
        $stmtUpdate->execute([
            ':name'   => $name,
            ':active' => $activeVal,
            ':id'     => $subcategoryId
        ]);

        log_audit_action('UPDATE_SUBCATEGORY', 'subcategories', $subcategoryId, $old, [
            'subcategory_name' => $name,
            'is_active'        => $activeVal
        ]);

        $db->commit();
        return ['success' => true, 'message' => "Subcategory '{$name}' updated successfully."];
    } catch (Exception $e) {
        $db->rollBack();
        return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
    }
}

/**
 * Toggle subcategory status
 *
 * @param int $subcategoryId
 * @return array
 */
function toggle_subcategory_status(int $subcategoryId): array {
    $db = getDb();

    $stmt = $db->prepare("SELECT id, category_id, subcategory_name, is_active FROM expense_subcategories WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $subcategoryId]);
    $sub = $stmt->fetch();
    if (!$sub) {
        return ['success' => false, 'message' => 'Subcategory not found.'];
    }

    $newStatus = ($sub['is_active'] == 1) ? 0 : 1;
    $statusLabel = ($newStatus == 1) ? 'activated' : 'deactivated';

    $db->beginTransaction();
    try {
        $stmtUpdate = $db->prepare("UPDATE expense_subcategories SET is_active = :status, updated_at = NOW() WHERE id = :id");
        $stmtUpdate->execute([':status' => $newStatus, ':id' => $subcategoryId]);

        log_audit_action('TOGGLE_SUBCATEGORY_STATUS', 'subcategories', $subcategoryId, $sub, [
            'is_active' => $newStatus
        ]);

        $db->commit();
        return [
            'success'   => true, 
            'is_active' => $newStatus, 
            'message'   => "Subcategory '{$sub['subcategory_name']}' has been {$statusLabel}."
        ];
    } catch (Exception $e) {
        $db->rollBack();
        return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
    }
}

/**
 * Fetch all active categories and their active subcategories for a division (for expense entry forms)
 *
 * @param int $divisionId
 * @return array
 */
function get_division_categories_tree(int $divisionId): array {
    $db = getDb();

    $stmt = $db->prepare("
        SELECT 
            c.id AS category_id,
            c.category_name,
            s.id AS subcategory_id,
            s.subcategory_name
        FROM expense_categories c
        LEFT JOIN expense_subcategories s ON s.category_id = c.id AND s.is_active = 1
        WHERE c.division_id = :div AND c.is_active = 1
        ORDER BY c.category_name ASC, s.subcategory_name ASC
    ");
    $stmt->execute([':div' => $divisionId]);
    $rows = $stmt->fetchAll();

    $tree = [];
    foreach ($rows as $r) {
        $catId = (int)$r['category_id'];
        if (!isset($tree[$catId])) {
            $tree[$catId] = [
                'id'            => $catId,
                'name'          => $r['category_name'],
                'subcategories' => []
            ];
        }
        if (!empty($r['subcategory_id'])) {
            $tree[$catId]['subcategories'][] = [
                'id'   => (int)$r['subcategory_id'],
                'name' => $r['subcategory_name']
            ];
        }
    }

    return array_values($tree);
}
