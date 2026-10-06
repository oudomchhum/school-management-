<?php

namespace App\Controllers;

use App\Models\FeeDiscount;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Services\AuditService;
use App\Services\FeeService;
use PDO;

/**
 * Thin controller for the fees module: parse request → model/service
 * → audit. The pages in public/fees.php call these methods.
 */
class FeeController
{
    private FeeService $fees;

    public function __construct(PDO $db)
    {
        $this->fees = new FeeService($db);
    }

    public function service(): FeeService
    {
        return $this->fees;
    }

    // ---------------- structures ----------------

    public function storeStructure(array $data, ?int $userId): int
    {
        $id = $this->fees->structureModel()->create($data, $userId);
        AuditService::log('create', 'fee_structure', $id,
            sprintf('Fee item "%s" (%s) for %s %s', $data['item_name'], money($data['amount']),
                $data['academic_year'], $data['term']));
        return $id;
    }

    public function deactivateStructure(int $id): bool
    {
        $ok = $this->fees->structureModel()->deactivate($id);
        if ($ok) {
            AuditService::crud('delete', 'fee_structure', $id, 'Fee item deactivated #' . $id);
        }
        return $ok;
    }

    // ---------------- invoices ----------------

    public function generateInvoices(array $data, ?int $userId): array
    {
        return $this->fees->generateInvoices(
            (int) $data['class_id'],
            $data['academic_year'],
            $data['term'],
            $data['due_date'],
            $data['note'] ?: null,
            $userId
        );
    }

    // ---------------- payments ----------------

    public function storePayment(array $data, int $userId): array
    {
        return $this->fees->recordPayment($data, $userId);
    }

    // ---------------- discounts ----------------

    public function storeDiscount(array $data, ?int $userId): int
    {
        $id = $this->fees->discountModel()->create($data, $userId);
        AuditService::log('create', 'fee_discount', $id,
            sprintf('Discount (%s) for student #%d — %s %s',
                $data['kind'], (int) $data['student_id'], $data['academic_year'], $data['term'] ?? 'all terms'));
        return $id;
    }

    public function destroyDiscount(int $id): bool
    {
        $ok = $this->fees->discountModel()->delete($id);
        if ($ok) {
            AuditService::crud('delete', 'fee_discount', $id, 'Discount removed #' . $id);
        }
        return $ok;
    }

    // ---------------- reminders ----------------

    public function sendReminders(string $academicYear, string $term, ?int $userId): int
    {
        return $this->fees->sendReminders($academicYear, $term, $userId);
    }
}
