<?php
/**
 * Tiny Togs - Shop Expense Management System
 * Stage 9: Excel (XLSX) and PDF Export Service
 *
 * Implements OpenXML XLSX generation and FPDF multi-page printable PDF reports.
 * Complies with formula injection defenses and strict sanitization.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/reports_service.php';
require_once __DIR__ . '/../lib/fpdf/fpdf.php';

/**
 * Prevent CSV / Spreadsheet Formula Injection (CWE-1236)
 *
 * Prepends a single quote if the string begins with =, +, -, @, \t, or \r
 *
 * @param string|null $val
 * @return string
 */
function export_escape_formula(?string $val): string {
    if ($val === null || $val === '') {
        return '';
    }
    $first = $val[0];
    if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $val;
    }
    return $val;
}

/**
 * Sanitize UTF-8 strings for standard FPDF core fonts (Windows-1252)
 *
 * @param string|null $str
 * @return string
 */
function export_pdf_clean(?string $str): string {
    if ($str === null || $str === '') {
        return '';
    }
    $map = [
        '—' => '-',
        '–' => '-',
        '“' => '"',
        '”' => '"',
        '‘' => "'",
        '’' => "'",
        '•' => '*',
        '…' => '...',
        'é' => 'é',
        'Café' => 'Café',
    ];
    $str = strtr($str, $map);
    $converted = @iconv('UTF-8', 'windows-1252//IGNORE', $str);
    return ($converted !== false) ? $converted : utf8_decode($str);
}

// =========================================================================
// 1. OPENXML XLSX WRITER
// =========================================================================

class TinyTogsXlsxWriter {

    /**
     * Build an OpenXML Spreadsheet (.xlsx) zip archive in memory / temp file
     *
     * @param string $sheetName
     * @param array $colWidths
     * @param array $rows Array of row definitions: ['cells' => [...], 'is_header' => bool, ...]
     * @return string Binary XLSX file content
     */
    public static function createWorkbook(string $sheetName, array $colWidths, array $rows): string {
        $tempFile = tempnam(sys_get_temp_dir(), 'tt_xlsx_');
        $zip = new ZipArchive();
        if ($zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Could not create temporary XLSX archive.");
        }

        // [Content_Types].xml
        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>';
        $zip->addFromString('[Content_Types].xml', $contentTypes);

        // _rels/.rels
        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>';
        $zip->addFromString('_rels/.rels', $rels);

        // xl/_rels/workbook.xml.rels
        $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>';
        $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);

        // xl/workbook.xml
        $safeSheetName = htmlspecialchars(substr($sheetName, 0, 31), ENT_XML1, 'UTF-8');
        $wb = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets>
    <sheet name="' . $safeSheetName . '" sheetId="1" r:id="rId1"/>
  </sheets>
</workbook>';
        $zip->addFromString('xl/workbook.xml', $wb);

        // xl/styles.xml
        $styles = self::buildStylesXml();
        $zip->addFromString('xl/styles.xml', $styles);

