<?php
$pdo = new PDO('sqlite:' . __DIR__ . '/storage/database.sqlite');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$n = $pdo->exec("DELETE FROM role_permissions WHERE role_id = 4 AND permission_id IN (13, 20)");
echo "deleted grants: $n\n";
$rows = $pdo->query("SELECT p.module_key FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = 4 ORDER BY p.module_key")->fetchAll(PDO::FETCH_COLUMN);
echo "STUDENT MODULES NOW: " . implode(", ", $rows) . "\n";
