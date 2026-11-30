<?php
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator('c:/xampp/htdocs/Tiny Togs/Tiny Togs Expenses'));
$results = [];
foreach ($files as $f) {
    if (!$f->isFile() || $f->getExtension() !== 'php') continue;
    $content = file_get_contents($f->getPathname());
    $rel = str_replace(['c:/xampp/htdocs/Tiny Togs/Tiny Togs Expenses\\', 'c:/xampp/htdocs/Tiny Togs/Tiny Togs Expenses/'], '', $f->getPathname());
    
    $lines = explode("\n", $content);
    foreach ($lines as $num => $line) {
        if (preg_match('/\b(FROM|JOIN|INTO|UPDATE|TABLE)\s+`?(categories|subcategories|users|login_attempts)`?\b/i', $line)) {
            $results[$rel][] = ($num + 1) . ': ' . trim($line);
        }
    }
}
foreach ($results as $file => $matches) {
    echo "=== $file ===\n";
    foreach ($matches as $m) echo "  $m\n";
}
