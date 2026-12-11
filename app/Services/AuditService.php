<?php

namespace App\Services;

use App\Models\AuditLog;
use PDO;

/**
 * AUDIT LOG layer. Every meaningful state change funnels through
 * AuditService::log(), which records who / what / when / from where.
 * Failures are swallowed on purpose: auditing must never break the
 * request it describes.
 */
class AuditService
{
    /**
     * Append an audit entry. Uses the request session when available
     * (web), and falls back to CLI context (scripts/backup.php).
     */
    public static function log(string $action, string $entity, ?int $entityId = null, ?string $details = null): void
    {
        try {
            $db = self::pdo();
            $stmt = $db->prepare(
                'INSERT INTO audit_logs (user_id, username, action, entity, entity_id, details, ip_address, user_agent)
                 VALUES (:user_id, :username, :action, :entity, :entity_id, :details, :ip, :ua)'
            );
            $stmt->execute([
                'user_id'   => $_SESSION['user_id'] ?? null,
                'username'  => $_SESSION['username'] ?? 'system',
                'action'    => $action,
                'entity'    => $entity,
                'entity_id' => $entityId,
                'details'   => mb_substr((string) $details, 0, 2000),
                'ip'        => $_SERVER['REMOTE_ADDR'] ?? null,
                'ua'        => isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
            ]);
        } catch (\Throwable $e) {
            error_log('[audit] ' . $e->getMessage());
        }
    }

    /**
     * Convenience wrapper for CRUD actions: create/update/delete.
     */
    public static function crud(string $action, string $entity, int $entityId, string $label): void
    {
        self::log($action, $entity, $entityId, ucfirst($action) . ' ' . $entity . ' "' . $label . '"');
    }

    private static function pdo(): PDO
    {
        // Reuse the bootstrap connection when running under the web app;
        // build a fresh one when invoked from CLI scripts.
        if (function_exists('db')) {
            return db();
        }
        $config = require dirname(__DIR__, 2) . '/config/database.php';
        $dsn = sprintf('%s:host=%s;port=%d;dbname=%s;charset=%s', $config['driver'], $config['host'], $config['port'], $config['dbname'], $config['charset']);
        return new PDO($dsn, $config['username'], $config['password'], $config['options']);
    }

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function model(): AuditLog
    {
        return new AuditLog($this->db);
    }
}
