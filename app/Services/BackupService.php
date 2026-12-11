<?php

namespace App\Services;

use PDO;

/**
 * BACKUP layer. Produces full logical dumps of the MySQL database
 * using only PDO (no mysqldump / shell access needed, so it works on
 * Windows and shared hosting alike). Files land in storage/backups/.
 */
class BackupService
{
    public const KEEP_DEFAULT = 10;

    private PDO $db;
    private string $dir;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->dir = dirname(__DIR__, 2) . '/storage/backups';
        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0775, true);
        }
    }

    /**
     * Create a backup file and return its basename.
     */
    public function create(): string
    {
        $isSqlite = ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
        if ($isSqlite) {
            $dbList = $this->db->query('PRAGMA database_list')->fetch(PDO::FETCH_ASSOC);
            $dbname = !empty($dbList['file']) ? basename((string) $dbList['file']) : 'sqlite';
        } else {
            $dbname = (string) $this->db->query('SELECT DATABASE()')->fetchColumn();
        }

        $filename = 'backup_' . date('Ymd_His') . '.sql';
        $path = $this->dir . '/' . $filename;

        $out = fopen($path, 'w');
        if (!$out) {
            throw new \RuntimeException("Cannot write to {$path}");
        }

        fwrite($out, "-- " . (function_exists('school') ? school() : 'School') . " backup\n");
        fwrite($out, "-- Database: {$dbname} (" . ($isSqlite ? 'SQLite' : 'MySQL') . ")\n-- Generated: " . date('Y-m-d H:i:s') . "\n\n");
        if ($isSqlite) {
            fwrite($out, "PRAGMA foreign_keys = OFF;\n\n");
            $tables = $this->db->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
        } else {
            fwrite($out, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");
            $tables = $this->db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
        }

        foreach ($tables as $table) {
            $safeTable = str_replace('`', '', (string) $table);
            if ($isSqlite) {
                $stmtCreate = $this->db->prepare("SELECT sql FROM sqlite_master WHERE type = 'table' AND name = :t");
                $stmtCreate->execute([':t' => $safeTable]);
                $createSql = (string) $stmtCreate->fetchColumn();
                $xinfo = $this->db->query('PRAGMA table_xinfo(`' . $safeTable . '`)')->fetchAll(PDO::FETCH_ASSOC);
                $insertCols = [];
                foreach ($xinfo as $colInfo) {
                    // hidden == 0 means normal column (2/3 = generated virtual/stored column)
                    if ((int) ($colInfo['hidden'] ?? 0) === 0) {
                        $insertCols[] = (string) $colInfo['name'];
                    }
                }
            } else {
                $create = $this->db->query('SHOW CREATE TABLE `' . $safeTable . '`')->fetch(PDO::FETCH_ASSOC);
                $createSql = (string) ($create['Create Table'] ?? '');
                $insertCols = [];
            }

            fwrite($out, "-- Table {$safeTable}\n");
            fwrite($out, 'DROP TABLE IF EXISTS `' . $safeTable . '`;' . "\n");
            if ($createSql !== '') {
                fwrite($out, rtrim($createSql, "; \t\n\r\0\x0B") . ";\n\n");
            }

            $colSelect = $insertCols
                ? implode(', ', array_map(fn(string $c) => '`' . str_replace('`', '', $c) . '`', $insertCols))
                : '*';
            $colHeader = $insertCols
                ? ' (' . $colSelect . ')'
                : '';

            $stmt = $this->db->query('SELECT ' . $colSelect . ' FROM `' . $safeTable . '`');
            $buffer = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $values = array_map(fn($v) => $v === null ? 'NULL' : $this->db->quote((string) $v), array_values($row));
                $buffer[] = '(' . implode(', ', $values) . ')';
                // Flush in chunks of 200 rows to keep memory flat on big tables.
                if (count($buffer) >= 200) {
                    fwrite($out, 'INSERT INTO `' . $safeTable . '`' . $colHeader . ' VALUES ' . implode(",\n", $buffer) . ";\n");
                    $buffer = [];
                }
            }
            if ($buffer) {
                fwrite($out, 'INSERT INTO `' . $safeTable . '`' . $colHeader . ' VALUES ' . implode(",\n", $buffer) . ";\n");
            }
            fwrite($out, "\n");
        }

        if ($isSqlite) {
            fwrite($out, "PRAGMA foreign_keys = ON;\n");
        } else {
            fwrite($out, "SET FOREIGN_KEY_CHECKS = 1;\n");
        }
        fclose($out);

        AuditService::log('backup_create', 'backup', null, 'Created ' . $filename . ' (' . count($tables) . ' tables)');
        $this->prune();
        return $filename;
    }

    /**
     * @return array<int, array{name: string, size: int, created: int}>
     */
    public function list(): array
    {
        $files = glob($this->dir . '/backup_*.sql') ?: [];
        usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a));
        $list = [];
        foreach ($files as $file) {
            $list[] = [
                'name'    => basename($file),
                'size'    => (int) filesize($file),
                'created' => (int) filemtime($file),
            ];
        }
        return $list;
    }

    /**
     * Absolute path for a backup basename — rejects path traversal.
     */
    public function pathOf(string $filename): string
    {
        $filename = basename($filename);
        if (!preg_match('/^backup_[A-Za-z0-9_]+\.sql$/', $filename)) {
            throw new \RuntimeException('Invalid backup filename.');
        }
        $path = $this->dir . '/' . $filename;
        if (!is_file($path)) {
            throw new \RuntimeException('Backup file not found.');
        }
        return $path;
    }

    public function delete(string $filename): bool
    {
        $deleted = @unlink($this->pathOf($filename));
        if ($deleted) {
            AuditService::log('backup_delete', 'backup', null, 'Deleted ' . basename($filename));
        }
        return $deleted;
    }

    public function download(string $filename): never
    {
        $path = $this->pathOf($filename);
        AuditService::log('backup_download', 'backup', null, 'Downloaded ' . basename($filename));
        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="' . basename($filename) . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }

    /**
     * Keep only the newest N backups.
     */
    public function prune(int $keep = self::KEEP_DEFAULT): int
    {
        $removed = 0;
        foreach (array_slice($this->list(), $keep) as $old) {
            if (@unlink($this->dir . '/' . $old['name'])) {
                $removed++;
            }
        }
        return $removed;
    }
}
