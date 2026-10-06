<?php
/**
 * link_account.php — Manually link an existing user account to a teacher/worker record
 *
 * Usage: php scripts/link_account.php <username> <type> <record_id>
 * Example: php scripts/link_account.php john_doe teacher 5
 */

// CLI-only maintenance utility — block web execution.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script may only be run from the command line (CLI).\n");
}

if ($argc < 4) {
    echo "Usage: php scripts/link_account.php <username> <type> <record_id>\n";
    echo "  username: existing username from users table\n";
    echo "  type: 'teacher' or 'worker'\n";
    echo "  record_id: ID from teachers or workers table\n";
    exit(1);
}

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

$username = $argv[1];
$type = $argv[2];
$recordId = (int) $argv[3];

if (!in_array($type, ['teacher', 'worker'], true)) {
    fwrite(STDERR, "Type must be 'teacher' or 'worker'\n");
    exit(1);
}

// Find the user
$stmt = $pdo->prepare('SELECT id, username FROM users WHERE username = :username LIMIT 1');
$stmt->execute(['username' => $username]);
$user = $stmt->fetch();

if (!$user) {
    fwrite(STDERR, "User '$username' not found.\n");
    exit(1);
}

// Check if the person record exists
$table = $type . 's';
$stmt = $pdo->prepare("SELECT id, full_name FROM $table WHERE id = :id LIMIT 1");
$stmt->execute(['id' => $recordId]);
$person = $stmt->fetch();

if (!$person) {
    fwrite(STDERR, ucfirst($type) . " record ID $recordId not found.\n");
    exit(1);
}

// Check if already linked
$stmt = $pdo->prepare("SELECT user_id FROM $table WHERE id = :id LIMIT 1");
$stmt->execute(['id' => $recordId]);
$currentUserId = $stmt->fetchColumn();

if ($currentUserId) {
    echo ucfirst($type) . " is already linked to user ID $currentUserId.\n";
    exit(0);
}

// Link the account
$updateSql = "UPDATE $table SET user_id = :user_id WHERE id = :id";
$stmt = $pdo->prepare($updateSql);
$stmt->execute(['user_id' => $user['id'], 'id' => $recordId]);

echo "✓ Successfully linked user '$username' (ID: {$user['id']}) to $type '{$person['full_name']}' (ID: $recordId)\n";
exit(0);