        // xl/worksheets/sheet1.xml
        $sheetXml = self::buildWorksheetXml($colWidths, $rows);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);

        $zip->close();
        $content = file_get_contents($tempFile);
        @unlink($tempFile);

        return $content;
    }

    private static function buildStylesXml(): string {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <numFmts count="2">
    <numFmt numFmtId="164" formatCode="#,##0.00"/>
    <numFmt numFmtId="165" formatCode="yyyy-mm-dd"/>
  </numFmts>
  <fonts count="5">
    <font><sz val="10"/><name val="Calibri"/></font>
    <font><b/><sz val="10"/><name val="Calibri"/></font>
    <font><b/><sz val="14"/><color rgb="FF0F172A"/><name val="Calibri"/></font>
    <font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
    <font><i/><sz val="9"/><color rgb="FF64748B"/><name val="Calibri"/></font>
  </fonts>
  <fills count="5">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF0D6EFD"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/></patternFill></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/></patternFill></fill>
  </fills>
  <borders count="4">
    <border><left/><right/><top/><bottom/></border>
    <border>
      <left style="thin"><color rgb="FFE2E8F0"/></left>
      <right style="thin"><color rgb="FFE2E8F0"/></right>
      <top style="thin"><color rgb="FFE2E8F0"/></top>
      <bottom style="thin"><color rgb="FFE2E8F0"/></bottom>
    </border>
    <border>
      <left style="thin"><color rgb="FFCBD5E1"/></left>
      <right style="thin"><color rgb="FFCBD5E1"/></right>
      <top style="thin"><color rgb="FF000000"/></top>
      <bottom style="double"><color rgb="FF000000"/></bottom>
    </border>
    <border>
      <bottom style="thin"><color rgb="FFCBD5E1"/></bottom>
    </border>
  </borders>
  <cellStyleXfs count="1">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
  </cellStyleXfs>
  <cellXfs count="12">
    <!-- 0: Default -->
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <!-- 1: Title (Bold 14pt) -->
    <xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>
    <!-- 2: Subtitle/Meta (Italic 9pt) -->
    <xf numFmtId="0" fontId="4" fillId="0" borderId="0" xfId="0" applyFont="1"/>
    <!-- 3: Table Header (Bold White on Primary Blue) -->
    <xf numFmtId="0" fontId="3" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
    <!-- 4: Text Cell Normal -->
    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>
    <!-- 5: Text Cell Zebra -->
    <xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1"/>
    <!-- 6: Currency Cell Normal (Right-aligned, #,##0.00) -->
    <xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right"/></xf>
    <!-- 7: Currency Cell Zebra -->
    <xf numFmtId="164" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right"/></xf>
    <!-- 8: Date / Center Cell Normal -->
    <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center"/></xf>
    <!-- 9: Date / Center Cell Zebra -->
    <xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center"/></xf>
    <!-- 10: Total Label (Bold, Gray Fill, Double Bottom Border) -->
    <xf numFmtId="0" fontId="1" fillId="4" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right"/></xf>
    <!-- 11: Total Amount (Bold, Currency, Gray Fill, Double Bottom Border) -->
    <xf numFmtId="164" fontId="1" fillId="4" borderId="2" xfId="0" applyFont="1" applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right"/></xf>
  </cellXfs>
</styleSheet>';
    }

    private static function buildWorksheetXml(array $colWidths, array $rows): string {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";
        $xml .= '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">' . "\n";

        // Column widths
        if (!empty($colWidths)) {
            $xml .= '  <cols>' . "\n";
            $colIdx = 1;
            foreach ($colWidths as $w) {
                $xml .= '    <col min="' . $colIdx . '" max="' . $colIdx . '" width="' . (float)$w . '" customWidth="1"/>' . "\n";
                $colIdx++;
            }
            $xml .= '  </cols>' . "\n";
        }

        $xml .= '  <sheetData>' . "\n";

        $rowIndex = 1;
        foreach ($rows as $rowDef) {
            $xml .= '    <row r="' . $rowIndex . '">' . "\n";
            $colIndex = 1;

            foreach ($rowDef as $cell) {
                $colLetter = self::columnLetter($colIndex);
                $cellRef = $colLetter . $rowIndex;
                $styleId = (int)($cell['s'] ?? 0);
                $type = $cell['t'] ?? 'string';
                $val = $cell['v'] ?? '';

                if ($type === 'number') {
                    $xml .= '      <c r="' . $cellRef . '" s="' . $styleId . '"><v>' . (float)$val . '</v></c>' . "\n";
                } elseif ($type === 'formula') {
                    $formula = htmlspecialchars($cell['f'] ?? '', ENT_XML1, 'UTF-8');
                    $xml .= '      <c r="' . $cellRef . '" s="' . $styleId . '"><f>' . $formula . '</f><v>' . (float)$val . '</v></c>' . "\n";
                } else {
                    // String cell (inlineStr with formula sanitization)
                    $escaped = export_escape_formula((string)$val);
                    $safeText = htmlspecialchars($escaped, ENT_XML1, 'UTF-8');
                    $xml .= '      <c r="' . $cellRef . '" s="' . $styleId . '" t="inlineStr"><is><t>' . $safeText . '</t></is></c>' . "\n";
                }

                $colIndex++;
            }

            $xml .= '    </row>' . "\n";
            $rowIndex++;
        }

        $xml .= '  </sheetData>' . "\n";
        $xml .= '</worksheet>';

        return $xml;
    }

    private static function columnLetter(int $colIndex): string {
        $letter = '';
        while ($colIndex > 0) {
            $mod = ($colIndex - 1) % 26;
            $letter = chr(65 + $mod) . $letter;
            $colIndex = (int)(($colIndex - $mod) / 26);
        }
        return $letter;
    }
}

// =========================================================================
// 2. FPDF PDF REPORT GENERATOR
// =========================================================================

class TinyTogsPdfReport extends FPDF {
    public string $reportTitle = 'Expense Report';
    public string $periodLabel = '';
    public string $divisionLabel = 'All Divisions';
    public string $filterSummary = '';

    function Header() {
        // Top Brand Banner
        $this->SetFont('Arial', 'B', 15);
        $this->SetTextColor(13, 110, 253); // Brand Primary
        $this->Cell(0, 7, 'Tiny Togs - Shop Expense Management System', 0, 1, 'L');

        // Report Title
        $this->SetFont('Arial', 'B', 12);
        $this->SetTextColor(15, 23, 42); // Dark Slate
        $this->Cell(0, 6, export_pdf_clean($this->reportTitle), 0, 1, 'L');

        // Metadata Subtext
        $this->SetFont('Arial', '', 8);
        $this->SetTextColor(100, 116, 139);
        $metaText = 'Period: ' . $this->periodLabel . '   |   Division: ' . $this->divisionLabel . '   |   Generated: ' . date('d M Y, H:i');
        if (!empty($this->filterSummary)) {
            $metaText .= '   |   Filters: ' . $this->filterSummary;
        }
        $this->Cell(0, 4, export_pdf_clean($metaText), 0, 1, 'L');

        $this->Ln(2);
        // Header rule
        $this->SetDrawColor(203, 213, 225);
        $this->SetLineWidth(0.3);
        $pageWidth = $this->GetPageWidth() - 20; // 10mm margins on both sides
        $this->Line(10, $this->GetY(), 10 + $pageWidth, $this->GetY());
        $this->Ln(3);
    }

    function Footer() {
        $this->SetY(-12);
        $this->SetFont('Arial', 'I', 8);
        $this->SetTextColor(148, 163, 184);
        $pageWidth = $this->GetPageWidth() - 20;
        $this->Cell($pageWidth, 8, export_pdf_clean('Page ' . $this->PageNo() . ' of {nb}  -  Tiny Togs Financial Confidential Report'), 0, 0, 'C');
    }

