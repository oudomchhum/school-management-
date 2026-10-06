<?php

namespace App\Controllers;

use App\Models\TeacherPayment;
use App\Services\AuditService;
use PDO;

/**
 * TeacherPaymentController — Teacher Payment module (payroll for teaching staff).
 */
class TeacherPaymentController
{
    private TeacherPayment $model;

    public function __construct(PDO $db)
    {
        $this->model = new TeacherPayment($db);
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
        AuditService::log('create', 'teacher_payment', $id, 'Teacher payment recorded.');
        return $id;
    }

    /**
     * Create a reversal entry (append-only correction).
     */
    public function reverse(int $originalPaymentId, string $note, ?int $recordedBy = null): int
    {
        $id = $this->model->createReversal($originalPaymentId, $note, $recordedBy);
        AuditService::log('reverse', 'teacher_payment', $id, "Teacher payment #{$originalPaymentId} reversed.");
        return $id;
    }

    public function totals(): array
    {
        return $this->model->totals();
    }
}
