<?php
require_once __DIR__ . '/../config/database.php';
$sql = file_get_contents(__DIR__ . '/../database/add_app_settings.sql');
getDb()->exec($sql);
echo "Migration add_app_settings.sql executed successfully.\n";