    /**
     * Render KPI Summary Cards Row
     */
    public function renderKpiBox(array $kpis): void {
        $count = count($kpis);
        if ($count === 0) return;

        $pageWidth = $this->GetPageWidth() - 20;
        $boxWidth = $pageWidth / $count;

        $this->SetFont('Arial', 'B', 8);
        $this->SetFillColor(241, 245, 249);
        $this->SetDrawColor(203, 213, 225);
        $this->SetTextColor(71, 85, 105);

        // Header line of boxes
        foreach ($kpis as $kpi) {
            $this->Cell($boxWidth, 5, ' ' . export_pdf_clean(strtoupper($kpi['label'])), 'LTR', 0, 'L', true);
        }
        $this->Ln(5);

        // Values line of boxes
        $this->SetFont('Arial', 'B', 11);
        $this->SetTextColor(15, 23, 42);
        foreach ($kpis as $kpi) {
            $this->Cell($boxWidth, 7, ' ' . export_pdf_clean($kpi['value']), 'LBR', 0, 'L', true);
        }
        $this->Ln(10);
    }

    /**
     * Check if table row will overflow current page and trigger page break
     */
    public function checkPageBreak(float $rowHeight): void {
        if ($this->GetY() + $rowHeight > $this->PageBreakTrigger) {
            $this->AddPage($this->CurOrientation);
        }
    }
}

// =========================================================================
// 3. HIGH-LEVEL EXPORT ORCHESTRATOR
// =========================================================================

class ExpenseExportService {

    /**
     * Generate Excel export for expenses register (Combined or Division-specific)
     */
    public static function exportExpensesExcel(array $metadata, array $items, float $totalAmount): string {
        $colWidths = [10, 14, 16, 26, 20, 36, 24, 18, 18];
        $rows = [];

        // Title row
        $rows[] = [
            ['s' => 1, 'v' => 'Tiny Togs - Shop Expense Management System']
        ];
        // Meta row
        $rows[] = [
            ['s' => 2, 'v' => 'Report: ' . $metadata['title'] . ' | Division: ' . $metadata['division'] . ' | Period: ' . $metadata['period'] . ' | Exported: ' . date('d M Y H:i')]
        ];
        if (!empty($metadata['filters'])) {
            $rows[] = [
                ['s' => 2, 'v' => 'Applied Filters: ' . $metadata['filters']]
            ];
        }
        $rows[] = []; // empty spacer row

        // Column Headings
        $rows[] = [
            ['s' => 3, 'v' => 'ID'],
            ['s' => 3, 'v' => 'Date'],
            ['s' => 3, 'v' => 'Division'],
            ['s' => 3, 'v' => 'Category'],
            ['s' => 3, 'v' => 'Subcategory'],
            ['s' => 3, 'v' => 'Description'],
            ['s' => 3, 'v' => 'Payee / Supplier'],
            ['s' => 3, 'v' => 'Payment Method'],
            ['s' => 3, 'v' => 'Amount (LKR)'],
        ];

        // Data Rows
        $isZebra = false;
        foreach ($items as $item) {
            $textStyle = $isZebra ? 5 : 4;
            $centerStyle = $isZebra ? 9 : 8;
            $numStyle = $isZebra ? 7 : 6;

            $rows[] = [
                ['s' => $centerStyle, 'v' => (string)$item['id']],
                ['s' => $centerStyle, 'v' => (string)$item['expense_date']],
                ['s' => $centerStyle, 'v' => (string)$item['division_name']],
                ['s' => $textStyle, 'v' => (string)$item['category_name']],
                ['s' => $textStyle, 'v' => (string)($item['subcategory_name'] ?? '—')],
                ['s' => $textStyle, 'v' => (string)$item['description']],
                ['s' => $textStyle, 'v' => (string)($item['payee_name'] ?? '—')],
                ['s' => $centerStyle, 'v' => (string)$item['payment_method']],
                ['s' => $numStyle, 't' => 'number', 'v' => (float)$item['amount']],
            ];
            $isZebra = !$isZebra;
        }

        // Summary / Total Row
        $startRow = 5 + (!empty($metadata['filters']) ? 1 : 0);
        $endRow = $startRow + count($items) - 1;
        $rows[] = [
            ['s' => 10, 'v' => 'TOTAL AMOUNT (LKR)'],
            ['s' => 10, 'v' => ''],
            ['s' => 10, 'v' => ''],
            ['s' => 10, 'v' => ''],
            ['s' => 10, 'v' => ''],
            ['s' => 10, 'v' => ''],
            ['s' => 10, 'v' => ''],
            ['s' => 10, 'v' => count($items) . ' records'],
            ['s' => 11, 't' => 'number', 'v' => (float)$totalAmount],
        ];

        return TinyTogsXlsxWriter::createWorkbook('Expenses Report', $colWidths, $rows);
    }

