<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Stage 6: Shared Petty Cash Management Service
 * Single shared fund across Shop, Town, and Café
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/expense_service.php';

/**
 * Fetch complete overview summary for the shared petty cash fund
 *
 * @return array
 */
function get_petty_cash_summary(): array {
    $db = getDb();

    // 1. Fetch opening balance setting
    $stmtSetting = $db->query("
        SELECT id, opening_balance, opening_date, created_at, updated_at 
        FROM petty_cash_settings 
        ORDER BY id DESC 
        LIMIT 1
    ");
    $setting = $stmtSetting->fetch();

    if (!$setting) {
        return [
            'configured'       => false,
            'opening_balance'  => 0.00,
            'opening_date'     => null,
            'total_additions'  => 0.00,
            'total_expenses'   => 0.00,
            'current_balance'  => 0.00,
            'total_entries'    => 0,
            'shop_expenses'    => 0.00,
            'town_expenses'    => 0.00,
            'cafe_expenses'    => 0.00,
        ];
    }

    $openingBalance = (float)$setting['opening_balance'];

    // 2. Fetch all transaction additions and expenses (batched single query)
    $stmtTotals = $db->query("
        SELECT 
            COALESCE(SUM(CASE WHEN transaction_type = 'Addition' THEN amount ELSE 0.00 END), 0.00) AS total_additions,
            COALESCE(SUM(CASE WHEN transaction_type = 'Expense' THEN amount ELSE 0.00 END), 0.00) AS total_expenses,
            COALESCE(SUM(CASE WHEN transaction_type = 'Expense' AND division_id = 1 THEN amount ELSE 0.00 END), 0.00) AS shop_expenses,
            COALESCE(SUM(CASE WHEN transaction_type = 'Expense' AND division_id = 2 THEN amount ELSE 0.00 END), 0.00) AS town_expenses,
            COALESCE(SUM(CASE WHEN transaction_type = 'Expense' AND division_id = 3 THEN amount ELSE 0.00 END), 0.00) AS cafe_expenses,
            COUNT(id) AS total_entries
        FROM petty_cash_transactions
    ");
    $totals = $stmtTotals->fetch();

    $additions = (float)($totals['total_additions'] ?? 0.00);
    $expenses  = (float)($totals['total_expenses'] ?? 0.00);
    $currentBalance = $openingBalance + $additions - $expenses;

    return [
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
        'shop_expenses'    => (float)($totals['shop_expenses'] ?? 0.00),
        'town_expenses'    => (float)($totals['town_expenses'] ?? 0.00),
        'cafe_expenses'    => (float)($totals['cafe_expenses'] ?? 0.00),
    ];
}

/**
 * Configure or update the initial shared opening balance
 *
 * @param float $amount
 * @param string $date
 * @param string|null $reason
 * @return array ['success' => bool, 'message' => string]
 */
function set_shared_opening_balance(float $amount, string $date, ?string $reason = null): array {
    if ($amount < 0) {
        return ['success' => false, 'message' => 'Opening balance cannot be a negative amount.'];
    }

    if (empty($date) || !strtotime($date)) {
        return ['success' => false, 'message' => 'Please provide a valid opening date.'];
    }

    $formattedDate = date('Y-m-d', strtotime($date));
    $db = getDb();

    // Check existing setting
    $stmtExisting = $db->query("SELECT id, opening_balance, opening_date FROM petty_cash_settings ORDER BY id DESC LIMIT 1");
    $existing = $stmtExisting->fetch();

    $db->beginTransaction();
    try {
        if (!$existing) {
            // First time initial setup
            $stmtInsert = $db->prepare("
                INSERT INTO petty_cash_settings (opening_balance, opening_date, created_at) 
                VALUES (:amount, :date, NOW())
            ");
            $stmtInsert->execute([
                ':amount' => $amount,
                ':date'   => $formattedDate
            ]);
            $recordId = (int)$db->lastInsertId();

            log_audit_action('SETUP_OPENING_BALANCE', 'petty_cash_settings', $recordId, null, [
                'opening_balance' => $amount,
                'opening_date'    => $formattedDate
            ]);

            $message = 'Initial shared petty cash opening balance configured successfully.';
        } else {
            // Update / correction of existing opening balance
            $recordId = (int)$existing['id'];
            $stmtUpdate = $db->prepare("
                UPDATE petty_cash_settings 
                SET opening_balance = :amount, opening_date = :date, updated_at = NOW() 
                WHERE id = :id
            ");
            $stmtUpdate->execute([
                ':amount' => $amount,
                ':date'   => $formattedDate,
                ':id'     => $recordId
            ]);

            log_audit_action('UPDATE_OPENING_BALANCE', 'petty_cash_settings', $recordId, $existing, [
                'opening_balance' => $amount,
                'opening_date'    => $formattedDate,
                'reason'          => clean_input($reason ?? 'Admin adjustment')
            ]);

            $message = 'Shared petty cash opening balance updated successfully.';
        }

        $db->commit();
        return ['success' => true, 'message' => $message];
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Error setting petty cash opening balance: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
    }
}

/**
 * Record a shared petty cash fund replenishment (Addition)
 *
 * @param string $date
 * @param float $amount
 * @param string $description
 * @return array ['success' => bool, 'message' => string]
 */
function record_petty_cash_addition(string $date, float $amount, string $description): array {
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

    $summary = get_petty_cash_summary();
    if (!$summary['configured']) {
        return ['success' => false, 'message' => 'Please set up the initial opening balance before adding replenishment funds.'];
    }

    $db = getDb();
    $formattedDate = date('Y-m-d', strtotime($date));

    $db->beginTransaction();
    try {
        $stmt = $db->prepare("
            INSERT INTO petty_cash_transactions (
                transaction_date, transaction_type, division_id, expense_id, description, amount, created_at
            ) VALUES (
                :date, 'Addition', NULL, NULL, :description, :amount, NOW()
            )
        ");
        $stmt->execute([
            ':date'        => $formattedDate,
            ':description' => $cleanDesc,
            ':amount'      => $amount
        ]);
        $txId = (int)$db->lastInsertId();

        log_audit_action('ADD_REPLENISHMENT', 'petty_cash_transactions', $txId, null, [
            'transaction_date' => $formattedDate,
            'amount'           => $amount,
            'description'      => $cleanDesc
        ]);

        $db->commit();
        return ['success' => true, 'message' => 'Petty cash replenishment of Rs. ' . format_currency($amount) . ' added successfully.'];
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Error recording petty cash addition: " . $e->getMessage());
        return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
    }
}

/**
 * Fetch paginated transaction history ledger with calculated running balance
 *
 * @param array $filters
 * @param int $limit
 * @param int $offset
 * @return array ['items' => array, 'total_count' => int, 'total_additions' => float, 'total_expenses' => float]
 */
function get_petty_cash_ledger_paginated(array $filters = [], int $limit = 20, int $offset = 0): array {
    $db = getDb();

    // 1. Fetch active opening balance
    $summary = get_petty_cash_summary();
    $openingBalance = $summary['opening_balance'];

    // 2. Build filter conditions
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

    if (isset($filters['division_id']) && $filters['division_id'] !== '') {
        if ($filters['division_id'] === 'none') {
            $whereConditions[] = "l.division_id IS NULL";
        } elseif ((int)$filters['division_id'] > 0) {
            $whereConditions[] = "l.division_id = :div_id";
            $params[':div_id'] = (int)$filters['division_id'];
        }
    }

    $whereClause = !empty($whereConditions) ? " WHERE " . implode(' AND ', $whereConditions) : "";

    // 3. Count total matching rows and sum amounts
    $countSql = "
        WITH ledger AS (
            SELECT 
                t.id, 
                t.transaction_date, 
                t.transaction_type, 
                t.division_id, 
                t.expense_id, 
                t.description, 
                t.amount, 
                t.created_at
            FROM petty_cash_transactions t
        )
        SELECT 
            COUNT(l.id) AS total_count,
            COALESCE(SUM(CASE WHEN l.transaction_type = 'Addition' THEN l.amount ELSE 0.00 END), 0.00) AS filtered_additions,
            COALESCE(SUM(CASE WHEN l.transaction_type = 'Expense' THEN l.amount ELSE 0.00 END), 0.00) AS filtered_expenses
        FROM ledger l
        {$whereClause}
    ";

    $stmtCount = $db->prepare($countSql);
    $stmtCount->execute($params);
    $agg = $stmtCount->fetch();

    $totalCount        = (int)($agg['total_count'] ?? 0);
    $filteredAdditions = (float)($agg['filtered_additions'] ?? 0.00);
    $filteredExpenses  = (float)($agg['filtered_expenses'] ?? 0.00);

    // 4. Fetch Paginated Items with Exact Historical Running Balance via Window Function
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
                ({$openingBalance} + SUM(CASE WHEN t.transaction_type = 'Addition' THEN t.amount ELSE -t.amount END) 
                    OVER (ORDER BY t.transaction_date ASC, t.id ASC)) AS running_balance
            FROM petty_cash_transactions t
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
