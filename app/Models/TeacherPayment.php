<?php

namespace App\Models;

use PDO;

/**
 * TeacherPayment — payroll ledger for teaching staff (Teacher Payment module).
 */
class TeacherPayment
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    private function validateOrderBy(string $orderBy, string $default = 'tp.paid_at DESC'): string
    {
        $allowed = ['id', 'teacher_id', 'type', 'period', 'amount', 'method', 'reference', 'paid_at', 'recorded_by', 'full_name', 'staff_number'];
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

    public function all(string $orderBy = 'tp.paid_at DESC'): array
    {
        $orderBy = $this->validateOrderBy($orderBy);
        return $this->db->query(
            "SELECT tp.*, t.full_name AS teacher_name, t.staff_number
             FROM teacher_payments tp
             LEFT JOIN teachers t ON t.id = tp.teacher_id
             ORDER BY $orderBy"
        )->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM teacher_payments WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO teacher_payments (type, teacher_id, period, amount, method, reference, paid_at, note, recorded_by)
             VALUES (:type, :teacher_id, :period, :amount, :method, :reference, :paid_at, :note, :recorded_by)'
        );
        $stmt->execute([
            'type'        => $data['type'] ?? 'payment',
            'teacher_id'  => (int) $data['teacher_id'],
            'period'      => $data['period'],
            'amount'      => (float) $data['amount'],
            'method'      => $data['method'] ?? 'bank_transfer',
            'reference'   => $data['reference'] ?? null,
            'paid_at'     => $data['paid_at'] ?? date('Y-m-d H:i:s'),
            'note'        => $data['note'] ?? null,
            'recorded_by' => $data['recorded_by'] ?? null,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Create a reversal entry for an existing payment (append-only correction).
     * This mirrors the fee_payment pattern where corrections are new rows.
     * Runs inside a transaction with the original row locked, and stamps
     * the reversal with the unique reference "REVERSAL-<id>" so the same
     * payment can never be reversed twice (DB-enforced).
     */
    public function createReversal(int $originalPaymentId, string $note, ?int $recordedBy = null): int
    {
        $reference = 'REVERSAL-' . $originalPaymentId;

        // Nesting-aware: join an already-running transaction instead of
        // failing on a second beginTransaction().
        $ownTransaction = !$this->db->inTransaction();
        if ($ownTransaction) {
            $this->db->beginTransaction();
        }
        try {
            // Lock the original row: find + insert must be atomic.
            $stmt = $this->db->prepare('SELECT * FROM teacher_payments WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $originalPaymentId]);
            $original = $stmt->fetch();
            if (!$original) {
                throw new \InvalidArgumentException('Original payment not found.');
            }
            if ($original['type'] !== 'payment') {
                throw new \InvalidArgumentException('Only payments can be reversed.');
            }

            // The UNIQUE key on reference makes this double-reversal
            // guard race-proof; check first for a friendly message.
            $dupe = $this->db->prepare('SELECT COUNT(*) FROM teacher_payments WHERE reference = :ref');
            $dupe->execute(['ref' => $reference]);
            if ((int) $dupe->fetchColumn() > 0) {
                throw new \InvalidArgumentException('This payment has already been reversed.');
            }

            $stmt = $this->db->prepare(
                'INSERT INTO teacher_payments (type, teacher_id, period, amount, method, reference, paid_at, note, recorded_by)
                 VALUES (:type, :teacher_id, :period, :amount, :method, :reference, :paid_at, :note, :recorded_by)'
            );
            $stmt->execute([
                'type'        => 'reversal',
                'teacher_id'  => (int) $original['teacher_id'],
                'period'      => $original['period'],
                'amount'      => (float) $original['amount'], // Same amount, negative effect via type
                'method'      => $original['method'],
                'reference'   => $reference,
                'paid_at'     => date('Y-m-d H:i:s'),
                'note'        => ($note ?? 'Payment reversal') . ' (reverses payment #' . $originalPaymentId . ')',
                'recorded_by' => $recordedBy,
            ]);
            $id = (int) $this->db->lastInsertId();

            if ($ownTransaction) {
                $this->db->commit();
            }
            return $id;
        } catch (\Throwable $e) {
            if ($ownTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function totals(): array
    {
        return [
            'count'          => (int) $this->db->query('SELECT COUNT(*) FROM teacher_payments WHERE type = "payment"')->fetchColumn(),
            'total'          => (float) $this->db->query('SELECT COALESCE(SUM(CASE WHEN type = "payment" THEN amount ELSE -amount END), 0) FROM teacher_payments')->fetchColumn(),
            'this_month'     => (float) $this->db->query(
                "SELECT COALESCE(SUM(CASE WHEN type = 'payment' THEN amount ELSE -amount END), 0) FROM teacher_payments
                 WHERE DATE_FORMAT(paid_at, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')"
            )->fetchColumn(),
            'teachers_paid'  => (int) $this->db->query('SELECT COUNT(DISTINCT teacher_id) FROM teacher_payments WHERE type = "payment"')->fetchColumn(),
        ];
    }

    public function byTeacher(int $teacherId): array
    {
        $stmt = $this->db->prepare(
            'SELECT tp.*, t.full_name AS teacher_name
             FROM teacher_payments tp
             LEFT JOIN teachers t ON t.id = tp.teacher_id
             WHERE tp.teacher_id = :tid
             ORDER BY tp.paid_at DESC'
        );
        $stmt->execute(['tid' => $teacherId]);
        return $stmt->fetchAll();
    }
}