    /**
     * Generate PDF export for expenses register (Landscape A4 multi-page)
     */
    public static function exportExpensesPdf(array $metadata, array $items, float $totalAmount): string {
        $pdf = new TinyTogsPdfReport('L', 'mm', 'A4');
        $pdf->reportTitle = $metadata['title'];
        $pdf->periodLabel = $metadata['period'];
        $pdf->divisionLabel = $metadata['division'];
        $pdf->filterSummary = $metadata['filters'] ?? '';
        $pdf->AliasNbPages();
        $pdf->AddPage();

        // KPI Box
        $pdf->renderKpiBox([
            ['label' => 'Total Expenses', 'value' => format_currency($totalAmount)],
            ['label' => 'Transactions Count', 'value' => number_format(count($items)) . ' records'],
            ['label' => 'Average Spend', 'value' => count($items) > 0 ? format_currency($totalAmount / count($items)) : 'Rs. 0.00'],
            ['label' => 'Reporting Period', 'value' => $metadata['period']],
        ]);

        // Table Header definition
        $cols = [
            ['title' => 'ID', 'w' => 14, 'align' => 'C'],
            ['title' => 'Date', 'w' => 22, 'align' => 'C'],
            ['title' => 'Division', 'w' => 22, 'align' => 'C'],
            ['title' => 'Category', 'w' => 40, 'align' => 'L'],
            ['title' => 'Description', 'w' => 70, 'align' => 'L'],
            ['title' => 'Payee / Supplier', 'w' => 45, 'align' => 'L'],
            ['title' => 'Method', 'w' => 26, 'align' => 'C'],
            ['title' => 'Amount (LKR)', 'w' => 38, 'align' => 'R'],
        ];

        $drawHeader = function() use ($pdf, $cols) {
            $pdf->SetFont('Arial', 'B', 8);
            $pdf->SetFillColor(13, 110, 253);
            $pdf->SetDrawColor(203, 213, 225);
            $pdf->SetTextColor(255, 255, 255);
            foreach ($cols as $c) {
                $pdf->Cell($c['w'], 7, export_pdf_clean($c['title']), 1, 0, $c['align'], true);
            }
            $pdf->Ln(7);
        };

        $drawHeader();

        // Rows
        $pdf->SetFont('Arial', '', 8);
        $isZebra = false;

        foreach ($items as $item) {
            $pdf->checkPageBreak(6);
            if ($pdf->GetY() == 10 || $pdf->GetY() < 25) {
                // Just had a page break, re-draw header
                $drawHeader();
                $pdf->SetFont('Arial', '', 8);
            }

            if ($isZebra) {
                $pdf->SetFillColor(248, 250, 252);
            } else {
                $pdf->SetFillColor(255, 255, 255);
            }
            $pdf->SetTextColor(15, 23, 42);

            $pdf->Cell(14, 6, '#' . $item['id'], 1, 0, 'C', true);
            $pdf->Cell(22, 6, $item['expense_date'], 1, 0, 'C', true);
            $pdf->Cell(22, 6, export_pdf_clean($item['division_name']), 1, 0, 'C', true);
            
            $catText = $item['category_name'];
            if (!empty($item['subcategory_name'])) {
                $catText .= ' (' . $item['subcategory_name'] . ')';
            }
            $pdf->Cell(40, 6, export_pdf_clean(substr($catText, 0, 24)), 1, 0, 'L', true);
            $pdf->Cell(70, 6, export_pdf_clean(substr($item['description'], 0, 44)), 1, 0, 'L', true);
            $pdf->Cell(45, 6, export_pdf_clean(substr($item['payee_name'] ?? '—', 0, 26)), 1, 0, 'L', true);
            $pdf->Cell(26, 6, export_pdf_clean($item['payment_method']), 1, 0, 'C', true);
            $pdf->Cell(38, 6, number_format((float)$item['amount'], 2), 1, 1, 'R', true);

            $isZebra = !$isZebra;
        }

        // Total Row
        $pdf->checkPageBreak(8);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->SetFillColor(226, 232, 240);
        $pdf->SetTextColor(15, 23, 42);
        $pdf->Cell(239, 7, 'TOTAL AMOUNT (LKR)', 1, 0, 'R', true);
        $pdf->Cell(38, 7, number_format($totalAmount, 2), 1, 1, 'R', true);

        return $pdf->Output('S');
    }

    /**
     * Generate Excel export for Category-wise report
     */
    public static function exportCategoryExcel(array $metadata, array $categories, float $totalAmount): string {
        $colWidths = [10, 32, 20, 18, 22, 16, 22];
        $rows = [];

        $rows[] = [['s' => 1, 'v' => 'Tiny Togs - Shop Expense Management System']];
        $rows[] = [['s' => 2, 'v' => 'Report: Category-wise Spend Summary | Division: ' . $metadata['division'] . ' | Period: ' . $metadata['period'] . ' | Exported: ' . date('d M Y H:i')]];
        $rows[] = [];

        $rows[] = [
            ['s' => 3, 'v' => '#'],
            ['s' => 3, 'v' => 'Category Name'],
            ['s' => 3, 'v' => 'Division'],
            ['s' => 3, 'v' => 'Transactions'],
            ['s' => 3, 'v' => 'Total Amount (LKR)'],
            ['s' => 3, 'v' => '% of Spend'],
            ['s' => 3, 'v' => 'Average / Tx (LKR)'],
        ];

        $isZebra = false;
        $i = 1;
        foreach ($categories as $c) {
            $textStyle = $isZebra ? 5 : 4;
            $centerStyle = $isZebra ? 9 : 8;
            $numStyle = $isZebra ? 7 : 6;
            $share = ($totalAmount > 0) ? ($c['total_amount'] / $totalAmount) * 100 : 0;

            $rows[] = [
                ['s' => $centerStyle, 'v' => (string)$i++],
                ['s' => $textStyle, 'v' => (string)$c['category_name']],
                ['s' => $centerStyle, 'v' => (string)$c['division_name']],
                ['s' => $centerStyle, 'v' => (string)$c['transaction_count']],
                ['s' => $numStyle, 't' => 'number', 'v' => (float)$c['total_amount']],
                ['s' => $centerStyle, 'v' => number_format($share, 1) . '%'],
                ['s' => $numStyle, 't' => 'number', 'v' => (float)$c['avg_amount']],
            ];
            $isZebra = !$isZebra;
        }

        $rows[] = [
            ['s' => 10, 'v' => 'TOTAL'],
            ['s' => 10, 'v' => ''],
            ['s' => 10, 'v' => ''],
            ['s' => 10, 'v' => array_sum(array_column($categories, 'transaction_count')) . ' tx'],
            ['s' => 11, 't' => 'number', 'v' => (float)$totalAmount],
            ['s' => 10, 'v' => '100.0%'],
            ['s' => 10, 'v' => ''],
        ];

        return TinyTogsXlsxWriter::createWorkbook('Category Report', $colWidths, $rows);
    }

