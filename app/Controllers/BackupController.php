<?php

namespace App\Controllers;

use App\Services\BackupService;
use PDO;

class BackupController
{
    private BackupService $service;

    public function __construct(PDO $db)
    {
        $this->service = new BackupService($db);
    }

    public function index(): array
    {
        return $this->service->list();
    }

    public function create(): string
    {
        return $this->service->create();
    }

    public function download(string $filename): never
    {
        $this->service->download($filename);
    }

    public function destroy(string $filename): bool
    {
        return $this->service->delete($filename);
    }
}
