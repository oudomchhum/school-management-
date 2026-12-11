<?php
/**
 * dashboard.php — role-focused landing page.
 *   admin/registrar → headline stats, 14-day attendance chart, today's absentees
 *   teacher         → my subjects with quick-mark buttons, my recent entries
 *   student         → my attendance rate, my latest grades, my recent attendance
 *   worker          → latest notices
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('dashboard');

$role     = auth()->role();
$userId   = (int) auth()->user()['id'];
$notifCtrl = new App\Controllers\NotificationController(db());
$unread   = $notifCtrl->unreadCount($userId);

/**
 * Tiny inline-SVG bar chart of daily attendance rates (no JS needed).
 */
function attendance_chart(array $trend): string
{
    if (!$trend) {
        return '<p class="empty">No attendance history yet.</p>';
    }
    $w = 40; $gap = 12; $h = 130; $base = 24; $maxBar = $h - $base - 8;
    $width = count($trend) * ($w + $gap);
    $svg = "<svg viewBox=\"0 0 {$width} {$h}\" width=\"100%\" height=\"{$h}\" role=\"img\" aria-label=\"Daily attendance rate\">";
    $x = 0;
    foreach ($trend as $day) {
        $bh = max(2, (int) round($day['rate'] / 100 * $maxBar));
        $color = $day['rate'] >= 90 ? '#16a34a' : ($day['rate'] >= 75 ? '#2563eb' : '#d97706');
        $svg .= "<g><title>{$day['day']}: {$day['attending']}/{$day['total']} ({$day['rate']}%)</title>";
        $svg .= "<rect x='{$x}' y='" . ($h - $base - $bh) . "' width='{$w}' height='{$bh}' rx='4' fill='{$color}'/>";
        $svg .= "<text x='" . ($x + $w / 2) . "' y='" . ($h - $base - $bh - 4) . "' font-size='11' text-anchor='middle' fill='#0f172a'>{$day['rate']}%</text>";
        $svg .= "<text x='" . ($x + $w / 2) . "' y='" . ($h - 8) . "' font-size='10' text-anchor='middle' fill='#64748b'>" . substr((string) $day['day'], 5) . "</text></g>";
        $x += $w + $gap;
    }
    return $svg . '</svg>';
}

require __DIR__ . '/partials/layout.php';

