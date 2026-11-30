<?php
$filesToUpdate = [
    'Tiny Togs Expenses/includes/category_service.php',
    'Tiny Togs Expenses/includes/expense_service.php',
    'Tiny Togs Expenses/includes/dashboard_data.php',
    'Tiny Togs Expenses/includes/petty_cash_service.php',
    'Tiny Togs Expenses/includes/reports_service.php',
    'Tiny Togs Expenses/reports/export.php',
    'Tiny Togs Expenses/reports/index.php',
    'Tiny Togs Expenses/expenses/shop.php',
    'Tiny Togs Expenses/expenses/town.php',
    'Tiny Togs Expenses/expenses/cafe.php',
    'Tiny Togs Expenses/expenses/index.php'
];

$replacements = [
    // Whole table queries
    '/\bFROM\s+categories\b/i' => 'FROM expense_categories',
    '/\bJOIN\s+categories\b/i' => 'JOIN expense_categories',
    '/\bINTO\s+categories\b/i' => 'INTO expense_categories',
    '/\bUPDATE\s+categories\b/i' => 'UPDATE expense_categories',
    '/\bTABLE\s+categories\b/i' => 'TABLE expense_categories',
    '/\bFROM\s+`categories`\b/i' => 'FROM `expense_categories`',
    '/\bJOIN\s+`categories`\b/i' => 'JOIN `expense_categories`',
    '/\bINTO\s+`categories`\b/i' => 'INTO `expense_categories`',
    '/\bUPDATE\s+`categories`\b/i' => 'UPDATE `expense_categories`',
    
    '/\bFROM\s+subcategories\b/i' => 'FROM expense_subcategories',
    '/\bJOIN\s+subcategories\b/i' => 'JOIN expense_subcategories',
    '/\bINTO\s+subcategories\b/i' => 'INTO expense_subcategories',
    '/\bUPDATE\s+subcategories\b/i' => 'UPDATE expense_subcategories',
    '/\bTABLE\s+subcategories\b/i' => 'TABLE expense_subcategories',
    '/\bFROM\s+`subcategories`\b/i' => 'FROM `expense_subcategories`',
    '/\bJOIN\s+`subcategories`\b/i' => 'JOIN `expense_subcategories`',
    '/\bINTO\s+`subcategories`\b/i' => 'INTO `expense_subcategories`',
    '/\bUPDATE\s+`subcategories`\b/i' => 'UPDATE `expense_subcategories`',
];

$baseDir = 'c:/xampp/htdocs/Tiny Togs/';

foreach ($filesToUpdate as $rel) {
    $full = $baseDir . $rel;
    if (!file_exists($full)) {
        echo "Missing: $full\n";
        continue;
    }
    $content = file_get_contents($full);
    $orig = $content;
    foreach ($replacements as $pat => $rep) {
        $content = preg_replace($pat, $rep, $content);
    }
    if ($content !== $orig) {
        file_put_contents($full, $content);
        echo "Updated: $rel\n";
    } else {
        echo "No changes: $rel\n";
    }
}
