<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Book;
use PDO;

/**
 * INVESTOR layer — read-only aggregates for the investor dashboard
 * (public/dashboard.php) and the Investor Report page
 * (public/investor_report.php).
 *
 * Money numbers are always DERIVED at query time from the append-only
 * ledgers (fee_payments, school_payments, teacher_payments, book_sales);
 * refunds/reversals subtract through a CASE WHEN type = ... THEN -amount.
 * Nothing here ever writes.
 */
class InvestorService
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Headline KPI snapshot for the investor dashboard and report page.
     */
    public function summary(): array
    {
        $fee = $this->collectionTotals('fee_payments');
        $sch = $this->collectionTotals('school_payments');
        $pay = $this->payrollTotals();
        $bk  = $this->bookIncome();
        $out = $this->feeBalances();
        $enr = $this->enrolments();
        $att = $this->attendanceOverall();

        return [
            // -- money in (fees + non-fee school payments + book store) --
            'collected_month'       => round($fee['month'] + $sch['month'], 2),
            'collected_total'       => round($fee['total'] + $sch['total'], 2),
            'fees_collected_month'  => $fee['month'],
            'fees_collected_total'  => $fee['total'],
            'school_collected_month'=> $sch['month'],
            'school_collected_total'=> $sch['total'],
            'book_income_month'     => $bk['month'],
            'book_income_total'     => $bk['total'],

            // -- largest cost: teaching payroll --
            'payroll_month'         => $pay['month'],
            'payroll_total'         => $pay['total'],
            'payroll_count'         => $pay['count'],

            // -- fee-collection health --
            'fee_billed'            => $out['billed'],
            'fee_paid'              => $out['paid'],
            'outstanding'           => $out['outstanding'],
            'overdue_count'         => $out['overdue'],
            'collection_rate'       => $out['collection_rate'],

            // -- operations --
            'enrolments_active'     => $enr['active'],
            'enrolments_30d'        => $enr['d30'],
            'enrolments_90d'        => $enr['d90'],
            'attendance_rate'       => $att['rate'],
            'attendance_count'      => $att['total'],
            'attendance_trend'      => (new Attendance($this->db))->trend(14),

            // -- book store stock call-out --
            'low_stock'             => (new Book($this->db))->lowStock(),

            'generated_at'          => date('Y-m-d H:i:s'),
        ];
    }

    /**
     * Income statement per month: fees, school payments, book-store income,
     * payroll and the retained surplus (income − payroll). Oldest first.
     */
    public function monthlyTrend(int $months = 6): array
    {
        $months = max(3, min(24, $months));
        $from = date('Y-m-01', strtotime('first day of -' . ($months - 1) . ' month'));

        $monthsByKey = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $ym = date('Y-m', strtotime("first day of -{$i} month"));
            $monthsByKey[$ym] = [
                'month'   => $ym,
                'fees'    => 0.0,
                'school'  => 0.0,
                'books'   => 0.0,
                'payroll' => 0.0,
            ];
        }

        foreach ($this->ledgerByMonth('fee_payments', $from) as $r) {
            $monthsByKey[$r['ym']]['fees'] = (float) $r['amount'];
        }
        foreach ($this->ledgerByMonth('school_payments', $from) as $r) {
            $monthsByKey[$r['ym']]['school'] = (float) $r['amount'];
        }
        foreach ($this->ledgerByMonth('teacher_payments', $from) as $r) {
            $monthsByKey[$r['ym']]['payroll'] = (float) $r['amount'];
        }
        foreach ($this->bookSalesByMonth($from) as $r) {
            $monthsByKey[$r['ym']]['books'] = (float) $r['amount'];
        }

        $rows = [];
        foreach ($monthsByKey as $m) {
            $m['total_income'] = round($m['fees'] + $m['school'] + $m['books'], 2);
            $m['surplus']      = round($m['total_income'] - $m['payroll'], 2);
            $rows[] = $m;
        }
        return $rows;
    }

    /**
     * New enrolment records per month (last N months, oldest first).
     */
    public function enrolmentMonthly(int $months = 6): array
    {
        $months = max(3, min(24, $months));
        $from = date('Y-m-01', strtotime('first day of -' . ($months - 1) . ' month'));
        $stmt = $this->db->prepare(
            "SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym, COUNT(*) AS added
             FROM enrollments
             WHERE created_at >= :from
             GROUP BY ym ORDER BY ym"
        );
        $stmt->execute(['from' => $from . ' 00:00:00']);
        $byMonth = [];
        foreach ($stmt->fetchAll() as $r) {
            $byMonth[$r['ym']] = (int) $r['added'];
        }

        $rows = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $ym = date('Y-m', strtotime("first day of -{$i} month"));
            $rows[] = ['month' => $ym, 'added' => $byMonth[$ym] ?? 0];
        }
        return $rows;
    }

    /**
     * Attendance rate per month (last N months, oldest first).
     */
    public function attendanceMonthly(int $months = 6): array
    {
        $months = max(3, min(24, $months));
        $from = date('Y-m-01', strtotime('first day of -' . ($months - 1) . ' month'));
        $stmt = $this->db->prepare(
            "SELECT DATE_FORMAT(attendance_date, '%Y-%m') AS ym,
                    COUNT(*) AS total,
                    COALESCE(SUM(status IN ('present','excused')), 0) AS attending
             FROM attendance
             WHERE attendance_date >= :from
             GROUP BY ym ORDER BY ym"
        );
        $stmt->execute(['from' => $from]);
        $byMonth = [];
        foreach ($stmt->fetchAll() as $r) {
            $byMonth[$r['ym']] = $r;
        }

        $rows = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $ym = date('Y-m', strtotime("first day of -{$i} month"));
            $r = $byMonth[$ym] ?? ['ym' => $ym, 'total' => 0, 'attending' => 0];
            $rows[] = [
                'month'    => $ym,
                'total'    => (int) $r['total'],
                'attending'=> (int) $r['attending'],
                'rate'     => (int) $r['total'] > 0
                    ? round((int) $r['attending'] / (int) $r['total'] * 100, 1)
                    : null,
            ];
        }
        return $rows;
    }

    // ------------------------------------------------------------------
    // Private ledgers
    // ------------------------------------------------------------------

    /**
     * Net collected (payments minus refunds) for an append-only ledger.
     * Both fee_payments and school_payments share the 'payment'/'refund'
     * contract and the paid_at column, so one query serves both.
     */
    private function collectionTotals(string $table): array
    {
        $table = in_array($table, ['fee_payments', 'school_payments'], true) ? $table : 'fee_payments';
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(CASE WHEN type = 'payment' THEN amount ELSE -amount END), 0) AS total,
                    COALESCE(SUM(CASE
                        WHEN type = 'payment' AND DATE_FORMAT(paid_at, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m') THEN amount
                        WHEN type = 'refund'  AND DATE_FORMAT(paid_at, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m') THEN -amount
                        ELSE 0 END), 0) AS month
             FROM {$table}"
        );
        $stmt->execute();
        $r = $stmt->fetch();
        return [
            'total' => (float) ($r['total'] ?? 0),
            'month' => (float) ($r['month'] ?? 0),
        ];
    }

    /**
     * Teacher-payroll totals (payments minus reversals).
     */
    private function payrollTotals(): array
    {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(CASE WHEN type = 'payment' THEN amount ELSE -amount END), 0) AS total,
                    COALESCE(SUM(CASE
                        WHEN type = 'payment'  AND DATE_FORMAT(paid_at, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m') THEN amount
                        WHEN type = 'reversal' AND DATE_FORMAT(paid_at, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m') THEN -amount
                        ELSE 0 END), 0) AS month,
                    COUNT(DISTINCT CASE WHEN type = 'payment' THEN teacher_id END) AS cnt
             FROM teacher_payments"
        );
        $stmt->execute();
        $r = $stmt->fetch();
        return [
            'total' => (float) ($r['total'] ?? 0),
            'month' => (float) ($r['month'] ?? 0),
            'count' => (int) ($r['cnt'] ?? 0),
        ];
    }

    /**
     * Book-store revenue: this month + all-time.
     */
    private function bookIncome(): array
    {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(amount), 0) AS total,
                    COALESCE(SUM(CASE WHEN DATE_FORMAT(sold_at, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m') THEN amount ELSE 0 END), 0) AS month
             FROM book_sales"
        );
        $stmt->execute();
        $r = $stmt->fetch();
        return [
            'total' => (float) ($r['total'] ?? 0),
            'month' => (float) ($r['month'] ?? 0),
        ];
    }

    /**
     * Fee-collection health for active students: total billed, net paid,
     * outstanding balance, overdue invoice count and collection rate.
     */
    private function feeBalances(): array
    {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(t.total), 0) AS billed,
                    COALESCE(SUM(p.paid), 0)  AS paid,
                    COALESCE(SUM(t.total - p.paid + p.refunded), 0) AS outstanding,
                    COALESCE(SUM(CASE
                        WHEN (t.total - p.paid + p.refunded) > 0.005 AND i.due_date < CURDATE() THEN 1 ELSE 0
                    END), 0) AS overdue
             FROM fee_invoices i
             JOIN students s ON s.id = i.student_id AND s.status = 'active'
             LEFT JOIN (SELECT invoice_id, SUM(amount) AS total
                        FROM fee_invoice_items GROUP BY invoice_id) t ON t.invoice_id = i.id
             LEFT JOIN (SELECT invoice_id,
                               SUM(CASE WHEN type = 'payment' THEN amount ELSE 0 END) AS paid,
                               SUM(CASE WHEN type = 'refund'   THEN amount ELSE 0 END) AS refunded
                        FROM fee_payments GROUP BY invoice_id) p ON p.invoice_id = i.id"
        );
        $stmt->execute();
        $r = $stmt->fetch();

        $billed = (float) ($r['billed'] ?? 0);
        $paid   = (float) ($r['paid'] ?? 0);
        return [
            'billed'          => $billed,
            'paid'            => $paid,
            'outstanding'     => round((float) ($r['outstanding'] ?? max($billed - $paid, 0)), 2),
            'overdue'         => (int) ($r['overdue'] ?? 0),
            'collection_rate' => $billed > 0 ? round($paid / $billed * 100, 1) : null,
        ];
    }

    /**
     * Active enrolment records plus additions in the last 30/90 days.
     */
    private function enrolments(): array
    {
        $stmt = $this->db->prepare(
            "SELECT
                (SELECT COUNT(*) FROM enrollments WHERE status = 'enrolled') AS active,
                (SELECT COUNT(*) FROM enrollments WHERE status = 'enrolled' AND created_at >= NOW() - INTERVAL 30 DAY) AS d30,
                (SELECT COUNT(*) FROM enrollments WHERE status = 'enrolled' AND created_at >= NOW() - INTERVAL 90 DAY) AS d90"
        );
        $stmt->execute();
        $r = $stmt->fetch();
        return [
            'active' => (int) ($r['active'] ?? 0),
            'd30'    => (int) ($r['d30'] ?? 0),
            'd90'    => (int) ($r['d90'] ?? 0),
        ];
    }

    /**
     * Overall attendance rate across every register entry.
     */
    private function attendanceOverall(): array
    {
        $stmt = $this->db->query(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(status IN ('present','excused')), 0) AS attending
             FROM attendance"
        );
        $r = $stmt->fetch();
        $total = (int) ($r['total'] ?? 0);
        return [
            'total' => $total,
            'rate'  => $total > 0 ? round((int) ($r['attending'] ?? 0) / $total * 100, 1) : null,
        ];
    }

    /**
     * Net amounts grouped by month for an append-only ledger since :from.
     */
    private function ledgerByMonth(string $table, string $from): array
    {
        $table = in_array($table, ['fee_payments', 'school_payments', 'teacher_payments'], true) ? $table : 'fee_payments';
        $stmt = $this->db->prepare(
            "SELECT DATE_FORMAT(paid_at, '%Y-%m') AS ym,
                    SUM(CASE WHEN type = 'payment' THEN amount ELSE -amount END) AS amount
             FROM {$table}
             WHERE paid_at >= :from
             GROUP BY ym ORDER BY ym"
        );
        $stmt->execute(['from' => $from . ' 00:00:00']);
        return $stmt->fetchAll();
    }

    /**
     * Book-store revenue grouped by month since :from.
     */
    private function bookSalesByMonth(string $from): array
    {
        $stmt = $this->db->prepare(
            "SELECT DATE_FORMAT(sold_at, '%Y-%m') AS ym, SUM(amount) AS amount
             FROM book_sales
             WHERE sold_at >= :from
             GROUP BY ym ORDER BY ym"
        );
        $stmt->execute(['from' => $from . ' 00:00:00']);
        return $stmt->fetchAll();
    }
}

