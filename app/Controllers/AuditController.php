<?php

namespace App\Controllers;

use App\Models\AuditLog;
use PDO;

class AuditController
{
    private AuditLog $model;

    public function __construct(PDO $db)
    {
        $this->model = new AuditLog($db);
    }

    public function index(array $filters = [], int $limit = 100): array
    {
        return $this->model->query($filters, $limit);
    }

    public function filterOptions(): array
    {
        return [
            'actions' => $this->model->distinctActions(),
            'entities' => $this->model->distinctEntities(),
        ];
    }
}