    /**
     * Generate PDF export for Category-wise report (Portrait A4)
     */
    public static function exportCategoryPdf(array $metadata, array $categories, float $totalAmount): string {
        $pdf = new TinyTogsPdfReport('P', 'mm', 'A4');
        $pdf->reportTitle = 'Category-wise Expense Breakdown';
        $pdf->periodLabel = $metadata['period'];
        $pdf->divisionLabel = $metadata['division'];
        $pdf->AliasNbPages();
        $pdf->AddPage();

        $pdf->renderKpiBox([
            ['label' => 'Total Category Spend', 'value' => format_currency($totalAmount)],
            ['label' => 'Active Categories', 'value' => count($categories) . ' categories'],
            ['label' => 'Total Expenses Count', 'value' => number_format(array_sum(array_column($categories, 'transaction_count')))],
        ]);

        $cols = [
            ['title' => '#', 'w' => 10, 'align' => 'C'],
            ['title' => 'Category Name', 'w' => 60, 'align' => 'L'],
            ['title' => 'Division', 'w' => 25, 'align' => 'C'],
            ['title' => 'Count', 'w' => 20, 'align' => 'C'],
            ['title' => 'Total (LKR)', 'w' => 35, 'align' => 'R'],
            ['title' => 'Share', 'w' => 16, 'align' => 'C'],
            ['title' => 'Average (LKR)', 'w' => 24, 'align' => 'R'],
        ];

        // Draw header
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->SetFillColor(13, 110, 253);
        $pdf->SetTextColor(255, 255, 255);
        foreach ($cols as $c) {
            $pdf->Cell($c['w'], 7, export_pdf_clean($c['title']), 1, 0, $c['align'], true);
        }
        $pdf->Ln(7);

        $pdf->SetFont('Arial', '', 8);
        $isZebra = false;
        $i = 1;

        foreach ($categories as $c) {
            $pdf->checkPageBreak(6);
            if ($isZebra) {
                $pdf->SetFillColor(248, 250, 252);
            } else {
                $pdf->SetFillColor(255, 255, 255);
            }
            $pdf->SetTextColor(15, 23, 42);
            $share = ($totalAmount > 0) ? ($c['total_amount'] / $totalAmount) * 100 : 0;

            $pdf->Cell(10, 6, $i++, 1, 0, 'C', true);
            $pdf->Cell(60, 6, export_pdf_clean(substr($c['category_name'], 0, 36)), 1, 0, 'L', true);
            $pdf->Cell(25, 6, export_pdf_clean($c['division_name']), 1, 0, 'C', true);
            $pdf->Cell(20, 6, number_format($c['transaction_count']), 1, 0, 'C', true);
            $pdf->Cell(35, 6, number_format((float)$c['total_amount'], 2), 1, 0, 'R', true);
            $pdf->Cell(16, 6, number_format($share, 1) . '%', 1, 0, 'C', true);
            $pdf->Cell(24, 6, number_format((float)$c['avg_amount'], 2), 1, 1, 'R', true);

            $isZebra = !$isZebra;
        }

        $pdf->checkPageBreak(8);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->SetFillColor(226, 232, 240);
        $pdf->Cell(115, 7, 'TOTAL AMOUNT (LKR)', 1, 0, 'R', true);
        $pdf->Cell(35, 7, number_format($totalAmount, 2), 1, 0, 'R', true);
        $pdf->Cell(16, 7, '100.0%', 1, 0, 'C', true);
        $pdf->Cell(24, 7, '', 1, 1, 'R', true);

        return $pdf->Output('S');
    }

