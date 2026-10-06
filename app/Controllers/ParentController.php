<?php

namespace App\Controllers;

use App\Models\ParentModel;
use App\Services\AccountService;
use App\Services\AuditService;
use PDO;

class ParentController
{
    private ParentModel $model;
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->model = new ParentModel($db);
    }

    public function index(): array
    {
        return $this->model->all();
    }

    public function search(string $q = '', string $login = ''): array
    {
        return $this->model->search($q, $login);
    }

    public function show(int $id): ?array
    {
        return $this->model->find($id);
    }

    public function childrenOf(int $parentId): array
    {
        return $this->model->childrenOf($parentId);
    }

    public function store(array $data, array $childIds): int
    {
        $id = $this->model->create($data);
        $this->model->syncChildren($id, $childIds);
        AuditService::crud('create', 'parent', $id, $data['full_name']);
        return $id;
    }

    public function update(int $id, array $data, array $childIds): bool
    {
        $ok = $this->model->update($id, $data);
        if ($ok) {
            $this->model->syncChildren($id, $childIds);
            AuditService::crud('update', 'parent', $id, $data['full_name']);
        }
        return $ok;
    }

    public function destroy(int $id): bool
    {
        $parent = $this->model->find($id);
        $ok = $this->model->delete($id);
        if ($ok) {
            AuditService::crud('delete', 'parent', $id, $parent['full_name'] ?? (string) $id);
        }
        return $ok;
    }

    public function generateAccount(int $parentId): array
    {
        return (new AccountService($this->db))->createForParent($parentId);
    }
}
