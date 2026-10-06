<?php
/**
 * scripts/backup.php — unattended database backup (cron / Task Scheduler).
 *
 * Usage:
 *   php scripts/backup.php
 *
 * Exits 0 on success, 1 on failure; prints the created file path.
 * Combine with a scheduler for daily backups:
 *   Linux crontab (2:00 daily):   0 2 * * * php /path/to/scripts/backup.php
 *   Windows Task Scheduler:       php.exe C:\path\to\scripts\backup.php
 */

// CLI-only: never allow the unattended backup to be triggered over the web.
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script may only be run from the command line (CLI).\n");
}

require __DIR__ . '/../bootstrap.php';

echo 'Starting backup of the school management database...' . PHP_EOL;

try {
    $service = new App\Services\BackupService(db());
    $name = $service->create();
    $size = filesize(dirname(__DIR__) . '/storage/backups/' . $name);
    echo '✔ Backup created: storage/backups/' . $name
       . ' (' . number_format($size / 1024, 1) . ' KB)' . PHP_EOL;
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, '✖ Backup failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
