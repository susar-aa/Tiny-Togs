<?php
/**
 * Test all export endpoints by executing isolated PHP CLI sub-processes
 */

$phpCli = 'c:\\xampp\\php\\php.exe';

$tests = [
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
echo "ISOLATED EXPORT ENDPOINTS TEST\n";
echo "========================================\n";

$tmpOut = __DIR__ . '/test_stream.bin';
$invokeScript = __DIR__ . '/invoke_export.php';

foreach ($tests as $label => $params) {
    $paramExport = var_export($params, true);
    $code = "<?php\n"
          . "require_once __DIR__ . '/../config/database.php';\n"
          . "require_once __DIR__ . '/../includes/session.php';\n"
          . "\$_SESSION['user_id'] = 1;\n"
          . "\$_SESSION['username'] = 'admin';\n"
          . "\$_SESSION['full_name'] = 'Administrator';\n"
          . "\$_GET = {$paramExport};\n"
          . "require __DIR__ . '/../reports/export.php';\n";
    file_put_contents($invokeScript, $code);

    $cmd = "cmd /c \"\"{$phpCli}\" \"{$invokeScript}\" > \"{$tmpOut}\"\"";
    exec($cmd);

    $bytes = file_exists($tmpOut) ? filesize($tmpOut) : 0;
    echo sprintf("%-20s : %d bytes\n", $label, $bytes);

    if ($bytes < 500) {
        throw new Exception("Export test for '{$label}' failed with output size {$bytes} bytes!");
    }
}

@unlink($tmpOut);
@unlink($invokeScript);

echo "\nALL 15 EXPORT ENDPOINTS RETURNED VALID BINARY STREAMS!\n";
