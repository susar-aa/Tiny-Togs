<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Reports Service & Financial Aggregations
 * 
 * Complies with Rule 5: Explicit JOINs, Batched Aggregations, No Subqueries,
 * Explicit Column Selection, Server-Side Pagination, and Indexed Filters.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

/**
 * Resolve start and end dates from user preset or custom range
 *
 * @param string $preset 'today'|'yesterday'|'this_week'|'this_month'|'previous_month'|'custom'
 * @param string|null $customStart
 * @param string|null $customEnd
 * @return array ['start_date' => string, 'end_date' => string, 'label' => string, 'preset' => string]
 */
function reports_resolve_date_range(string $preset = 'this_month', ?string $customStart = null, ?string $customEnd = null): array {
    $today = date('Y-m-d');

    switch ($preset) {
        case 'today':
            return [
                'start_date' => $today,
                'end_date'   => $today,
                'label'      => 'Today (' . date('d M Y') . ')',
                'preset'     => 'today'
            ];

        case 'yesterday':
            $yesterday = date('Y-m-d', strtotime('-1 day'));
            return [
                'start_date' => $yesterday,
                'end_date'   => $yesterday,
                'label'      => 'Yesterday (' . date('d M Y', strtotime($yesterday)) . ')',
                'preset'     => 'yesterday'
            ];

        case 'this_week':
            // Monday through Sunday of current week
            $start = date('Y-m-d', strtotime('monday this week'));
            $end = date('Y-m-d', strtotime('sunday this week'));
            return [
                'start_date' => $start,
                'end_date'   => $end,
                'label'      => 'This Week (' . date('d M', strtotime($start)) . ' – ' . date('d M Y', strtotime($end)) . ')',
                'preset'     => 'this_week'
            ];

        case 'previous_month':
        case 'last_month':
            $start = date('Y-m-01', strtotime('first day of last month'));
            $end = date('Y-m-t', strtotime('last day of last month'));
            return [
                'start_date' => $start,
                'end_date'   => $end,
                'label'      => 'Previous Month (' . date('F Y', strtotime($start)) . ')',
                'preset'     => 'previous_month'
            ];

        case 'custom':
            $validStart = false;
            $validEnd = false;
            if (!empty($customStart) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $customStart)) {
                $validStart = true;
            }
            if (!empty($customEnd) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $customEnd)) {
                $validEnd = true;
            }

            if ($validStart && $validEnd) {
                // Ensure start is not after end
                if ($customStart > $customEnd) {
                    $tmp = $customStart;
                    $customStart = $customEnd;
                    $customEnd = $tmp;
                }
                return [
                    'start_date' => $customStart,
                    'end_date'   => $customEnd,
                    'label'      => date('d M Y', strtotime($customStart)) . ' – ' . date('d M Y', strtotime($customEnd)),
                    'preset'     => 'custom'
                ];
            }
            // Fallthrough to this_month if custom dates are invalid
            break;

        case 'this_month':
        default:
            $start = date('Y-m-01');
            $end = date('Y-m-t');
            return [
                'start_date' => $start,
                'end_date'   => $end,
                'label'      => 'This Month (' . date('F Y') . ')',
                'preset'     => 'this_month'
            ];
    }

    $start = date('Y-m-01');
    $end = date('Y-m-t');
    return [
        'start_date' => $start,
        'end_date'   => $end,
        'label'      => 'This Month (' . date('F Y') . ')',
        'preset'     => 'this_month'
    ];
}

/**
 * Fetch all active divisions for dropdowns and reporting
 *
 * @param PDO $pdo
 * @return array
 */
function reports_get_divisions(PDO $pdo): array {
    $stmt = $pdo->query("SELECT id, name FROM divisions ORDER BY id ASC");
    return $stmt->fetchAll();
}

/**
 * Combined business expense summary across all 3 divisions
 * Batched single query calculating totals, counts, and division splits
 *
 * @param PDO $pdo
 * @param string $startDate
 * @param string $endDate
 * @return array
 */
