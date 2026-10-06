<?php
/**
 * Fix worker user account linking
 */

// CLI-only maintenance utility — block web execution.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script may only be run from the command line (CLI).\n");
}

require __DIR__ . '/../bootstrap.php';

$pdo = db();

// Check worker users
echo "=== Worker Users ===\n";
$stmt = $pdo->query("SELECT u.id, u.username, w.full_name FROM users u LEFT JOIN workers w ON w.user_id = u.id WHERE u.role = 'worker'");
$workerUsers = $stmt->fetchAll();

foreach ($workerUsers as $wu) {
    echo "User: {$wu['username']} - Worker: " . ($wu['full_name'] ?? 'NOT LINKED') . "\n";
}

// Find any unlinked workers
echo "\n=== Unlinked Workers ===\n";
$stmt = $pdo->query("SELECT id, employee_id, full_name FROM workers WHERE user_id IS NULL AND status = 'active'");
$unlinkedWorkers = $stmt->fetchAll();

if ($unlinkedWorkers) {
    foreach ($unlinkedWorkers as $uw) {
        echo "Worker #{$uw['id']}: {$uw['employee_id']} - {$uw['full_name']}\n";
    }
} else {
    echo "None\n";
}

// Find the staff user and link if needed
$stmt = $pdo->prepare('SELECT id, username FROM users WHERE username = :username LIMIT 1');
$stmt->execute(['username' => 'staff']);
$staffUser = $stmt->fetch();

if ($staffUser) {
    echo "\n=== Creating worker for staff user ===\n";
    // Create a dummy worker record to link to the staff user
    $stmt = $pdo->prepare("INSERT INTO workers (employee_id, full_name, status, user_id) VALUES (:employee_id, :full_name, 'active', :user_id)");
    $stmt->execute([
        'employee_id' => 'STAFF-001',
        'full_name' => 'Staff User',
        'user_id' => $staffUser['id']
    ]);
    echo "✓ Created worker record linked to staff user\n";
} else {
    echo "\nNo staff user found\n";
}