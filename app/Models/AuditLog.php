<?php

namespace App\Models;

use PDO;

class AuditLog
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Filterable audit trail. All filters optional.
     */
    public function query(array $filters = [], int $limit = 100): array
    {
        $sql = 'SELECT * FROM audit_logs';
        $where = [];
        $params = [];
        if (!empty($filters['action'])) {
            $where[] = 'action = :action';
            $params['action'] = $filters['action'];
        }
        if (!empty($filters['entity'])) {
            $where[] = 'entity = :entity';
            $params['entity'] = $filters['entity'];
        }
        if (!empty($filters['username'])) {
            $where[] = 'username LIKE :username';
            $params['username'] = '%' . $filters['username'] . '%';
        }
        if (!empty($filters['from'])) {
            $where[] = 'created_at >= :from';
            $params['from'] = $filters['from'] . ' 00:00:00';
        }
        if (!empty($filters['to'])) {
            $where[] = 'created_at <= :to';
            $params['to'] = $filters['to'] . ' 23:59:59';
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $limit = max(1, min(500, (int) $limit));
        $sql .= ' ORDER BY created_at DESC, id DESC LIMIT :limit';
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function count(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM audit_logs')->fetchColumn();
    }

    /**
     * Distinct actions, for the filter dropdown.
     */
    public function distinctActions(): array
    {
        return $this->db->query('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Distinct entities, for the filter dropdown.
     */
    public function distinctEntities(): array
    {
        return $this->db->query('SELECT DISTINCT entity FROM audit_logs ORDER BY entity')->fetchAll(PDO::FETCH_COLUMN);
    }
}