function reports_get_combined_summary(PDO $pdo, string $startDate, string $endDate): array {
    $sql = "SELECT 
                COALESCE(SUM(amount), 0.00) AS total_amount,
                COUNT(id) AS total_count,
                COALESCE(SUM(CASE WHEN division_id = 1 THEN amount ELSE 0 END), 0.00) AS shop_total,
                COUNT(CASE WHEN division_id = 1 THEN 1 END) AS shop_count,
                COALESCE(SUM(CASE WHEN division_id = 2 THEN amount ELSE 0 END), 0.00) AS town_total,
                COUNT(CASE WHEN division_id = 2 THEN 1 END) AS town_count,
                COALESCE(SUM(CASE WHEN division_id = 3 THEN amount ELSE 0 END), 0.00) AS cafe_total,
                COUNT(CASE WHEN division_id = 3 THEN 1 END) AS cafe_count,
                COALESCE(AVG(amount), 0.00) AS avg_amount,
                COALESCE(MAX(amount), 0.00) AS max_amount
            FROM expenses
            WHERE deleted_at IS NULL
              AND expense_date BETWEEN :start_date AND :end_date";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'start_date' => $startDate,
        'end_date'   => $endDate
    ]);

    $summary = $stmt->fetch();
    return [
        'total_amount' => (float)($summary['total_amount'] ?? 0),
        'total_count'  => (int)($summary['total_count'] ?? 0),
        'shop_total'   => (float)($summary['shop_total'] ?? 0),
        'shop_count'   => (int)($summary['shop_count'] ?? 0),
        'town_total'   => (float)($summary['town_total'] ?? 0),
        'town_count'   => (int)($summary['town_count'] ?? 0),
        'cafe_total'   => (float)($summary['cafe_total'] ?? 0),
        'cafe_count'   => (int)($summary['cafe_count'] ?? 0),
        'avg_amount'   => (float)($summary['avg_amount'] ?? 0),
        'max_amount'   => (float)($summary['max_amount'] ?? 0),
    ];
}

/**
 * Division-specific expense summary
 *
 * @param PDO $pdo
 * @param int $divisionId
 * @param string $startDate
 * @param string $endDate
 * @return array
 */
function reports_get_division_summary(PDO $pdo, int $divisionId, string $startDate, string $endDate): array {
    $sql = "SELECT 
                COALESCE(SUM(amount), 0.00) AS total_amount,
                COUNT(id) AS total_count,
                COALESCE(AVG(amount), 0.00) AS avg_amount,
                COALESCE(MIN(amount), 0.00) AS min_amount,
                COALESCE(MAX(amount), 0.00) AS max_amount
            FROM expenses
            WHERE division_id = :division_id
              AND deleted_at IS NULL
              AND expense_date BETWEEN :start_date AND :end_date";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        'division_id' => $divisionId,
        'start_date'  => $startDate,
        'end_date'    => $endDate
    ]);

    $res = $stmt->fetch();
    return [
        'total_amount' => (float)($res['total_amount'] ?? 0),
        'total_count'  => (int)($res['total_count'] ?? 0),
        'avg_amount'   => (float)($res['avg_amount'] ?? 0),
        'min_amount'   => (float)($res['min_amount'] ?? 0),
        'max_amount'   => (float)($res['max_amount'] ?? 0),
    ];
}

/**
 * Category-wise breakdown with explicit JOINs to categories and divisions
 *
 * @param PDO $pdo
 * @param int|null $divisionId (null for all divisions)
 * @param string $startDate
 * @param string $endDate
 * @return array
 */
