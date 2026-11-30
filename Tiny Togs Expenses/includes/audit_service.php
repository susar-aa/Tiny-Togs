<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Stage 10: Audit Service & History Tracking
 *
 * Complies with strict data protection, non-destructive audit retention,
 * and detailed tracking of changed fields, previous values, and updated values.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

/**
 * Enhanced Audit Logging Function
 *
 * @param string $action Action identifier (e.g. 'CREATE', 'UPDATE', 'DELETE (Soft)')
 * @param string $tableName Table / Module name (e.g. 'expenses', 'petty_cash_transactions', 'categories')
 * @param int $recordId Primary key of the affected record
 * @param mixed $oldValues Previous state before change
 * @param mixed $newValues New state after change
 * @param int|null $divisionId Division ID if applicable (1: Shop, 2: Town, 3: Café)
 * @param string|null $summary Human-readable summary of change
 * @param array|null $changedFields Explicit list of changed field names
 * @return int Inserted audit log ID
 */
function log_audit_action(
    string $action,
    string $tableName,
    int $recordId,
    $oldValues = null,
    $newValues = null,
    ?int $divisionId = null,
    ?string $summary = null,
    ?array $changedFields = null
): int {
    $db = getDb();
    $userId = $_SESSION['user_id'] ?? null;

    // Filter out sensitive authentication fields if present
    $sensitiveKeys = ['password', 'password_hash', 'token', 'csrf_token', 'cookie'];
    if (is_array($oldValues)) {
        foreach ($sensitiveKeys as $sk) {
            unset($oldValues[$sk]);
        }
    }
    if (is_array($newValues)) {
        foreach ($sensitiveKeys as $sk) {
            unset($newValues[$sk]);
        }
    }

    // Auto-detect division_id from values if not explicitly provided
    if ($divisionId === null) {
        if (is_array($newValues) && isset($newValues['division_id'])) {
            $divisionId = (int)$newValues['division_id'];
        } elseif (is_array($oldValues) && isset($oldValues['division_id'])) {
            $divisionId = (int)$oldValues['division_id'];
        }
    }

    // Auto-detect changed fields when updating
    if ($changedFields === null && is_array($oldValues) && is_array($newValues)) {
        $changedFields = [];
        foreach ($newValues as $k => $v) {
            if (in_array($k, ['created_at', 'updated_at', 'csrf_token'], true)) {
                continue;
            }
            if (array_key_exists($k, $oldValues)) {
                $oldVal = is_numeric($oldValues[$k]) ? (string)(float)$oldValues[$k] : (string)$oldValues[$k];
                $newVal = is_numeric($v) ? (string)(float)$v : (string)$v;
                if ($oldVal !== $newVal) {
                    $changedFields[] = $k;
                }
            }
        }
    }

    // Auto-generate human readable summary if not supplied
    if ($summary === null) {
        $summary = build_audit_summary($action, $tableName, $recordId, $oldValues, $newValues, $changedFields);
    }

    $stmt = $db->prepare("
        INSERT INTO audit_logs (
            user_id, action, table_name, record_id, division_id, changed_fields, summary, old_values, new_values, created_at
        ) VALUES (
            :user_id, :action, :table_name, :record_id, :division_id, :changed_fields, :summary, :old_values, :new_values, NOW()
        )
    ");

    $stmt->execute([
        ':user_id'        => $userId,
        ':action'         => $action,
        ':table_name'     => $tableName,
        ':record_id'      => $recordId,
        ':division_id'    => $divisionId,
        ':changed_fields' => !empty($changedFields) ? json_encode($changedFields, JSON_UNESCAPED_UNICODE) : null,
        ':summary'        => substr($summary, 0, 255),
        ':old_values'     => ($oldValues !== null) ? json_encode($oldValues, JSON_UNESCAPED_UNICODE) : null,
        ':new_values'     => ($newValues !== null) ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null,
    ]);

    return (int)$db->lastInsertId();
}

/**
 * Generate a descriptive, human-readable audit change summary
 */
function build_audit_summary(string $action, string $table, int $id, $old, $new, ?array $changedFields): string {
    switch ($action) {
        case 'CREATE':
            $desc = is_array($new) ? ($new['description'] ?? '') : '';
            $amt = is_array($new) && isset($new['amount']) ? ' (Rs. ' . number_format((float)$new['amount'], 2) . ')' : '';
            return "Created new {$table} #{$id}{$amt} - {$desc}";

        case 'UPDATE':
            if (!empty($changedFields)) {
                $parts = [];
                foreach ($changedFields as $f) {
                    if ($f === 'amount' && isset($old['amount'], $new['amount'])) {
                        $parts[] = 'Amount changed from ' . number_format((float)$old['amount'], 2) . ' to ' . number_format((float)$new['amount'], 2);
                    } elseif ($f === 'payment_method' && isset($old['payment_method'], $new['payment_method'])) {
                        $parts[] = 'Method changed from ' . $old['payment_method'] . ' to ' . $new['payment_method'];
                    } elseif ($f === 'expense_date' && isset($old['expense_date'], $new['expense_date'])) {
                        $parts[] = 'Date changed from ' . $old['expense_date'] . ' to ' . $new['expense_date'];
                    } else {
                        $parts[] = ucfirst(str_replace('_', ' ', $f)) . ' updated';
                    }
                }
                return implode('; ', $parts);
            }
            return "Updated {$table} record #{$id}";

        case 'DELETE (Soft)':
            $amt = is_array($old) && isset($old['amount']) ? ' (Amount: Rs. ' . number_format((float)$old['amount'], 2) . ')' : '';
            return "Soft-deleted expense #{$id}{$amt}";

        case 'CREATE_CATEGORY':
            $cat = is_array($new) ? ($new['category_name'] ?? '') : '';
            return "Created category '{$cat}'";

        case 'UPDATE_CATEGORY':
            $oldN = is_array($old) ? ($old['category_name'] ?? '') : '';
            $newN = is_array($new) ? ($new['category_name'] ?? '') : '';
            return "Renamed category from '{$oldN}' to '{$newN}'";

        case 'TOGGLE_CATEGORY_STATUS':
            $status = (is_array($new) && !empty($new['is_active'])) ? 'Activated' : 'Deactivated';
            return "{$status} category #{$id}";

        case 'CREATE_SUBCATEGORY':
            $sub = is_array($new) ? ($new['subcategory_name'] ?? '') : '';
            return "Created subcategory '{$sub}'";

        case 'UPDATE_SUBCATEGORY':
            $oldS = is_array($old) ? ($old['subcategory_name'] ?? '') : '';
            $newS = is_array($new) ? ($new['subcategory_name'] ?? '') : '';
            return "Renamed subcategory from '{$oldS}' to '{$newS}'";

        case 'TOGGLE_SUBCATEGORY_STATUS':
            $status = (is_array($new) && !empty($new['is_active'])) ? 'Activated' : 'Deactivated';
            return "{$status} subcategory #{$id}";

        case 'SETUP_OPENING_BALANCE':
            $amt = is_array($new) && isset($new['opening_balance']) ? number_format((float)$new['opening_balance'], 2) : '0.00';
            return "Configured initial petty cash opening balance of Rs. {$amt}";

        case 'UPDATE_OPENING_BALANCE':
            $oldA = is_array($old) && isset($old['opening_balance']) ? number_format((float)$old['opening_balance'], 2) : '0.00';
            $newA = is_array($new) && isset($new['opening_balance']) ? number_format((float)$new['opening_balance'], 2) : '0.00';
            return "Adjusted opening balance from Rs. {$oldA} to Rs. {$newA}";

        case 'ADD_REPLENISHMENT':
            $amt = is_array($new) && isset($new['amount']) ? number_format((float)$new['amount'], 2) : '0.00';
            return "Added petty cash replenishment of Rs. {$amt}";

        default:
            return "Action {$action} on {$table} #{$id}";
    }
}

/**
 * Fetch complete historical edit timeline for a specific expense
 *
 * @param PDO $pdo
 * @param int $expenseId
 * @return array
 */
function get_expense_edit_history(PDO $pdo, int $expenseId): array {
    $sql = "SELECT 
                a.id,
                a.user_id,
                COALESCE(u.full_name, u.username, 'System Administrator') AS admin_name,
                a.action,
                a.table_name,
                a.record_id,
                a.division_id,
                d.name AS division_name,
                a.changed_fields,
                a.summary,
                a.old_values,
                a.new_values,
                a.created_at
            FROM audit_logs a
            LEFT JOIN expense_users u ON a.user_id = u.id
            LEFT JOIN divisions d ON a.division_id = d.id
            WHERE a.table_name = 'expenses' 
              AND a.record_id = :expense_id
            ORDER BY a.created_at DESC, a.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([':expense_id' => $expenseId]);
    $entries = $stmt->fetchAll();

    foreach ($entries as &$entry) {
        $entry['changed_fields_array'] = !empty($entry['changed_fields']) ? json_decode($entry['changed_fields'], true) : [];
        $entry['old_values_data'] = !empty($entry['old_values']) ? json_decode($entry['old_values'], true) : null;
        $entry['new_values_data'] = !empty($entry['new_values']) ? json_decode($entry['new_values'], true) : null;
    }

    return $entries;
}

/**
 * Fetch server-side paginated audit logs with search and multi-criteria filters
 *
 * @param PDO $pdo
 * @param array $filters ['start_date', 'end_date', 'action', 'module', 'record_id', 'division_id', 'search']
 * @param int $page
 * @param int $perPage
 * @return array ['items' => array, 'total_count' => int, 'total_pages' => int, 'current_page' => int]
 */
function get_audit_logs_paginated(PDO $pdo, array $filters = [], int $page = 1, int $perPage = 25): array {
    $where = ["1=1"];
    $params = [];

    // Date range filter
    if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
        $where[] = "DATE(a.created_at) BETWEEN :start_date AND :end_date";
        $params['start_date'] = $filters['start_date'];
        $params['end_date']   = $filters['end_date'];
    }

    // Action filter
    if (!empty($filters['action'])) {
        $where[] = "a.action = :action";
        $params['action'] = $filters['action'];
    }

    // Module / Table filter
    if (!empty($filters['module'])) {
        $where[] = "a.table_name = :module";
        $params['module'] = $filters['module'];
    }

    // Record ID filter (Exact match)
    if (!empty($filters['record_id']) && (int)$filters['record_id'] > 0) {
        $where[] = "a.record_id = :record_id";
        $params['record_id'] = (int)$filters['record_id'];
    }

    // Division filter
    if (!empty($filters['division_id']) && (int)$filters['division_id'] > 0) {
        $where[] = "a.division_id = :division_id";
        $params['division_id'] = (int)$filters['division_id'];
    }

    // Search filter (Summary or Record ID)
    if (!empty($filters['search'])) {
        $search = trim($filters['search']);
        $where[] = "(a.summary LIKE :search_term OR a.action LIKE :search_prefix)";
        $params['search_term'] = '%' . $search . '%';
        $params['search_prefix'] = $search . '%';
    }

    $whereClause = implode(" AND ", $where);

    // Count Query
    $countSql = "SELECT COUNT(a.id) FROM audit_logs a WHERE {$whereClause}";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalCount = (int)$countStmt->fetchColumn();

    $perPage = max(10, min(100, $perPage));
    $totalPages = (int)ceil($totalCount / $perPage);
    if ($totalPages < 1) {
        $totalPages = 1;
    }
    $page = max(1, min($page, $totalPages));
    $offset = ($page - 1) * $perPage;

    // Explicit Column Selection with explicit JOINs
    $dataSql = "SELECT 
                    a.id,
                    a.user_id,
                    COALESCE(u.full_name, u.username, 'System Administrator') AS admin_name,
                    a.action,
                    a.table_name,
                    a.record_id,
                    a.division_id,
                    d.name AS division_name,
                    a.changed_fields,
                    a.summary,
                    a.old_values,
                    a.new_values,
                    a.created_at
                FROM audit_logs a
                LEFT JOIN expense_users u ON a.user_id = u.id
                LEFT JOIN divisions d ON a.division_id = d.id
                WHERE {$whereClause}
                ORDER BY a.created_at DESC, a.id DESC
                LIMIT :limit OFFSET :offset";

    $dataStmt = $pdo->prepare($dataSql);
    foreach ($params as $k => $v) {
        $dataStmt->bindValue(':' . $k, $v);
    }
    $dataStmt->bindValue(':limit', (int)$perPage, PDO::PARAM_INT);
    $dataStmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
    $dataStmt->execute();

    $items = $dataStmt->fetchAll();
    foreach ($items as &$item) {
        $item['changed_fields_array'] = !empty($item['changed_fields']) ? json_decode($item['changed_fields'], true) : [];
        $item['old_values_data'] = !empty($item['old_values']) ? json_decode($item['old_values'], true) : null;
        $item['new_values_data'] = !empty($item['new_values']) ? json_decode($item['new_values'], true) : null;
    }

    return [
        'items'        => $items,
        'total_count'  => $totalCount,
        'total_pages'  => $totalPages,
        'current_page' => $page,
        'per_page'     => $perPage,
        'offset'       => $offset,
    ];
}

/**
 * Fetch distinct module / table names from audit logs
 *
 * @param PDO $pdo
 * @return array
 */
function get_audit_distinct_modules(PDO $pdo): array {
    $stmt = $pdo->query("SELECT DISTINCT table_name FROM audit_logs WHERE table_name IS NOT NULL AND table_name != '' ORDER BY table_name ASC");
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Fetch distinct action types from audit logs
 *
 * @param PDO $pdo
 * @return array
 */
function get_audit_distinct_actions(PDO $pdo): array {
    $stmt = $pdo->query("SELECT DISTINCT action FROM audit_logs WHERE action IS NOT NULL AND action != '' ORDER BY action ASC");
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}
