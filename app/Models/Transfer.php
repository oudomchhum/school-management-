<?php

namespace App\Models;

use PDO;

/**
 * Transfer — student movement record (internal class change / transfer in / out).
 */
class Transfer
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    private function validateOrderBy(string $orderBy, string $default = 't.transfer_date DESC'): string
    {
        $allowed = ['id', 'student_id', 'transfer_type', 'from_class_id', 'to_class_id', 'from_school', 'to_school', 'reason', 'transfer_date', 'certificate_no', 'status', 'recorded_by', 'full_name', 'reg_number', 'from_class_name', 'to_class_name', 'approved_by_name'];
        $parts = preg_split('/\s+/', trim($orderBy), 2);
        $rawCol = strtolower(trim($parts[0]));
        $col = $rawCol;
        if (str_contains($col, '.')) {
            $segments = explode('.', $col);
            $col = end($segments);
        }
        $dir = isset($parts[1]) ? strtoupper(trim($parts[1])) : '';
        if (!in_array($col, $allowed, true) || !in_array($dir, ['ASC', 'DESC', ''], true)) {
            return $default;
        }
        return $orderBy;
    }

    public function all(string $orderBy = 't.transfer_date DESC'): array
    {
        $orderBy = $this->validateOrderBy($orderBy);
        return $this->db->query(
            "SELECT t.*, s.full_name AS student_name, s.reg_number,
                    fc.name AS from_class_name, tc.name AS to_class_name,
                    au.full_name AS approved_by_name
             FROM transfers t
             LEFT JOIN students s ON s.id = t.student_id
             LEFT JOIN classes fc ON fc.id = t.from_class_id
             LEFT JOIN classes tc ON tc.id = t.to_class_id
             LEFT JOIN users au   ON au.id = t.approved_by
             ORDER BY $orderBy"
        )->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT t.*, s.full_name AS student_name, s.reg_number,
                    fc.name AS from_class_name, tc.name AS to_class_name,
                    au.full_name AS approved_by_name
             FROM transfers t
             LEFT JOIN students s ON s.id = t.student_id
             LEFT JOIN classes fc ON fc.id = t.from_class_id
             LEFT JOIN classes tc ON tc.id = t.to_class_id
             LEFT JOIN users au   ON au.id = t.approved_by
             WHERE t.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * New transfers always enter the workflow as PENDING; approval and
     * completion happen through setStatus(), never through the form.
     */
    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO transfers (student_id, transfer_type, from_class_id, to_class_id, from_school, to_school, reason, transfer_date, certificate_no, status, recorded_by)
             VALUES (:student_id, :transfer_type, :from_class_id, :to_class_id, :from_school, :to_school, :reason, :transfer_date, :certificate_no, \'pending\', :recorded_by)'
        );
        $stmt->execute([
            'student_id'     => (int) $data['student_id'],
            'transfer_type'  => $data['transfer_type'] ?? 'internal',
            'from_class_id'  => !empty($data['from_class_id']) ? (int) $data['from_class_id'] : null,
            'to_class_id'    => !empty($data['to_class_id']) ? (int) $data['to_class_id'] : null,
            'from_school'    => $data['from_school'] ?? null,
            'to_school'      => $data['to_school'] ?? null,
            'reason'         => $data['reason'] ?? null,
            'transfer_date'  => $data['transfer_date'] ?? date('Y-m-d'),
            'certificate_no' => $data['certificate_no'] ?? null,
            'recorded_by'    => $data['recorded_by'] ?? null,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Edit the descriptive fields of a transfer. Status is deliberately
     * NOT writable here — it only moves through setStatus() so the
     * pending → approved → completed chain (and its audit trail) holds.
     */
    public function update(int $id, array $data): bool
    {
        $sql = 'UPDATE transfers SET
                    student_id = :student_id, transfer_type = :transfer_type,
                    from_class_id = :from_class_id, to_class_id = :to_class_id,
                    from_school = :from_school, to_school = :to_school,
                    reason = :reason, transfer_date = :transfer_date,
                    certificate_no = :certificate_no
                WHERE id = :id';
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            'student_id'     => (int) $data['student_id'],
            'transfer_type'  => $data['transfer_type'] ?? 'internal',
            'from_class_id'  => !empty($data['from_class_id']) ? (int) $data['from_class_id'] : null,
            'to_class_id'    => !empty($data['to_class_id']) ? (int) $data['to_class_id'] : null,
            'from_school'    => $data['from_school'] ?? null,
            'to_school'      => $data['to_school'] ?? null,
            'reason'         => $data['reason'] ?? null,
            'transfer_date'  => $data['transfer_date'] ?? date('Y-m-d'),
            'certificate_no' => $data['certificate_no'] ?? null,
            'id'             => $id,
        ]);
    }

    /** Allowed status transitions of the transfer workflow (028). */
    public const TRANSITIONS = [
        'pending'  => ['approved', 'completed', 'cancelled'], // direct completion stays possible for walk-in same-day transfers
        'approved' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    /**
     * Move a transfer through the pending → approved → completed/cancelled
     * workflow (migration 028). Approving stamps approved_by/approved_at;
     * completing an internal or incoming transfer updates the student's
     * class in the same transaction. The row itself is never deleted on
     * completion, so the full movement history is preserved.
     */
    public function setStatus(int $id, string $status, ?int $byUserId = null): bool
    {
        if (!array_key_exists($status, self::TRANSITIONS)) {
            throw new \InvalidArgumentException('Unknown transfer status.');
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT * FROM transfers WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $id]);
            $row = $stmt->fetch();
            if (!$row) {
                throw new \RuntimeException('Transfer not found.');
            }
            $from = $row['status'];
            if ($status === $from) {
                $this->db->commit();
                return true; // idempotent re-click
            }
            if (!in_array($status, self::TRANSITIONS[$from] ?? [], true)) {
                throw new \RuntimeException(
                    ucfirst($from) . ' transfers cannot move to ' . $status .
                    ' — allowed: ' . (implode(', ', self::TRANSITIONS[$from] ?? []) ?: 'nothing') . '.'
                );
            }
            $stampBy = in_array($status, ['approved', 'completed'], true) ? $byUserId : null;
            $this->db->prepare('UPDATE transfers SET status = :s,
                                    approved_by = COALESCE(approved_by, :by),
                                    approved_at = IF(:st IN ("approved", "completed"), COALESCE(approved_at, NOW()), approved_at)
                                WHERE id = :id')
                ->execute(['s' => $status, 'by' => $stampBy, 'st' => $status, 'id' => $id]);

            if ($status === 'completed' && !empty($row['to_class_id']) && in_array($row['transfer_type'], ['internal', 'incoming'], true)) {
                $this->db->prepare('UPDATE students SET class_id = :cid WHERE id = :sid')
                    ->execute(['cid' => (int) $row['to_class_id'], 'sid' => (int) $row['student_id']]);
            }
            $this->db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function delete(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM transfers WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }
}
