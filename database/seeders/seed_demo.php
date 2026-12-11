<?php
/**
 * seeders/seed_demo.php — applies database/seed_demo.sql to the app database.
 *
 * The seed data lives in a single hand-written SQL file next to this folder;
 * this runner exists so seeding has the same one-command workflow as the
 * migrations (php database/seeders/seed_demo.php) instead of a raw mysql CLI call.
 *
 * Standalone by design (like install.php): it runs right after a fresh
 * install, where bootstrap's shared auth/db helpers cannot be touched yet.
 *
 * Run on a fresh install only — re-running fails on duplicate rows.
 */

// CLI-only maintenance utility — block web execution.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script may only be run from the command line (CLI).\n");
}

/**
 * Minimal environment support — duplicated from bootstrap.php on purpose:
 * this runner must work before/without the app runtime (see install.php).
 */
function env(string $key, ?string $default = null): ?string
{
    $value = getenv($key);
    return $value === false ? $default : $value;
}

$envFile = __DIR__ . '/../../../.env';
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

$config = require __DIR__ . '/../../config/database.php';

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

$sqlFile = __DIR__ . '/../seed_demo.sql';
if (!is_file($sqlFile)) {
    fwrite(STDERR, "Seed file not found: database/seed_demo.sql\n");
    exit(1);
}

/**
 * Same splitter as install.php: run one statement at a time so real errors
 * surface instead of PDO::exec() silently returning false mid-script.
 * (No routines/triggers in the seed file, so splitting on ';' at line ends is safe.)
 */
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

$applied = 0;
foreach ($statements as $statement) {
    try {
        $pdo->exec($statement);
        $applied++;
    } catch (PDOException $e) {
        fwrite(STDERR, 'Seeding failed: ' . $e->getMessage() . "\n");
        fwrite(STDERR, "(Is the database already seeded? seed_demo.sql is meant to run once on a fresh install.)\n");
        exit(1);
    }
}

echo "✔ Applied {$applied} statement(s) from seed_demo.sql to '{$config['dbname']}'.\n";