// ================= STUDENT =================
if ($role === 'student'):
    $studentId = auth()->studentId();
    $student   = $studentId ? (new App\Controllers\StudentController(db()))->show($studentId) : null;
    $attModel  = new App\Models\Attendance(db());
    $rate      = $studentId ? $attModel->studentRate($studentId) : ['present' => 0, 'absent' => 0, 'late' => 0, 'rate' => null, 'total' => 0];
    $recentAtt = $studentId ? array_slice($attModel->forStudent($studentId), 0, 5) : [];
    $gradeModel = new App\Models\Grade(db());
    $allGrades  = $studentId ? $gradeModel->forStudent($studentId) : [];
    $grades     = array_slice($allGrades, 0, 5);

    // Overall grade average across every recorded assessment (reuse the
    // grades already fetched above — no second query).
    $sum = 0.0; $max = 0.0;
    foreach ($allGrades as $g) {
        $sum += (float) $g['score'];
        $max += (float) $g['max_score'];
    }
    $average = $max > 0 ? round($sum / $max * 100, 1) : null;

    // Fee position (total billed, net paid, outstanding balance, next due).
    $fees = $studentId ? (new App\Models\FeeInvoice(db()))->studentSummary($studentId) : null;
    $feePaidPct = ($fees !== null && $fees['total'] > 0)
        ? (int) round(max($fees['paid'] - $fees['refunded'], 0) / $fees['total'] * 100) : 0;

    layout_start('My Dashboard', 'dashboard');
    ?>
    <?php if (!$student): ?>
        <div class="flash flash-warning" style="margin:0 0 20px">No student record is linked to your account — ask the office to link it.</div>
    <?php else: ?>

    <div class="hero">
        <div>
            <small><?= e(strtoupper(school())) ?></small>
            <h2>Welcome back, <?= e(explode(' ', trim((string) $student['full_name']))[0]) ?></h2>
            <p><?= e($student['reg_number']) ?><?= !empty($student['class_name']) ? ' · ' . e($student['class_name']) : '' ?><?= !empty($student['academic_year']) ? ' · ' . e($student['academic_year']) : '' ?></p>
        </div>
        <div class="hero-actions">
            <a class="btn" href="fees.php"><?= sms_icon('credit-card') ?> My fees &amp; receipts</a>
            <a class="btn btn-outline" href="reports.php?tab=card"><?= sms_icon('file-text') ?> My report card</a>
        </div>
    </div>

    <?= $fees !== null ? fee_status_banner($fees) : '' ?>

    <div class="stat-grid">
        <div class="stat"><span class="icon"><?= sms_icon('bar-chart-3', 28) ?></span><div><div class="num"><?= $rate['rate'] !== null ? e((string) $rate['rate']) . '%' : '—' ?></div><div class="lbl">My attendance rate</div></div></div>
        <div class="stat"><span class="icon"><?= sms_icon('target', 28) ?></span><div><div class="num"><?= $average !== null ? e((string) $average) . '%' : '—' ?></div><div class="lbl">Overall average<?= $average !== null ? ' (' . e(App\Services\GradeService::letter($average)) . ')' : '' ?></div></div></div>
        <div class="stat"><span class="icon"><?= sms_icon('check-circle', 28, 'icon-success') ?></span><div><div class="num"><?= (int) $rate['present'] ?></div><div class="lbl">Times present</div></div></div>
        <div class="stat"><span class="icon"><?= sms_icon('bell', 28) ?></span><div><div class="num"><?= (int) $unread ?></div><div class="lbl">Unread notifications</div></div></div>
    </div>

    <div class="card">
        <h2><?= sms_icon('credit-card', 18, 'icon-info') ?> Fee payment progress</h2>
        <?php if ($fees === null || $fees['total'] <= 0): ?>
            <p class="empty">No invoices issued to you yet.</p>
        <?php else: ?>
        <div class="progress" role="progressbar" aria-valuenow="<?= $feePaidPct ?>" aria-valuemin="0" aria-valuemax="100">
            <span style="width:<?= min($feePaidPct, 100) ?>%"></span>
        </div>
        <p style="margin-top:8px">
            Paid <strong><?= e(money($fees['paid'] - $fees['refunded'])) ?></strong>
            of <strong><?= e(money($fees['total'])) ?></strong>
            (<?= $feePaidPct ?>%)
            · Outstanding: <strong style="color:<?= $fees['balance'] > 0.005 ? 'var(--danger)' : 'var(--success)' ?>"><?= e(money(max($fees['balance'], 0))) ?></strong>
            <?= $fees['open_invoices'] > 0 ? ' · Next due: <strong>' . e((string) $fees['next_due']) . '</strong>' : ' · All settled' ?>
        </p>
        <p class="mt"><a class="btn btn-sm" href="fees.php">Invoices &amp; receipts</a></p>
        <?php endif; ?>
    </div>

    <div class="grid-2">
        <div class="card">
            <h2>My latest grades</h2>
            <?php if (!$grades): ?><p class="empty">No grades recorded yet.</p><?php else: ?>
            <div class="table-wrap"><table>
                <tr><th>Subject</th><th>Term</th><th>Score</th><th>Letter</th></tr>
                <?php foreach ($grades as $g):
                    $pct = $g['max_score'] > 0 ? round((float) $g['score'] / (float) $g['max_score'] * 100, 1) : null;
                    $letter = App\Services\GradeService::letter($pct); ?>
                <tr>
                    <td><?= e($g['subject_code'] . ' — ' . $g['subject_name']) ?></td>
                    <td class="muted"><?= e($g['term']) ?></td>
                    <td><?= e((string) $g['score']) ?> / <?= e((string) $g['max_score']) ?></td>
                    <td><span class="badge badge-<?= e($letter) ?>"><?= e($letter) ?></span></td>
                </tr>
                <?php endforeach; ?>
            </table></div>
            <p class="mt"><a class="btn btn-outline btn-sm" href="grades.php">All my grades</a>
               <a class="btn btn-outline btn-sm" href="reports.php?tab=card">My report card</a></p>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2>My recent attendance</h2>
            <?php if (!$recentAtt): ?><p class="empty">Nothing recorded yet.</p><?php else: ?>
            <div class="table-wrap"><table>
                <tr><th>Date</th><th>Subject</th><th>Status</th></tr>
                <?php foreach ($recentAtt as $a): ?>
                <tr>
                    <td><?= e($a['attendance_date']) ?></td>
                    <td><?= e($a['subject_code'] ?? 'General') ?></td>
                    <td><span class="badge badge-<?= e($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span></td>
                </tr>
                <?php endforeach; ?>
            </table></div>
            <p class="mt"><a class="btn btn-outline btn-sm" href="attendance.php">All my attendance</a></p>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
    <?php layout_end(); exit;
endif;