    /**
     * Generate Excel export for Payment Methods report
     */
    public static function exportPaymentMethodExcel(array $metadata, array $methods, float $totalAmount): string {
        $colWidths = [10, 28, 18, 24, 18, 24];
        $rows = [];

        $rows[] = [['s' => 1, 'v' => 'Tiny Togs - Shop Expense Management System']];
        $rows[] = [['s' => 2, 'v' => 'Report: Payment Methods Analysis | Division: ' . $metadata['division'] . ' | Period: ' . $metadata['period'] . ' | Exported: ' . date('d M Y H:i')]];
        $rows[] = [];

        $rows[] = [
            ['s' => 3, 'v' => '#'],
            ['s' => 3, 'v' => 'Payment Method'],
            ['s' => 3, 'v' => 'Transactions'],
            ['s' => 3, 'v' => 'Total Amount (LKR)'],
            ['s' => 3, 'v' => '% Share'],
            ['s' => 3, 'v' => 'Average / Payment (LKR)'],
        ];

        $isZebra = false;
        $i = 1;
        foreach ($methods as $m) {
            $textStyle = $isZebra ? 5 : 4;
            $centerStyle = $isZebra ? 9 : 8;
            $numStyle = $isZebra ? 7 : 6;
            $share = ($totalAmount > 0) ? ($m['total_amount'] / $totalAmount) * 100 : 0;

            $rows[] = [
                ['s' => $centerStyle, 'v' => (string)$i++],
                ['s' => $textStyle, 'v' => (string)$m['payment_method']],
                ['s' => $centerStyle, 'v' => (string)$m['transaction_count']],
                ['s' => $numStyle, 't' => 'number', 'v' => (float)$m['total_amount']],
                ['s' => $centerStyle, 'v' => number_format($share, 1) . '%'],
                ['s' => $numStyle, 't' => 'number', 'v' => (float)$m['avg_amount']],
            ];
            $isZebra = !$isZebra;
        }

        $rows[] = [
            ['s' => 10, 'v' => 'TOTAL'],
            ['s' => 10, 'v' => ''],
            ['s' => 10, 'v' => array_sum(array_column($methods, 'transaction_count')) . ' tx'],
            ['s' => 11, 't' => 'number', 'v' => (float)$totalAmount],
            ['s' => 10, 'v' => '100.0%'],
            ['s' => 10, 'v' => ''],
        ];

        return TinyTogsXlsxWriter::createWorkbook('Payment Methods', $colWidths, $rows);
    }

    /**
     * Generate PDF export for Payment Methods report (Portrait A4)
     */
    public static function exportPaymentMethodPdf(array $metadata, array $methods, float $totalAmount): string {
        $pdf = new TinyTogsPdfReport('P', 'mm', 'A4');
        $pdf->reportTitle = 'Payment Method Analysis';
        $pdf->periodLabel = $metadata['period'];
        $pdf->divisionLabel = $metadata['division'];
        $pdf->AliasNbPages();
        $pdf->AddPage();

        $pdf->renderKpiBox([
            ['label' => 'Total Amount Paid', 'value' => format_currency($totalAmount)],
            ['label' => 'Total Payments Count', 'value' => number_format(array_sum(array_column($methods, 'transaction_count')))],
            ['label' => 'Methods Active', 'value' => count($methods) . ' payment methods'],
        ]);

        $cols = [
            ['title' => '#', 'w' => 12, 'align' => 'C'],
            ['title' => 'Payment Method', 'w' => 60, 'align' => 'L'],
            ['title' => 'Transactions', 'w' => 30, 'align' => 'C'],
            ['title' => 'Total (LKR)', 'w' => 45, 'align' => 'R'],
            ['title' => '% Share', 'w' => 20, 'align' => 'C'],
            ['title' => 'Average (LKR)', 'w' => 23, 'align' => 'R'],
        ];

        $pdf->SetFont('Arial', 'B', 8);
        $pdf->SetFillColor(13, 110, 253);
        $pdf->SetTextColor(255, 255, 255);
        foreach ($cols as $c) {
            $pdf->Cell($c['w'], 7, export_pdf_clean($c['title']), 1, 0, $c['align'], true);
        }
        $pdf->Ln(7);

        $pdf->SetFont('Arial', '', 8);
        $isZebra = false;
        $i = 1;

        foreach ($methods as $m) {
            $pdf->checkPageBreak(6);
            if ($isZebra) {
                $pdf->SetFillColor(248, 250, 252);
            } else {
                $pdf->SetFillColor(255, 255, 255);
            }
            $pdf->SetTextColor(15, 23, 42);
            $share = ($totalAmount > 0) ? ($m['total_amount'] / $totalAmount) * 100 : 0;

            $pdf->Cell(12, 6, $i++, 1, 0, 'C', true);
            $pdf->Cell(60, 6, export_pdf_clean($m['payment_method']), 1, 0, 'L', true);
            $pdf->Cell(30, 6, number_format($m['transaction_count']), 1, 0, 'C', true);
            $pdf->Cell(45, 6, number_format((float)$m['total_amount'], 2), 1, 0, 'R', true);
            $pdf->Cell(20, 6, number_format($share, 1) . '%', 1, 0, 'C', true);
            $pdf->Cell(23, 6, number_format((float)$m['avg_amount'], 2), 1, 1, 'R', true);

            $isZebra = !$isZebra;
        }

        $pdf->checkPageBreak(8);
        $pdf->SetFont('Arial', 'B', 8);
        $pdf->SetFillColor(226, 232, 240);
        $pdf->Cell(102, 7, 'TOTAL AMOUNT (LKR)', 1, 0, 'R', true);
        $pdf->Cell(45, 7, number_format($totalAmount, 2), 1, 0, 'R', true);
        $pdf->Cell(20, 7, '100.0%', 1, 0, 'C', true);
        $pdf->Cell(23, 7, '', 1, 1, 'R', true);

        return $pdf->Output('S');
    }

