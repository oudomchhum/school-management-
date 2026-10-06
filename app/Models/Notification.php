<?php

namespace App\Models;

use PDO;

class Notification
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Inbox for a user: direct messages + broadcasts to their role.
     */
    public function inbox(int $userId, string $role, int $limit = 100): array
    {
        $limit = max(1, (int) $limit);
        $stmt = $this->db->prepare(
            'SELECT n.*, u.username AS author_name
             FROM notifications n
             LEFT JOIN users u ON u.id = n.created_by
             WHERE (n.recipient_id = :uid AND (n.recipient_role IS NULL OR n.recipient_role = :role))
                OR (n.recipient_id IS NULL AND n.recipient_role = :role2)
             ORDER BY n.created_at DESC
             LIMIT :limit'
        );
        $stmt->bindValue('uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue('role', $role, PDO::PARAM_STR);
        $stmt->bindValue('role2', $role, PDO::PARAM_STR);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function create(array $data, ?int $createdBy): int
    {
        $recipientRole = $data['recipient_role'] ?? null;
        if ($recipientRole !== null
            && $recipientRole !== ''
            && !in_array((string) $recipientRole, User::validRoles(), true)
        ) {
            throw new \InvalidArgumentException(
                sprintf('Invalid broadcast role "%s" — allowed roles: %s.', (string) $recipientRole, implode(', ', User::validRoles()))
            );
        }

        $sql = 'INSERT INTO notifications (recipient_id, recipient_role, title, message, type, created_by)
                VALUES (:recipient_id, :recipient_role, :title, :message, :type, :created_by)';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            'recipient_id'   => !empty($data['recipient_id']) ? (int) $data['recipient_id'] : null,
            'recipient_role' => $recipientRole,
            'title'          => $data['title'],
            'message'        => $data['message'],
            'type'           => $data['type'] ?? 'info',
            'created_by'     => $createdBy,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function markRead(int $id, int $userId): bool
    {
        $stmt = $this->db->prepare('UPDATE notifications SET is_read = 1 WHERE id = :id AND recipient_id = :uid');
        return $stmt->execute(['id' => $id, 'uid' => $userId]);
    }

    public function markAllRead(int $userId): int
    {
        $stmt = $this->db->prepare('UPDATE notifications SET is_read = 1 WHERE recipient_id = :uid AND is_read = 0');
        $stmt->execute(['uid' => $userId]);
        return $stmt->rowCount();
    }

    public function unreadCount(int $userId): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM notifications
             WHERE recipient_id = :uid AND is_read = 0'
        );
        $stmt->execute(['uid' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    public function delete(int $id, int $userId): bool
    {
        $stmt = $this->db->prepare('DELETE FROM notifications WHERE id = :id AND recipient_id = :uid');
        return $stmt->execute(['id' => $id, 'uid' => $userId]);
    }

    /**
     * Sent items (admin/registrar oversight).
     */
    public function sent(?int $createdBy = null, int $limit = 100): array
    {
        $sql = 'SELECT n.*, u.username AS author_name
                FROM notifications n
                LEFT JOIN users u ON u.id = n.created_by';
        if ($createdBy !== null) {
            $sql .= ' WHERE n.created_by = :by';
        }
        $limit = max(1, (int) $limit);
        $sql .= ' ORDER BY n.created_at DESC LIMIT :limit';
        $stmt = $this->db->prepare($sql);
        if ($createdBy !== null) {
            $stmt->bindValue('by', $createdBy, PDO::PARAM_INT);
        }
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Has a notification with this exact title been sent recently?
     * Used to dedupe automatic alerts (e.g. low-attendance warnings).
     */
    public function recentTitleExists(string $title, int $days = 7): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM notifications
             WHERE title = :title AND created_at >= NOW() - INTERVAL :d DAY'
        );
        $stmt->bindValue('title', $title, PDO::PARAM_STR);
        $stmt->bindValue('d', $days, PDO::PARAM_INT);
        $stmt->execute();
        return (int) $stmt->fetchColumn() > 0;
    }
}