// ================= PARENT =================
if ($role === 'parent'):
    $parentId = auth()->parentId();
    $children = $parentId ? (new App\Models\ParentModel(db()))->childrenOf($parentId) : [];
    $attModel = new App\Models\Attendance(db());
    $gradeModel = new App\Models\Grade(db());

    // Per-child snapshot: attendance rate + overall grade average + fees.
    $snapshots = [];
    foreach ($children as $child) {
        $cid = (int) $child['id'];
        $rate = $attModel->studentRate($cid);
        $sum = 0.0; $max = 0.0;
        foreach ($gradeModel->forStudent($cid) as $g) {
            $sum += (float) $g['score'];
            $max += (float) $g['max_score'];
        }
        $snapshots[$cid] = [
            'rate'  => $rate['rate'],
            'avg'   => $max > 0 ? round($sum / $max * 100, 1) : null,
            'fees'  => (new App\Models\FeeInvoice(db()))->studentSummary($cid),
        ];
    }

    layout_start('My Dashboard', 'dashboard');
    ?>
    <?php if (!$children): ?>
        <div class="flash flash-warning" style="margin:0 0 20px">No child is linked to your account - ask the office to link your children.</div>
    <?php else: ?>
    <div class="stat-grid">
        <?php foreach ($children as $child):
            $snap = $snapshots[(int) $child['id']]; ?>
        <div class="card" style="margin-bottom:0">
            <h2 style="margin-bottom:6px"><?= sms_icon('graduation-cap', 18) ?> <?= e($child['full_name']) ?></h2>
            <p class="muted" style="margin:0 0 10px"><?= e($child['reg_number']) ?><?= $child['class_name'] ? ' · ' . e($child['class_name']) : '' ?></p>
            <p style="margin:0 0 4px">Attendance:
                <strong><?= $snap['rate'] !== null ? e((string) $snap['rate']) . '%' : '—' ?></strong></p>
            <p style="margin:0 0 4px">Overall grade:
                <strong><?= $snap['avg'] !== null
                    ? e((string) $snap['avg']) . '% (' . App\Services\GradeService::letter($snap['avg']) . ')'
                    : '—' ?></strong></p>
            <p style="margin:0 0 12px">School fees:
                <?php $feeState = App\Models\FeeInvoice::overallStatusOf($snap['fees']); ?>
                <span class="badge badge-<?= ['paid' => 'success', 'partial' => 'warning', 'unpaid' => 'danger', 'none' => 'muted'][$feeState] ?>">
                    <?= ['paid' => 'Paid', 'partial' => 'Partially paid', 'unpaid' => 'Not paid yet', 'none' => 'No invoice yet'][$feeState] ?>
                </span>
                <?php if ($feeState !== 'none'): ?>
                    — <strong style="color:<?= $snap['fees']['balance'] > 0.005 ? 'var(--danger)' : 'var(--success)' ?>">
                        <?= e(money(max($snap['fees']['balance'], 0))) ?> outstanding
                    </strong>
                <?php endif; ?>
                <?= $snap['fees']['open_invoices'] > 0 ? ' <span class="muted">(next due ' . e((string) $snap['fees']['next_due']) . ')</span>' : '' ?></p>
            <a class="btn btn-sm" href="attendance.php?child=<?= (int) $child['id'] ?>"><?= sms_icon('calendar', 15) ?> Attendance</a>
            <a class="btn btn-sm btn-outline" href="grades.php?child=<?= (int) $child['id'] ?>"><?= sms_icon('pen-line', 15) ?> Grades</a>
            <a class="btn btn-sm btn-outline" href="reports.php?tab=card&child=<?= (int) $child['id'] ?>"><?= sms_icon('file-text', 15) ?> Report card</a>
            <a class="btn btn-sm btn-outline" href="fees.php?child=<?= (int) $child['id'] ?>"><?= sms_icon('credit-card', 15) ?> Fees</a>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="card mt">
        <h2>Notifications</h2>
        <p class="muted">You have <?= (int) $unread ?> unread notification(s).
            Absence and low-attendance alerts for your children arrive here automatically.</p>
        <a class="btn btn-outline btn-sm" href="notifications.php">Open notifications</a>
    </div>
    <?php endif; ?>
    <?php layout_end(); exit;
endif;

