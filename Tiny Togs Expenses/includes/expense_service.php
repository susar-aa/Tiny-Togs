<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Core Expense Management Service (Transactions, Validation, Petty Cash & Audit Trails)
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/session.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/audit_service.php';

/**
 * Get available petty cash balance for a specific division, optionally excluding an existing expense deduction
 *
 * @param int $divisionId (1=Shop, 2=Town, 3=Café)
 * @param int|null $excludeExpenseId
 * @return array ['configured' => bool, 'balance' => float, 'opening_balance' => float, 'division_id' => int]
 */
function get_available_petty_cash_balance(int $divisionId, ?int $excludeExpenseId = null): array {
    if (!in_array($divisionId, [1, 2, 3], true)) {
        return [
            'configured'      => false,
            'balance'         => 0.00,
            'opening_balance' => 0.00,
            'division_id'     => $divisionId
        ];
    }

    $db = getDb();

    // 1. Fetch opening setting for this specific division
    $stmtSetting = $db->prepare("
        SELECT id, opening_balance, opening_date 
        FROM petty_cash_settings 
        WHERE division_id = :div_id
        LIMIT 1
    ");
    $stmtSetting->execute([':div_id' => $divisionId]);
    $setting = $stmtSetting->fetch();

    if (!$setting) {
        return [
            'configured'      => false,
            'balance'         => 0.00,
            'opening_balance' => 0.00,
            'division_id'     => $divisionId
        ];
    }

    $opening = (float)$setting['opening_balance'];

    // 2. Sum additions and deductions strictly for this division
    if ($excludeExpenseId !== null) {
        $sql = "
            SELECT 
                COALESCE(SUM(CASE WHEN transaction_type = 'Addition' THEN amount ELSE 0.00 END), 0.00) AS total_additions,
                COALESCE(SUM(CASE WHEN transaction_type = 'Expense' AND (expense_id IS NULL OR expense_id != :exclude_id) THEN amount ELSE 0.00 END), 0.00) AS total_expenses
            FROM petty_cash_transactions
            WHERE division_id = :div_id
        ";
        $stmtTx = $db->prepare($sql);
        $stmtTx->execute([
            ':div_id'     => $divisionId,
            ':exclude_id' => $excludeExpenseId
        ]);
    } else {
        $sql = "
            SELECT 
                COALESCE(SUM(CASE WHEN transaction_type = 'Addition' THEN amount ELSE 0.00 END), 0.00) AS total_additions,
                COALESCE(SUM(CASE WHEN transaction_type = 'Expense' THEN amount ELSE 0.00 END), 0.00) AS total_expenses
            FROM petty_cash_transactions
            WHERE division_id = :div_id
        ";
        $stmtTx = $db->prepare($sql);
        $stmtTx->execute([':div_id' => $divisionId]);
    }
    $tx = $stmtTx->fetch();

    $additions = (float)($tx['total_additions'] ?? 0.00);
    $expenses  = (float)($tx['total_expenses'] ?? 0.00);
    $available = $opening + $additions - $expenses;

    return [
        'configured'      => true,
        'balance'         => $available,
        'opening_balance' => $opening,
        'division_id'     => $divisionId
    ];
}

/**
 * Validate input data for an expense entry
 *
 * @param array $input
 * @param int $divisionId
 * @return array ['valid' => bool, 'errors' => array, 'data' => array]
 */
function validate_expense_input(array $input, int $divisionId = 1): array {
    $errors = [];
    $data = [];

    // 1. Expense Date
    $date = trim($input['expense_date'] ?? '');
    if (empty($date) || !strtotime($date)) {
        $errors['expense_date'] = 'Please select a valid expense date.';
    } else {
        $data['expense_date'] = date('Y-m-d', strtotime($date));
    }

    // 2. Category
    $categoryId = (int)($input['category_id'] ?? 0);
    $db = getDb();
    $stmtCat = $db->prepare("
        SELECT id, category_name 
        FROM expense_categories 
        WHERE id = :id AND division_id = :div AND is_active = 1 
        LIMIT 1
    ");
    $stmtCat->execute([':id' => $categoryId, ':div' => $divisionId]);
    $cat = $stmtCat->fetch();
    if (!$cat) {
        $errors['category_id'] = 'Please select a valid active category.';
    } else {
        $data['category_id'] = $categoryId;
    }

    // 3. Description
    $desc = clean_input($input['description'] ?? '');
    if (empty($desc)) {
        $errors['description'] = 'Please provide an expense description.';
    } elseif (mb_strlen($desc) < 3) {
        $errors['description'] = 'Description must be at least 3 characters.';
    } else {
        $data['description'] = $desc;
    }

    // 4. Amount
    $amountRaw = str_replace(',', '', trim($input['amount'] ?? ''));
    if (!is_numeric($amountRaw) || (float)$amountRaw <= 0) {
        $errors['amount'] = 'Please enter a valid amount greater than zero.';
    } else {
        $data['amount'] = round((float)$amountRaw, 2);
    }

    // 5. Payment Method
    $validMethods = ['Cash', 'Bank Transfer', 'Cheque', 'Petty Cash'];
    $method = trim($input['payment_method'] ?? '');
    if (!in_array($method, $validMethods, true)) {
        $errors['payment_method'] = 'Please select a valid payment method.';
    } else {
        $data['payment_method'] = $method;
    }

    // 6. Optional Payee Name
    $data['payee_name'] = clean_input($input['payee_name'] ?? null);
    if (empty($data['payee_name'])) {
        $data['payee_name'] = null;
    }

    // 7. Cheque details (Required only if payment_method is Cheque)
    if ($method === 'Cheque') {
        $chequeNo = clean_input($input['cheque_number'] ?? '');
        $bankName = clean_input($input['cheque_bank_name'] ?? '');
        $chequeDate = trim($input['cheque_date'] ?? '');

        if (empty($chequeNo)) {
            $errors['cheque_number'] = 'Cheque number is required when paying by Cheque.';
        }
        if (empty($bankName)) {
            $errors['cheque_bank_name'] = 'Bank name is required when paying by Cheque.';
        }
        if (empty($chequeDate) || !strtotime($chequeDate)) {
            $errors['cheque_date'] = 'A valid cheque date is required when paying by Cheque.';
        }

        $data['cheque_number']    = $chequeNo ?: null;
        $data['cheque_bank_name'] = $bankName ?: null;
        $data['cheque_date']      = !empty($chequeDate) ? date('Y-m-d', strtotime($chequeDate)) : null;
    } else {
        $data['cheque_number']    = null;
        $data['cheque_bank_name'] = null;
        $data['cheque_date']      = null;
    }

    // Subcategory is optional (do not require in entry form)
    $subcategoryId = !empty($input['subcategory_id']) ? (int)$input['subcategory_id'] : null;
    $data['subcategory_id'] = $subcategoryId;

    return [
        'valid'  => empty($errors),
        'errors' => $errors,
        'data'   => $data
    ];
}

/**
 * Create a new expense record in a database transaction
 *
 * @param array $input
 * @param int $divisionId
 * @return array ['success' => bool, 'expense_id' => int|null, 'message' => string]
 * @throws Exception
 */
function create_shop_expense(array $input, int $divisionId = 1): array {
    $validation = validate_expense_input($input, $divisionId);
    if (!$validation['valid']) {
        return [
            'success' => false,
            'errors'  => $validation['errors'],
            'message' => 'Please correct the highlighted form errors.'
        ];
    }

    $d = $validation['data'];
    $db = getDb();
    $divLabel = match ($divisionId) { 1 => 'Shop', 2 => 'Town', 3 => 'Café', default => 'Division' };

    $db->beginTransaction();
    try {
        // Lock & check division's Petty Cash balance inside transaction if paying via Petty Cash
        if ($d['payment_method'] === 'Petty Cash') {
            $stmtLock = $db->prepare("SELECT id FROM petty_cash_settings WHERE division_id = :div_id LIMIT 1 FOR UPDATE");
            $stmtLock->execute([':div_id' => $divisionId]);
            $pcState = get_available_petty_cash_balance($divisionId, null);

            if (!$pcState['configured']) {
                $db->rollBack();
                return [
                    'success' => false,
                    'errors'  => ['payment_method' => "{$divLabel} Petty Cash fund is not configured. Please initialize opening balance first."],
                    'message' => "{$divLabel} petty cash balance is not configured yet. Please configure the initial balance or select another payment method."
                ];
            }

            if ($pcState['balance'] < $d['amount']) {
                $db->rollBack();
                $availFmt = number_format($pcState['balance'], 2);
                $reqFmt = number_format($d['amount'], 2);
                return [
                    'success' => false,
                    'errors'  => ['amount' => "Insufficient {$divLabel} petty cash (Available: Rs. {$availFmt})."],
                    'message' => "Insufficient {$divLabel} petty cash balance. Available: Rs. {$availFmt}, Requested: Rs. {$reqFmt}. Transaction rejected."
                ];
            }
        }

        // 1. Insert into expenses
        $stmtExp = $db->prepare("
            INSERT INTO expenses (
                division_id, category_id, subcategory_id, expense_date, 
                description, amount, payment_method, payee_name, 
                cheque_number, cheque_bank_name, cheque_date, created_at
            ) VALUES (
                :division_id, :category_id, :subcategory_id, :expense_date, 
                :description, :amount, :payment_method, :payee_name, 
                :cheque_number, :cheque_bank_name, :cheque_date, NOW()
            )
        ");

        $stmtExp->execute([
            ':division_id'       => $divisionId,
            ':category_id'       => $d['category_id'],
            ':subcategory_id'    => $d['subcategory_id'],
            ':expense_date'      => $d['expense_date'],
            ':description'       => $d['description'],
            ':amount'            => $d['amount'],
            ':payment_method'    => $d['payment_method'],
            ':payee_name'        => $d['payee_name'],
            ':cheque_number'     => $d['cheque_number'],
            ':cheque_bank_name'  => $d['cheque_bank_name'],
            ':cheque_date'       => $d['cheque_date'],
        ]);

        $expenseId = (int)$db->lastInsertId();

        // 2. If Petty Cash, create exactly one corresponding ledger deduction
        if ($d['payment_method'] === 'Petty Cash') {
            $stmtPc = $db->prepare("
                INSERT INTO petty_cash_transactions (
                    transaction_date, transaction_type, division_id, expense_id, description, amount, created_at
                ) VALUES (
                    :tx_date, 'Expense', :division_id, :expense_id, :description, :amount, NOW()
                )
            ");
            $stmtPc->execute([
                ':tx_date'     => $d['expense_date'],
                ':division_id' => $divisionId,
                ':expense_id'  => $expenseId,
                ':description' => $d['description'],
                ':amount'      => $d['amount']
            ]);
        }

        // 3. Log audit record
        log_audit_action('CREATE', 'expenses', $expenseId, null, $d);

        $db->commit();
        return [
            'success'    => true,
            'expense_id' => $expenseId,
            'message'    => 'Shop expense recorded successfully.'
        ];
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Error creating shop expense: " . $e->getMessage());
        return [
            'success' => false,
            'message' => 'A database error occurred while saving the expense: ' . $e->getMessage()
        ];
    }
}

/**
 * Update an existing Shop expense in a database transaction
 *
 * @param int $expenseId
 * @param array $input
 * @param int $divisionId
 * @return array
 */
function update_shop_expense(int $expenseId, array $input, int $divisionId = 1): array {
    $db = getDb();

    // 1. Fetch existing expense
    $stmtExisting = $db->prepare("
        SELECT 
            id, division_id, category_id, subcategory_id, expense_date, 
            description, amount, payment_method, payee_name, 
            cheque_number, cheque_bank_name, cheque_date
        FROM expenses 
        WHERE id = :id AND division_id = :div AND deleted_at IS NULL
        LIMIT 1
    ");
    $stmtExisting->execute([':id' => $expenseId, ':div' => $divisionId]);
    $old = $stmtExisting->fetch();

    if (!$old) {
        return [
            'success' => false,
            'message' => 'Expense record not found or has already been removed.'
        ];
    }

    // 2. Validate input
    $validation = validate_expense_input($input, $divisionId);
    if (!$validation['valid']) {
        return [
            'success' => false,
            'errors'  => $validation['errors'],
            'message' => 'Please correct the highlighted form errors.'
        ];
    }

    $d = $validation['data'];

    $divLabel = match ($divisionId) { 1 => 'Shop', 2 => 'Town', 3 => 'Café', default => 'Division' };

    $db->beginTransaction();
    try {
        // 3. Lock & check division's Petty Cash rules inside transaction
        if ($d['payment_method'] === 'Petty Cash') {
            $stmtLock = $db->prepare("SELECT id FROM petty_cash_settings WHERE division_id = :div_id LIMIT 1 FOR UPDATE");
            $stmtLock->execute([':div_id' => $divisionId]);

            // Exclude current expense's deduction if it was previously Petty Cash
            $excludeId = ($old['payment_method'] === 'Petty Cash') ? $expenseId : null;
            $pcState = get_available_petty_cash_balance($divisionId, $excludeId);

            if (!$pcState['configured']) {
                $db->rollBack();
                return [
                    'success' => false,
                    'errors'  => ['payment_method' => "{$divLabel} Petty Cash fund is not configured."],
                    'message' => "{$divLabel} petty cash is not configured. Please initialize opening balance first."
                ];
            }

            if ($pcState['balance'] < $d['amount']) {
                $db->rollBack();
                $availFmt = number_format($pcState['balance'], 2);
                $reqFmt = number_format($d['amount'], 2);
                return [
                    'success' => false,
                    'errors'  => ['amount' => "Insufficient {$divLabel} petty cash (Available: Rs. {$availFmt})."],
                    'message' => "Insufficient {$divLabel} petty cash balance. Available: Rs. {$availFmt}, Requested: Rs. {$reqFmt}. Transaction rejected."
                ];
            }
        }

        // 4. Update the expense record
        $stmtUpdate = $db->prepare("
            UPDATE expenses SET 
                category_id       = :category_id,
                subcategory_id    = :subcategory_id,
                expense_date      = :expense_date,
                description       = :description,
                amount            = :amount,
                payment_method    = :payment_method,
                payee_name        = :payee_name,
                cheque_number     = :cheque_number,
                cheque_bank_name  = :cheque_bank_name,
                cheque_date       = :cheque_date,
                updated_at        = NOW()
            WHERE id = :id AND division_id = :div
        ");

        $stmtUpdate->execute([
            ':category_id'      => $d['category_id'],
            ':subcategory_id'   => $d['subcategory_id'],
            ':expense_date'     => $d['expense_date'],
            ':description'      => $d['description'],
            ':amount'           => $d['amount'],
            ':payment_method'   => $d['payment_method'],
            ':payee_name'       => $d['payee_name'],
            ':cheque_number'    => $d['cheque_number'],
            ':cheque_bank_name' => $d['cheque_bank_name'],
            ':cheque_date'      => $d['cheque_date'],
            ':id'               => $expenseId,
            ':div'              => $divisionId
        ]);

        // 5. Handle Petty Cash Transition
        if ($d['payment_method'] === 'Petty Cash') {
            if ($old['payment_method'] === 'Petty Cash') {
                // Update existing petty cash ledger deduction
                $stmtUpdatePc = $db->prepare("
                    UPDATE petty_cash_transactions SET 
                        transaction_date = :tx_date,
                        description      = :description,
                        amount           = :amount
                    WHERE expense_id = :expense_id
                ");
                $stmtUpdatePc->execute([
                    ':tx_date'     => $d['expense_date'],
                    ':description' => $d['description'],
                    ':amount'      => $d['amount'],
                    ':expense_id'  => $expenseId
                ]);
            } else {
                // Was not Petty Cash, now is: insert new petty cash transaction
                $stmtInsertPc = $db->prepare("
                    INSERT INTO petty_cash_transactions (
                        transaction_date, transaction_type, division_id, expense_id, description, amount, created_at
                    ) VALUES (
                        :tx_date, 'Expense', :division_id, :expense_id, :description, :amount, NOW()
                    )
                ");
                $stmtInsertPc->execute([
                    ':tx_date'     => $d['expense_date'],
                    ':division_id' => $divisionId,
                    ':expense_id'  => $expenseId,
                    ':description' => $d['description'],
                    ':amount'      => $d['amount']
                ]);
            }
        } else {
            // New method is NOT Petty Cash
            if ($old['payment_method'] === 'Petty Cash') {
                // Was Petty Cash previously: remove ledger deduction to restore balance
                $stmtDelPc = $db->prepare("DELETE FROM petty_cash_transactions WHERE expense_id = :expense_id");
                $stmtDelPc->execute([':expense_id' => $expenseId]);
            }
        }

        // 6. Log audit trail
        log_audit_action('UPDATE', 'expenses', $expenseId, $old, $d);

        $db->commit();
        return [
            'success' => true,
            'message' => 'Shop expense updated successfully.'
        ];
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Error updating shop expense: " . $e->getMessage());
        return [
            'success' => false,
            'message' => 'A database error occurred while updating the expense: ' . $e->getMessage()
        ];
    }
}

/**
 * Soft delete a Shop expense and revert any linked petty cash deduction
 *
 * @param int $expenseId
 * @param int $divisionId
 * @return array
 */
function soft_delete_shop_expense(int $expenseId, int $divisionId = 1): array {
    $db = getDb();

    // 1. Fetch existing expense
    $stmt = $db->prepare("
        SELECT id, division_id, amount, payment_method, description, expense_date 
        FROM expenses 
        WHERE id = :id AND division_id = :div AND deleted_at IS NULL
        LIMIT 1
    ");
    $stmt->execute([':id' => $expenseId, ':div' => $divisionId]);
    $old = $stmt->fetch();

    if (!$old) {
        return [
            'success' => false,
            'message' => 'Expense record not found or already deleted.'
        ];
    }

    $db->beginTransaction();
    try {
        // 2. If it was Petty Cash, remove the ledger transaction so balance is restored
        if ($old['payment_method'] === 'Petty Cash') {
            $stmtDelPc = $db->prepare("DELETE FROM petty_cash_transactions WHERE expense_id = :expense_id");
            $stmtDelPc->execute([':expense_id' => $expenseId]);
        }

        // 3. Mark soft deleted in expenses
        $stmtDelete = $db->prepare("UPDATE expenses SET deleted_at = NOW() WHERE id = :id");
        $stmtDelete->execute([':id' => $expenseId]);

        // 4. Audit log
        log_audit_action('DELETE (Soft)', 'expenses', $expenseId, $old, null);

        $db->commit();
        return [
            'success' => true,
            'message' => 'Expense removed successfully.'
        ];
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Error soft deleting shop expense: " . $e->getMessage());
        return [
            'success' => false,
            'message' => 'A database error occurred: ' . $e->getMessage()
        ];
    }
}

/**
 * Fetch Shop expense listing with filters, pagination, and total count
 *
 * @param int $divisionId
 * @param array $filters
 * @param int $limit
 * @param int $offset
 * @return array ['items' => array, 'total_count' => int, 'total_amount' => float]
 */
function get_shop_expenses_paginated(int $divisionId, array $filters = [], int $limit = 15, int $offset = 0): array {
    $db = getDb();

    $where = ["e.division_id = :div", "e.deleted_at IS NULL"];
    $params = [':div' => $divisionId];

    // Filter: Date Range
    if (!empty($filters['from_date'])) {
        $where[] = "e.expense_date >= :from_date";
        $params[':from_date'] = $filters['from_date'];
    }
    if (!empty($filters['to_date'])) {
        $where[] = "e.expense_date <= :to_date";
        $params[':to_date'] = $filters['to_date'];
    }

    // Filter: Category
    if (!empty($filters['category_id']) && (int)$filters['category_id'] > 0) {
        $where[] = "e.category_id = :cat_id";
        $params[':cat_id'] = (int)$filters['category_id'];
    }

    // Filter: Payment Method
    if (!empty($filters['payment_method'])) {
        $where[] = "e.payment_method = :pm";
        $params[':pm'] = $filters['payment_method'];
    }

    // Filter: Description Search (Avoid leading wildcard where possible or use parameterized LIKE)
    if (!empty($filters['search_desc'])) {
        $where[] = "e.description LIKE :search_desc";
        $params[':search_desc'] = '%' . trim($filters['search_desc']) . '%';
    }

    // Filter: Payee Search (Prefix match preferred for indexed lookup)
    if (!empty($filters['search_payee'])) {
        $where[] = "e.payee_name LIKE :search_payee";
        $params[':search_payee'] = trim($filters['search_payee']) . '%';
    }

    $whereSql = implode(' AND ', $where);

    // 1. Get Aggregations (Count & Sum) in one query
    $stmtCount = $db->prepare("
        SELECT COUNT(e.id) AS total_count, COALESCE(SUM(e.amount), 0.00) AS total_amount
        FROM expenses e
        WHERE {$whereSql}
    ");
    $stmtCount->execute($params);
    $aggregate = $stmtCount->fetch();
    $totalCount  = (int)($aggregate['total_count'] ?? 0);
    $totalAmount = (float)($aggregate['total_amount'] ?? 0.00);

    // 2. Fetch Paginated Records with explicit columns and JOINs
    $stmtItems = $db->prepare("
        SELECT 
            e.id, 
            e.division_id,
            e.category_id,
            e.subcategory_id,
            e.expense_date, 
            e.description, 
            e.amount, 
            e.payment_method, 
            e.payee_name,
            e.cheque_number,
            e.cheque_bank_name,
            e.cheque_date,
            e.created_at,
            c.category_name,
            s.subcategory_name
        FROM expenses e
        INNER JOIN expense_categories c ON c.id = e.category_id
        LEFT JOIN expense_subcategories s ON s.id = e.subcategory_id
        WHERE {$whereSql}
        ORDER BY e.expense_date DESC, e.id DESC
        LIMIT :limit OFFSET :offset
    ");

    foreach ($params as $k => $v) {
        $stmtItems->bindValue($k, $v);
    }
    $stmtItems->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmtItems->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmtItems->execute();

    return [
        'items'        => $stmtItems->fetchAll(),
        'total_count'  => $totalCount,
        'total_amount' => $totalAmount
    ];
}

/**
 * Fetch Shop Summary Metrics for top metric cards
 *
 * @param int $divisionId
 * @return array ['today_total' => float, 'month_total' => float, 'all_time_total' => float]
 */
function get_shop_summary_metrics(int $divisionId = 1): array {
    $db = getDb();
    $today = date('Y-m-d');
    $monthStart = date('Y-m-01');
    $monthEnd   = date('Y-m-t');

    $stmt = $db->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN expense_date = :today THEN amount ELSE 0.00 END), 0.00) AS today_total,
            COALESCE(SUM(CASE WHEN expense_date BETWEEN :month_start AND :month_end THEN amount ELSE 0.00 END), 0.00) AS month_total,
            COALESCE(SUM(amount), 0.00) AS all_time_total,
            COUNT(id) AS total_entries
        FROM expenses 
        WHERE division_id = :div AND deleted_at IS NULL
    ");

    $stmt->execute([
        ':div'         => $divisionId,
        ':today'       => $today,
        ':month_start' => $monthStart,
        ':month_end'   => $monthEnd
    ]);

    $res = $stmt->fetch();
    return [
        'today_total'    => (float)($res['today_total'] ?? 0.00),
        'month_total'    => (float)($res['month_total'] ?? 0.00),
        'all_time_total' => (float)($res['all_time_total'] ?? 0.00),
        'total_entries'  => (int)($res['total_entries'] ?? 0)
    ];
}

/**
 * Fetch a single expense by ID and division for viewing/editing
 *
 * @param int $expenseId
 * @param int $divisionId
 * @return array|null
 */
function get_shop_expense_by_id(int $expenseId, int $divisionId = 1): ?array {
    $db = getDb();

    $stmt = $db->prepare("
        SELECT 
            e.id, 
            e.division_id,
            e.category_id,
            e.subcategory_id,
            e.expense_date, 
            e.description, 
            e.amount, 
            e.payment_method, 
            e.payee_name,
            e.cheque_number,
            e.cheque_bank_name,
            e.cheque_date,
            e.created_at,
            e.updated_at,
            c.category_name,
            s.subcategory_name
        FROM expenses e
        INNER JOIN expense_categories c ON c.id = e.category_id
        LEFT JOIN expense_subcategories s ON s.id = e.subcategory_id
        WHERE e.id = :id AND e.division_id = :div AND e.deleted_at IS NULL
        LIMIT 1
    ");

    $stmt->execute([':id' => $expenseId, ':div' => $divisionId]);
    $item = $stmt->fetch();
    return $item ?: null;
}

/**
 * Town Division Convenience Wrappers (Division ID = 2)
 */
function create_town_expense(array $input): array {
    return create_shop_expense($input, 2);
}

function update_town_expense(int $expenseId, array $input): array {
    return update_shop_expense($expenseId, $input, 2);
}

function soft_delete_town_expense(int $expenseId): array {
    return soft_delete_shop_expense($expenseId, 2);
}

function get_town_expenses_paginated(array $filters = [], int $limit = 15, int $offset = 0): array {
    return get_shop_expenses_paginated(2, $filters, $limit, $offset);
}

function get_town_summary_metrics(): array {
    return get_shop_summary_metrics(2);
}

function get_town_expense_by_id(int $expenseId): ?array {
    return get_shop_expense_by_id($expenseId, 2);
}

/**
 * Café Division Convenience Wrappers (Division ID = 3)
 */
function create_cafe_expense(array $input): array {
    return create_shop_expense($input, 3);
}

function update_cafe_expense(int $expenseId, array $input): array {
    return update_shop_expense($expenseId, $input, 3);
}

function soft_delete_cafe_expense(int $expenseId): array {
    return soft_delete_shop_expense($expenseId, 3);
}

function get_cafe_expenses_paginated(array $filters = [], int $limit = 15, int $offset = 0): array {
    return get_shop_expenses_paginated(3, $filters, $limit, $offset);
}

function get_cafe_summary_metrics(): array {
    return get_shop_summary_metrics(3);
}

function get_cafe_expense_by_id(int $expenseId): ?array {
    return get_shop_expense_by_id($expenseId, 3);
}

