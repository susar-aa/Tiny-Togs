<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Stage 9: Centralized Export Controller for Excel (.xlsx) and PDF Reports
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reports_service.php';
require_once __DIR__ . '/../includes/export_service.php';

// Strict Admin Authentication Check
require_login();

$pdo = getDb();

// -------------------------------------------------------------
// 1. Validate & Parse Request Parameters
// -------------------------------------------------------------
$format = strtolower(clean_input($_GET['format'] ?? 'xlsx'));
if (!in_array($format, ['xlsx', 'pdf', 'csv'], true)) {
    $format = 'xlsx';
}

$reportType = strtolower(clean_input($_GET['report'] ?? 'combined'));
$validReports = ['combined', 'shop', 'town', 'cafe', 'category', 'payment_method', 'payee', 'petty_cash'];
if (!in_array($reportType, $validReports, true)) {
    $reportType = 'combined';
}

$period = clean_input($_GET['period'] ?? '');
$customStart = clean_input($_GET['custom_start'] ?? ($_GET['from_date'] ?? ''));
$customEnd = clean_input($_GET['custom_end'] ?? ($_GET['to_date'] ?? ''));

// If from_date or to_date provided directly without period, treat as custom range
if (empty($period) && (!empty($customStart) || !empty($customEnd))) {
    $period = 'custom';
}
if (empty($period)) {
    $period = 'this_month';
}

$dateRange = reports_resolve_date_range($period, $customStart, $customEnd);
$startDate = $dateRange['start_date'];
$endDate = $dateRange['end_date'];

// Division Filter synchronization
$divisionId = isset($_GET['division_id']) ? (int)$_GET['division_id'] : 0;
if ($reportType === 'shop') {
    $divisionId = 1;
} elseif ($reportType === 'town') {
    $divisionId = 2;
} elseif ($reportType === 'cafe') {
    $divisionId = 3;
} elseif ($reportType === 'combined') {
    $divisionId = 0;
}

$categoryId = isset($_GET['category_id']) && $_GET['category_id'] !== '' ? (int)$_GET['category_id'] : 0;
$paymentMethod = clean_input($_GET['payment_method'] ?? '');