// ================= TEACHER =================
if ($role === 'teacher'):
    $teacherId = auth()->teacherId();
    $subjects  = $teacherId !== null ? (new App\Models\Subject(db()))->withEnrolledCounts($teacherId) : [];
    $recent    = $userId ? (new App\Models\Attendance(db()))->recentBy($userId, 8) : [];

    // Task-based dashboard: what am I teaching right now, and what still
    // needs doing today? AttendanceSession merges each slot with its
    // register state (submitted ✓ / not taken yet).
    $today    = date('Y-m-d');
    $dayNum   = (int) date('N');
    $nowTime  = date('H:i:s');
    $year     = (new App\Models\AcademicYear(db()))->currentName();
    $schedModel = new App\Models\Schedule(db());
    $sessModel = new App\Models\AttendanceSession(db());
    $slotsToday = $teacherId !== null ? $sessModel->forTeacherDay($teacherId, $dayNum, $today, $year) : [];
    $currentSlot = $teacherId !== null ? $schedModel->currentSlot($teacherId, $dayNum, $nowTime) : null;
    $nextSlot    = $teacherId !== null ? $schedModel->nextSlot($teacherId, $dayNum, $nowTime) : null;
    $currentSlotId = $currentSlot ? (int) $currentSlot['id'] : null;
    $dashSlotLink = static function (array $slot) use ($today): string {
        return 'attendance.php?subject_id=' . (int) $slot['subject_id']
            . '&class_id=' . (int) $slot['class_id']
            . '&date=' . urlencode($today)
            . '&start=' . urlencode(substr((string) $slot['start_time'], 0, 5))
            . '&end=' . urlencode(substr((string) $slot['end_time'], 0, 5));
    };

    layout_start('My Dashboard', 'dashboard');
    ?>
    <?php if ($teacherId === null): ?>
        <div class="flash flash-warning" style="margin:0 0 20px">No teacher record is linked to your account — ask the office to link it.</div>
    <?php else: ?>
    <div class="stat-grid">
        <div class="stat"><span class="icon"><?= sms_icon('book-open', 28) ?></span><div><div class="num"><?= count($subjects) ?></div><div class="lbl">My subjects</div></div></div>
        <div class="stat"><span class="icon"><?= sms_icon('graduation-cap', 28) ?></span><div><div class="num"><?= array_sum(array_map(fn($s) => (int) $s['enrolled'], $subjects)) ?></div><div class="lbl">Students I teach</div></div></div>
        <div class="stat"><span class="icon"><?= sms_icon('bell', 28) ?></span><div><div class="num"><?= (int) $unread ?></div><div class="lbl">Unread notifications</div></div></div>
    </div>

    <?php if ($currentSlot): ?>
    <div class="today-hero">
        <div>
            <small>In session right now</small>
            <h2><?= e(($currentSlot['subject_code'] ? $currentSlot['subject_code'] . ' — ' : '') . ($currentSlot['subject_name'] ?? '')) ?>
                · <?= e($currentSlot['class_name'] ?? '') ?></h2>
            <p><?= e(substr($currentSlot['start_time'], 0, 5)) ?> – <?= e(substr($currentSlot['end_time'], 0, 5)) ?>
                · <?= e($currentSlot['room'] ?? '') ?></p>
        </div>
        <div class="hero-actions">
            <a class="btn" href="<?= e($dashSlotLink($currentSlot)) ?>"><?= sms_icon('calendar-check', 15) ?> Mark attendance</a>
            <a class="btn btn-outline" href="grades.php?subject_id=<?= (int) $currentSlot['subject_id'] ?>&year=<?= urlencode($year) ?>"><?= sms_icon('pen-line', 15) ?> Enter grades</a>
        </div>
    </div>
    <?php elseif ($nextSlot): ?>
    <div class="today-hero today-hero-muted">
        <div>
            <small>Up next today</small>
            <h2><?= e(($nextSlot['subject_code'] ? $nextSlot['subject_code'] . ' — ' : '') . ($nextSlot['subject_name'] ?? '')) ?>
                · <?= e($nextSlot['class_name'] ?? '') ?></h2>
            <p>Starts at <?= e(substr($nextSlot['start_time'], 0, 5)) ?>
                · <?= e($nextSlot['room'] ?? '') ?></p>
        </div>
    </div>
    <?php endif; ?>

    <div class="card">
        <h2>Today's classes — <?= e(\App\Models\Schedule::DAYS[$dayNum] ?? '') ?></h2>
        <?php if (!$slotsToday): ?>
            <p class="empty">No classes scheduled for you today. Timetable slots are managed on the Timetable page.</p>
        <?php else: ?>
        <div class="table-wrap"><table>
            <tr><th>Time</th><th>Class</th><th>Subject</th><th>Register</th><th></th></tr>
            <?php foreach ($slotsToday as $slot):
                $isNow = $currentSlotId !== null && (int) $slot['slot_id'] === $currentSlotId;
                $submitted = !empty($slot['session_id']); ?>
            <tr<?= $isNow ? ' class="slot-now"' : '' ?>>
                <td><span class="muted"><?= e(substr($slot['start_time'], 0, 5)) ?> – <?= e(substr($slot['end_time'], 0, 5)) ?></span></td>
                <td><?= e($slot['class_name'] ?? '—') ?><?= $isNow ? ' <span class="badge badge-present">NOW</span>' : '' ?></td>
                <td><?= e(($slot['subject_code'] ? $slot['subject_code'] . ' — ' : '') . ($slot['subject_name'] ?? '—')) ?></td>
                <td>
                    <?php if ($submitted): ?>
                        <span class="badge badge-present" title="Submitted by <?= e($slot['taken_by_name'] ?? '—') ?>"><?= sms_icon('check-circle', 12) ?> Submitted</span>
                        <span class="muted"><?= (int) $slot['marks'] ?> student(s)</span>
                    <?php else: ?>
                        <span class="badge badge-muted">Not taken</span>
                    <?php endif; ?>
                </td>
                <td class="right">
                    <?php if (!empty($slot['subject_id'])): ?>
                    <a class="btn btn-sm <?= $isNow ? '' : 'btn-outline' ?>" href="<?= e($dashSlotLink($slot)) ?>"><?= $submitted ? 'Edit register' : 'Open register' ?></a>
                    <a class="btn btn-sm btn-outline" href="grades.php?subject_id=<?= (int) $slot['subject_id'] ?>&year=<?= urlencode($year) ?>"><?= sms_icon('pen-line', 13) ?> Grades</a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </table></div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>My subjects — jump straight into today's register</h2>
        <?php if (!$subjects): ?><p class="empty">No subjects assigned to you yet.</p><?php else: ?>
        <div class="table-wrap"><table>
            <tr><th>Code</th><th>Subject</th><th>Enrolled</th><th style="width:220px">Quick actions</th></tr>
            <?php foreach ($subjects as $sub): ?>
            <tr>
                <td><?= e($sub['code']) ?></td>
                <td><?= e($sub['name']) ?></td>
                <td><?= (int) $sub['enrolled'] ?></td>
                <td>
                    <a class="btn btn-sm" href="attendance.php?subject_id=<?= (int) $sub['id'] ?>"><?= sms_icon('calendar', 15) ?> Mark attendance</a>
                    <a class="btn btn-sm btn-outline" href="grades.php?subject_id=<?= (int) $sub['id'] ?>"><?= sms_icon('pen-line', 15) ?> Grades</a>
                </td>
            </tr>
            <?php endforeach; ?>
        </table></div>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>Registers I recorded recently</h2>
        <?php if (!$recent): ?><p class="empty">You have not marked any attendance yet.</p><?php else: ?>
        <div class="table-wrap"><table>
            <tr><th>Date</th><th>Student</th><th>Subject</th><th>Status</th></tr>
            <?php foreach ($recent as $r): ?>
            <tr>
                <td><?= e($r['attendance_date']) ?></td>
                <td><?= e($r['full_name']) ?> <span class="muted">(<?= e($r['reg_number']) ?>)</span></td>
                <td><?= e($r['subject_code'] ?? '—') ?></td>
                <td><span class="badge badge-<?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span></td>
            </tr>
            <?php endforeach; ?>
        </table></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php layout_end(); exit;
endif;

