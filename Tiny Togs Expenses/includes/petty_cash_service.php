<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Petty Cash Management Service
 * Three completely independent petty cash funds: Shop (1), Town (2), Café (3)
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/expense_service.php';

/**
 * Resolve division name from ID
 *
 * @param int $divisionId
 * @return string
 */
function get_petty_cash_division_name(int $divisionId): string {
    return match ($divisionId) {
        1 => 'Shop',
        2 => 'Town',
        3 => 'Café',
        default => 'Unknown'
    };
}

/**
 * Fetch complete overview summary for a single division's petty cash fund
 *
 * @param int $divisionId (1=Shop, 2=Town, 3=Café)
 * @return array
 */
function get_petty_cash_summary_by_division(int $divisionId): array {
    $db = getDb();
    $divName = get_petty_cash_division_name($divisionId);

    // 1. Fetch opening balance setting for this division
    $stmtSetting = $db->prepare("
        SELECT id, division_id, opening_balance, opening_date, created_at, updated_at 
        FROM petty_cash_settings 
        WHERE division_id = :div_id
        LIMIT 1
    ");
    $stmtSetting->execute([':div_id' => $divisionId]);
    $setting = $stmtSetting->fetch();

    // 2. Fetch additions and expenses strictly for this division
    $stmtTotals = $db->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN transaction_type = 'Addition' THEN amount ELSE 0.00 END), 0.00) AS total_additions,
            COALESCE(SUM(CASE WHEN transaction_type = 'Expense' THEN amount ELSE 0.00 END), 0.00) AS total_expenses,
            COUNT(id) AS total_entries
        FROM petty_cash_transactions
        WHERE division_id = :div_id
    ");
    $stmtTotals->execute([':div_id' => $divisionId]);
    $totals = $stmtTotals->fetch();

    $additions = (float)($totals['total_additions'] ?? 0.00);
    $expenses  = (float)($totals['total_expenses'] ?? 0.00);

    if (!$setting) {
        return [
            'division_id'      => $divisionId,
            'division_name'    => $divName,
            'configured'       => false,
            'id'               => null,
            'opening_balance'  => 0.00,
            'opening_date'     => null,
            'created_at'       => null,
            'updated_at'       => null,
            'total_additions'  => $additions,
            'total_expenses'   => $expenses,
            'current_balance'  => $additions - $expenses,
            'total_entries'    => (int)($totals['total_entries'] ?? 0),
        ];
    }

    $openingBalance = (float)$setting['opening_balance'];
    $currentBalance = $openingBalance + $additions - $expenses;

    return [
        'division_id'      => $divisionId,
        'division_name'    => $divName,
        'configured'       => true,
        'id'               => (int)$setting['id'],
        'opening_balance'  => $openingBalance,
        'opening_date'     => $setting['opening_date'],
        'created_at'       => $setting['created_at'],
        'updated_at'       => $setting['updated_at'],
        'total_additions'  => $additions,
        'total_expenses'   => $expenses,
        'current_balance'  => $currentBalance,
        'total_entries'    => (int)($totals['total_entries'] ?? 0),
    ];
}

/**
 * Fetch independent petty cash summaries for all 3 divisions in a single batched query
 *
 * @return array<int, array> Indexed by division_id (1, 2, 3)
 */
