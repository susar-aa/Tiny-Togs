<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Dashboard Data Service & Aggregations
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

/**
 * Resolve start and end dates from user filter
 *
 * @param string $period
 * @param string|null $customFrom
 * @param string|null $customTo
 * @return array ['start_date' => string, 'end_date' => string, 'label' => string, 'period' => string]
 */
function resolve_date_filter(string $period = 'this_month', ?string $customFrom = null, ?string $customTo = null): array {
    $today = date('Y-m-d');

    switch ($period) {
        case 'today':
            return [
                'start_date' => $today,
                'end_date'   => $today,
                'label'      => 'Today (' . date('d M Y') . ')',
                'period'     => 'today'
            ];

        case 'this_week':
            // Monday to Sunday of current week
            $start = date('Y-m-d', strtotime('monday this week'));
            $end = date('Y-m-d', strtotime('sunday this week'));
            return [
                'start_date' => $start,
                'end_date'   => $end,
                'label'      => 'This Week (' . date('d M', strtotime($start)) . ' - ' . date('d M', strtotime($end)) . ')',
                'period'     => 'this_week'
            ];

        case 'last_month':
            $start = date('Y-m-01', strtotime('first day of last month'));
            $end = date('Y-m-t', strtotime('last day of last month'));
            return [
                'start_date' => $start,
                'end_date'   => $end,
                'label'      => date('F Y', strtotime($start)),
                'period'     => 'last_month'
            ];

        case 'this_year':
            $start = date('Y-01-01');
            $end = date('Y-12-31');
            return [
                'start_date' => $start,
                'end_date'   => $end,
                'label'      => 'Year ' . date('Y'),
                'period'     => 'this_year'
            ];

        case 'custom':
            $start = (!empty($customFrom) && strtotime($customFrom)) ? $customFrom : date('Y-m-01');
            $end = (!empty($customTo) && strtotime($customTo)) ? $customTo : $today;
            if ($start > $end) {
                $temp = $start;
                $start = $end;
                $end = $temp;
            }
            return [
                'start_date' => $start,
                'end_date'   => $end,
                'label'      => date('d M Y', strtotime($start)) . ' to ' . date('d M Y', strtotime($end)),
                'period'     => 'custom'
            ];

        case 'this_month':
        default:
            $start = date('Y-m-01');
            $end = date('Y-m-t');
            return [
                'start_date' => $start,
                'end_date'   => $end,
                'label'      => date('F Y'),
                'period'     => 'this_month'
            ];
    }
}

/**
 * Fetch Today's Total Expenses
 *
 * @return float
 */