// ================= INVESTOR =================
if ($role === 'investor'):
    $invCtrl = new App\Controllers\InvestorController(db());
    $kpis        = $invCtrl->summary();
    $monthly     = $invCtrl->monthlyTrend(3);
    $enrMonth    = $invCtrl->enrolmentMonthly(3);
    $inbox       = $notifCtrl->inbox($userId, $role);
    $surplusMonth = round($kpis['collected_month'] + $kpis['book_income_month'] - $kpis['payroll_month'], 2);

    /**
     * Tiny inline-SVG bar chart of monthly enrolment additions.
     */
    function enrolment_chart(array $months): string
    {
        if (!$months) {
            return '<p class="empty">No enrolment history yet.</p>';
        }
        $maxVal = max(1, max(array_map(fn($m) => (int) $m['added'], $months)));
        $w = 54; $gap = 14; $h = 130; $base = 24; $maxBar = $h - $base - 8;
        $width = count($months) * ($w + $gap);
        $svg = "<svg viewBox=\"0 0 {$width} {$h}\" width=\"100%\" height=\"{$h}\" role=\"img\" aria-label=\"Monthly new enrolments\">";
        $x = 0;
        foreach ($months as $m) {
            $bh = max(2, (int) round((int) $m['added'] / $maxVal * $maxBar));
            $svg .= "<g><title>{$m['month']}: {$m['added']} new</title>";
            $svg .= "<rect x='{$x}' y='" . ($h - $base - $bh) . "' width='{$w}' height='{$bh}' rx='4' fill='#2563eb'/>";
            $svg .= "<text x='" . ($x + $w / 2) . "' y='" . ($h - $base - $bh - 4) . "' font-size='11' text-anchor='middle' fill='#0f172a'>{$m['added']}</text>";
            $svg .= "<text x='" . ($x + $w / 2) . "' y='" . ($h - 8) . "' font-size='10' text-anchor='middle' fill='#64748b'>" . e((string) $m['month']) . "</text></g>";
            $x += $w + $gap;
        }
        return $svg . '</svg>';
    }

    layout_start('Investor Dashboard', 'dashboard');
    ?>

    <div class="hero">
        <div>
            <small>Investor dashboard</small>
            <h2><?= e(school()) ?></h2>
            <p>Snapshot as of <?= e($kpis['generated_at']) ?> · amounts in <?= e(school('currency')) ?></p>
        </div>
        <div class="hero-actions">
            <a class="btn btn-outline" href="investor_report.php"><?= sms_icon('bar-chart-3', 15) ?> Full investor report</a>
        </div>
    </div>

    <div class="stat-grid">
        <div class="stat">
            <span class="icon icon-success"><?= sms_icon('wallet', 28) ?></span>
            <div>
                <div class="num"><?= e(money($kpis['collected_month'])) ?></div>
                <div class="lbl">Collected this month · fees + school</div>
            </div>
        </div>
        <div class="stat">
            <span class="icon"><?= sms_icon('banknote', 28) ?></span>
            <div>
                <div class="num"><?= e(money($kpis['collected_total'])) ?></div>
                <div class="lbl">Collected all-time</div>
            </div>
        </div>
        <div class="stat">
            <span class="icon icon-warning"><?= sms_icon('presentation', 28) ?></span>
            <div>
                <div class="num"><?= e(money($kpis['payroll_month'])) ?></div>
                <div class="lbl">Teacher payroll this month</div>
            </div>
        </div>
        <div class="stat">
            <span class="icon <?= $surplusMonth >= 0 ? 'icon-success' : 'icon-danger' ?>"><?= sms_icon('trending-up', 28) ?></span>
            <div>
                <div class="num"><?= e(money($surplusMonth)) ?></div>
                <div class="lbl">Retained surplus this month</div>
            </div>
        </div>
    </div>

    <div class="stat-grid">
        <div class="stat">
            <span class="icon <?= ($kpis['collection_rate'] ?? 0) >= 75 ? 'icon-success' : 'icon-warning' ?>"><?= sms_icon('target', 28) ?></span>
            <div>
                <div class="num"><?= $kpis['collection_rate'] !== null ? e((string) $kpis['collection_rate']) . '%' : '—' ?></div>
                <div class="lbl">Fee collection rate (<?= e(money($kpis['fee_paid'])) ?> of <?= e(money($kpis['fee_billed'])) ?> billed)</div>
            </div>
        </div>
        <div class="stat">
            <span class="icon icon-warning"><?= sms_icon('credit-card', 28) ?></span>
            <div>
                <div class="num"><?= e(money($kpis['outstanding'])) ?></div>
                <div class="lbl">Outstanding fee balance</div>
            </div>
        </div>
        <div class="stat">
            <span class="icon <?= $kpis['overdue_count'] > 0 ? 'icon-danger' : 'icon-success' ?>"><?= sms_icon('alert-triangle', 28) ?></span>
            <div>
                <div class="num"><?= (int) $kpis['overdue_count'] ?></div>
                <div class="lbl">Overdue invoices</div>
            </div>
        </div>
        <div class="stat">
            <span class="icon"><?= sms_icon('graduation-cap', 28) ?></span>
            <div>
                <div class="num"><?= (int) $kpis['enrolments_active'] ?></div>
                <div class="lbl">Active enrolments · +<?= (int) $kpis['enrolments_30d'] ?> / 30d</div>
            </div>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <h2>Income vs payroll — this month</h2>
            <div class="table-wrap"><table>
                <tr><th>Line</th><th class="right">Amount</th></tr>
                <tr><td>Fee payments collected</td><td class="right"><?= e(money($kpis['fees_collected_month'])) ?></td></tr>
                <tr><td>School (non-fee) payments collected</td><td class="right"><?= e(money($kpis['school_collected_month'])) ?></td></tr>
                <tr><td>Book-store income</td><td class="right"><?= e(money($kpis['book_income_month'])) ?></td></tr>
                <tr><td><strong>Total income (fees + school + books)</strong></td><td class="right"><strong><?= e(money($kpis['collected_month'] + $kpis['book_income_month'])) ?></strong></td></tr>
                <tr><td>Teacher payroll</td><td class="right"><?= e(money($kpis['payroll_month'])) ?></td></tr>
                <tr>
                    <td><strong>Retained surplus</strong></td>
                    <td class="right"><span class="badge <?= $surplusMonth >= 0 ? 'badge-success' : 'badge-danger' ?>"><?= e(money($surplusMonth)) ?></span></td>
                </tr>
            </table></div>
            <p class="muted mt">All-time collected: <?= e(money($kpis['collected_total'])) ?> · all-time payroll: <?= e(money($kpis['payroll_total'])) ?></p>
        </div>

        <div class="card">
            <h2>Collection-rate health</h2>
            <div class="progress" style="height:18px">
                <span style="width:<?= (float) ($kpis['collection_rate'] ?? 0) ?>%; <?= ($kpis['collection_rate'] ?? 0) < 75 ? 'background:linear-gradient(90deg,#d97706,#f59e0b)' : '' ?>"></span>
            </div>
            <p class="muted mt">
                <?= e(money($kpis['fee_paid'])) ?> paid of <?= e(money($kpis['fee_billed'])) ?> billed
                · <?= e(money($kpis['outstanding'])) ?> outstanding across active students
                · <span class="<?= $kpis['overdue_count'] > 0 ? 'badge badge-danger' : 'badge badge-success' ?>"><?= (int) $kpis['overdue_count'] ?> overdue</span>
            </p>
            <?php if ($kpis['overdue_count'] > 0): ?>
                <p class="muted" style="margin-top:8px"><?= sms_icon('alert-triangle', 15, 'icon-danger') ?>
                    <?= (int) $kpis['overdue_count'] ?> invoice(s) past their due date — follow up with the bursar's office.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <h2>Attendance rate — last 14 days</h2>
            <?= attendance_chart($kpis['attendance_trend']) ?>
            <p class="muted">Overall attendance rate: <strong><?= $kpis['attendance_rate'] !== null ? e((string) $kpis['attendance_rate']) . '%' : '—' ?></strong>
                across <?= (int) $kpis['attendance_count'] ?> register entries.</p>
        </div>

        <div class="card">
            <h2>Enrolment trend</h2>
            <p>
                <strong><?= (int) $kpis['enrolments_active'] ?></strong> active enrolments
                · +<strong><?= (int) $kpis['enrolments_30d'] ?></strong> last 30 days
                · +<strong><?= (int) $kpis['enrolments_90d'] ?></strong> last 90 days
            </p>
            <?= enrolment_chart($enrMonth) ?>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <h2>Book store</h2>
            <div class="stat" style="margin-bottom:12px">
                <span class="icon"><?= sms_icon('library', 28) ?></span>
                <div>
                    <div class="num"><?= e(money($kpis['book_income_total'])) ?></div>
                    <div class="lbl">Book income all-time (<?= e(money($kpis['book_income_month'])) ?> this month)</div>
                </div>
            </div>
            <?php if ($kpis['low_stock']): ?>
                <p><span class="badge badge-warning"><?= sms_icon('alert-triangle', 13) ?> Low stock alert</span></p>
                <div class="table-wrap"><table>
                    <tr><th>Title</th><th>Author</th><th>Left</th></tr>
                    <?php foreach (array_slice($kpis['low_stock'], 0, 5) as $b): ?>
                    <tr>
                        <td><?= e($b['title']) ?></td>
                        <td><?= e($b['author'] ?? '—') ?></td>
                        <td><span class="badge badge-danger"><?= (int) $b['quantity'] ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </table></div>
                <p class="mt"><a class="btn btn-outline btn-sm" href="books.php">Restock the book store</a></p>
            <?php else: ?>
                <p class="empty">No low-stock titles — inventory looks healthy.</p>
            <?php endif; ?>
        </div>

        <div class="card">
            <h2>Latest notifications to investors (<?= (int) $unread ?> unread)</h2>
            <?php if (!$inbox): ?><p class="empty">Nothing yet.</p><?php else: ?>
            <div class="table-wrap"><table>
                <tr><th>Type</th><th>Title</th><th>When</th></tr>
                <?php foreach (array_slice($inbox, 0, 6) as $n): ?>
                <tr>
                    <td><span class="badge badge-<?= e($n['type']) ?>"><?= e(ucfirst($n['type'])) ?></span></td>
                    <td><?= e($n['title']) ?><?= !$n['is_read'] ? ' <span class="badge badge-info">new</span>' : '' ?></td>
                    <td class="muted"><?= e($n['created_at']) ?></td>
                </tr>
                <?php endforeach; ?>
            </table></div>
            <p class="mt"><a class="btn btn-outline btn-sm" href="notifications.php">Open notifications</a></p>
            <?php endif; ?>
        </div>
    </div>

    <?php layout_end(); exit;
