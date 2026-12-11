<?php

namespace App\Services;

use App\Models\FeeDiscount;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\Notification;
use App\Models\Student;
use PDO;

/**
 * FEES layer — the bursar's office in code.
 *
 *  - builds invoices for a class from the fee structures, applying
 *    discounts as transparent negative line items;
 *  - records payments/refunds on the append-only ledger;
 *  - notifies students & parents of payments and reminders.
 */
class FeeService
{
    private PDO $db;
    private FeeStructure $structures;
    private FeeInvoice $invoices;
    private FeePayment $payments;
    private FeeDiscount $discounts;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->structures = new FeeStructure($db);
        $this->invoices   = new FeeInvoice($db);
        $this->payments   = new FeePayment($db);
        $this->discounts  = new FeeDiscount($db);
    }

    public function invoiceModel(): FeeInvoice
    {
        return $this->invoices;
    }

    public function paymentModel(): FeePayment
    {
        return $this->payments;
    }

    public function structureModel(): FeeStructure
    {
        return $this->structures;
    }

    public function discountModel(): FeeDiscount
    {
        return $this->discounts;
    }

    /**
     * Generate invoices for every active student of a class.
     * Students who already have an invoice for the year+term are
     * skipped (returns the counts for the flash message).
     */
    public function generateInvoices(int $classId, string $academicYear, string $term, string $dueDate, ?string $note, ?int $userId): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, full_name FROM students WHERE class_id = :cid AND status = 'active' ORDER BY full_name"
        );
        $stmt->execute(['cid' => $classId]);
        $students = $stmt->fetchAll();

        $feeItems = $this->structures->applicableTo($classId, $academicYear, $term);
        $created = 0;
        $skipped = 0;

        foreach ($students as $student) {
            $studentId = (int) $student['id'];
            if ($this->invoices->existsFor($studentId, $academicYear, $term)) {
                $skipped++;
                continue;
            }

            $items = [];
            $subtotal = 0.0;
            foreach ($feeItems as $fi) {
                $label = (string) $fi['item_name'];
                // A school-wide and a class-scoped fee item may share the
                // same name; keep BOTH lines instead of silently letting
                // the last one overwrite the first.
                $n = 2;
                while (array_key_exists($label, $items)) {
                    $label = $fi['item_name'] . " ($n)";
                    $n++;
                }
                $items[$label] = (float) $fi['amount'];
                $subtotal += (float) $fi['amount'];
            }

            // Discounts become visible negative lines, capped at the subtotal.
            $discountTotal = 0.0;
            foreach ($this->discounts->forStudent($studentId, $academicYear, $term) as $d) {
                $value = $d['percent'] !== null
                    ? round($subtotal * (float) $d['percent'] / 100, 2)
                    : (float) $d['amount'];
                if ($value <= 0 || $discountTotal + $value > $subtotal) {
                    continue;
                }
                $baseLabel = $d['percent'] !== null
                    ? sprintf('Discount — %s (%s%%)', $d['kind'], rtrim(rtrim((string) $d['percent'], '0'), '.'))
                    : 'Discount — ' . $d['kind'];
                // Two discounts of the same kind must not collide either.
                $label = $baseLabel;
                $n = 2;
                while (array_key_exists($label, $items)) {
                    $label = "{$baseLabel} ($n)";
                    $n++;
                }
                $items[$label] = -$value;
                $discountTotal += $value;
            }

            $this->invoices->insertWithItems(
                $studentId, $academicYear, $term,
                date('Y-m-d'), $dueDate, $items, $note, $userId
            );
            $created++;
        }

        AuditService::log('create', 'fee_invoice', null,
            "Generated {$created} invoice(s) for class #{$classId} ({$academicYear} {$term}); {$skipped} skipped");
        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Record a payment or refund after validating it against the
     * invoice position. Returns [paymentId, null] or [0, error].
     *
     * The balance check + insert run inside one transaction with the
     * invoice row locked, so two concurrent recordings can never both
     * pass validation against the same derived balance (overpay race).
     */
    public function recordPayment(array $data, int $userId): array
    {
        $invoiceId = (int) $data['invoice_id'];
        $amount = round((float) $data['amount'], 2);
        if ($amount <= 0) {
            return [0, 'Amount must be greater than zero.'];
        }
        $type = ($data['type'] ?? 'payment') === 'refund' ? 'refund' : 'payment';
        if (empty($data['paid_at'])) {
            return [0, 'Please provide the payment date/time.'];
        }

        // Nesting-aware (same convention as FeeInvoice::insertWithItems):
        // join an already-running transaction instead of failing.
        $ownTransaction = !$this->db->inTransaction();
        if ($ownTransaction) {
            $this->db->beginTransaction();
        }
        try {
            // Serialize concurrent payments for this invoice: paid/refunded/
            // balance are derived from fee_payments, so locking the parent
            // invoice row until commit is enough.
            $lock = $this->db->prepare('SELECT id FROM fee_invoices WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $invoiceId]);

            $invoice = $this->invoices->find($invoiceId);
            if (!$invoice) {
                if ($ownTransaction) {
                    $this->db->rollBack();
                }
                return [0, 'Invoice not found.'];
            }

            $netPaid = (float) $invoice['paid'] - (float) $invoice['refunded'];
            if ($type === 'payment' && $amount - (float) $invoice['balance'] > 0.005) {
                if ($ownTransaction) {
                    $this->db->rollBack();
                }
                return [0, 'Amount exceeds the outstanding balance of ' . money($invoice['balance']) . '.'];
            }
            if ($type === 'refund' && $amount - $netPaid > 0.005) {
                if ($ownTransaction) {
                    $this->db->rollBack();
                }
                return [0, 'Refund exceeds the net amount paid (' . money($netPaid) . ') on this invoice.'];
            }

            $id = $this->payments->create([
                'invoice_id' => (int) $invoice['id'],
                'student_id' => (int) $invoice['student_id'],
                'type'       => $type,
                'amount'     => $amount,
                'method'     => $data['method'] ?? 'cash',
                'reference'  => trim($data['reference'] ?? ''),
                'paid_at'    => str_replace('T', ' ', $data['paid_at']),
                'received_by'=> $userId,
                'note'       => trim($data['note'] ?? ''),
            ]);

            if ($ownTransaction) {
                $this->db->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        $receipt = 'R-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
        AuditService::log($type === 'refund' ? 'refund' : 'create', 'fee_payment', $id,
            sprintf('%s of %s for %s (%s %s) on invoice #%d',
                ucfirst($type), money($amount), $invoice['full_name'],
                $invoice['academic_year'], $invoice['term'], (int) $invoice['id']));

        $this->notifyPayment((int) $invoice['student_id'], $invoice, $type, $amount, $receipt);
        return [$id, null];
    }

    /**
     * Tell the student (and linked parents) about a payment/refund.
     */
    private function notifyPayment(int $studentId, array $invoice, string $type, float $amount, string $receipt): void
    {
        $student = (new Student($this->db))->find($studentId);
        if (!$student) {
            return;
        }
        $fresh = $this->invoices->find((int) $invoice['id']);
        $balance = $fresh !== null ? (float) $fresh['balance'] : (float) $invoice['balance'];

        $title = $type === 'refund'
            ? "Refund recorded — receipt {$receipt}"
            : "Payment received — receipt {$receipt}";
        $message = sprintf(
            '%s of %s was recorded for %s (%s %s, receipt %s). Outstanding balance: %s.',
            $type === 'refund' ? 'A refund' : 'A payment',
            money($amount),
            $student['full_name'],
            $invoice['academic_year'],
            $invoice['term'],
            $receipt,
            money(max($balance, 0))
        );

        if (!empty($student['user_id'])) {
            (new NotificationService($this->db))->sendToUser(
                (int) $student['user_id'], $title, $message,
                $type === 'refund' ? 'warning' : 'success'
            );
        }
        foreach ($this->parentsWithAccount($studentId) as $parent) {
            (new NotificationService($this->db))->sendToUser(
                (int) $parent['user_id'], $title, $message,
                $type === 'refund' ? 'warning' : 'success'
            );
        }
    }

    /**
     * Fee reminders for every outstanding invoice in a year/term:
     * notifies the student and linked parents, at most once per
     * student per 7 days. Returns the number of students notified.
     */
    public function sendReminders(string $academicYear, string $term, ?int $userId): int
    {
        $notifModel = new Notification($this->db);
        $service = new NotificationService($this->db);
        $notified = 0;

        foreach ($this->invoices->outstanding($academicYear, $term) as $inv) {
            $studentId = (int) $inv['student_id'];
            $student = (new Student($this->db))->find($studentId);
            if (!$student) {
                continue;
            }
            $title = 'Fee reminder — ' . $student['full_name'];
            if ($notifModel->recentTitleExists($title, 7)) {
                continue;
            }
            $message = sprintf(
                'Outstanding school fees for %s (%s): %s, due %s. Kindly settle the balance at the school office.',
                $academicYear,
                $term,
                money($inv['balance']),
                $inv['due_date']
            );

            $recipients = [];
            if (!empty($student['user_id'])) {
                $recipients[] = (int) $student['user_id'];
            }
            foreach ($this->parentsWithAccount($studentId) as $parent) {
                $recipients[] = (int) $parent['user_id'];
            }
            if (!$recipients) {
                continue; // no login to notify — office must phone (phones on the list)
            }
            foreach ($recipients as $rid) {
                $service->sendToUser($rid, $title, $message, 'warning', $userId);
            }
            $notified++;
        }

        AuditService::log('export', 'fee_reminder', null,
            "Sent fee reminders for {$academicYear} {$term} to {$notified} student account(s)");
        return $notified;
    }

    /**
     * Linked parents of a student that actually have a login.
     */
    private function parentsWithAccount(int $studentId): array
    {
        return array_values(array_filter(
            (new \App\Models\ParentModel($this->db))->parentsOf($studentId),
            static fn($p) => !empty($p['user_id'])
        ));
    }

    /**
     * Default academic year guess: "2026/2027" style, rolling over
     * in September like the rest of the system.
     */
    public static function defaultAcademicYear(): string
    {
        $y = (int) date('n') >= 9 ? (int) date('Y') : (int) date('Y') - 1;
        return $y . '/' . ($y + 1);
    }
}