function get_today_expenses_total(): float {
    $db = getDb();
    $today = date('Y-m-d');

    $stmt = $db->prepare("
        SELECT COALESCE(SUM(amount), 0.00) AS total_today 
        FROM expenses 
        WHERE expense_date = :today AND deleted_at IS NULL
    ");
    $stmt->execute([':today' => $today]);
    $row = $stmt->fetch();

    return (float)($row['total_today'] ?? 0.00);
}

/**
 * Fetch Month Totals and Division breakdown in one single query
 *
 * @param string $startDate
 * @param string $endDate
 * @return array
 */
function get_period_summary(string $startDate, string $endDate): array {
    $db = getDb();

    $stmt = $db->prepare("
        SELECT 
            COALESCE(SUM(amount), 0.00) AS total_period,
            COALESCE(SUM(CASE WHEN division_id = 1 THEN amount ELSE 0.00 END), 0.00) AS shop_total,
            COALESCE(SUM(CASE WHEN division_id = 2 THEN amount ELSE 0.00 END), 0.00) AS town_total,
            COALESCE(SUM(CASE WHEN division_id = 3 THEN amount ELSE 0.00 END), 0.00) AS cafe_total,
            COUNT(id) AS total_transactions
        FROM expenses 
        WHERE expense_date BETWEEN :start_date AND :end_date 
          AND deleted_at IS NULL
    ");

    $stmt->execute([
        ':start_date' => $startDate,
        ':end_date'   => $endDate
    ]);

    $data = $stmt->fetch();

    return [
        'total_period'       => (float)($data['total_period'] ?? 0.00),
        'shop_total'         => (float)($data['shop_total'] ?? 0.00),
        'town_total'         => (float)($data['town_total'] ?? 0.00),
        'cafe_total'         => (float)($data['cafe_total'] ?? 0.00),
        'total_transactions' => (int)($data['total_transactions'] ?? 0)
    ];
}

/**
 * Fetch shared petty cash balance and configuration status
 *
 * @return array ['configured' => bool, 'balance' => float, 'opening_balance' => float, 'opening_date' => ?string]
 */
function get_petty_cash_balance_status(): array {
    $db = getDb();

    // 1. Check opening settings
    $stmtSettings = $db->query("
        SELECT id, opening_balance, opening_date 
        FROM petty_cash_settings 
        ORDER BY id DESC 
        LIMIT 1
    ");
    $setting = $stmtSettings->fetch();

    if (!$setting) {
        return [
            'configured'      => false,
            'balance'         => 0.00,
            'opening_balance' => 0.00,
            'opening_date'    => null,
            'total_additions' => 0.00,
            'total_expenses'  => 0.00
        ];
    }

    $openingBalance = (float)$setting['opening_balance'];

    // 2. Fetch all transaction additions and deductions
    $stmtTx = $db->query("
        SELECT 
            COALESCE(SUM(CASE WHEN transaction_type = 'Addition' THEN amount ELSE 0.00 END), 0.00) AS total_additions,
            COALESCE(SUM(CASE WHEN transaction_type = 'Expense' THEN amount ELSE 0.00 END), 0.00) AS total_expenses
        FROM petty_cash_transactions
    ");
    $txTotals = $stmtTx->fetch();

    $additions = (float)($txTotals['total_additions'] ?? 0.00);
    $expenses  = (float)($txTotals['total_expenses'] ?? 0.00);
    $currentBalance = $openingBalance + $additions - $expenses;

    return [
        'configured'      => true,
        'balance'         => $currentBalance,
        'opening_balance' => $openingBalance,
        'opening_date'    => $setting['opening_date'],
        'total_additions' => $additions,
        'total_expenses'  => $expenses
    ];
}

/**
 * Fetch Category Breakdown for given date range and optional division filter
 *
 * @param string $startDate
 * @param string $endDate
 * @param int $divisionId (0 for all)
 * @return array
 */
function get_category_breakdown(string $startDate, string $endDate, int $divisionId = 0): array {
    $db = getDb();

    $sql = "
        SELECT 
            c.id AS category_id,
            c.category_name,
            d.id AS division_id,
            d.name AS division_name,
            COALESCE(SUM(e.amount), 0.00) AS total_amount,
            COUNT(e.id) AS expense_count
        FROM expense_categories c
        INNER JOIN divisions d ON d.id = c.division_id
        LEFT JOIN expenses e ON e.category_id = c.id 
            AND e.deleted_at IS NULL 
            AND e.expense_date BETWEEN :start_date AND :end_date
    ";

    $params = [
        ':start_date' => $startDate,
        ':end_date'   => $endDate
    ];

    if ($divisionId > 0) {
        $sql .= " WHERE c.division_id = :division_id ";
        $params[':division_id'] = $divisionId;
    }

    $sql .= "
        GROUP BY c.id, c.category_name, d.id, d.name
        HAVING total_amount > 0
        ORDER BY total_amount DESC
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * Fetch Recent Expenses with pagination
 *
 * @param int $limit
 * @param int $offset
 * @return array
 */
function get_recent_expenses(int $limit = 10, int $offset = 0): array {
    $db = getDb();

    $stmt = $db->prepare("
        SELECT 
            e.id, 
            e.expense_date, 
            e.description, 
            e.amount, 
            e.payment_method, 
            e.payee_name,
            d.name AS division_name, 
            c.category_name,
            s.subcategory_name
        FROM expenses e
        INNER JOIN divisions d ON d.id = e.division_id
        INNER JOIN expense_categories c ON c.id = e.category_id
        LEFT JOIN expense_subcategories s ON s.id = e.subcategory_id
        WHERE e.deleted_at IS NULL
        ORDER BY e.expense_date DESC, e.id DESC
        LIMIT :limit OFFSET :offset
    ");

    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}