function get_all_divisions_petty_cash_summaries(): array {
    $db = getDb();

    $sql = "
        SELECT 
            d.id AS division_id,
            d.name AS division_name,
            s.id AS setting_id,
            s.opening_balance,
            s.opening_date,
            s.created_at,
            s.updated_at,
            COALESCE(tx.total_additions, 0.00) AS total_additions,
            COALESCE(tx.total_expenses, 0.00) AS total_expenses,
            COALESCE(tx.total_entries, 0) AS total_entries
        FROM divisions d
        LEFT JOIN petty_cash_settings s ON s.division_id = d.id
        LEFT JOIN (
            SELECT 
                division_id,
                COALESCE(SUM(CASE WHEN transaction_type = 'Addition' THEN amount ELSE 0.00 END), 0.00) AS total_additions,
                COALESCE(SUM(CASE WHEN transaction_type = 'Expense' THEN amount ELSE 0.00 END), 0.00) AS total_expenses,
                COUNT(id) AS total_entries
            FROM petty_cash_transactions
            WHERE division_id IS NOT NULL
            GROUP BY division_id
        ) tx ON tx.division_id = d.id
        WHERE d.id IN (1, 2, 3)
        ORDER BY d.id ASC
    ";

    $rows = $db->query($sql)->fetchAll();
    $result = [];

    foreach ($rows as $row) {
        $divId = (int)$row['division_id'];
        $configured = ($row['setting_id'] !== null);
        $opening = $configured ? (float)$row['opening_balance'] : 0.00;
        $additions = (float)$row['total_additions'];
        $expenses = (float)$row['total_expenses'];

        $result[$divId] = [
            'division_id'      => $divId,
            'division_name'    => $row['division_name'],
            'configured'       => $configured,
            'id'               => $configured ? (int)$row['setting_id'] : null,
            'opening_balance'  => $opening,
            'opening_date'     => $row['opening_date'] ?? null,
            'created_at'       => $row['created_at'] ?? null,
            'updated_at'       => $row['updated_at'] ?? null,
            'total_additions'  => $additions,
            'total_expenses'   => $expenses,
            'current_balance'  => $opening + $additions - $expenses,
            'total_entries'    => (int)$row['total_entries'],
        ];
    }

    return $result;
}

/**
 * Check if there are any unattributed legacy shared petty cash records (division_id IS NULL)
 *
 * @return array ['has_legacy' => bool, 'legacy_settings_count' => int, 'legacy_tx_count' => int]
 */
function get_unassigned_legacy_petty_cash_stats(): array {
    $db = getDb();
    $settingsCount = (int)$db->query("SELECT COUNT(id) FROM petty_cash_settings WHERE division_id IS NULL")->fetchColumn();
    $txCount = (int)$db->query("SELECT COUNT(id) FROM petty_cash_transactions WHERE division_id IS NULL")->fetchColumn();

    return [
        'has_legacy'            => ($settingsCount > 0 || $txCount > 0),
        'legacy_settings_count' => $settingsCount,
        'legacy_tx_count'       => $txCount,
    ];
}

/**
 * Configure or update the opening balance for a specific division
 *
 * @param int $divisionId (1=Shop, 2=Town, 3=Café)
 * @param float $amount
 * @param string $date
 * @param string|null $reason
 * @return array ['success' => bool, 'message' => string]
 */