endif;

// ================= ACCOUNTANT / FINANCE =================
if ($role === 'accountant' || $role === 'finance'):
    $invCtrl = new App\Controllers\InvestorController(db());
    $kpis    = $invCtrl->summary();
    $feeInv  = new App\Models\FeeInvoice(db());

    // Every active student (plus anyone who already has an invoice)
    // with their overall fee position — billed / paid / balance.
    $studentRows = db()->query(
        "SELECT s.id, s.full_name, s.reg_number, c.name AS class_name
         FROM students s
         LEFT JOIN classes c ON c.id = s.class_id
         WHERE s.status = 'active' OR s.id IN (SELECT student_id FROM fee_invoices)
         ORDER BY s.full_name"
    )->fetchAll();
    $summaries = $feeInv->summariesFor(array_map(static fn($r) => (int) $r['id'], $studentRows));

    $recentPayments = db()->query(
        "SELECT p.paid_at, p.amount, p.method, p.type, p.receipt_no, s.full_name, s.reg_number
         FROM fee_payments p
         JOIN students s ON s.id = p.student_id
         ORDER BY p.paid_at DESC, p.id DESC
         LIMIT 8"
    )->fetchAll();

    $countPaid = $countBalance = $countNone = 0;
    foreach ($studentRows as $r) {
        $st = App\Models\FeeInvoice::overallStatusOf($summaries[(int) $r['id']] ?? []);
        if ($st === 'paid') { $countPaid++; }
        elseif ($st === 'none') { $countNone++; }
        else { $countBalance++; }
    }

    $inbox = $notifCtrl->inbox($userId, $role);
    $perm  = new App\Middleware\PermissionMiddleware(auth());
    $isAccountant = $role === 'accountant';

    layout_start($isAccountant ? 'Accountant Dashboard' : 'Finance Dashboard', 'dashboard');
    ?>

    <div class="hero">
        <div>
            <small><?= $isAccountant ? 'Accountant' : 'Finance' ?> dashboard</small>
            <h2><?= e(school()) ?></h2>
            <p>Fees &amp; payments snapshot · amounts in <?= e(school('currency')) ?></p>
        </div>
        <div class="hero-actions">
            <a class="btn btn-outline" href="fees.php"><?= sms_icon('credit-card', 15) ?> Fees &amp; Payments</a>
            <?php if ($perm->allows('teacher_payments')): ?>
            <a class="btn btn-outline" href="teacher_payments.php"><?= sms_icon('banknote', 15) ?> Teacher Payments</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="stat-grid">
        <div class="stat"><span class="icon icon-success"><?= sms_icon('wallet', 28) ?></span><div><div class="num"><?= e(money($kpis['collected_month'])) ?></div><div class="lbl">Collected this month · fees + school</div></div></div>
        <div class="stat"><span class="icon"><?= sms_icon('banknote', 28) ?></span><div><div class="num"><?= e(money($kpis['collected_total'])) ?></div><div class="lbl">Collected all-time</div></div></div>
        <div class="stat"><span class="icon icon-warning"><?= sms_icon('credit-card', 28) ?></span><div><div class="num"><?= e(money($kpis['outstanding'])) ?></div><div class="lbl">Outstanding fee balance</div></div></div>
        <div class="stat"><span class="icon <?= $kpis['overdue_count'] > 0 ? 'icon-danger' : 'icon-success' ?>"><?= sms_icon('alert-triangle', 28) ?></span><div><div class="num"><?= (int) $kpis['overdue_count'] ?></div><div class="lbl">Overdue invoices</div></div></div>
    </div>

    <div class="card">
        <h2>Student fee records</h2>
        <?php if (!$studentRows): ?><p class="empty">No students yet.</p><?php else: ?>
        <div class="table-wrap"><table>
            <tr><th>Student</th><th>Class</th><th class="right">Billed</th><th class="right">Paid</th><th class="right">Balance</th><th>Status</th></tr>
            <?php foreach ($studentRows as $r):
                $sum = $summaries[(int) $r['id']] ?? ['total' => 0.0, 'paid' => 0.0, 'refunded' => 0.0, 'balance' => 0.0];
                $st  = App\Models\FeeInvoice::overallStatusOf($sum);
                $badge = ['paid' => 'success', 'partial' => 'warning', 'unpaid' => 'danger', 'none' => 'info'][$st];
                $label = ['paid' => 'Paid', 'partial' => 'Partial', 'unpaid' => 'Unpaid', 'none' => 'No invoice'][$st];
            ?>
            <tr>
                <td><?= e($r['full_name']) ?> <span class="muted">(<?= e($r['reg_number']) ?>)</span></td>
                <td><?= e($r['class_name'] ?? '—') ?></td>
                <td class="right"><?= e(money($sum['total'])) ?></td>
                <td class="right"><?= e(money((float) $sum['paid'] - (float) $sum['refunded'])) ?></td>
                <td class="right"><?= e(money($sum['balance'])) ?></td>
                <td><span class="badge badge-<?= $badge ?>"><?= $label ?></span></td>
            </tr>
            <?php endforeach; ?>
        </table></div>
        <?php endif; ?>
    </div>

    <div class="grid-2">
        <div class="card">
            <h2>Recent fee payments</h2>
            <?php if (!$recentPayments): ?><p class="empty">No payments recorded yet.</p><?php else: ?>
            <div class="table-wrap"><table>
                <tr><th>When</th><th>Student</th><th>Receipt</th><th>Method</th><th class="right">Amount</th></tr>
                <?php foreach ($recentPayments as $p): ?>
                <tr>
                    <td><?= e($p['paid_at']) ?></td>
                    <td><?= e($p['full_name']) ?> <span class="muted">(<?= e($p['reg_number']) ?>)</span></td>
                    <td><?= e($p['receipt_no'] ?? '—') ?><?= $p['type'] === 'refund' ? ' <span class="badge badge-warning">refund</span>' : '' ?></td>
                    <td><?= e(ucwords(str_replace('_', ' ', (string) $p['method']))) ?></td>
                    <td class="right"><?= e(money($p['amount'])) ?></td>
                </tr>
                <?php endforeach; ?>
            </table></div>
            <?php endif; ?>
            <p class="mt"><a class="btn btn-outline btn-sm" href="fees.php">Open Fees &amp; Payments</a></p>
        </div>

        <div class="card">
            <h2>Collection health</h2>
            <div class="progress" style="height:18px">
                <span style="width:<?= (float) ($kpis['collection_rate'] ?? 0) ?>%"></span>
            </div>
            <p class="muted mt">
                <?= e(money($kpis['fee_paid'])) ?> paid of <?= e(money($kpis['fee_billed'])) ?> billed
                (<?= $kpis['collection_rate'] !== null ? e((string) $kpis['collection_rate']) . '%' : '—' ?> collection rate)
            </p>
            <div class="table-wrap"><table>
                <tr><td>Students fully paid</td><td class="right"><strong><?= $countPaid ?></strong></td></tr>
                <tr><td>Students with a balance</td><td class="right"><strong><?= $countBalance ?></strong></td></tr>
                <tr><td>Students with no invoice yet</td><td class="right"><strong><?= $countNone ?></strong></td></tr>
            </table></div>
        </div>
    </div>

    <div class="card">
        <h2>Latest notifications (<?= (int) $unread ?> unread)</h2>
        <?php if (!$inbox): ?><p class="empty">Nothing yet.</p><?php else: ?>
        <div class="table-wrap"><table>
            <tr><th>Type</th><th>Title</th><th>When</th></tr>
            <?php foreach (array_slice($inbox, 0, 6) as $n): ?>
            <tr>
                <td><span class="badge badge-<?= e($n['type']) ?>"><?= e(ucfirst($n['type'])) ?></span></td>
                <td><?= e($n['title']) ?><?= !$n['is_read'] ? ' <span class="badge badge-info">new</span>' : '' ?></td>
                <td class="muted"><?= e($n['created_at']) ?></td>
            </tr>
            <?php endforeach; ?>
        </table></div>
        <p class="mt"><a class="btn btn-outline btn-sm" href="notifications.php">Open notifications</a></p>
        <?php endif; ?>
    </div>

    <?php layout_end(); exit;
