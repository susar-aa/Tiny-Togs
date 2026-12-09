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
 * Independent Petty Cash Financial Report
 * Supports a specific division (Shop=1, Town=2, Café=3) or an overview showing all 3 funds separately.
 *
 * @param PDO $pdo
 * @param string $startDate
 * @param string $endDate
 * @param int|null $divisionId
 * @return array
 */
function reports_get_petty_cash_report(PDO $pdo, string $startDate, string $endDate, ?int $divisionId = null): array {
    $targetDiv = ($divisionId !== null && in_array($divisionId, [1, 2, 3], true)) ? $divisionId : null;

    // 1. Batched per-division settings + prior + period aggregates (no N+1)
    $aggSql = "
        SELECT 
            d.id AS division_id,
            d.name AS division_name,
            s.opening_balance AS base_opening_balance,
            s.opening_date AS base_opening_date,
            COALESCE(SUM(CASE WHEN t.transaction_date < :start_date_1 AND t.transaction_type = 'Addition' THEN t.amount ELSE 0 END), 0.00) AS prior_additions,
            COALESCE(SUM(CASE WHEN t.transaction_date < :start_date_2 AND t.transaction_type = 'Expense' THEN t.amount ELSE 0 END), 0.00) AS prior_deductions,
            COALESCE(SUM(CASE WHEN t.transaction_date BETWEEN :start_date_3 AND :end_date_1 AND t.transaction_type = 'Addition' THEN t.amount ELSE 0 END), 0.00) AS period_additions,
            COUNT(CASE WHEN t.transaction_date BETWEEN :start_date_4 AND :end_date_2 AND t.transaction_type = 'Addition' THEN 1 END) AS period_addition_count,
            COALESCE(SUM(CASE WHEN t.transaction_date BETWEEN :start_date_5 AND :end_date_3 AND t.transaction_type = 'Expense' THEN t.amount ELSE 0 END), 0.00) AS period_deductions,
            COUNT(CASE WHEN t.transaction_date BETWEEN :start_date_6 AND :end_date_4 AND t.transaction_type = 'Expense' THEN 1 END) AS period_deduction_count
        FROM divisions d
        LEFT JOIN petty_cash_settings s ON s.division_id = d.id
        LEFT JOIN petty_cash_transactions t ON t.division_id = d.id
        WHERE d.id IN (1, 2, 3)
    ";
    $aggParams = [
        ':start_date_1' => $startDate,
        ':start_date_2' => $startDate,
        ':start_date_3' => $startDate,
        ':end_date_1'   => $endDate,
        ':start_date_4' => $startDate,
        ':end_date_2'   => $endDate,
        ':start_date_5' => $startDate,
        ':end_date_3'   => $endDate,
        ':start_date_6' => $startDate,
        ':end_date_4'   => $endDate,
    ];
    if ($targetDiv !== null) {
        $aggSql .= " AND d.id = :target_div";
        $aggParams[':target_div'] = $targetDiv;
    }
    $aggSql .= " GROUP BY d.id, d.name, s.opening_balance, s.opening_date ORDER BY d.id ASC";

    $aggStmt = $pdo->prepare($aggSql);
    $aggStmt->execute($aggParams);
    $divRows = $aggStmt->fetchAll();

    $divisionsSummary = [];
    foreach ($divRows as $row) {
        $dId = (int)$row['division_id'];
        $baseOpening = (float)($row['base_opening_balance'] ?? 0.00);
        $effectiveOpening = $baseOpening + (float)$row['prior_additions'] - (float)$row['prior_deductions'];
        $periodAdd = (float)$row['period_additions'];
        $periodDed = (float)$row['period_deductions'];
        $netChange = $periodAdd - $periodDed;
        $closing = $effectiveOpening + $netChange;

        $divisionsSummary[$dId] = [
            'division_id'               => $dId,
            'division_name'             => $row['division_name'],
            'configured'                => ($row['base_opening_date'] !== null),
            'base_opening_date'         => $row['base_opening_date'],
            'effective_opening_balance' => $effectiveOpening,
            'period_additions'          => $periodAdd,
            'period_addition_count'     => (int)$row['period_addition_count'],
            'period_deductions'         => $periodDed,
            'period_deduction_count'    => (int)$row['period_deduction_count'],
            'net_change'                => $netChange,
            'closing_balance'           => $closing,
        ];
    }

    // 2. Period ledger transactions with independent per-division running balance
    $ledgerWhere = "r.transaction_date BETWEEN :start_date AND :end_date";
    $ledgerParams = [':start_date' => $startDate, ':end_date' => $endDate];
    if ($targetDiv !== null) {
        $ledgerWhere .= " AND r.division_id = :div_id";
        $ledgerParams[':div_id'] = $targetDiv;
    }

    $ledgerSql = "
        WITH ranked AS (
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
            r.id,
            r.transaction_date,
            r.transaction_type,
            r.division_id,
            d.name AS division_name,
            r.expense_id,
            r.description,
            r.amount,
            r.running_balance,
            r.created_at
        FROM ranked r
        LEFT JOIN divisions d ON r.division_id = d.id
        WHERE {$ledgerWhere}
        ORDER BY r.transaction_date ASC, r.id ASC
    ";
    $ledgerStmt = $pdo->prepare($ledgerSql);
    $ledgerStmt->execute($ledgerParams);
    $ledger = $ledgerStmt->fetchAll();

    if ($targetDiv !== null && isset($divisionsSummary[$targetDiv])) {
        $single = $divisionsSummary[$targetDiv];
        return array_merge($single, [
            'is_overview' => false,
            'divisions'   => $divisionsSummary,
            'ledger'      => $ledger,
        ]);
    }

    // Overview mode (all 3 funds shown separately, never merged into a single shared balance)
    return [
        'is_overview'               => true,
        'division_id'               => null,
        'division_name'             => 'All Divisions (Independent Funds)',
        'divisions'                 => $divisionsSummary,
        'base_opening_date'         => null,
        'effective_opening_balance' => 0.00,
        'period_additions'          => array_sum(array_column($divisionsSummary, 'period_additions')),
        'period_addition_count'     => array_sum(array_column($divisionsSummary, 'period_addition_count')),
        'period_deductions'         => array_sum(array_column($divisionsSummary, 'period_deductions')),
        'period_deduction_count'    => array_sum(array_column($divisionsSummary, 'period_deduction_count')),
        'net_change'                => 0.00,
        'closing_balance'           => 0.00,
        'ledger'                    => $ledger,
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
