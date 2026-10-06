<?php

namespace App\Controllers;

use App\Models\Worker;
use App\Services\AccountService;
use App\Services\AuditService;
use PDO;

class WorkerController
{
    private Worker $model;

    public function __construct(PDO $db)
    {
        $this->model = new Worker($db);
    }

    public function index(): array
    {
        return $this->model->all();
    }

    public function search(string $q = '', string $status = ''): array
    {
        return $this->model->search($q, $status);
    }

    public function show(int $id): ?array
    {
        return $this->model->find($id);
    }

    public function store(array $data): int
    {
        $id = $this->model->create($data);
        AuditService::crud('create', 'worker', $id, $data['full_name']);
        return $id;
    }

    public function update(int $id, array $data): bool
    {
        $ok = $this->model->update($id, $data);
        if ($ok) {
            AuditService::crud('update', 'worker', $id, $data['full_name']);
        }
        return $ok;
    }

    public function destroy(int $id): bool
    {
        $worker = $this->model->find($id);
        if (!$worker) {
            throw new \InvalidArgumentException('Worker not found.');
        }

        $historyChecks = [
            'linked_account' => 'SELECT COUNT(*) FROM users WHERE id = :id AND role = "worker"',
        ];

        $hasHistory = false;
        $historyTypes = [];

        foreach ($historyChecks as $type => $sql) {
            $stmt = $this->db->prepare($sql);
            $stmt->execute(['id' => $id]);
            $count = (int) $stmt->fetchColumn();
            if ($count > 0) {
                $hasHistory = true;
                $historyTypes[] = $type;
            }
        }

        if ($hasHistory) {
            $types = implode(', ', $historyTypes);
            throw new \RuntimeException(
                "Cannot delete worker: they have existing {$types}. " .
                "Set their status to 'inactive' instead to preserve records."
            );
        }

        $ok = $this->model->delete($id);
        if ($ok) {
            AuditService::crud('delete', 'worker', $id, $worker['full_name'] ?? (string) $id);
        }
        return $ok;
    }

    /**
     * Generate a login account for a single worker.
     */
    public function generateAccount(int $workerId): array
    {
        $accountService = new AccountService($this->model->getDb());
        return $accountService->createForWorker($workerId, auth()->userId());
    }

    /**
     * Bulk-generate accounts for all active workers without one.
     */
    public function generateAllAccounts(): array
    {
        $accountService = new AccountService($this->model->getDb());
        return $accountService->createForAllWorkers();
    }
}