endif;

// ================= ADMIN / REGISTRAR / WORKER =================
$overview = (new App\Controllers\ReportController(db()))->overview();
$trend    = (new App\Models\Attendance(db()))->trend(14);
$absent   = (new App\Models\Attendance(db()))->absentToday();
$inbox    = $notifCtrl->inbox($userId, $role);

layout_start('Dashboard', 'dashboard');
?>

<div class="stat-grid">
    <div class="stat"><span class="icon"><?= sms_icon('graduation-cap', 28) ?></span><div><div class="num"><?= (int) $overview['students'] ?></div><div class="lbl">Active students</div></div></div>
    <div class="stat"><span class="icon"><?= sms_icon('presentation', 28) ?></span><div><div class="num"><?= (int) $overview['teachers'] ?></div><div class="lbl">Active teachers</div></div></div>
    <div class="stat"><span class="icon"><?= sms_icon('wrench', 28) ?></span><div><div class="num"><?= (int) $overview['workers'] ?></div><div class="lbl">Active workers</div></div></div>
    <div class="stat"><span class="icon"><?= sms_icon('calendar-check', 28) ?></span><div><div class="num"><?= (int) $overview['attendance_today'] ?></div><div class="lbl">Attendance records today</div></div></div>
</div>

<div class="grid-2">
    <div class="card">
        <h2>Attendance rate — last 14 days</h2>
        <?= attendance_chart($trend) ?>
        <p class="muted">Green ≥ 90% · Blue ≥ 75% · Amber &lt; 75% (present + excused / total)</p>
    </div>

    <div class="card">
        <h2>Today's absentees &amp; late arrivals</h2>
        <?php if (!$absent): ?>
            <p class="empty">Everyone marked so far is present</p>
        <?php else: ?>
        <div class="table-wrap"><table>
            <tr><th>Student</th><th>Subject</th><th>Status</th></tr>
            <?php foreach ($absent as $a): ?>
            <tr>
                <td><?= e($a['full_name']) ?> <span class="muted">(<?= e($a['reg_number']) ?>)</span></td>
                <td><?= e($a['subject_code'] ?? '—') ?></td>
                <td><span class="badge badge-<?= e($a['status']) ?>"><?= e(ucfirst($a['status'])) ?></span></td>
            </tr>
            <?php endforeach; ?>
        </table></div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <h2>Latest notifications (<?= (int) $unread ?> unread)</h2>
    <?php if (!$inbox): ?><p class="empty">Nothing yet.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Type</th><th>Title</th><th>When</th></tr>
        <?php foreach (array_slice($inbox, 0, 6) as $n): ?>
        <tr>
            <td><span class="badge badge-<?= e($n['type']) ?>"><?= e(ucfirst($n['type'])) ?></span></td>
            <td><?= e($n['title']) ?><?= !$n['is_read'] ? ' <span class="badge badge-info">new</span>' : '' ?></td>
            <td class="muted"><?= e($n['created_at']) ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <p class="mt"><a class="btn btn-outline btn-sm" href="notifications.php">Open notifications</a></p>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
