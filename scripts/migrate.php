<?php
/**
 * migrate.php — Non-destructive migration runner for live installations.
 *
 * This script applies database migrations incrementally, tracking which
 * migrations have been applied in a migrations table. It only runs migrations
 * that haven't been applied yet, making it safe for live databases.
 *
 * Usage:
 *   php scripts/migrate.php
 *
 * Each migration runs in a transaction. If a migration fails, the transaction
 * is rolled back and the script exits with an error.
 */

// CLI-only: never allow migrations to be triggered over the web.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script may only be run from the command line (CLI).\n");
}

// Boots the autoloader and defines the env() helper used by config files.
require __DIR__ . '/../bootstrap.php';

$config = require __DIR__ . '/../config/database.php';

$dsn = sprintf(
    '%s:host=%s;port=%d;charset=%s',
    $config['driver'],
    $config['host'],
    $config['port'],
    $config['charset']
);

try {
    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
} catch (PDOException $e) {
    fwrite(STDERR, "Could not connect to MySQL: " . $e->getMessage() . "\n");
    exit(1);
}

// Ensure the database exists and select it
try {
    $pdo->exec("USE `{$config['dbname']}`");
} catch (PDOException $e) {
    fwrite(STDERR, "Database '{$config['dbname']}' does not exist. Run install.php first.\n");
    exit(1);
}

// Create migrations table if it doesn't exist
$pdo->exec("CREATE TABLE IF NOT EXISTS `migrations` (
  `filename` VARCHAR(255) NOT NULL PRIMARY KEY,
  `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Get all migration files
$migrationDir = __DIR__ . '/../database/migrations';
$sqlFiles = glob($migrationDir . '/*.sql');
if (!$sqlFiles) {
    fwrite(STDERR, "No migration files found in database/migrations/\n");
    exit(1);
}
sort($sqlFiles);

// Get already applied migrations
$stmt = $pdo->query("SELECT filename FROM migrations ORDER BY filename");
$applied = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));

/**
 * MySQL implicitly commits on DDL (CREATE/ALTER/DROP...), which silently
 * terminates the transaction the runner started above. Treat the finishing
 * commit/rollback as a no-op in that case instead of dying with an error.
 */
function transactionCommit(PDO $pdo): void
{
    try {
        if ($pdo->inTransaction()) {
            $pdo->commit();
        }
    } catch (PDOException $e) {
        if (!str_contains($e->getMessage(), 'There is no active transaction')) {
            throw $e;
        }
    }
}

function transactionRollback(PDO $pdo): void
{
    try {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    } catch (PDOException $e) {
        if (!str_contains($e->getMessage(), 'There is no active transaction')) {
            throw $e;
        }
    }
}

// Apply pending migrations
$appliedCount = 0;
foreach ($sqlFiles as $sqlFile) {
    $filename = basename($sqlFile);

    // Skip if already applied
    if (isset($applied[$filename])) {
        continue;
    }

    echo "Applying {$filename}...\n";

    // Read and split migration into statements
    $statements = [];
    $current = '';
    foreach (preg_split('/\R/u', (string) file_get_contents($sqlFile)) as $line) {
        $trimmed = ltrim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '--')) {
            continue; // skip blank lines and comments
        }
        $current .= $line . "\n";
        if (substr(rtrim($trimmed), -1) === ';') {
            $statements[] = rtrim($current);
            $current = '';
        }
    }
    if (trim($current) !== '') {
        $statements[] = rtrim($current);
    }

    // Run migration in a transaction
    try {
        $pdo->beginTransaction();

        foreach ($statements as $statement) {
            // Allow duplicate column errors for backwards compatibility
            try {
                $pdo->exec($statement);
            } catch (PDOException $e) {
                if (str_contains($e->getMessage(), 'Duplicate column name')) {
                    echo "  Skipped (column already exists)\n";
                    continue;
                }
                throw $e;
            }
        }

        // Record this migration as applied
        $insertStmt = $pdo->prepare('INSERT INTO migrations (filename) VALUES (:filename)');
        $insertStmt->execute(['filename' => $filename]);

        transactionCommit($pdo);
        echo "  ✔ Applied\n";
        $appliedCount++;
    } catch (PDOException $e) {
        transactionRollback($pdo);
        fwrite(STDERR, "  ✗ Migration failed: " . $e->getMessage() . "\n");
        exit(1);
    }
}

if ($appliedCount === 0) {
    echo "No new migrations to apply. Database is up to date.\n";
} else {
    echo "Successfully applied {$appliedCount} migration(s).\n";
}

exit(0);