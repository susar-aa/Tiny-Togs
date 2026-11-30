<?php
$dir = new RecursiveDirectoryIterator('c:/xampp/htdocs/Tiny Togs/Tiny Togs Expenses');
$iterator = new RecursiveIteratorIterator($dir);
$matches = [];
foreach ($iterator as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $content = file_get_contents($file->getPathname());
        $relPath = str_replace('c:/xampp/htdocs/Tiny Togs/Tiny Togs Expenses/', '', str_replace('\\', '/', $file->getPathname()));
        
        // Find categories
        if (preg_match_all('/\b(FROM|JOIN|INTO|UPDATE|TABLE)\s+`?categories`?\b/i', $content, $m)) {
            $matches['categories'][$relPath] = count($m[0]);
        }
        // Find subcategories
        if (preg_match_all('/\b(FROM|JOIN|INTO|UPDATE|TABLE)\s+`?subcategories`?\b/i', $content, $m)) {
            $matches['subcategories'][$relPath] = count($m[0]);
        }
        // Find users
        if (preg_match_all('/\b(FROM|JOIN|INTO|UPDATE|TABLE)\s+`?users`?\b/i', $content, $m)) {
            $matches['users'][$relPath] = count($m[0]);
        }
    }
}
print_r($matches);
