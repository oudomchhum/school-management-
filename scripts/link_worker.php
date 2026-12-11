<?php
/**
 * Link the staff user account to a worker record
 */

// CLI-only maintenance utility — block web execution.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script may only be run from the command line (CLI).\n");
}

require __DIR__ . '/../bootstrap.php';

$pdo = db();

// Find the staff user
$stmt = $pdo->prepare('SELECT id, username FROM users WHERE username = :username LIMIT 1');
$stmt->execute(['username' => 'staff']);
$user = $stmt->fetch();

if (!$user) {
    echo "User 'staff' not found.\n";
    exit(1);
}

// Find an unlinked worker
$stmt = $pdo->query("SELECT id, employee_id, full_name FROM workers WHERE user_id IS NULL AND status = 'active' LIMIT 1");
$worker = $stmt->fetch();

if (!$worker) {
    echo "No unlinked workers found.\n";
    exit(1);
}

// Link them
$stmt = $pdo->prepare('UPDATE workers SET user_id = :user_id WHERE id = :id');
$stmt->execute(['user_id' => $user['id'], 'id' => $worker['id']]);

echo "✓ Linked user 'staff' (ID: {$user['id']}) to worker '{$worker['full_name']}' (ID: {$worker['id']})\n";