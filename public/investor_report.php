<?php
/**
 * investor_report.php — the single most valuable page an investor gets.
 *
 * Summarises the school's cash position end to end: income (fees +
 * non-fee school payments + book store) → teacher payroll → retained
 * surplus, alongside enrolment and attendance trends.
 *
 *   ?export=csv  → flat CSV workbook with labelled sections
 *   ?print=1     → print-sheet view; use the browser's "Save as PDF"
 *
 * Reuses the reports family: it sits under the `investor_report` module
 * (admin / registrar / investor), follows ReportService's CSV conventions
 * and the print-sheet pattern from report_card_print.php.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('investor_report');

$controller = new App\Controllers\InvestorController(db());
$kpis    = $controller->summary();
$monthly = $controller->monthlyTrend(6);
$enr     = $controller->enrolmentMonthly(6);
$att     = $controller->attendanceMonthly(6);

$incomeMonthTotal = round($kpis['collected_month'] + $kpis['book_income_month'], 2);
$incomeAllTotal   = round($kpis['collected_total'] + $kpis['book_income_total'], 2);
$surplusMonth     = round($incomeMonthTotal - $kpis['payroll_month'], 2);
$surplusAll       = round($incomeAllTotal - $kpis['payroll_total'], 2);

// ---------------- CSV export (flat workbook, labelled sections) -------
if (($_GET['export'] ?? '') === 'csv') {
    $out = fopen('php://temp', 'r+');
    // Numeric primitives pass through untouched (so negative surpluses
    // survive); only genuine strings get the formula-injection guard.
    $write = static function (array $row) use ($out): void {
        fputcsv($out, array_map(static function ($v) {
            if (is_int($v) || is_float($v)) {
                return $v;
            }
            $s = (string) $v;
            return (str_starts_with($s, '=') || str_starts_with($s, '+') || str_starts_with($s, '@')) ? "'" . $s : $s;
        }, array_values($row)));
    };

    $write(['Investor Report — ' . school()]);
    $write(['Generated', $kpis['generated_at'], 'Currency', school('currency')]);
    $write([]);

    $write(['KEY METRICS']);
    $write(['Metric', 'Value']);
    foreach ([
        ['Collected this month (fees + school)', $kpis['collected_month']],
        ['Collected all-time', $kpis['collected_total']],
        ['Fee payments collected this month', $kpis['fees_collected_month']],
        ['Fee payments collected all-time', $kpis['fees_collected_total']],
        ['School (non-fee) payments this month', $kpis['school_collected_month']],
        ['School (non-fee) payments all-time', $kpis['school_collected_total']],
        ['Book-store income this month', $kpis['book_income_month']],
        ['Book-store income all-time', $kpis['book_income_total']],
        ['Teacher payroll this month', $kpis['payroll_month']],
        ['Teacher payroll all-time', $kpis['payroll_total']],
        ['Retained surplus this month', $surplusMonth],
        ['Retained surplus all-time', $surplusAll],
        ['Fee collection rate %', $kpis['collection_rate']],
        ['Outstanding fee balance', $kpis['outstanding']],
        ['Overdue invoices', $kpis['overdue_count']],
        ['Active enrolments', $kpis['enrolments_active']],
        ['New enrolments last 30 days', $kpis['enrolments_30d']],
        ['New enrolments last 90 days', $kpis['enrolments_90d']],
        ['Overall attendance rate %', $kpis['attendance_rate']],
        ['Attendance records', $kpis['attendance_count']],
    ] as $row) {
        $write($row);
    }
    $write([]);

    $write(['MONTHLY INCOME STATEMENT']);
    $write(['Month', 'Fee payments', 'School payments', 'Book store', 'Total income', 'Teacher payroll', 'Retained surplus']);
    foreach ($monthly as $m) {
        $write([$m['month'], round($m['fees'], 2), round($m['school'], 2), round($m['books'], 2), $m['total_income'], round($m['payroll'], 2), $m['surplus']]);
    }
    $write([]);

    $write(['NEW ENROLMENTS BY MONTH']);
    $write(['Month', 'New enrolments']);
    foreach ($enr as $r) {
        $write([$r['month'], $r['added']]);
    }
    $write([]);

    $write(['ATTENDANCE BY MONTH']);
    $write(['Month', 'Records', 'Attending', 'Rate %']);
    foreach ($att as $r) {
        $write([$r['month'], $r['total'], $r['attending'], $r['rate'] === null ? '' : round((float) $r['rate'], 1)]);
    }

    App\Services\AuditService::log('export', 'investor_report', null, 'CSV export: investor_report.csv');
    rewind($out);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="investor_report.csv"');
    echo (string) stream_get_contents($out);
    exit;
}
// ---------------- Print / PDF view (standalone sheet) ----------------
if (isset($_GET['print'])) {
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Investor Report — <?= e(school()) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Battambang:wght@400;700&family=Kantumruy+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="/assets/js/i18n.js" defer></script>
<style>
    * { box-sizing: border-box; }
    body { font-family: "Kantumruy Pro", "Battambang", "Segoe UI", Georgia, serif; color: #111; background: #eef2f7; padding: 24px; font-size: 13.5px; }
    .sheet { max-width: 860px; margin: 0 auto; background: #fff; padding: 34px 40px; border: 1px solid #cbd5e1; border-radius: 8px; }
    .school { text-align: center; border-bottom: 3px double #111; padding-bottom: 12px; margin-bottom: 16px; }
    .school h1 { font-size: 22px; letter-spacing: 1px; }
    .school p { color: #444; margin-top: 2px; }
    h2 { font-size: 15px; margin: 18px 0 6px; text-transform: uppercase; letter-spacing: .5px; border-bottom: 1px solid #999; padding-bottom: 3px; }
    table { width: 100%; border-collapse: collapse; margin: 6px 0 4px; }
    th, td { border: 1px solid #999; padding: 5px 8px; text-align: left; }
    th { background: #f1f5f9; font-size: 11.5px; text-transform: uppercase; }
    .right { text-align: right; }
    .muted { color: #555; font-size: 12.5px; }
    .stat-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin: 4px 0 8px; }
    .stat { border: 1px solid #cbd5e1; border-radius: 8px; padding: 10px 12px; }
    .stat .num { font-size: 17px; font-weight: 700; }
    .stat .lbl { color: #555; font-size: 11.5px; }
    .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    .badge { display: inline-block; padding: 1px 8px; border-radius: 99px; font-size: 12px; font-weight: 700; }
    .badge-success { background: #dcfce7; color: #166534; }
    .badge-danger { background: #fee2e2; color: #991b1b; }
    .icon { display: none; }
    .toolbar { max-width: 860px; margin: 0 auto 14px; display: flex; gap: 10px; justify-content: flex-end; }
    .btn { padding: 8px 16px; border-radius: 8px; border: 1px solid #2563eb; background: #2563eb; color: #fff; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
    .btn-outline { background: #fff; color: #111; border-color: #94a3b8; }
    @media print {
        body { background: #fff; padding: 0; }
        .sheet { border: none; border-radius: 0; max-width: none; padding: 0; }
        .toolbar, .no-print { display: none !important; }
        .card { page-break-inside: avoid; }
        h2 { page-break-after: avoid; }
    }
</style>
</head>
<body>
<div class="toolbar no-print">
    <a class="btn btn-outline" href="investor_report.php">← Back to report</a>
    <button class="btn" type="button" onclick="window.print()"><?= sms_icon('printer') ?> Print / Save as PDF</button>
</div>
<div class="sheet">
    <div class="school">
        <img src="<?= e(school('logo')) ?>" alt="<?= e(school('short')) ?> Logo" style="width:68px;height:68px;object-fit:contain;margin-bottom:6px">
        <h1><?= e(strtoupper(school())) ?></h1>
        <p>Investor Report</p>
        <p>Generated: <?= e($kpis['generated_at']) ?> · Amounts in <?= e(school('currency')) ?></p>
    </div>
    <?php require __DIR__ . '/partials/investor_report_body.php'; ?>
</div>
</body>
</html>
<?php
    exit;
}

// ---------------- App view (sidebar + content) -----------------------
require __DIR__ . '/partials/layout.php';
layout_start('Investor Report', 'investor_report');
?>

<div class="card">
    <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:center; justify-content:space-between">
        <div>
            <h2 style="margin:0">Investor report — <?= e(school()) ?></h2>
            <p class="muted">Generated <?= e($kpis['generated_at']) ?> · amounts in <?= e(school('currency')) ?>
                · collected = fees + school payments · total income adds book store</p>
        </div>
        <div style="display:flex; gap:10px">
            <a class="btn btn-outline" href="?export=csv"><?= sms_icon('file-text', 15) ?> Export CSV</a>
            <a class="btn" href="?print=1" target="_blank"><?= sms_icon('printer', 15) ?> Print / Save as PDF</a>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/investor_report_body.php'; ?>
<?php layout_end(); ?>