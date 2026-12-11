<?php

namespace App\Models;

use PDO;

/**
 * Setting — editable key/value runtime settings (system_settings table,
 * migration 024). Keys missing here fall back to the config files via
 * the helpers in bootstrap.php, so the table is an overlay, not a
 * hard requirement.
 */
class Setting
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $stmt = $this->db->prepare('SELECT setting_value FROM system_settings WHERE setting_key = :k LIMIT 1');
        $stmt->execute(['k' => $key]);
        $value = $stmt->fetchColumn();
        return ($value === false || $value === null || $value === '') ? $default : (string) $value;
    }

    public function set(string $key, string $value, ?int $updatedBy = null): bool
    {
        $stmt = $this->db->prepare(
            'INSERT INTO system_settings (setting_key, setting_value, updated_by)
             VALUES (:k, :v, :by)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
        );
        return $stmt->execute(['k' => $key, 'v' => $value, 'by' => $updatedBy]);
    }

    public function all(): array
    {
        return $this->db->query(
            'SELECT s.*, u.username AS updated_by_name
             FROM system_settings s
             LEFT JOIN users u ON u.id = s.updated_by
             ORDER BY s.setting_key'
        )->fetchAll();
    }

    /** Whitelisted keys the settings page may edit. */
    public static function editable(): array
    {
        return [
            'school_name'              => 'School name shown across the app',
            'school_short'             => 'Short name / initials',
            'currency'                 => 'Currency code for all money display',
            'session_timeout_minutes'  => 'Idle minutes before auto-logout',
            'attendance_low_rate'      => 'Attendance % below which alerts fire',
            'book_low_stock_threshold' => 'Copies left before a book is "low stock"',
        ];
    }
}
