<?php

namespace App\Models;

use PDO;

/**
 * SchoolPayment — flexible, non-fee money ledger.
 *
 * Records payments a student makes to the school for any purpose
 * (e.g. "Computer Science course — Term 1 · $400"), independent of the
 * fee/invoice system. APPEND-ONLY by design (same contract as FeePayment):
 * recording a payment inserts a row; correcting a mistake inserts a
 * 'refund' row. Nothing is ever updated or deleted here.
 */
class SchoolPayment
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Insert a payment/refund row; the receipt serial S-000001 is assigned
     * from the row id right after insert.
     */
    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO school_payments
                (student_id, type, purpose, academic_year, term, amount, method, reference, receipt_no, paid_at, note, recorded_by)
             VALUES
                (:student_id, :type, :purpose, :academic_year, :term, :amount, :method, :reference, \'\', :paid_at, :note, :recorded_by)'
        );
        $stmt->execute([
            'student_id'     => (int) $data['student_id'],
            'type'           => $data['type'] ?? 'payment',
            'purpose'        => $data['purpose'],
            'academic_year'  => $data['academic_year'] ?: null,
            'term'           => $data['term'] ?: null,
            'amount'         => (float) $data['amount'],
            'method'         => $data['method'] ?? 'cash',
            'reference'      => $data['reference'] ?: null,
            'paid_at'        => $data['paid_at'],
            'note'           => $data['note'] ?: null,
            'recorded_by'    => $data['recorded_by'] ?? null,
        ]);
        $id = (int) $this->db->lastInsertId();

        $receipt = 'S-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
        $this->db->prepare('UPDATE school_payments SET receipt_no = :r WHERE id = :id AND receipt_no = \'\'')
                 ->execute(['r' => $receipt, 'id' => $id]);
        return $id;
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT sp.*, s.full_name AS student_name, s.reg_number,
                    c.code AS class_code, c.name AS class_name,
                    u.full_name AS collector_name
             FROM school_payments sp
             JOIN students s ON s.id = sp.student_id
             LEFT JOIN classes c ON c.id = s.class_id
             LEFT JOIN users u ON u.id = sp.recorded_by
             WHERE sp.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private function validateOrderBy(string $orderBy, string $default = 'sp.paid_at DESC'): string
    {
        $allowed = ['id', 'student_id', 'type', 'purpose', 'academic_year', 'term', 'amount', 'method', 'reference', 'paid_at', 'recorded_by', 'full_name', 'reg_number', 'class_code', 'class_name', 'collector_name'];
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

    public function all(string $orderBy = 'sp.paid_at DESC'): array
    {
        $orderBy = $this->validateOrderBy($orderBy);
        $stmt = $this->db->query(
            'SELECT sp.*, s.full_name AS student_name, s.reg_number,
                    c.code AS class_code, c.name AS class_name,
                    u.full_name AS collector_name
             FROM school_payments sp
             JOIN students s ON s.id = sp.student_id
             LEFT JOIN classes c ON c.id = s.class_id
             LEFT JOIN users u ON u.id = sp.recorded_by
             ORDER BY ' . $orderBy
        );
        return $stmt->fetchAll();
    }

    public function forStudent(int $studentId, int $limit = 100): array
    {
        $limit = max(1, (int) $limit);
        $stmt = $this->db->prepare(
            'SELECT sp.*
             FROM school_payments sp
             WHERE sp.student_id = :sid
             ORDER BY sp.paid_at DESC, sp.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue('sid', $studentId, PDO::PARAM_INT);
        $stmt->bindValue('limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Net balance for a student: payments minus refunds.
     */
    public function studentSummary(int $studentId): array
    {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(CASE WHEN type = 'payment' THEN amount ELSE -amount END), 0) AS net,
                    COUNT(*) AS records
             FROM school_payments
             WHERE student_id = :sid"
        );
        $stmt->execute(['sid' => $studentId]);
        $row = $stmt->fetch();
        return $row ?: ['net' => 0, 'records' => 0];
    }

    /**
     * Append-only correction: a new 'refund' row mirroring the original.
     * Runs inside a transaction with the original row locked, and stamps
     * the reversal with the unique reference "REFUND-<originalId>" so the
     * same payment can never be reversed twice (DB-enforced).
     */
    public function createReversal(int $originalId, string $note, ?int $recordedBy = null): int
    {
        $reference = 'REFUND-' . $originalId;

        // Nesting-aware: join an already-running transaction instead of
        // failing on a second beginTransaction().
        $ownTransaction = !$this->db->inTransaction();
        if ($ownTransaction) {
            $this->db->beginTransaction();
        }
        try {
            // Lock the original row: find + insert must be atomic.
            $stmt = $this->db->prepare('SELECT * FROM school_payments WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $originalId]);
            $original = $stmt->fetch();
            if (!$original) {
                throw new \InvalidArgumentException('Original payment not found.');
            }
            if ($original['type'] !== 'payment') {
                throw new \InvalidArgumentException('Only payments can be reversed.');
            }

            // The UNIQUE key on reference makes this double-reversal
            // guard race-proof; check first for a friendly message.
            $dupe = $this->db->prepare("SELECT COUNT(*) FROM school_payments WHERE reference = :ref");
            $dupe->execute(['ref' => $reference]);
            if ((int) $dupe->fetchColumn() > 0) {
                throw new \InvalidArgumentException('This payment has already been reversed.');
            }

            $stmt = $this->db->prepare(
                'INSERT INTO school_payments
                    (student_id, type, purpose, academic_year, term, amount, method, reference, receipt_no, paid_at, note, recorded_by)
                 VALUES
                    (:student_id, \'refund\', :purpose, :academic_year, :term, :amount, :method, :reference, \'\', :paid_at, :note, :recorded_by)'
            );
            $stmt->execute([
                'student_id'     => (int) $original['student_id'],
                'purpose'        => $original['purpose'],
                'academic_year'  => $original['academic_year'],
                'term'           => $original['term'],
                'amount'         => (float) $original['amount'],
                'method'         => $original['method'],
                'reference'      => $reference,
                'paid_at'        => date('Y-m-d H:i:s'),
                'note'           => ($note ?: 'Payment reversal') . ' (reverses payment #' . $originalId . ')',
                'recorded_by'    => $recordedBy,
            ]);
            $id = (int) $this->db->lastInsertId();

            $receipt = 'S-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
            $this->db->prepare('UPDATE school_payments SET receipt_no = :r WHERE id = :id AND receipt_no = \'\'')
                     ->execute(['r' => $receipt, 'id' => $id]);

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

    /**
     * Office dashboard numbers (refunds subtract from the net totals).
     */
    public function totals(): array
    {
        return [
            'count'          => (int) $this->db->query('SELECT COUNT(*) FROM school_payments WHERE type = "payment"')->fetchColumn(),
            'total'          => (float) $this->db->query('SELECT COALESCE(SUM(CASE WHEN type = "payment" THEN amount ELSE -amount END), 0) FROM school_payments')->fetchColumn(),
            'this_month'     => (float) $this->db->query(
                "SELECT COALESCE(SUM(CASE WHEN type = 'payment' THEN amount ELSE -amount END), 0) FROM school_payments
                 WHERE DATE_FORMAT(paid_at, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')"
            )->fetchColumn(),
            'refunds'        => (float) $this->db->query('SELECT COALESCE(SUM(amount), 0) FROM school_payments WHERE type = "refund"')->fetchColumn(),
            'students_paid'  => (int) $this->db->query('SELECT COUNT(DISTINCT student_id) FROM school_payments WHERE type = "payment"')->fetchColumn(),
        ];
    }
}