<?php
/**
 * check_links.php — Find teachers/workers without linked accounts
 * and users without linked teacher/worker records
 */

// CLI-only maintenance utility — block web execution.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script may only be run from the command line (CLI).\n");
}

// Boots the autoloader and defines the env() helper used by config files.
require __DIR__ . '/../bootstrap.php';

$config = require __DIR__ . '/../config/database.php';
$dsn = sprintf(
    '%s:host=%s;port=%d;dbname=%s;charset=%s',
    $config['driver'],
    $config['host'],
    $config['port'],
    $config['dbname'],
    $config['charset']
);

try {
    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
} catch (PDOException $e) {
    fwrite(STDERR, "Database connection failed: " . $e->getMessage() . "\n");
    exit(1);
}

echo "=== Teachers without accounts ===\n";
$stmt = $pdo->query("SELECT id, staff_number, full_name FROM teachers WHERE user_id IS NULL AND status = 'active'");
$teachers = $stmt->fetchAll();
if ($teachers) {
    foreach ($teachers as $t) {
        echo "  Teacher #{$t['id']}: {$t['staff_number']} - {$t['full_name']}\n";
    }
} else {
    echo "  None - all teachers have accounts\n";
}

echo "\n=== Workers without accounts ===\n";
$stmt = $pdo->query("SELECT id, employee_id, full_name FROM workers WHERE user_id IS NULL AND status = 'active'");
$workers = $stmt->fetchAll();
if ($workers) {
    foreach ($workers as $w) {
        echo "  Worker #{$w['id']}: {$w['employee_id']} - {$w['full_name']}\n";
    }
} else {
    echo "  None - all workers have accounts\n";
}

echo "\n=== Users without linked records ===\n";
$stmt = $pdo->query("SELECT u.id, u.username, u.role FROM users u
    LEFT JOIN teachers t ON t.user_id = u.id
    LEFT JOIN workers w ON w.user_id = u.id
    WHERE u.role IN ('teacher', 'worker')
    AND t.id IS NULL AND w.id IS NULL");
$unlinkedUsers = $stmt->fetchAll();
if ($unlinkedUsers) {
    foreach ($unlinkedUsers as $u) {
        echo "  User #{$u['id']}: {$u['username']} (role: {$u['role']})\n";
    }
} else {
    echo "  None - all teacher/worker users are linked\n";
}

echo "\n=== Usage to link accounts ===\n";
echo "php scripts/link_account.php <username> <type> <record_id>\n";
echo "Example: php scripts/link_account.php john_doe teacher 5\n";