function set_division_opening_balance(int $divisionId, float $amount, string $date, ?string $reason = null): array {
    if (!in_array($divisionId, [1, 2, 3], true)) {
        return ['success' => false, 'message' => 'Please select a valid division (Shop, Town, or Café).'];
    }

    if ($amount < 0) {
        return ['success' => false, 'message' => 'Opening balance cannot be a negative amount.'];
    }

    if (empty($date) || !strtotime($date)) {
        return ['success' => false, 'message' => 'Please provide a valid opening date.'];
    }

    $formattedDate = date('Y-m-d', strtotime($date));
    $divName = get_petty_cash_division_name($divisionId);
    $db = getDb();

    $db->beginTransaction();
    try {
        // Lock existing setting for this division to prevent duplicate initial setup
        $stmtExisting = $db->prepare("
            SELECT id, division_id, opening_balance, opening_date 
            FROM petty_cash_settings 
            WHERE division_id = :div_id 
            LIMIT 1 
            FOR UPDATE
        ");
        $stmtExisting->execute([':div_id' => $divisionId]);
        $existing = $stmtExisting->fetch();

        if (!$existing) {
            $stmtInsert = $db->prepare("
                INSERT INTO petty_cash_settings (division_id, opening_balance, opening_date, created_at) 
                VALUES (:div_id, :amount, :date, NOW())
            ");
            $stmtInsert->execute([
                ':div_id' => $divisionId,
                ':amount' => $amount,
                ':date'   => $formattedDate
            ]);
            $recordId = (int)$db->lastInsertId();

            log_audit_action('SETUP_OPENING_BALANCE', 'petty_cash_settings', $recordId, null, [
                'division_id'     => $divisionId,
                'opening_balance' => $amount,
                'opening_date'    => $formattedDate
            ]);

            $message = "{$divName} petty cash opening balance configured successfully.";
        } else {
            $recordId = (int)$existing['id'];
            $stmtUpdate = $db->prepare("
                UPDATE petty_cash_settings 
                SET opening_balance = :amount, opening_date = :date, updated_at = NOW() 
                WHERE id = :id AND division_id = :div_id
            ");
            $stmtUpdate->execute([
                ':amount' => $amount,
                ':date'   => $formattedDate,
                ':id'     => $recordId,
                ':div_id' => $divisionId
            ]);

            log_audit_action('UPDATE_OPENING_BALANCE', 'petty_cash_settings', $recordId, $existing, [
                'division_id'     => $divisionId,
                'opening_balance' => $amount,
                'opening_date'    => $formattedDate,
                'reason'          => clean_input($reason ?: 'Admin adjustment')
            ]);

            $message = "{$divName} petty cash opening balance updated successfully.";
        }

        $db->commit();
        return ['success' => true, 'message' => $message];
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Error setting petty cash opening balance for division {$divisionId}: " . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to save opening balance. Please try again.'];
    }
}

/**
 * Record a petty cash fund replenishment (Addition) for a specific division
 *
 * @param int $divisionId (1=Shop, 2=Town, 3=Café)
 * @param string $date
 * @param float $amount
 * @param string $description
 * @return array ['success' => bool, 'message' => string]
 */
function record_petty_cash_addition(int $divisionId, string $date, float $amount, string $description): array {
    if (!in_array($divisionId, [1, 2, 3], true)) {
        return ['success' => false, 'message' => 'Please select a valid division (Shop, Town, or Café).'];
    }

    if (empty($date) || !strtotime($date)) {
        return ['success' => false, 'message' => 'Please provide a valid transaction date.'];
    }

    if ($amount <= 0) {
        return ['success' => false, 'message' => 'Addition amount must be greater than zero.'];
    }

    $cleanDesc = clean_input($description);
    if (empty($cleanDesc)) {
        return ['success' => false, 'message' => 'Please provide a description for the replenishment.'];
    }

    $divName = get_petty_cash_division_name($divisionId);
    $summary = get_petty_cash_summary_by_division($divisionId);
    if (!$summary['configured']) {
        return ['success' => false, 'message' => "Please set up the opening balance for {$divName} Petty Cash before adding replenishment funds."];
    }

    $db = getDb();
    $formattedDate = date('Y-m-d', strtotime($date));

    $db->beginTransaction();
    try {
        $stmt = $db->prepare("
            INSERT INTO petty_cash_transactions (
                transaction_date, transaction_type, division_id, expense_id, description, amount, created_at
            ) VALUES (
                :date, 'Addition', :div_id, NULL, :description, :amount, NOW()
            )
        ");
        $stmt->execute([
            ':date'        => $formattedDate,
            ':div_id'      => $divisionId,
            ':description' => $cleanDesc,
            ':amount'      => $amount
        ]);
        $txId = (int)$db->lastInsertId();

        log_audit_action('ADD_REPLENISHMENT', 'petty_cash_transactions', $txId, null, [
            'division_id'      => $divisionId,
            'transaction_date' => $formattedDate,
            'amount'           => $amount,
            'description'      => $cleanDesc
        ]);

        $db->commit();
        return ['success' => true, 'message' => "{$divName} petty cash replenishment of Rs. " . format_currency($amount) . " added successfully."];
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Error recording petty cash addition for division {$divisionId}: " . $e->getMessage());
        return ['success' => false, 'message' => 'Unable to record replenishment. Please try again.'];
    }
}

/**
 * Fetch paginated transaction history ledger with independent per-division running balance
 *
 * @param array $filters
 * @param int $limit
 * @param int $offset
 * @return array ['items' => array, 'total_count' => int, 'filtered_additions' => float, 'filtered_expenses' => float]
 */
function get_petty_cash_ledger_paginated(array $filters = [], int $limit = 20, int $offset = 0): array {
    $db = getDb();

    // Build filter conditions
    $whereConditions = [];
    $params = [];

    if (!empty($filters['from_date'])) {
        $whereConditions[] = "l.transaction_date >= :from_date";
        $params[':from_date'] = $filters['from_date'];
    }

    if (!empty($filters['to_date'])) {
        $whereConditions[] = "l.transaction_date <= :to_date";
        $params[':to_date'] = $filters['to_date'];
    }

    if (!empty($filters['transaction_type']) && in_array($filters['transaction_type'], ['Addition', 'Expense'], true)) {
        $whereConditions[] = "l.transaction_type = :type";
        $params[':type'] = $filters['transaction_type'];
    }

    if (isset($filters['division_id']) && $filters['division_id'] !== '' && $filters['division_id'] !== null) {
        $divFilter = (int)$filters['division_id'];
        if (in_array($divFilter, [1, 2, 3], true)) {
            $whereConditions[] = "l.division_id = :div_id";
            $params[':div_id'] = $divFilter;
        }
    }

    $whereClause = !empty($whereConditions) ? " WHERE " . implode(' AND ', $whereConditions) : "";

    // Count total matching rows and sum amounts
    $countSql = "
        SELECT 
            COUNT(l.id) AS total_count,
            COALESCE(SUM(CASE WHEN l.transaction_type = 'Addition' THEN l.amount ELSE 0.00 END), 0.00) AS filtered_additions,
            COALESCE(SUM(CASE WHEN l.transaction_type = 'Expense' THEN l.amount ELSE 0.00 END), 0.00) AS filtered_expenses
        FROM petty_cash_transactions l
        {$whereClause}
    ";

    $stmtCount = $db->prepare($countSql);
    $stmtCount->execute($params);
    $agg = $stmtCount->fetch();

    $totalCount        = (int)($agg['total_count'] ?? 0);
    $filteredAdditions = (float)($agg['filtered_additions'] ?? 0.00);
    $filteredExpenses  = (float)($agg['filtered_expenses'] ?? 0.00);

    // Fetch Paginated Items with Independent Per-Division Running Balance via Window Function
    $querySql = "
        WITH ledger AS (
            SELECT 
                t.id, 
                t.transaction_date, 
                t.transaction_type, 
                t.division_id, 
                t.expense_id, 
                t.description, 
                t.amount, 
                t.created_at,
                (COALESCE(s.opening_balance, 0.00) + SUM(CASE WHEN t.transaction_type = 'Addition' THEN t.amount ELSE -t.amount END) 
                    OVER (PARTITION BY t.division_id ORDER BY t.transaction_date ASC, t.id ASC)) AS running_balance
            FROM petty_cash_transactions t
            LEFT JOIN petty_cash_settings s ON s.division_id = t.division_id
        )
        SELECT 
            l.id, 
            l.transaction_date, 
            l.transaction_type, 
            l.division_id, 
            l.expense_id, 
            l.description, 
            l.amount, 
            l.created_at,
            l.running_balance,
            d.name AS division_name,
            c.category_name,
            e.payee_name
        FROM ledger l
        LEFT JOIN divisions d ON d.id = l.division_id
        LEFT JOIN expenses e ON e.id = l.expense_id
        LEFT JOIN expense_categories c ON c.id = e.category_id
        {$whereClause}
        ORDER BY l.transaction_date DESC, l.id DESC
        LIMIT :limit OFFSET :offset
    ";

    $stmtItems = $db->prepare($querySql);
    foreach ($params as $k => $v) {
        $stmtItems->bindValue($k, $v);
    }
    $stmtItems->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmtItems->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmtItems->execute();

    return [
        'items'              => $stmtItems->fetchAll(),
        'total_count'        => $totalCount,
        'filtered_additions' => $filteredAdditions,
        'filtered_expenses'  => $filteredExpenses
    ];
}
