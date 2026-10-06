<?php

namespace App\Models;

use PDO;

/**
 * Fee invoices — one bill per student per academic year + term.
 * Totals, paid amounts and balances are always DERIVED from
 * fee_invoice_items + fee_payments (never stored), so a payment or
 * refund is reflected everywhere the moment it is recorded.
 */
class FeeInvoice
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Shared SELECT with derived total / paid / refunded / balance.
     */
    private function baseSelect(): string
    {
        return 'SELECT i.*, s.full_name, s.reg_number, s.status AS student_status, s.class_id,
                       c.code AS class_code, c.name AS class_name,
                       COALESCE(t.total, 0)    AS total,
                       COALESCE(p.paid, 0)    AS paid,
                       COALESCE(p.refunded, 0) AS refunded,
                       COALESCE(t.total, 0) - COALESCE(p.paid, 0) + COALESCE(p.refunded, 0) AS balance
                FROM fee_invoices i
                JOIN students s ON s.id = i.student_id
                LEFT JOIN classes c ON c.id = s.class_id
                LEFT JOIN (SELECT invoice_id, SUM(amount) AS total
                           FROM fee_invoice_items GROUP BY invoice_id) t ON t.invoice_id = i.id
                LEFT JOIN (SELECT invoice_id,
                                  SUM(CASE WHEN type = \'payment\' THEN amount ELSE 0 END) AS paid,
                                  SUM(CASE WHEN type = \'refund\'   THEN amount ELSE 0 END) AS refunded
                           FROM fee_payments GROUP BY invoice_id) p ON p.invoice_id = i.id';
    }

    /**
     * Payment status derived from the computed columns.
     */
    public static function statusOf(array $invoice): string
    {
        if ((float) $invoice['total'] <= 0.005) {
            return 'waived';
        }
        if ((float) $invoice['balance'] <= 0.005) {
            return 'paid';
        }
        return ((float) $invoice['paid'] - (float) $invoice['refunded']) > 0 ? 'partial' : 'unpaid';
    }

    public static function isOverdue(array $invoice): bool
    {
        return (float) $invoice['balance'] > 0.005 && $invoice['due_date'] < date('Y-m-d');
    }

    /**
     * A student's overall payment state across ALL invoices (from a
     * studentSummary() row): 'none' | 'paid' | 'partial' | 'unpaid'.
     */
    public static function overallStatusOf(array $summary): string
    {
        if ((float) ($summary['total'] ?? 0) <= 0.005) {
            return 'none';
        }
        if ((float) ($summary['balance'] ?? 0) <= 0.005) {
            return 'paid';
        }
        return ((float) ($summary['paid'] ?? 0) - (float) ($summary['refunded'] ?? 0)) > 0 ? 'partial' : 'unpaid';
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare($this->baseSelect() . ' WHERE i.id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function items(int $invoiceId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM fee_invoice_items WHERE invoice_id = :id ORDER BY id'
        );
        $stmt->execute(['id' => $invoiceId]);
        return $stmt->fetchAll();
    }

    /**
     * All invoices of one student (student/parent portal view).
     */
    public function forStudent(int $studentId): array
    {
        $stmt = $this->db->prepare($this->baseSelect() . ' WHERE i.student_id = :sid ORDER BY i.due_date');
        $stmt->execute(['sid' => $studentId]);
        return $stmt->fetchAll();
    }

    /**
     * Invoice list for the office, optionally narrowed to year/term/class.
     */
    public function listing(string $academicYear = '', string $term = '', int $classId = 0): array
    {
        $sql = $this->baseSelect() . ' WHERE 1 = 1';
        $params = [];
        if ($academicYear !== '') {
            $sql .= ' AND i.academic_year = :ay';
            $params['ay'] = $academicYear;
        }
        if ($term !== '') {
            $sql .= ' AND i.term = :term';
            $params['term'] = $term;
        }
        if ($classId > 0) {
            $sql .= ' AND s.class_id = :cid';
            $params['cid'] = $classId;
        }
        $sql .= ' ORDER BY i.due_date DESC, s.full_name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Invoices with an outstanding balance (the defaulter report),
     * including every parent phone number for follow-up calls.
     */
    public function outstanding(string $academicYear = '', string $term = ''): array
    {
        $sql = 'SELECT x.*,
                       COALESCE(px.parent_phones, \'\') AS parent_phones
                FROM (' . $this->baseSelect() . ' WHERE 1 = 1';
        $params = [];
        if ($academicYear !== '') {
            $sql .= ' AND i.academic_year = :ay';
            $params['ay'] = $academicYear;
        }
        if ($term !== '') {
            $sql .= ' AND i.term = :term';
            $params['term'] = $term;
        }
        $sql .= ') x
                LEFT JOIN (
                    SELECT ps.student_id,
                           GROUP_CONCAT(CONCAT(pa.full_name, \' (\', COALESCE(pa.phone, \'no phone\'), \')\') SEPARATOR \' · \') AS parent_phones
                    FROM parent_student ps
                    JOIN parents pa ON pa.id = ps.parent_id
                    GROUP BY ps.student_id
                ) px ON px.student_id = x.student_id
                WHERE x.balance > 0.005
                ORDER BY x.due_date, x.full_name';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Whole-school fee snapshot for one year/term (collection report):
     * expected vs collected vs outstanding, per class and overall.
     */
    public function collectionSummary(string $academicYear, string $term): array
    {
        $stmt = $this->db->prepare(
            'SELECT COALESCE(c.name, \'(no class)\') AS class_name,
                    COUNT(*)               AS invoices,
                    SUM(b.total)           AS expected,
                    SUM(LEAST(b.paid - b.refunded, b.total)) AS collected,
                    SUM(GREATEST(b.balance, 0)) AS outstanding
             FROM (' . $this->baseSelect() . ' WHERE i.academic_year = :ay AND i.term = :term) b
             LEFT JOIN classes c ON c.id = b.class_id
             GROUP BY c.id, c.name
             ORDER BY c.name'
        );
        $stmt->execute(['ay' => $academicYear, 'term' => $term]);
        return $stmt->fetchAll();
    }

    /**
     * A student's overall fee position across ALL invoices
     * (dashboard card): totals + the next unpaid due date.
     */
    public function studentSummary(int $studentId): array
    {
        return $this->summariesFor([$studentId])[$studentId] ?? [
            'total' => 0.0, 'paid' => 0.0, 'refunded' => 0.0, 'balance' => 0.0,
            'open_invoices' => 0, 'next_due' => null, 'next_invoice_id' => null,
        ];
    }

    /**
     * Batch version of studentSummary for a page of students — one
     * query instead of one per row. Keys are student ids; students
     * without any invoice are absent from the result.
     */
    public function summariesFor(array $studentIds): array
    {
        $result = [];
        if (!$studentIds) {
            return $result;
        }
        $ids = implode(',', array_map('intval', $studentIds));
        $stmt = $this->db->query($this->baseSelect() . " WHERE i.student_id IN ({$ids}) ORDER BY i.due_date");
        foreach ($stmt->fetchAll() as $r) {
            $sid = (int) $r['student_id'];
            $result[$sid] ??= ['total' => 0.0, 'paid' => 0.0, 'refunded' => 0.0, 'balance' => 0.0,
                               'open_invoices' => 0, 'next_due' => null, 'next_invoice_id' => null];
            $result[$sid]['total']    += (float) $r['total'];
            $result[$sid]['paid']     += (float) $r['paid'];
            $result[$sid]['refunded'] += (float) $r['refunded'];
            $result[$sid]['balance']  += (float) $r['balance'];
            if ((float) $r['balance'] > 0.005) {
                $result[$sid]['open_invoices']++;
                if ($result[$sid]['next_due'] === null || $r['due_date'] < $result[$sid]['next_due']) {
                    $result[$sid]['next_due'] = $r['due_date'];
                    $result[$sid]['next_invoice_id'] = (int) $r['id'];
                }
            }
        }
        return $result;
    }

    /**
     * Countdown to a due date for list views: whole days from today.
     * Returns null (no date) or ['days' => int, 'overdue' => bool,
     * 'label' => '1 day left to pay' | 'due today' | '2 days overdue'].
     */
    public static function dueInfo(?string $dueDate): ?array
    {
        if ($dueDate === null) {
            return null;
        }
        $days = (int) round((strtotime($dueDate) - strtotime(date('Y-m-d'))) / 86400);
        if ($days < 0) {
            $n = abs($days);
            return ['days' => $days, 'overdue' => true,
                    'label' => $n === 1 ? '1 day overdue' : "{$n} days overdue"];
        }
        if ($days === 0) {
            return ['days' => 0, 'overdue' => false, 'label' => 'due today'];
        }
        return ['days' => $days, 'overdue' => false,
                'label' => $days === 1 ? '1 day left to pay' : "{$days} days left to pay"];
    }

    /**
     * Does the student already have an invoice for this year+term?
     */
    public function existsFor(int $studentId, string $academicYear, string $term): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM fee_invoices
             WHERE student_id = :sid AND academic_year = :ay AND term = :term'
        );
        $stmt->execute(['sid' => $studentId, 'ay' => $academicYear, 'term' => $term]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Insert an invoice with its line items in one transaction.
     * Returns the new invoice id.
     */
    public function insertWithItems(
        int $studentId,
        string $academicYear,
        string $term,
        string $issueDate,
        string $dueDate,
        array $items,
        ?string $note,
        ?int $userId
    ): int {
        // Nesting-aware: join an already-running transaction (batch calls,
        // tests) instead of failing on a second beginTransaction().
        $ownTransaction = !$this->db->inTransaction();
        if ($ownTransaction) {
            $this->db->beginTransaction();
        }
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO fee_invoices (student_id, academic_year, term, issue_date, due_date, note, created_by)
                 VALUES (:sid, :ay, :term, :issue, :due, :note, :uid)'
            );
            $stmt->execute([
                'sid' => $studentId, 'ay' => $academicYear, 'term' => $term,
                'issue' => $issueDate, 'due' => $dueDate, 'note' => $note, 'uid' => $userId,
            ]);
            $invoiceId = (int) $this->db->lastInsertId();

            $item = $this->db->prepare(
                'INSERT INTO fee_invoice_items (invoice_id, label, amount) VALUES (:iid, :label, :amount)'
            );
            foreach ($items as $label => $amount) {
                $item->execute(['iid' => $invoiceId, 'label' => $label, 'amount' => (float) $amount]);
            }
            if ($ownTransaction) {
                $this->db->commit();
            }
            return $invoiceId;
        } catch (\Throwable $e) {
            if ($ownTransaction) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
