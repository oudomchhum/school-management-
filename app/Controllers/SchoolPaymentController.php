<?php

namespace App\Controllers;

use App\Models\SchoolPayment;
use App\Services\AuditService;
use PDO;

/**
 * SchoolPaymentController — School Payment module.
 * Flexible, non-fee payments collected from students (e.g. a student paying
 * the school for a "Computer Science course — Term 1 · $400").
 */
class SchoolPaymentController
{
    private SchoolPayment $model;

    public function __construct(PDO $db)
    {
        $this->model = new SchoolPayment($db);
    }

    public function index(): array
    {
        return $this->model->all();
    }

    public function show(int $id): ?array
    {
        return $this->model->find($id);
    }

    public function store(array $data): int
    {
        $id = $this->model->create($data);
        AuditService::log('create', 'school_payment', $id,
            sprintf('School payment recorded — %s (%s %s) %s, receipt S-%06d',
                $data['purpose'],
                $data['academic_year'] ?: '—',
                $data['term'] ?: '—',
                money($data['amount']),
                $id
            ));
        return $id;
    }

    /**
     * Append-only correction: refund the original payment (new row).
     */
    public function reverse(int $originalId, string $note, ?int $recordedBy = null): int
    {
        $id = $this->model->createReversal($originalId, $note, $recordedBy);
        AuditService::log('reverse', 'school_payment', $id,
            "School payment #{$originalId} refunded.");
        return $id;
    }

    public function totals(): array
    {
        return $this->model->totals();
    }
}