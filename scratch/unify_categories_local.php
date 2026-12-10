<?php
$pdo = new PDO("mysql:host=localhost;dbname=tiny_togs", "tiny_togs", "Susara@200611003614", [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

// 1. Make division_id nullable so unified categories are clearly global (outside transaction)
$pdo->exec("ALTER TABLE `expense_categories` MODIFY COLUMN `division_id` INT UNSIGNED DEFAULT NULL");

$pdo->beginTransaction();
try {

    // 2. Find duplicate category names (case-insensitive) and merge into the lowest ID
    $dups = $pdo->query("
        SELECT LOWER(TRIM(category_name)) AS lname, MIN(id) AS keep_id
        FROM expense_categories
        GROUP BY LOWER(TRIM(category_name))
        HAVING COUNT(*) > 1
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($dups as $d) {
        $keepId = (int)$d['keep_id'];
        $lname  = $d['lname'];

        $others = $pdo->prepare("SELECT id FROM expense_categories WHERE LOWER(TRIM(category_name)) = :lname AND id != :keep_id");
        $others->execute([':lname' => $lname, ':keep_id' => $keepId]);
        $otherIds = $others->fetchAll(PDO::FETCH_COLUMN);

        foreach ($otherIds as $oldId) {
            $oldId = (int)$oldId;
            // Re-point expenses and subcategories to keepId
            $pdo->prepare("UPDATE expenses SET category_id = ? WHERE category_id = ?")->execute([$keepId, $oldId]);
            $pdo->prepare("UPDATE expense_subcategories SET category_id = ? WHERE category_id = ?")->execute([$keepId, $oldId]);
            $pdo->prepare("DELETE FROM expense_categories WHERE id = ?")->execute([$oldId]);
            echo "Merged category #{$oldId} -> #{$keepId} ({$lname})\n";
        }
    }

    // 3. Mark all categories as shared (division_id = NULL)
    $pdo->exec("UPDATE expense_categories SET division_id = NULL");

    $pdo->commit();
    echo "SUCCESS: Categories unified! Total categories now: " . $pdo->query("SELECT COUNT(*) FROM expense_categories")->fetchColumn() . "\n";
} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
