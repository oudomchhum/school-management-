<?php

namespace App\Models;

use PDO;

/**
 * Fee payments — the money ledger. APPEND-ONLY by design:
 * recording a payment inserts a row; correcting a mistake inserts
 * a 'refund' row. Nothing is ever updated or deleted here.
 */
class FeePayment
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Record a payment or refund; the receipt serial R-000123 is
     * assigned from the row id right after insert.
     */
    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO fee_payments (invoice_id, student_id, type, amount, method, reference, receipt_no, paid_at, received_by, note)
             VALUES (:iid, :sid, :type, :amount, :method, :reference, \'\', :paid_at, :received_by, :note)'
        );
        $stmt->execute([
            'iid'         => (int) $data['invoice_id'],
            'sid'         => (int) $data['student_id'],
            'type'        => $data['type'] ?? 'payment',
            'amount'      => (float) $data['amount'],
            'method'      => $data['method'] ?? 'cash',
            'reference'   => $data['reference'] ?: null,
            'paid_at'     => $data['paid_at'],
            'received_by' => $data['received_by'],
            'note'        => $data['note'] ?: null,
        ]);
        $id = (int) $this->db->lastInsertId();

        $receipt = 'R-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
        $this->db->prepare('UPDATE fee_payments SET receipt_no = :r WHERE id = :id AND receipt_no = \'\'')
                 ->execute(['r' => $receipt, 'id' => $id]);
        return $id;
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT fp.*, s.full_name AS student_name, s.reg_number,
                    c.code AS class_code, c.name AS class_name,
                    i.academic_year, i.term, i.due_date,
                    u.full_name AS collector_name
             FROM fee_payments fp
             JOIN students s ON s.id = fp.student_id
             LEFT JOIN classes c ON c.id = s.class_id
             JOIN fee_invoices i ON i.id = fp.invoice_id
             LEFT JOIN users u ON u.id = fp.received_by
             WHERE fp.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function forInvoice(int $invoiceId): array
    {
        $stmt = $this->db->prepare(
            'SELECT fp.*, u.full_name AS collector_name
             FROM fee_payments fp
             LEFT JOIN users u ON u.id = fp.received_by
             WHERE fp.invoice_id = :iid
             ORDER BY fp.paid_at DESC, fp.id DESC'
        );
        $stmt->execute(['iid' => $invoiceId]);
        return $stmt->fetchAll();
    }

    public function forStudent(int $studentId, int $limit = 100): array
    {
        $stmt = $this->db->prepare(
            'SELECT fp.*, i.academic_year, i.term
             FROM fee_payments fp
             JOIN fee_invoices i ON i.id = fp.invoice_id
             WHERE fp.student_id = :sid
             ORDER BY fp.paid_at DESC, fp.id DESC
             LIMIT ' . (int) $limit
        );
        $stmt->execute(['sid' => $studentId]);
        return $stmt->fetchAll();
    }

    public function recent(int $limit = 20): array
    {
        return $this->db->query(
            'SELECT fp.*, s.full_name AS student_name, s.reg_number, u.full_name AS collector_name
             FROM fee_payments fp
             JOIN students s ON s.id = fp.student_id
             LEFT JOIN users u ON u.id = fp.received_by
             ORDER BY fp.paid_at DESC, fp.id DESC
             LIMIT ' . (int) $limit
        )->fetchAll();
    }

    /**
     * One day of collections for the bursar's reconciliation:
     * per payment-method totals (refunds subtracted) + row count.
     */
    public function dailyCollection(string $date): array
    {
        $stmt = $this->db->prepare(
            "SELECT method,
                    COUNT(*) AS txn,
                    SUM(CASE WHEN type = 'payment' THEN amount ELSE -amount END) AS net
             FROM fee_payments
             WHERE DATE(paid_at) = :d
             GROUP BY method
             ORDER BY net DESC"
        );
        $stmt->execute(['d' => $date]);
        return $stmt->fetchAll();
    }

    public function onDate(string $date): array
    {
        $stmt = $this->db->prepare(
            'SELECT fp.*, s.full_name AS student_name, s.reg_number, u.full_name AS collector_name
             FROM fee_payments fp
             JOIN students s ON s.id = fp.student_id
             LEFT JOIN users u ON u.id = fp.received_by
             WHERE DATE(fp.paid_at) = :d
             ORDER BY fp.paid_at, fp.id'
        );
        $stmt->execute(['d' => $date]);
        return $stmt->fetchAll();
    }
}
