<?php
/**
 * Test FPDF generation
 */

require_once __DIR__ . '/../lib/fpdf/fpdf.php';

class TestReportPdf extends FPDF {
    public string $reportTitle = 'Combined Business Expense Report';
    public string $periodLabel = '01 Dec 2026 - 31 Dec 2026';
    public string $divisionLabel = 'All Divisions (Shop, Town, Café)';

    function Header() {
        // Brand header
        $this->SetFont('Arial', 'B', 15);
        $this->SetTextColor(13, 110, 253); // Primary Blue
        $this->Cell(0, 7, 'Tiny Togs Expenses', 0, 1, 'L');

        // Subtitle
        $this->SetFont('Arial', 'B', 11);
        $this->SetTextColor(30, 41, 59);
        $this->Cell(0, 6, $this->reportTitle, 0, 1, 'L');

        // Metadata line
        $this->SetFont('Arial', '', 8);
        $this->SetTextColor(100, 116, 139);
        $this->Cell(0, 4, 'Period: ' . $this->periodLabel . '   |   Division: ' . $this->divisionLabel . '   |   Generated: ' . date('d M Y H:i'), 0, 1, 'L');

        $this->Ln(3);
        // Divider line
        $this->SetDrawColor(203, 213, 225);
        $this->SetLineWidth(0.3);
        $this->Line($this->GetX(), $this->GetY(), 200, $this->GetY());
        $this->Ln(4);
    }

    function Footer() {
        $this->SetY(-15);
        $this->SetFont('Arial', 'I', 8);
        $this->SetTextColor(148, 163, 184);
        $this->Cell(0, 10, 'Page ' . $this->PageNo() . ' of {nb}  -  Tiny Togs Financial Confidential Report', 0, 0, 'C');
    }
}

$pdf = new TestReportPdf('P', 'mm', 'A4');
$pdf->AliasNbPages();
$pdf->AddPage();

// Summary metric cards row
$pdf->SetFont('Arial', 'B', 9);
$pdf->SetFillColor(241, 245, 249);
$pdf->SetTextColor(15, 23, 42);
$pdf->Cell(60, 10, ' Total Spend: Rs. 36,050.00', 1, 0, 'L', true);
$pdf->Cell(60, 10, ' Records Count: 4 expenses', 1, 0, 'L', true);
$pdf->Cell(70, 10, ' Average: Rs. 9,012.50', 1, 1, 'L', true);
$pdf->Ln(5);

// Table Header
$pdf->SetFont('Arial', 'B', 8);
$pdf->SetFillColor(13, 110, 253);
$pdf->SetTextColor(255, 255, 255);
$pdf->Cell(12, 7, 'ID', 1, 0, 'C', true);
$pdf->Cell(20, 7, 'Date', 1, 0, 'C', true);
$pdf->Cell(20, 7, 'Division', 1, 0, 'C', true);
$pdf->Cell(35, 7, 'Category', 1, 0, 'L', true);
$pdf->Cell(55, 7, 'Description', 1, 0, 'L', true);
$pdf->Cell(25, 7, 'Payee', 1, 0, 'L', true);
$pdf->Cell(23, 7, 'Amount (Rs)', 1, 1, 'R', true);

// Table Rows
$pdf->SetFont('Arial', '', 8);
$pdf->SetTextColor(15, 23, 42);
$fill = false;

$rows = [
    [10027, '2026-12-01', 'Shop', 'Salaries & Wages', 'Store packing supplies', 'Packaging World', 2500.00],
    [10028, '2026-12-01', 'Shop', 'Electricity', 'Shop Electricity Bill', 'CEB', 14200.00],
    [10029, '2026-12-01', 'Town', 'Office Supplies', 'Town office tea supplies', 'Town Tea Store', 850.00],
    [10030, '2026-12-01', 'Café', 'Beverage Ingredients', 'Coffee Beans Supplier Payment', 'Premium Roasters', 18500.00],
];

foreach ($rows as $r) {
    if ($fill) {
        $pdf->SetFillColor(248, 250, 252);
    } else {
        $pdf->SetFillColor(255, 255, 255);
    }

    $pdf->Cell(12, 6, '#' . $r[0], 1, 0, 'C', $fill);
    $pdf->Cell(20, 6, $r[1], 1, 0, 'C', $fill);
    $pdf->Cell(20, 6, $r[2], 1, 0, 'C', $fill);
    $pdf->Cell(35, 6, substr($r[3], 0, 22), 1, 0, 'L', $fill);
    $pdf->Cell(55, 6, substr($r[4], 0, 36), 1, 0, 'L', $fill);
    $pdf->Cell(25, 6, substr($r[5], 0, 16), 1, 0, 'L', $fill);
    $pdf->Cell(23, 6, number_format($r[6], 2), 1, 1, 'R', $fill);

    $fill = !$fill;
}

// Total Row
$pdf->SetFont('Arial', 'B', 8);
$pdf->SetFillColor(226, 232, 240);
$pdf->Cell(167, 7, 'TOTAL AMOUNT (LKR)', 1, 0, 'R', true);
$pdf->Cell(23, 7, '36,050.00', 1, 1, 'R', true);

$pdfPath = __DIR__ . '/test_out.pdf';
$pdf->Output('F', $pdfPath);

echo "SUCCESS: Created test_out.pdf (" . filesize($pdfPath) . " bytes)\n";