    /**
     * Generate Excel export for Independent Petty Cash ledger
     */
    public static function exportPettyCashExcel(array $metadata, array $ledger, array $report): string {
        $colWidths = [10, 14, 16, 20, 36, 18, 18, 22];
        $rows = [];
        $isOverview = !empty($report['is_overview']);
        $title = $isOverview
            ? 'Tiny Togs - Petty Cash Overview (3 Independent Funds)'
            : 'Tiny Togs - ' . ($report['division_name'] ?? '') . ' Petty Cash Report';

        $rows[] = [['s' => 1, 'v' => $title]];
        $rows[] = [['s' => 2, 'v' => 'Period: ' . $metadata['period'] . ' | Exported: ' . date('d M Y H:i')]];

        if ($isOverview) {
            foreach ([1, 2, 3] as $dId) {
                $ds = $report['divisions'][$dId];
                $rows[] = [[
                    's' => 2,
                    'v' => $ds['division_name'] . ' Fund -> Opening: LKR ' . number_format($ds['effective_opening_balance'], 2)
                         . ' | Additions: LKR ' . number_format($ds['period_additions'], 2)
                         . ' | Deductions: LKR ' . number_format($ds['period_deductions'], 2)
                         . ' | Closing: LKR ' . number_format($ds['closing_balance'], 2)
                ]];
            }
        } else {
            $rows[] = [
                ['s' => 2, 'v' => 'Opening Balance: LKR ' . number_format($report['effective_opening_balance'], 2) . ' | Total Additions: LKR ' . number_format($report['period_additions'], 2) . ' | Total Deductions: LKR ' . number_format($report['period_deductions'], 2) . ' | Closing Balance: LKR ' . number_format($report['closing_balance'], 2)]
            ];
        }
        $rows[] = [];

        $rows[] = [
            ['s' => 3, 'v' => 'ID'],
            ['s' => 3, 'v' => 'Date'],
            ['s' => 3, 'v' => 'Type'],
            ['s' => 3, 'v' => 'Division Fund'],
            ['s' => 3, 'v' => 'Description'],
            ['s' => 3, 'v' => 'Addition (LKR)'],
            ['s' => 3, 'v' => 'Deduction (LKR)'],
            ['s' => 3, 'v' => 'Division Balance (LKR)'],
        ];

        if (!$isOverview) {
            $rows[] = [
                ['s' => 8, 'v' => '—'],
                ['s' => 8, 'v' => $metadata['start_date']],
                ['s' => 8, 'v' => 'Balance B/F'],
                ['s' => 8, 'v' => (string)($report['division_name'] ?? '')],
                ['s' => 4, 'v' => 'Opening Balance as of ' . $metadata['start_date']],
                ['s' => 6, 'v' => '—'],
                ['s' => 6, 'v' => '—'],
                ['s' => 6, 't' => 'number', 'v' => (float)$report['effective_opening_balance']],
            ];
        }

        $isZebra = false;
        foreach ($ledger as $t) {
            $textStyle = $isZebra ? 5 : 4;
            $centerStyle = $isZebra ? 9 : 8;
            $numStyle = $isZebra ? 7 : 6;

            $isAdd = ($t['transaction_type'] === 'Addition');
            $amt = (float)$t['amount'];
            $divBalance = (float)($t['running_balance'] ?? 0);

            $rows[] = [
                ['s' => $centerStyle, 'v' => (string)$t['id']],
                ['s' => $centerStyle, 'v' => (string)$t['transaction_date']],
                ['s' => $centerStyle, 'v' => (string)$t['transaction_type']],
                ['s' => $centerStyle, 'v' => (string)($t['division_name'] ?? 'Unassigned')],
                ['s' => $textStyle, 'v' => (string)$t['description']],
                ['s' => $numStyle, 't' => $isAdd ? 'number' : 'string', 'v' => $isAdd ? $amt : '—'],
                ['s' => $numStyle, 't' => !$isAdd ? 'number' : 'string', 'v' => !$isAdd ? $amt : '—'],
                ['s' => $numStyle, 't' => 'number', 'v' => $divBalance],
            ];
            $isZebra = !$isZebra;
        }

        if (!$isOverview) {
            $rows[] = [
                ['s' => 10, 'v' => 'CLOSING BALANCE'],
                ['s' => 10, 'v' => ''],
                ['s' => 10, 'v' => ''],
                ['s' => 10, 'v' => (string)($report['division_name'] ?? '')],
                ['s' => 10, 'v' => 'Period Net Change: LKR ' . number_format($report['net_change'], 2)],
                ['s' => 11, 't' => 'number', 'v' => (float)$report['period_additions']],
                ['s' => 11, 't' => 'number', 'v' => (float)$report['period_deductions']],
                ['s' => 11, 't' => 'number', 'v' => (float)$report['closing_balance']],
            ];
        }

        return TinyTogsXlsxWriter::createWorkbook('Petty Cash Report', $colWidths, $rows);
    }

