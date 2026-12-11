<?php
/**
 * partials/investor_report_body.php — the body of the Investor Report,
 * shared by investor_report.php (app chrome) and its ?print=1 view
 * (standalone "Save as PDF" sheet).
 *
 * Expects from the page:
 *   $kpis            InvestorService::summary()
 *   $monthly         InvestorService::monthlyTrend(6)
 *   $att             InvestorService::attendanceMonthly(6)
 *   $enr             InvestorService::enrolmentMonthly(6)
 *   $incomeMonthTotal, $incomeAllTotal, $surplusMonth, $surplusAll
 */
$pct = static fn($v): string => $v !== null ? round((float) $v, 1) . '%' : '—';
$moneyOrDash = static fn($v): string => e(money($v));
?>

<div class="stat-grid">
    <div class="stat">
        <span class="icon icon-success"><?= sms_icon('wallet', 28) ?></span>
        <div>
            <div class="num"><?= $moneyOrDash($kpis['collected_month']) ?></div>
            <div class="lbl">Collected this month (fees + school)</div>
        </div>
    </div>
    <div class="stat">
        <span class="icon"><?= sms_icon('banknote', 28) ?></span>
        <div>
            <div class="num"><?= $moneyOrDash($kpis['collected_total']) ?></div>
            <div class="lbl">Collected all-time</div>
        </div>
    </div>
    <div class="stat">
        <span class="icon icon-warning"><?= sms_icon('presentation', 28) ?></span>
        <div>
            <div class="num"><?= $moneyOrDash($kpis['payroll_month']) ?></div>
            <div class="lbl">Teacher payroll this month (largest cost)</div>
        </div>
    </div>
    <div class="stat">
        <span class="icon <?= $surplusMonth >= 0 ? 'icon-success' : 'icon-danger' ?>"><?= sms_icon('trending-up', 28) ?></span>
        <div>
            <div class="num"><?= $moneyOrDash($surplusMonth) ?></div>
            <div class="lbl">Retained surplus this month</div>
        </div>
    </div>
    <div class="stat">
        <span class="icon <?= ($kpis['collection_rate'] ?? 0) >= 75 ? 'icon-success' : 'icon-warning' ?>"><?= sms_icon('target', 28) ?></span>
        <div>
            <div class="num"><?= $pct($kpis['collection_rate']) ?></div>
            <div class="lbl">Fee collection rate</div>
        </div>
    </div>
    <div class="stat">
        <span class="icon icon-warning"><?= sms_icon('alert-triangle', 28) ?></span>
        <div>
            <div class="num"><?= $moneyOrDash($kpis['outstanding']) ?></div>
            <div class="lbl">Outstanding · <?= (int) $kpis['overdue_count'] ?> overdue invoice(s)</div>
        </div>
    </div>
    <div class="stat">
        <span class="icon"><?= sms_icon('graduation-cap', 28) ?></span>
        <div>
            <div class="num"><?= (int) $kpis['enrolments_active'] ?></div>
            <div class="lbl">Active enrolments · +<?= (int) $kpis['enrolments_30d'] ?>/30d</div>
        </div>
    </div>
    <div class="stat">
        <span class="icon"><?= sms_icon('calendar-check', 28) ?></span>
        <div>
            <div class="num"><?= $pct($kpis['attendance_rate']) ?></div>
            <div class="lbl">Overall attendance rate</div>
        </div>
    </div>
</div>

