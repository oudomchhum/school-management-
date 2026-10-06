<?php

namespace App\Controllers;

use App\Services\InvestorService;
use PDO;

/**
 * INVESTOR — thin wrapper around InvestorService. The dedicated pages
 * (public/dashboard.php investor branch, public/investor_report.php)
 * call these read-only aggregate methods; no mutations happen here.
 */
class InvestorController
{
    private InvestorService $investor;

    public function __construct(PDO $db)
    {
        $this->investor = new InvestorService($db);
    }

    public function summary(): array
    {
        return $this->investor->summary();
    }

    public function monthlyTrend(int $months = 6): array
    {
        return $this->investor->monthlyTrend($months);
    }

    public function enrolmentMonthly(int $months = 6): array
    {
        return $this->investor->enrolmentMonthly($months);
    }

    public function attendanceMonthly(int $months = 6): array
    {
        return $this->investor->attendanceMonthly($months);
    }
}