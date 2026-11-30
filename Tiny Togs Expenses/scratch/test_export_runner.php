<?php
/**
 * Direct invocation tester for reports/export.php
 */

$testCases = [
    'Combined Excel'    => ['format' => 'xlsx', 'report' => 'combined',       'period' => 'this_month'],
    'Combined PDF'      => ['format' => 'pdf',  'report' => 'combined',       'period' => 'this_month'],
    'Combined CSV'      => ['format' => 'csv',  'report' => 'combined',       'period' => 'this_month'],
    'Shop Excel'        => ['format' => 'xlsx', 'report' => 'shop',           'period' => 'this_month'],
    'Shop PDF'          => ['format' => 'pdf',  'report' => 'shop',           'period' => 'this_month'],
    'Town Excel'        => ['format' => 'xlsx', 'report' => 'town',           'period' => 'this_month'],
    'Town PDF'          => ['format' => 'pdf',  'report' => 'town',           'period' => 'this_month'],
    'Café Excel'        => ['format' => 'xlsx', 'report' => 'cafe',           'period' => 'this_month'],
    'Café PDF'          => ['format' => 'pdf',  'report' => 'cafe',           'period' => 'this_month'],
    'Category Excel'    => ['format' => 'xlsx', 'report' => 'category',       'period' => 'this_month'],
    'Category PDF'      => ['format' => 'pdf',  'report' => 'category',       'period' => 'this_month'],
    'Payment Method X'  => ['format' => 'xlsx', 'report' => 'payment_method', 'period' => 'this_month'],
    'Payment Method P'  => ['format' => 'pdf',  'report' => 'payment_method', 'period' => 'this_month'],
    'Petty Cash Excel'  => ['format' => 'xlsx', 'report' => 'petty_cash',     'period' => 'this_month'],
    'Petty Cash PDF'    => ['format' => 'pdf',  'report' => 'petty_cash',     'period' => 'this_month'],
];

echo "========================================\n";
echo "EXPORT CONTROLLER INTEGRATION VERIFICATION\n";
echo "========================================\n";

$php = 'c:\\xampp\\php\\php.exe';
$exportScript = realpath(__DIR__ . '/../reports/export.php');

foreach ($testCases as $label => $params) {
    $tempRunner = __DIR__ . '/temp_runner.php';
    $paramCode = var_export($params, true);
    $scriptContent = <<<PHP
<?php
\$_GET = {$paramCode};
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
\$_SESSION['user_id'] = 1;
\$_SESSION['username'] = 'admin';
\$_SESSION['full_name'] = 'Administrator';
require '{$exportScript}';
PHP;
    file_put_contents($tempRunner, $scriptContent);

    // Run using descriptor spec to capture stdout safely
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w']
    ];
    $process = proc_open("\"{$php}\" \"{$tempRunner}\"", $descriptors, $pipes);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[0]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);

    @unlink($tempRunner);

    $size = strlen($stdout);
    echo sprintf("%-20s : %d bytes\n", $label, $size);

    if ($size < 500) {
        echo "STDERR: " . $stderr . "\n";
        throw new Exception("Export test '{$label}' returned insufficient bytes ({$size})");
    }
}

echo "\nALL 15 CONTROLLER ENDPOINTS RETURNED VALID OUTPUT!\n";
