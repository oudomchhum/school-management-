<?php
/**
 * install.php — One-command fresh database installer.
 *
 * Reads host/port/username/password from config/database.php, connects to
 * the MySQL server (without selecting the app database yet), DROPS and
 * recreates the app database, then runs the migration SQL which creates
 * all tables and the default admin seed.
 *
 * ⚠ Destructive: any existing data in the app database is removed.
 *
 * Usage:
 *   php install.php
 */

// CLI-only: this script DROPS the database, so never allow web execution.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script may only be run from the command line (CLI).\n");
}

/**
 * Minimal environment support — duplicated from bootstrap.php on purpose:
 * the installer must run BEFORE the app database exists, while bootstrap's
 * shared auth/db helpers connect to the database as soon as they are touched.
 */
function env(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    return $value === false ? $default : $value;
}

$envFile = __DIR__ . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        [$name, $value] = array_pad(explode('=', $line, 2), 2, '');
        $name  = trim($name);
        $value = trim($value);
        $len   = strlen($value);
        if ($len >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[$len - 1] === $value[0]) {
            $value = substr($value, 1, -1);
        }
        if ($name !== '' && getenv($name) === false) {
            putenv("$name=$value");
            $_ENV[$name]    = $value;
            $_SERVER[$name] = $value;
        }
    }
}

$config = require __DIR__ . '/config/database.php';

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

$sqlFiles = glob(__DIR__ . '/database/migrations/*.sql');
if (!$sqlFiles) {
    fwrite(STDERR, "No migration files found in database/migrations/\n");
    exit(1);
}
// Filter out 000_migrations_table.sql - it will be created after DB setup
$sqlFiles = array_filter($sqlFiles, function($file) {
    return basename($file) !== '000_migrations_table.sql';
});
sort($sqlFiles);

// Fresh install: drop the app database if it exists.
$pdo->exec('DROP DATABASE IF EXISTS `' . $config['dbname'] . '`');

/**
 * PDO::exec() with a multi-statement script stops at the first error and
 * returns false WITHOUT throwing — so run each migration one statement at
 * a time and surface real errors. (No routines/triggers in the schema,
 * so splitting on ';' at line ends is safe.)
 */
foreach ($sqlFiles as $sqlFile) {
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

    foreach ($statements as $statement) {
        try {
            $pdo->exec($statement);
        } catch (PDOException $e) {
            // Allow duplicate column errors (for backwards compatibility):
            // skip only the offending statement and keep applying the rest
            // of this migration file.
            if (str_contains($e->getMessage(), 'Duplicate column name')) {
                echo '  Skipped statement (column already exists)' . "\n";
                continue;
            }
            fwrite(STDERR, 'Migration failed (' . basename($sqlFile) . '): ' . $e->getMessage() . "\n");
            exit(1);
        }
    }
    echo '  Applied ' . basename($sqlFile) . "\n";
}

// Connect to the newly created database
$pdo2 = new PDO(
    $dsn . ';dbname=' . $config['dbname'],
    $config['username'],
    $config['password']
);

// Create and seed the migrations table
$pdo2->exec("CREATE TABLE IF NOT EXISTS `migrations` (
  `filename` VARCHAR(255) NOT NULL PRIMARY KEY,
  `applied_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Record all applied migrations (except 000_migrations_table.sql)
foreach ($sqlFiles as $sqlFile) {
    $filename = basename($sqlFile);
    $pdo2->prepare('INSERT IGNORE INTO migrations (filename) VALUES (:filename)')
        ->execute(['filename' => $filename]);
}

// Report status
$tables = $pdo2->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$admin = $pdo2->query("SELECT username, role FROM users WHERE username='admin'")->fetch();

echo "✔ Database '{$config['dbname']}' recreated.\n";
echo "  Tables: " . implode(', ', $tables) . "\n";
echo "  Admin user: " . ($admin['username'] ?? 'MISSING') . " (role: " . ($admin['role'] ?? '-') . ")\n";
echo "  Default login: admin / admin123\n";