<div class="card">
    <h2>Income → payroll → retained surplus</h2>
    <div class="table-wrap"><table>
        <tr><th>Line</th><th class="right">This month</th><th class="right">All-time</th></tr>
        <tr><td>Fee payments collected</td><td class="right"><?= $moneyOrDash($kpis['fees_collected_month']) ?></td><td class="right"><?= $moneyOrDash($kpis['fees_collected_total']) ?></td></tr>
        <tr><td>School (non-fee) payments collected</td><td class="right"><?= $moneyOrDash($kpis['school_collected_month']) ?></td><td class="right"><?= $moneyOrDash($kpis['school_collected_total']) ?></td></tr>
        <tr><td>Book-store income</td><td class="right"><?= $moneyOrDash($kpis['book_income_month']) ?></td><td class="right"><?= $moneyOrDash($kpis['book_income_total']) ?></td></tr>
        <tr><td><strong>Total income</strong></td><td class="right"><strong><?= $moneyOrDash($incomeMonthTotal) ?></strong></td><td class="right"><strong><?= $moneyOrDash($incomeAllTotal) ?></strong></td></tr>
        <tr><td>Teacher payroll</td><td class="right"><?= $moneyOrDash($kpis['payroll_month']) ?></td><td class="right"><?= $moneyOrDash($kpis['payroll_total']) ?></td></tr>
        <tr>
            <td><strong>Retained surplus</strong></td>
            <td class="right"><span class="badge <?= $surplusMonth >= 0 ? 'badge-success' : 'badge-danger' ?>"><?= $moneyOrDash($surplusMonth) ?></span></td>
            <td class="right"><span class="badge <?= $surplusAll >= 0 ? 'badge-success' : 'badge-danger' ?>"><?= $moneyOrDash($surplusAll) ?></span></td>
        </tr>
    </table></div>
    <p class="muted">Payroll is the largest recurring cost. Residual surplus above this must still cover non-teaching staff, books, utilities and savings — this is a cash-collection view, not a full P&L.</p>
</div>

<div class="card">
    <h2>Monthly trend — income, payroll &amp; surplus</h2>
    <div class="table-wrap"><table>
        <tr><th>Month</th><th class="right">Fees</th><th class="right">School</th><th class="right">Books</th><th class="right">Total income</th><th class="right">Payroll</th><th class="right">Surplus</th></tr>
        <?php foreach ($monthly as $m): ?>
        <tr>
            <td><?= e($m['month']) ?></td>
            <td class="right"><?= $moneyOrDash($m['fees']) ?></td>
            <td class="right"><?= $moneyOrDash($m['school']) ?></td>
            <td class="right"><?= $moneyOrDash($m['books']) ?></td>
            <td class="right"><strong><?= $moneyOrDash($m['total_income']) ?></strong></td>
            <td class="right"><?= $moneyOrDash($m['payroll']) ?></td>
            <td class="right"><span class="badge <?= $m['surplus'] >= 0 ? 'badge-success' : 'badge-danger' ?>"><?= $moneyOrDash($m['surplus']) ?></span></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
</div>

<div class="grid-2">
    <div class="card">
        <h2>Enrolment trend</h2>
        <div class="table-wrap"><table>
            <tr><th>Month</th><th class="right">New enrolments</th></tr>
            <?php foreach ($enr as $r): ?>
            <tr>
                <td><?= e($r['month']) ?></td>
                <td class="right"><?= (int) $r['added'] ?></td>
            </tr>
            <?php endforeach; ?>
            <tr><td><strong>Currently active</strong></td><td class="right"><strong><?= (int) $kpis['enrolments_active'] ?></strong></td></tr>
        </table></div>
        <p class="muted mt">+<?= (int) $kpis['enrolments_30d'] ?> added in the last 30 days · +<?= (int) $kpis['enrolments_90d'] ?> in 90 days.</p>
    </div>

    <div class="card">
        <h2>Attendance trend</h2>
        <div class="table-wrap"><table>
            <tr><th>Month</th><th class="right">Records</th><th class="right">Attending</th><th class="right">Rate</th></tr>
            <?php foreach ($att as $r): ?>
            <tr>
                <td><?= e($r['month']) ?></td>
                <td class="right"><?= (int) $r['total'] ?></td>
                <td class="right"><?= (int) $r['attending'] ?></td>
                <td class="right"><?= $pct($r['rate']) ?></td>
            </tr>
            <?php endforeach; ?>
        </table></div>
    </div>
</div>

        </tr>
    </table></div>
    <p class="muted">Payroll is the largest recurring cost. Residual surplus above payroll must still cover non-teaching staff, books, utilities and savings — this is a cash-collection view, not a full P&L.</p>
</div>