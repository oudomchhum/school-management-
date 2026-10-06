<?php
/**
 * Quick script to create teacher account for teacher ID 2
 */

// CLI-only maintenance utility — block web execution.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script may only be run from the command line (CLI).\n");
}

require __DIR__ . '/../bootstrap.php';

$service = new App\Services\AccountService(db());
$result = $service->createForTeacher(2);

echo "Account creation result:\n";
print_r($result);