    /**
     * Generate PDF export for Independent Petty Cash ledger (Landscape A4)
     */
    public static function exportPettyCashPdf(array $metadata, array $ledger, array $report): string {
        $isOverview = !empty($report['is_overview']);
        $pdf = new TinyTogsPdfReport('L', 'mm', 'A4');
        $pdf->reportTitle = $isOverview
            ? 'Petty Cash Ledger Overview (3 Independent Funds)'
            : ($report['division_name'] ?? '') . ' Petty Cash Ledger & Statement';
        $pdf->periodLabel = $metadata['period'];
        $pdf->divisionLabel = $isOverview
            ? 'Independent Funds: Shop | Town | Café'
            : ($report['division_name'] ?? '') . ' Petty Cash Fund';
        $pdf->AliasNbPages();
        $pdf->AddPage();

        if ($isOverview) {
            $kpis = [];
            foreach ([1, 2, 3] as $dId) {
                $ds = $report['divisions'][$dId];
                $kpis[] = [
                    'label' => $ds['division_name'] . ' Closing',
                    'value' => format_currency($ds['closing_balance'])
                ];
            }
            $pdf->renderKpiBox($kpis);
        } else {
            $pdf->renderKpiBox([
                ['label' => 'Effective Opening', 'value' => format_currency($report['effective_opening_balance'])],
                ['label' => 'Total Additions (+)', 'value' => format_currency($report['period_additions'])],
                ['label' => 'Total Deductions (-)', 'value' => format_currency($report['period_deductions'])],
                ['label' => 'Period Net Change', 'value' => ($report['net_change'] >= 0 ? '+' : '') . format_currency($report['net_change'])],
                ['label' => 'Closing Balance', 'value' => format_currency($report['closing_balance'])],
            ]);
        }

        $cols = [
            ['title' => 'ID', 'w' => 14, 'align' => 'C'],
            ['title' => 'Date', 'w' => 22, 'align' => 'C'],
            ['title' => 'Type', 'w' => 24, 'align' => 'C'],
            ['title' => 'Division Fund', 'w' => 28, 'align' => 'C'],
            ['title' => 'Description', 'w' => 95, 'align' => 'L'],
            ['title' => 'Addition (LKR)', 'w' => 30, 'align' => 'R'],
            ['title' => 'Deduction (LKR)', 'w' => 30, 'align' => 'R'],
            ['title' => 'Div. Balance (LKR)', 'w' => 34, 'align' => 'R'],
        ];

        $drawHeader = function() use ($pdf, $cols) {
            $pdf->SetFont('Arial', 'B', 8);
            $pdf->SetFillColor(13, 110, 253);
            $pdf->SetTextColor(255, 255, 255);
            foreach ($cols as $c) {
                $pdf->Cell($c['w'], 7, export_pdf_clean($c['title']), 1, 0, $c['align'], true);
            }
            $pdf->Ln(7);
        };

        $drawHeader();

        if (!$isOverview) {
            $pdf->SetFont('Arial', 'I', 8);
            $pdf->SetFillColor(241, 245, 249);
            $pdf->SetTextColor(71, 85, 105);
            $pdf->Cell(14, 6, '—', 1, 0, 'C', true);
            $pdf->Cell(22, 6, $metadata['start_date'], 1, 0, 'C', true);
            $pdf->Cell(24, 6, 'Balance B/F', 1, 0, 'C', true);
            $pdf->Cell(28, 6, export_pdf_clean($report['division_name'] ?? ''), 1, 0, 'C', true);
            $pdf->Cell(95, 6, export_pdf_clean('Starting Balance as of ' . $metadata['start_date']), 1, 0, 'L', true);
            $pdf->Cell(30, 6, '—', 1, 0, 'R', true);
            $pdf->Cell(30, 6, '—', 1, 0, 'R', true);
            $pdf->SetFont('Arial', 'B', 8);
            $pdf->Cell(34, 6, number_format((float)$report['effective_opening_balance'], 2), 1, 1, 'R', true);
        }

        // Transactions
        $pdf->SetFont('Arial', '', 8);
        $isZebra = false;

        foreach ($ledger as $t) {
            $pdf->checkPageBreak(6);
            if ($pdf->GetY() == 10 || $pdf->GetY() < 25) {
                $drawHeader();
                $pdf->SetFont('Arial', '', 8);
            }

            if ($isZebra) {
                $pdf->SetFillColor(248, 250, 252);
            } else {
                $pdf->SetFillColor(255, 255, 255);
            }
            $pdf->SetTextColor(15, 23, 42);

            $isAdd = ($t['transaction_type'] === 'Addition');
            $amt = (float)$t['amount'];
            $divBalance = (float)($t['running_balance'] ?? 0);

            $pdf->Cell(14, 6, '#' . $t['id'], 1, 0, 'C', true);
            $pdf->Cell(22, 6, $t['transaction_date'], 1, 0, 'C', true);
            $pdf->Cell(24, 6, export_pdf_clean($t['transaction_type']), 1, 0, 'C', true);
            $pdf->Cell(28, 6, export_pdf_clean($t['division_name'] ?? 'Unassigned'), 1, 0, 'C', true);
            $pdf->Cell(95, 6, export_pdf_clean(substr($t['description'], 0, 58)), 1, 0, 'L', true);
            $pdf->Cell(30, 6, $isAdd ? number_format($amt, 2) : '—', 1, 0, 'R', true);
            $pdf->Cell(30, 6, !$isAdd ? number_format($amt, 2) : '—', 1, 0, 'R', true);
            $pdf->Cell(34, 6, number_format($divBalance, 2), 1, 1, 'R', true);

            $isZebra = !$isZebra;
        }

        if (!$isOverview) {
            $pdf->checkPageBreak(8);
            $pdf->SetFont('Arial', 'B', 8);
            $pdf->SetFillColor(226, 232, 240);
            $pdf->Cell(183, 7, 'CLOSING BALANCE AS OF ' . $metadata['end_date'], 1, 0, 'R', true);
            $pdf->Cell(30, 7, number_format((float)$report['period_additions'], 2), 1, 0, 'R', true);
            $pdf->Cell(30, 7, number_format((float)$report['period_deductions'], 2), 1, 0, 'R', true);
            $pdf->Cell(34, 7, number_format((float)$report['closing_balance'], 2), 1, 1, 'R', true);
        }

        return $pdf->Output('S');
    }
}