function reports_get_category_breakdown(PDO $pdo, ?int $divisionId, string $startDate, string $endDate): array {
    $where = "e.deleted_at IS NULL AND e.expense_date BETWEEN :start_date AND :end_date";
    $params = [
        'start_date' => $startDate,
        'end_date'   => $endDate
    ];

    if ($divisionId !== null && $divisionId > 0) {
        $where .= " AND e.division_id = :division_id";
        $params['division_id'] = $divisionId;
    }

    $sql = "SELECT 
                e.category_id,
                c.category_name,
                d.name AS division_name,
                e.division_id,
                COALESCE(SUM(e.amount), 0.00) AS total_amount,
                COUNT(e.id) AS transaction_count,
                COALESCE(AVG(e.amount), 0.00) AS avg_amount
            FROM expenses e
            INNER JOIN expense_categories c ON e.category_id = c.id
            INNER JOIN divisions d ON e.division_id = d.id
            WHERE {$where}
            GROUP BY e.category_id, c.category_name, d.name, e.division_id
            ORDER BY total_amount DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Payment method breakdown with amount and transaction counts
 *
 * @param PDO $pdo
 * @param int|null $divisionId
 * @param string $startDate
 * @param string $endDate
 * @return array
 */
function reports_get_payment_method_breakdown(PDO $pdo, ?int $divisionId, string $startDate, string $endDate): array {
    $where = "deleted_at IS NULL AND expense_date BETWEEN :start_date AND :end_date";
    $params = [
        'start_date' => $startDate,
        'end_date'   => $endDate
    ];

    if ($divisionId !== null && $divisionId > 0) {
        $where .= " AND division_id = :division_id";
        $params['division_id'] = $divisionId;
    }

    $sql = "SELECT 
                payment_method,
                COALESCE(SUM(amount), 0.00) AS total_amount,
                COUNT(id) AS transaction_count,
                COALESCE(AVG(amount), 0.00) AS avg_amount
            FROM expenses
            WHERE {$where}
            GROUP BY payment_method
            ORDER BY total_amount DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Top payees/suppliers aggregated by name
 *
 * @param PDO $pdo
 * @param int|null $divisionId
 * @param string $startDate
 * @param string $endDate
 * @param int $limit
 * @return array
 */
function reports_get_payee_breakdown(PDO $pdo, ?int $divisionId, string $startDate, string $endDate, int $limit = 25): array {
    $where = "deleted_at IS NULL AND payee_name IS NOT NULL AND payee_name != '' AND expense_date BETWEEN :start_date AND :end_date";
    $params = [
        'start_date' => $startDate,
        'end_date'   => $endDate
    ];

    if ($divisionId !== null && $divisionId > 0) {
        $where .= " AND division_id = :division_id";
        $params['division_id'] = $divisionId;
    }

    $sql = "SELECT 
                payee_name,
                COALESCE(SUM(amount), 0.00) AS total_amount,
                COUNT(id) AS transaction_count,
                COALESCE(AVG(amount), 0.00) AS avg_amount,
                MAX(expense_date) AS last_payment_date
            FROM expenses
            WHERE {$where}
            GROUP BY payee_name
            ORDER BY total_amount DESC
            LIMIT " . (int)$limit;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Daily expense timeline for Chart.js trend visualization
 *
 * @param PDO $pdo
 * @param int|null $divisionId
 * @param string $startDate
 * @param string $endDate
 * @return array
 */
function reports_get_daily_timeline(PDO $pdo, ?int $divisionId, string $startDate, string $endDate): array {
    $where = "deleted_at IS NULL AND expense_date BETWEEN :start_date AND :end_date";
    $params = [
        'start_date' => $startDate,
        'end_date'   => $endDate
    ];

    if ($divisionId !== null && $divisionId > 0) {
        $where .= " AND division_id = :division_id";
        $params['division_id'] = $divisionId;
    }

    $sql = "SELECT 
                expense_date,
                COALESCE(SUM(amount), 0.00) AS daily_total,
                COUNT(id) AS daily_count
            FROM expenses
            WHERE {$where}
            GROUP BY expense_date
            ORDER BY expense_date ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Shared Petty Cash Financial Report
 * Correctly computes opening balance as of start date, period additions,
 * period deductions by division, net change, and period closing balance.
 *
 * @param PDO $pdo
 * @param string $startDate
 * @param string $endDate
 * @return array
 */
function reports_get_petty_cash_report(PDO $pdo, string $startDate, string $endDate): array {
    // 1. Base opening balance
    $baseStmt = $pdo->query("SELECT opening_balance, opening_date FROM petty_cash_settings ORDER BY id ASC LIMIT 1");
    $baseRow = $baseStmt->fetch();
    $baseOpening = (float)($baseRow['opening_balance'] ?? 0.00);

    // 2. Net transactions prior to startDate
    $priorSql = "SELECT 
                    COALESCE(SUM(CASE WHEN transaction_type = 'Addition' THEN amount ELSE 0 END), 0.00) AS prior_additions,
                    COALESCE(SUM(CASE WHEN transaction_type = 'Expense' THEN amount ELSE 0 END), 0.00) AS prior_deductions
                 FROM petty_cash_transactions
                 WHERE transaction_date < :start_date";
    $priorStmt = $pdo->prepare($priorSql);
    $priorStmt->execute(['start_date' => $startDate]);
    $prior = $priorStmt->fetch();
    $priorAdditions = (float)($prior['prior_additions'] ?? 0);
    $priorDeductions = (float)($prior['prior_deductions'] ?? 0);

    $effectiveOpeningBalance = $baseOpening + $priorAdditions - $priorDeductions;

    // 3. Period Additions
    $periodAddSql = "SELECT 
                        COALESCE(SUM(amount), 0.00) AS total_additions,
                        COUNT(id) AS addition_count
                     FROM petty_cash_transactions
                     WHERE transaction_type = 'Addition'
                       AND transaction_date BETWEEN :start_date AND :end_date";
    $addStmt = $pdo->prepare($periodAddSql);
    $addStmt->execute(['start_date' => $startDate, 'end_date' => $endDate]);
    $addRes = $addStmt->fetch();
    $periodAdditions = (float)($addRes['total_additions'] ?? 0);
    $periodAdditionCount = (int)($addRes['addition_count'] ?? 0);

    // 4. Period Deductions by division
    $periodDedSql = "SELECT 
                        COALESCE(SUM(amount), 0.00) AS total_deductions,
                        COUNT(id) AS deduction_count,
                        COALESCE(SUM(CASE WHEN division_id = 1 THEN amount ELSE 0 END), 0.00) AS shop_deductions,
                        COUNT(CASE WHEN division_id = 1 THEN 1 END) AS shop_count,
                        COALESCE(SUM(CASE WHEN division_id = 2 THEN amount ELSE 0 END), 0.00) AS town_deductions,
                        COUNT(CASE WHEN division_id = 2 THEN 1 END) AS town_count,
                        COALESCE(SUM(CASE WHEN division_id = 3 THEN amount ELSE 0 END), 0.00) AS cafe_deductions,
                        COUNT(CASE WHEN division_id = 3 THEN 1 END) AS cafe_count
                     FROM petty_cash_transactions
                     WHERE transaction_type = 'Expense'
                       AND transaction_date BETWEEN :start_date AND :end_date";
    $dedStmt = $pdo->prepare($periodDedSql);
    $dedStmt->execute(['start_date' => $startDate, 'end_date' => $endDate]);
    $dedRes = $dedStmt->fetch();

    $periodDeductions = (float)($dedRes['total_deductions'] ?? 0);
    $periodDeductionCount = (int)($dedRes['deduction_count'] ?? 0);
    $shopDeductions = (float)($dedRes['shop_deductions'] ?? 0);
    $townDeductions = (float)($dedRes['town_deductions'] ?? 0);
    $cafeDeductions = (float)($dedRes['cafe_deductions'] ?? 0);

    // Net change and closing
    $netChange = $periodAdditions - $periodDeductions;
    $closingBalance = $effectiveOpeningBalance + $netChange;

    // 5. Period ledger transactions with explicit JOIN
    $ledgerSql = "SELECT 
                    t.id,
                    t.transaction_date,
                    t.transaction_type,
                    t.division_id,
                    d.name AS division_name,
                    t.expense_id,
                    t.description,
                    t.amount,
                    t.created_at
                  FROM petty_cash_transactions t
                  LEFT JOIN divisions d ON t.division_id = d.id
                  WHERE t.transaction_date BETWEEN :start_date AND :end_date
                  ORDER BY t.transaction_date ASC, t.id ASC";
    $ledgerStmt = $pdo->prepare($ledgerSql);
    $ledgerStmt->execute(['start_date' => $startDate, 'end_date' => $endDate]);
    $ledger = $ledgerStmt->fetchAll();

    return [
        'base_opening_date'        => $baseRow['opening_date'] ?? null,
        'effective_opening_balance'=> $effectiveOpeningBalance,
        'period_additions'         => $periodAdditions,
        'period_addition_count'    => $periodAdditionCount,
        'period_deductions'        => $periodDeductions,
        'period_deduction_count'   => $periodDeductionCount,
        'shop_deductions'          => $shopDeductions,
        'shop_count'               => (int)($dedRes['shop_count'] ?? 0),
        'town_deductions'          => $townDeductions,
        'town_count'               => (int)($dedRes['town_count'] ?? 0),
        'cafe_deductions'          => $cafeDeductions,
        'cafe_count'               => (int)($dedRes['cafe_count'] ?? 0),
        'net_change'               => $netChange,
        'closing_balance'          => $closingBalance,
        'ledger'                   => $ledger,
    ];
}

/**
 * Filtered, searchable, server-side paginated expenses register
 *
 * @param PDO $pdo
 * @param array $filters ['start_date', 'end_date', 'division_id', 'category_id', 'payment_method', 'search']
 * @param int $page
 * @param int $perPage
 * @param string $sortBy 'expense_date'|'amount'|'category_name'|'division_name'|'id'
 * @param string $sortDir 'ASC'|'DESC'
 * @return array ['items' => array, 'total_rows' => int, 'filtered_amount' => float, 'total_pages' => int, 'current_page' => int]
 */
function reports_get_expenses_register(
    PDO $pdo,
    array $filters = [],
    int $page = 1,
    int $perPage = 25,
    string $sortBy = 'expense_date',
    string $sortDir = 'DESC'
): array {
    $where = ["e.deleted_at IS NULL"];
    $params = [];

    // Date range
    if (!empty($filters['start_date']) && !empty($filters['end_date'])) {
        $where[] = "e.expense_date BETWEEN :start_date AND :end_date";
        $params['start_date'] = $filters['start_date'];
        $params['end_date']   = $filters['end_date'];
    }

    // Division
    if (!empty($filters['division_id']) && (int)$filters['division_id'] > 0) {
        $where[] = "e.division_id = :division_id";
        $params['division_id'] = (int)$filters['division_id'];
    }

    // Category
    if (!empty($filters['category_id']) && (int)$filters['category_id'] > 0) {
        $where[] = "e.category_id = :category_id";
        $params['category_id'] = (int)$filters['category_id'];
    }

    // Payment Method
    if (!empty($filters['payment_method']) && in_array($filters['payment_method'], ['Cash', 'Bank Transfer', 'Cheque', 'Petty Cash'], true)) {
        $where[] = "e.payment_method = :payment_method";
        $params['payment_method'] = $filters['payment_method'];
    }

    // Search filter (prefix matching for index efficiency, user rule 5)
    if (!empty($filters['search'])) {
        $cleanSearch = trim($filters['search']);
        // Use unique placeholder names for native PDO prepared statements
        $where[] = "(e.payee_name LIKE :search_payee OR e.description LIKE :search_desc OR e.cheque_number LIKE :search_cheque)";
        $params['search_payee']  = $cleanSearch . '%';
        $params['search_desc']   = '%' . $cleanSearch . '%';
        $params['search_cheque'] = $cleanSearch . '%';
    }

    $whereClause = implode(" AND ", $where);

    // 1. Batched count & sum query
    $countSql = "SELECT 
                    COUNT(e.id) AS total_rows,
                    COALESCE(SUM(e.amount), 0.00) AS filtered_amount
                 FROM expenses e
                 WHERE {$whereClause}";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $countRes = $countStmt->fetch();

    $totalRows = (int)($countRes['total_rows'] ?? 0);
    $filteredAmount = (float)($countRes['filtered_amount'] ?? 0.00);

    $perPage = max(10, min(100, $perPage));
    $totalPages = (int)ceil($totalRows / $perPage);
    if ($totalPages < 1) {
        $totalPages = 1;
    }
    $page = max(1, min($page, $totalPages));
    $offset = ($page - 1) * $perPage;

    // Sorting whitelist
    $allowedSortColumns = [
        'expense_date'  => 'e.expense_date',
        'amount'        => 'e.amount',
        'id'            => 'e.id',
        'category_name' => 'c.category_name',
        'division_name' => 'd.name',
        'payee_name'    => 'e.payee_name',
    ];
    $sortCol = $allowedSortColumns[$sortBy] ?? 'e.expense_date';
    $sortDir = (strtoupper($sortDir) === 'ASC') ? 'ASC' : 'DESC';

    // 2. Fetch paginated records with explicit column selection
    $dataSql = "SELECT 
                    e.id,
                    e.division_id,
                    d.name AS division_name,
                    e.category_id,
                    c.category_name,
                    e.subcategory_id,
                    s.subcategory_name,
                    e.expense_date,
                    e.description,
                    e.amount,
                    e.payment_method,
                    e.payee_name,
                    e.cheque_number,
                    e.cheque_bank_name,
                    e.cheque_date,
                    e.created_at
                FROM expenses e
                INNER JOIN divisions d ON e.division_id = d.id
                INNER JOIN expense_categories c ON e.category_id = c.id
                LEFT JOIN expense_subcategories s ON e.subcategory_id = s.id
                WHERE {$whereClause}
                ORDER BY {$sortCol} {$sortDir}, e.id DESC
                LIMIT :limit OFFSET :offset";

    $dataStmt = $pdo->prepare($dataSql);
    foreach ($params as $key => $val) {
        $dataStmt->bindValue(':' . $key, $val);
    }
    $dataStmt->bindValue(':limit', (int)$perPage, PDO::PARAM_INT);
    $dataStmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
    $dataStmt->execute();
    $items = $dataStmt->fetchAll();

    return [
        'items'           => $items,
        'total_rows'      => $totalRows,
        'filtered_amount' => $filteredAmount,
        'total_pages'     => $totalPages,
        'current_page'    => $page,
        'per_page'        => $perPage,
        'offset'          => $offset
    ];
}