// Support generic search or individual search fields
$search = clean_input($_GET['search'] ?? '');
if (empty($search)) {
    $searchDesc = clean_input($_GET['search_desc'] ?? '');
    $searchPayee = clean_input($_GET['search_payee'] ?? '');
    $search = !empty($searchPayee) ? $searchPayee : $searchDesc;
}
$sortBy = clean_input($_GET['sort_by'] ?? 'expense_date');
$sortDir = strtoupper(clean_input($_GET['sort_dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';

// Division Name resolution for metadata
$divisionName = 'All Divisions';
if ($divisionId === 1) {
    $divisionName = 'Shop';
} elseif ($divisionId === 2) {
    $divisionName = 'Town';
} elseif ($divisionId === 3) {
    $divisionName = 'Café';
}

// Build human-readable filter list for metadata
$filterParts = [];
if (!empty($search)) {
    $filterParts[] = 'Search: "' . $search . '"';
}
if (!empty($paymentMethod)) {
    $filterParts[] = 'Method: ' . $paymentMethod;
}
if ($categoryId > 0) {
    $catStmt = $pdo->prepare("SELECT category_name FROM expense_categories WHERE id = :id");
    $catStmt->execute(['id' => $categoryId]);
    $catName = $catStmt->fetchColumn();
    if ($catName) {
        $filterParts[] = 'Category: ' . $catName;
    }
}
$filterSummary = implode('; ', $filterParts);

$metadata = [
    'title'       => ucfirst($reportType) . ' Expenses Report',
    'period'      => $dateRange['label'] . ' (' . $startDate . ' to ' . $endDate . ')',
    'start_date'  => $startDate,
    'end_date'    => $endDate,
    'division'    => $divisionName,
    'division_id' => $divisionId,
    'filters'     => $filterSummary,
    'exported_at' => date('Y-m-d H:i:s'),
];

$filePrefix = 'TinyTogs_' . ucfirst($reportType) . '_' . str_replace('-', '', $startDate) . '_' . str_replace('-', '', $endDate);

/**
 * Send HTTP download headers safely
 */
function send_download_headers(string $contentType, string $filename): void {
    if (!headers_sent()) {
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0, must-revalidate');
        header('Pragma: public');
        header('Expires: 0');
    }
}

// -------------------------------------------------------------
// 2. Fetch Unpaginated Datasets & Generate File
// -------------------------------------------------------------
try {
    // Flush any previous output buffer to prevent corrupted binary streams
    while (ob_get_level()) {
        ob_end_clean();
    }

    if ($reportType === 'petty_cash') {
        $pcReport = reports_get_petty_cash_report($pdo, $startDate, $endDate, $divisionId ?: null);
        $metadata['title'] = !empty($pcReport['is_overview'])
            ? 'Petty Cash Overview (3 Independent Funds)'
            : $pcReport['division_name'] . ' Petty Cash Report';

        if ($format === 'xlsx') {
            send_download_headers('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $filePrefix . '.xlsx');
            echo ExpenseExportService::exportPettyCashExcel($metadata, $pcReport['ledger'], $pcReport);
            exit;
        } elseif ($format === 'pdf') {
            send_download_headers('application/pdf', $filePrefix . '.pdf');
            echo ExpenseExportService::exportPettyCashPdf($metadata, $pcReport['ledger'], $pcReport);
            exit;
        } else {
            // CSV
            send_download_headers('text/csv; charset=utf-8', $filePrefix . '.csv');
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Tiny Togs - ' . $metadata['title']]);
            fputcsv($out, ['Period:', $metadata['period']]);
            if (!empty($pcReport['is_overview'])) {
                foreach ([1, 2, 3] as $dId) {
                    $ds = $pcReport['divisions'][$dId];
                    fputcsv($out, [
                        $ds['division_name'] . ' Fund:',
                        'Opening: ' . number_format($ds['effective_opening_balance'], 2, '.', ''),
                        'Additions: ' . number_format($ds['period_additions'], 2, '.', ''),
                        'Deductions: ' . number_format($ds['period_deductions'], 2, '.', ''),
                        'Closing: ' . number_format($ds['closing_balance'], 2, '.', ''),
                    ]);
                }
            } else {
                fputcsv($out, ['Opening Balance:', number_format($pcReport['effective_opening_balance'], 2, '.', '')]);
                fputcsv($out, ['Total Additions:', number_format($pcReport['period_additions'], 2, '.', '')]);
                fputcsv($out, ['Total Deductions:', number_format($pcReport['period_deductions'], 2, '.', '')]);
                fputcsv($out, ['Closing Balance:', number_format($pcReport['closing_balance'], 2, '.', '')]);
            }
            fputcsv($out, []);
            fputcsv($out, ['ID', 'Date', 'Type', 'Division', 'Description', 'Amount (LKR)', 'Division Running Balance (LKR)']);
            foreach ($pcReport['ledger'] as $t) {
                fputcsv($out, [
                    $t['id'],
                    $t['transaction_date'],
                    $t['transaction_type'],
                    $t['division_name'] ?? 'Unassigned',
                    export_escape_formula($t['description']),
                    number_format($t['amount'], 2, '.', ''),
                    number_format($t['running_balance'] ?? 0, 2, '.', '')
                ]);
            }
            fclose($out);
            exit;
        }

    } elseif ($reportType === 'category') {
        $categories = reports_get_category_breakdown($pdo, $divisionId ?: null, $startDate, $endDate);
        $totalAmount = array_sum(array_column($categories, 'total_amount'));
        $metadata['title'] = 'Category-wise Expense Breakdown';

        if ($format === 'xlsx') {
            send_download_headers('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $filePrefix . '.xlsx');
            echo ExpenseExportService::exportCategoryExcel($metadata, $categories, $totalAmount);
            exit;
        } elseif ($format === 'pdf') {
            send_download_headers('application/pdf', $filePrefix . '.pdf');
            echo ExpenseExportService::exportCategoryPdf($metadata, $categories, $totalAmount);
            exit;
        } else {
            // CSV
            send_download_headers('text/csv; charset=utf-8', $filePrefix . '.csv');
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Tiny Togs - Category-wise Expense Report']);
            fputcsv($out, ['Period:', $metadata['period']]);
            fputcsv($out, ['Division:', $metadata['division']]);
            fputcsv($out, []);
            fputcsv($out, ['#', 'Category Name', 'Division', 'Transactions', 'Total Amount (LKR)', '% Share', 'Average (LKR)']);
            $i = 1;
            foreach ($categories as $c) {
                $share = ($totalAmount > 0) ? ($c['total_amount'] / $totalAmount) * 100 : 0;
                fputcsv($out, [
                    $i++,
                    export_escape_formula($c['category_name']),
                    export_escape_formula($c['division_name']),
                    $c['transaction_count'],
                    number_format($c['total_amount'], 2, '.', ''),
                    number_format($share, 1, '.', '') . '%',
                    number_format($c['avg_amount'], 2, '.', '')
                ]);
            }
            fputcsv($out, ['TOTAL', '', '', array_sum(array_column($categories, 'transaction_count')), number_format($totalAmount, 2, '.', ''), '100.0%', '']);
            fclose($out);
            exit;
        }

    } elseif ($reportType === 'payment_method') {
        $methods = reports_get_payment_method_breakdown($pdo, $divisionId ?: null, $startDate, $endDate);
        $totalAmount = array_sum(array_column($methods, 'total_amount'));
        $metadata['title'] = 'Payment Method Analysis';

        if ($format === 'xlsx') {
            send_download_headers('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $filePrefix . '.xlsx');
            echo ExpenseExportService::exportPaymentMethodExcel($metadata, $methods, $totalAmount);
            exit;
        } elseif ($format === 'pdf') {
            send_download_headers('application/pdf', $filePrefix . '.pdf');
            echo ExpenseExportService::exportPaymentMethodPdf($metadata, $methods, $totalAmount);
            exit;
        } else {
            // CSV
            send_download_headers('text/csv; charset=utf-8', $filePrefix . '.csv');
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Tiny Togs - Payment Method Report']);
            fputcsv($out, ['Period:', $metadata['period']]);
            fputcsv($out, ['Division:', $metadata['division']]);
            fputcsv($out, []);
            fputcsv($out, ['#', 'Payment Method', 'Transactions', 'Total Amount (LKR)', '% Share', 'Average (LKR)']);
            $i = 1;
            foreach ($methods as $m) {
                $share = ($totalAmount > 0) ? ($m['total_amount'] / $totalAmount) * 100 : 0;
                fputcsv($out, [
                    $i++,
                    export_escape_formula($m['payment_method']),
                    $m['transaction_count'],
                    number_format($m['total_amount'], 2, '.', ''),
                    number_format($share, 1, '.', '') . '%',
                    number_format($m['avg_amount'], 2, '.', '')
                ]);
            }
            fputcsv($out, ['TOTAL', '', array_sum(array_column($methods, 'transaction_count')), number_format($totalAmount, 2, '.', ''), '100.0%', '']);
            fclose($out);
            exit;
        }

    } else {
        // Combined or Division-specific (Shop, Town, Café, Payee) Expense Register
        $filters = [
            'start_date'     => $startDate,
            'end_date'       => $endDate,
            'division_id'    => $divisionId,
            'category_id'    => $categoryId,
            'payment_method' => $paymentMethod,
            'search'         => $search
        ];

        // Fetch all matching records without pagination truncation (up to 100,000)
        $register = reports_get_expenses_register($pdo, $filters, 1, 100000, $sortBy, $sortDir);
        $items = $register['items'];
        $totalAmount = (float)$register['filtered_amount'];

        if ($reportType === 'shop') {
            $metadata['title'] = 'Shop Expenses Report';
        } elseif ($reportType === 'town') {
            $metadata['title'] = 'Town Expenses Report';
        } elseif ($reportType === 'cafe') {
            $metadata['title'] = 'Café Expenses Report';
        } elseif ($reportType === 'payee') {
            $metadata['title'] = 'Suppliers & Payees Expenditure Report';
        } else {
            $metadata['title'] = 'Combined Business Expenses Report';
        }

        if ($format === 'xlsx') {
            send_download_headers('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $filePrefix . '.xlsx');
            echo ExpenseExportService::exportExpensesExcel($metadata, $items, $totalAmount);
            exit;
        } elseif ($format === 'pdf') {
            send_download_headers('application/pdf', $filePrefix . '.pdf');
            echo ExpenseExportService::exportExpensesPdf($metadata, $items, $totalAmount);
            exit;
        } else {
            // CSV
            send_download_headers('text/csv; charset=utf-8', $filePrefix . '.csv');
            echo "\xEF\xBB\xBF";
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Tiny Togs - ' . $metadata['title']]);
            fputcsv($out, ['Period:', $metadata['period']]);
            fputcsv($out, ['Division:', $metadata['division']]);
            if (!empty($metadata['filters'])) {
                fputcsv($out, ['Filters:', $metadata['filters']]);
            }
            fputcsv($out, []);
            fputcsv($out, ['ID', 'Date', 'Division', 'Category', 'Subcategory', 'Description', 'Amount (LKR)', 'Payment Method', 'Payee', 'Cheque No', 'Cheque Bank', 'Cheque Date']);
            foreach ($items as $item) {
                fputcsv($out, [
                    $item['id'],
                    $item['expense_date'],
                    $item['division_name'],
                    export_escape_formula($item['category_name']),
                    export_escape_formula($item['subcategory_name'] ?? '—'),
                    export_escape_formula($item['description']),
                    number_format((float)$item['amount'], 2, '.', ''),
                    export_escape_formula($item['payment_method']),
                    export_escape_formula($item['payee_name'] ?? '—'),
                    export_escape_formula($item['cheque_number'] ?? '—'),
                    export_escape_formula($item['cheque_bank_name'] ?? '—'),
                    export_escape_formula($item['cheque_date'] ?? '—')
                ]);
            }
            fputcsv($out, ['TOTAL', '', '', '', '', count($items) . ' records', number_format($totalAmount, 2, '.', ''), '', '', '', '', '']);
            fclose($out);
            exit;
        }
    }
} catch (Throwable $e) {
    // Log error securely without exposing server details or SQL to the client
    error_log("Export Error [format={$format}, report={$reportType}]: " . $e->getMessage());
    http_response_code(500);
    echo "<!DOCTYPE html><html><head><title>Export Error</title></head><body>";
    echo "<h3>Unable to generate export</h3>";
    echo "<p>An error occurred while compiling your export. Please try again or contact support.</p>";
    echo "<a href='index.php'>&larr; Return to Reports</a>";
    echo "</body></html>";
    exit;
}
