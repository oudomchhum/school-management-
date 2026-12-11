<?php
/**
 * reports.php — attendance & grade summaries, per-student report cards,
 * CSV exports.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('reports');

$controller  = new App\Controllers\ReportController(db());
$subjectCtrl = new App\Controllers\SubjectController(db());
$studentCtrl = new App\Controllers\StudentController(db());

$role      = auth()->role();
$teacherId = auth()->teacherId();
$isStudent = $role === 'student';
$isParent  = $role === 'parent';

// Students are locked to their own report card; parents to their linked
// children; teachers only see their own subjects in the filters.
$subjects = $teacherId !== null
    ? (new App\Models\Subject(db()))->allForTeacher($teacherId)
    : $subjectCtrl->index();
$students = ($isStudent || $isParent) ? [] : $studentCtrl->index();

// Resolve the student whose card is shown.
$childIds = [];
if ($isParent) {
    $parentId = auth()->parentId();
    $children = $parentId ? (new App\Models\ParentModel(db()))->childrenOf($parentId) : [];
    $childIds = array_map(fn($c) => (int) $c['id'], $children);
    $requested = (int) ($_GET['child'] ?? 0);
    $studentId = in_array($requested, $childIds, true) ? $requested : ($childIds[0] ?? 0);
} elseif ($isStudent) {
    $studentId = (int) (auth()->studentId() ?? 0);
} else {
    $studentId = (int) ($_GET['student_id'] ?? 0);
}

$tab      = ($isStudent || $isParent) ? 'card' : ($_GET['tab'] ?? 'attendance');
$subjectId = (int) ($_GET['subject_id'] ?? 0) ?: null;
$from     = trim($_GET['from'] ?? '');
$to       = trim($_GET['to'] ?? '');
$term     = trim($_GET['term'] ?? '');
// Monthly view: calendar month ("YYYY-MM") + optional class scope.
$month    = trim($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}
$classId  = (int) ($_GET['class_id'] ?? 0) ?: null;
$classes  = (!$isStudent && !$isParent) ? (new App\Controllers\ClassController(db()))->index() : [];
$monthLabel = ($dt = \DateTimeImmutable::createFromFormat('!Y-m', $month)) ? $dt->format('F Y') : $month;
// Class results sheet: term dropdown + the classes this teacher teaches.
$termOptions = (!$isStudent && !$isParent) ? (new App\Models\Semester(db()))->termOptions() : [];
if ($term === '' && !isset($_GET['term']) && $termOptions) {
    $term = $termOptions[0];
}
$teacherClassIds = [];
if ($teacherId !== null && !$isStudent && !$isParent) {
    foreach ($subjects as $sub) {
        if (!empty($sub['class_id'])) {
            $teacherClassIds[(int) $sub['class_id']] = $sub['class_name'] ?? ('Class #' . (int) $sub['class_id']);
        }
    }
}

// Teachers are scoped to their own subjects: an unscoped "all subjects"
// summary (or a hand-typed subject_id) would leak other classes'
// attendance and grades — including in the CSV exports below.
if ($teacherId !== null && !$isStudent && !$isParent) {
    $ownSubjectIds = array_map(static fn($s) => (int) $s['id'], $subjects);
    if ($subjectId === null || !in_array($subjectId, $ownSubjectIds, true)) {
        $subjectId = $ownSubjectIds[0] ?? -1; // -1 matches nothing → empty, not leaked
    }
}

// CSV exports (admin/registrar/teacher only)
if (isset($_GET['export']) && !$isStudent && !$isParent) {
    if ($_GET['export'] === 'attendance') {
        $rows = $controller->attendanceSummary($subjectId, $from, $to);
        App\Services\ReportService::downloadCsv(
            'attendance_summary.csv',
            ['Student #', 'Name', 'Present', 'Absent', 'Late', 'Excused', 'Total', 'Rate %'],
            array_map(fn($r) => [
                $r['reg_number'], $r['full_name'], $r['present'], $r['absent'], $r['late'], $r['excused'], $r['total'],
                $r['total'] > 0 ? round(($r['present'] + $r['excused']) / $r['total'] * 100, 1) : 0,
            ], $rows)
        );
    }
    if ($_GET['export'] === 'monthly') {
        $rows = $controller->monthlyAttendance($month, $classId, $subjectId);
        App\Services\ReportService::downloadCsv(
            "attendance_{$month}.csv",
            ['Student #', 'Name', 'Class', 'Present', 'Absent', 'Late', 'Excused', 'Total', 'Rate %'],
            array_map(fn($r) => [
                $r['reg_number'], $r['full_name'], $r['class_name'] ?? '',
                $r['present'], $r['absent'], $r['late'], $r['excused'], $r['total'],
                $r['total'] > 0 ? round(($r['present'] + $r['excused']) / $r['total'] * 100, 1) : 0,
            ], $rows)
        );
    }
    if ($_GET['export'] === 'monthly_grades') {
        $rows = $controller->monthlyGrades($month, $classId, $subjectId);
        App\Services\ReportService::downloadCsv(
            "grades_{$month}.csv",
            ['Student #', 'Name', 'Class', 'Subject', 'Items', 'Percentage', 'Letter'],
            array_map(fn($r) => [
                $r['reg_number'], $r['full_name'], $r['class_name'] ?? '',
                $r['subject_code'] . ' ' . $r['subject_name'],
                $r['items'], $r['percentage'], $r['letter'],
            ], $rows)
        );
    }
    if ($_GET['export'] === 'class_results') {
        $sheetClassId = ($teacherId !== null)
            ? (isset($teacherClassIds[(int) $classId]) ? (int) $classId : (int) array_key_first($teacherClassIds))
            : (int) $classId;
        if ($sheetClassId > 0 && $term !== '') {
            $sheet = $controller->classResultSheet(
                $sheetClassId,
                $term,
                $teacherId !== null ? array_map(static fn($s) => (int) $s['id'], $subjects) : []
            );
            $headers = ['Rank', 'Student #', 'Name'];
            foreach ($sheet['subjects'] as $sub) {
                $headers[] = $sub['code'] . ' ' . $sub['name'];
            }
            $headers = array_merge($headers, ['Average', 'Grade']);
            App\Services\ReportService::downloadCsv(
                "class_results_{$term}.csv",
                $headers,
                array_map(fn($r) => array_merge(
                    [$r['rank'], $r['reg_number'], $r['full_name']],
                    array_map(fn($sub) => $r['scores'][$sub['id']]['percentage'] ?? '', $sheet['subjects']),
                    [$r['average'], $r['letter']]
                ), $sheet['rows'])
            );
        }
    }
    if ($_GET['export'] === 'grades') {
        $rows = $controller->gradeSummary($subjectId, $term);
        App\Services\ReportService::downloadCsv(
            'grade_summary.csv',
            ['Student #', 'Name', 'Subject', 'Term', 'Items', 'Score Sum', 'Max Sum', 'Percentage', 'Letter'],
            array_map(fn($r) => [
                $r['reg_number'], $r['full_name'], $r['subject_code'] . ' ' . $r['subject_name'],
                $r['term'] ?? ($term ?: '-'), $r['items'] ?? '', $r['score_sum'] ?? '', $r['max_sum'] ?? '',
                $r['percentage'], $r['letter'],
            ], $rows)
        );
    }
}

require __DIR__ . '/partials/layout.php';
layout_start('Reports', 'reports');

$qs = static fn(array $extra = []) => http_build_query(array_merge($_GET, $extra));
?>

<div class="card">
    <div style="display:flex; gap:10px">
        <?php if (!$isStudent && !$isParent): ?>
        <a class="btn <?= $tab === 'attendance' ? '' : 'btn-outline' ?>" href="?tab=attendance">Attendance summary</a>
        <a class="btn <?= $tab === 'monthly' ? '' : 'btn-outline' ?>" href="?tab=monthly">Monthly attendance</a>
        <a class="btn <?= $tab === 'grades' ? '' : 'btn-outline' ?>" href="?tab=grades">Grade summary</a>
        <a class="btn <?= $tab === 'class' ? '' : 'btn-outline' ?>" href="?tab=class">Class results</a>
        <?php endif; ?>
        <a class="btn <?= $tab === 'card' ? '' : 'btn-outline' ?>" href="?tab=card"><?= ($isStudent || $isParent) ? ($isParent ? "Child's report card" : 'My report card') : 'Report card' ?></a>
    </div>
</div>

<?php if ($tab === 'attendance'):
    $rows = $controller->attendanceSummary($subjectId, $from, $to); ?>
<div class="card">
    <h2>Attendance per student</h2>
    <form class="filters" method="get">
        <input type="hidden" name="tab" value="attendance">
        <div class="field"><label>Subject</label>
            <select name="subject_id">
                <?php if ($teacherId === null): ?><option value="0">— all —</option><?php endif; ?>
                <?php foreach ($subjects as $sub): ?>
                    <option value="<?= (int) $sub['id'] ?>"<?= $subjectId === (int) $sub['id'] ? ' selected' : '' ?>>
                        <?= e($sub['code'] . ' — ' . $sub['name']) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="field"><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
        <div class="field"><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
        <button class="btn" type="submit">Apply</button>
        <a class="btn btn-outline" href="?<?= e($qs(['export' => 'attendance'])) ?>">Export CSV</a>
    </form>
    <?php if (!$rows): ?><p class="empty">No attendance data for this filter.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Student #</th><th>Name</th><th>Present</th><th>Absent</th><th>Late</th><th>Excused</th><th>Total</th><th>Attendance rate</th></tr>
        <?php foreach ($rows as $r):
            $rate = $r['total'] > 0 ? round(((int) $r['present'] + (int) $r['excused']) / (int) $r['total'] * 100, 1) : 0; ?>
        <tr>
            <td><?= e($r['reg_number']) ?></td>
            <td><?= e($r['full_name']) ?></td>
            <td><?= (int) $r['present'] ?></td>
            <td><?= (int) $r['absent'] ?></td>
            <td><?= (int) $r['late'] ?></td>
            <td><?= (int) $r['excused'] ?></td>
            <td><?= (int) $r['total'] ?></td>
            <td><span class="badge <?= $rate >= 90 ? 'badge-success' : ($rate >= 75 ? 'badge-info' : ($rate >= 60 ? 'badge-warning' : 'badge-danger')) ?>"><?= $rate ?>%</span></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php elseif ($tab === 'monthly'):
    $rows     = $controller->monthlyAttendance($month, $classId, $subjectId);
    $daily    = $controller->monthlyAttendanceDaily($month, $classId, $subjectId);
    $monthTot = ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
    foreach ($rows as $r) {
        foreach ($monthTot as $k => $_) { $monthTot[$k] += (int) $r[$k]; }
    }
    $monthTotalMarks = array_sum($monthTot); ?>
<div class="card">
    <h2>Monthly attendance — <?= e($monthLabel) ?></h2>
    <form class="filters" method="get">
        <input type="hidden" name="tab" value="monthly">
        <div class="field"><label>Month</label><input type="month" name="month" value="<?= e($month) ?>"></div>
        <div class="field"><label>Subject</label>
            <select name="subject_id">
                <?php if ($teacherId === null): ?><option value="0">— all —</option><?php endif; ?>
                <?php foreach ($subjects as $sub): ?>
                    <option value="<?= (int) $sub['id'] ?>"<?= $subjectId === (int) $sub['id'] ? ' selected' : '' ?>>
                        <?= e($sub['code'] . ' — ' . $sub['name']) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="field"><label>Class</label>
            <select name="class_id">
                <option value="0">— all —</option>
                <?= select_options($classes, 'id', 'name', (string) ($classId ?? '')) ?>
            </select></div>
        <button class="btn" type="submit">Apply</button>
        <a class="btn btn-outline" href="?<?= e($qs(['export' => 'monthly'])) ?>">Export CSV</a>
    </form>

    <?php if (!$rows && !$daily): ?>
        <p class="empty">No attendance recorded in <?= e($monthLabel) ?> for this filter.</p>
    <?php else: ?>
    <?php if ($monthTotalMarks > 0): ?>
    <p class="muted"><?= $monthTotalMarks ?> marks ·
        <?= (int) $monthTot['present'] ?> present ·
        <?= (int) $monthTot['absent'] ?> absent ·
        <?= (int) $monthTot['late'] ?> late ·
        <?= (int) $monthTot['excused'] ?> excused</p>
    <?php endif; ?>
    <div class="table-wrap"><table>
        <tr><th>Student #</th><th>Name</th><th>Class</th><th>Present</th><th>Absent</th><th>Late</th><th>Excused</th><th>Total</th><th>Rate</th></tr>
        <?php foreach ($rows as $r):
            $rate = (int) $r['total'] > 0 ? round(((int) $r['present'] + (int) $r['excused']) / (int) $r['total'] * 100, 1) : 0; ?>
        <tr>
            <td><?= e($r['reg_number']) ?></td>
            <td><?= e($r['full_name']) ?></td>
            <td><?= e($r['class_name'] ?? '—') ?></td>
            <td><?= (int) $r['present'] ?></td>
            <td><?= (int) $r['absent'] ?></td>
            <td><?= (int) $r['late'] ?></td>
            <td><?= (int) $r['excused'] ?></td>
            <td><?= (int) $r['total'] ?></td>
            <td><span class="badge <?= $rate >= 90 ? 'badge-success' : ($rate >= 75 ? 'badge-info' : ($rate >= 60 ? 'badge-warning' : 'badge-danger')) ?>"><?= $rate ?>%</span></td>
        </tr>
        <?php endforeach; ?>
    </table></div>

    <?php if ($daily): ?>
    <h3 style="margin:18px 0 8px">Day by day</h3>
    <div class="table-wrap"><table>
        <tr><th>Date</th><th>Marks</th><th>Attending (P+E)</th><th>Rate</th></tr>
        <?php foreach ($daily as $d): ?>
        <tr>
            <td><?= e($d['day']) ?></td>
            <td><?= (int) $d['total'] ?></td>
            <td><?= (int) $d['attending'] ?></td>
            <td><span class="badge <?= $d['rate'] >= 90 ? 'badge-success' : ($d['rate'] >= 75 ? 'badge-info' : ($d['rate'] >= 60 ? 'badge-warning' : 'badge-danger')) ?>"><?= e((string) $d['rate']) ?>%</span></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Grades recorded in <?= e($monthLabel) ?></h2>
    <p class="muted">Performance on marks entered during the month — the same filters as above apply.</p>
    <?php
    // Teachers are already subject-scoped by the shared logic above.
    $gradeRows = $controller->monthlyGrades($month, $classId, $subjectId); ?>
    <?php if (!$gradeRows): ?>
        <p class="empty">No grade marks were entered in <?= e($monthLabel) ?> for this filter.</p>
    <?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Student #</th><th>Name</th><th>Class</th><th>Subject</th><th>Items</th><th>Percentage</th><th>Letter</th></tr>
        <?php foreach ($gradeRows as $r): ?>
        <tr>
            <td><?= e($r['reg_number']) ?></td>
            <td><?= e($r['full_name']) ?></td>
            <td><?= e($r['class_name'] ?? '—') ?></td>
            <td><?= e($r['subject_code'] . ' — ' . $r['subject_name']) ?></td>
            <td><?= (int) $r['items'] ?></td>
            <td><?= e((string) $r['percentage']) ?>%</td>
            <td><span class="badge badge-<?= e($r['letter']) ?>"><?= e($r['letter']) ?></span></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <p class="mt"><a class="btn btn-outline" href="?<?= e($qs(['export' => 'monthly_grades'])) ?>">Export CSV</a></p>
    <?php endif; ?>
</div>

<?php elseif ($tab === 'grades'):
    $rows = $controller->gradeSummary($subjectId, $term); ?>
<div class="card">
    <h2>Grade summary per student &amp; subject</h2>
    <form class="filters" method="get">
        <input type="hidden" name="tab" value="grades">
        <div class="field"><label>Subject</label>
            <select name="subject_id">
                <?php if ($teacherId === null): ?><option value="0">— all —</option><?php endif; ?>
                <?php foreach ($subjects as $sub): ?>
                    <option value="<?= (int) $sub['id'] ?>"<?= $subjectId === (int) $sub['id'] ? ' selected' : '' ?>>
                        <?= e($sub['code'] . ' — ' . $sub['name']) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="field" style="min-width: 220px"><label>Term (blank = all)</label>
            <input type="text" name="term" value="<?= e($term) ?>" placeholder="e.g. <?= e(date('Y') . '/' . (date('Y') + 1) . ' - Term 1') ?>"></div>
        <button class="btn" type="submit">Apply</button>
        <a class="btn btn-outline" href="?<?= e($qs(['export' => 'grades'])) ?>">Export CSV</a>
    </form>
    <?php if (!$rows): ?><p class="empty">No grade data for this filter.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Student #</th><th>Name</th><th>Subject</th><th>Term</th><th>Assessments</th><th>Total Score</th><th>Percentage</th><th>Letter</th></tr>
        <?php foreach ($rows as $r): ?>
        <tr>
            <td><?= e($r['reg_number']) ?></td>
            <td><?= e($r['full_name']) ?></td>
            <td><?= e($r['subject_code'] . ' — ' . $r['subject_name']) ?></td>
            <td><?= e($r['term'] ?? ($term ?: '—')) ?></td>
            <td><?= (int) ($r['items'] ?? 0) ?></td>
            <td><?= isset($r['score_sum'], $r['max_sum']) ? e($r['score_sum'] . ' / ' . $r['max_sum']) : '—' ?></td>
            <td><?= e((string) $r['percentage']) ?>%</td>
            <td><span class="badge badge-<?= e($r['letter']) ?>"><?= e($r['letter']) ?></span></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php elseif ($tab === 'class'):
    // Teachers: only their own classes, only their own subject columns.
    $sheetClassId = null;
    if ($teacherId !== null) {
        if ($classId !== null && isset($teacherClassIds[$classId])) {
            $sheetClassId = $classId;
        } else {
            $sheetClassId = array_key_first($teacherClassIds) ?: null;
        }
    } else {
        $sheetClassId = $classId;
    }
    $sheet = ($sheetClassId > 0 && $term !== '')
        ? $controller->classResultSheet(
            (int) $sheetClassId,
            $term,
            $teacherId !== null ? array_map(static fn($s) => (int) $s['id'], $subjects) : []
          )
        : []; ?>
<div class="card">
    <h2>Class results — <?= $sheetClassId > 0 ? e($teacherClassIds[$sheetClassId] ?? '') : '' ?><?= $term !== '' ? ' · ' . e($term) : '' ?></h2>
    <?php if (!$isStudent && !$isParent): ?>
    <form class="filters" method="get">
        <input type="hidden" name="tab" value="class">
        <div class="field"><label>Class</label>
            <select name="class_id" onchange="this.form.submit()">
                <?php foreach (($teacherId !== null ? $teacherClassIds : array_column($classes, 'name', 'id')) as $cid => $cname): ?>
                    <option value="<?= (int) $cid ?>"<?= (int) $cid === (int) $sheetClassId ? ' selected' : '' ?>><?= e((string) $cname) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="field"><label>Term</label>
            <select name="term" onchange="this.form.submit()">
                <?php foreach ($termOptions as $t): ?>
                    <option value="<?= e($t) ?>"<?= $t === $term ? ' selected' : '' ?>><?= e($t) ?></option>
                <?php endforeach; ?>
            </select></div>
        <noscript><button class="btn" type="submit">Apply</button></noscript>
        <a class="btn btn-outline" href="?<?= e($qs(['export' => 'class_results'])) ?>">Export CSV</a>
    </form>
    <?php endif; ?>
    <?php if (!$sheet || !$sheet['rows']): ?>
        <p class="empty">No marks recorded for this class in <?= e($term ?: 'this term') ?> yet.</p>
    <?php else: ?>
    <p class="muted">Average = credit-weighted mean of the marked subjects. Grade scale:
        A ≥90 · B ≥80 · C ≥70 · D ≥60 · E ≥50 · F below.</p>
    <div class="table-wrap"><table>
        <tr><th>Rank</th><th>Student #</th><th>Name</th>
            <?php foreach ($sheet['subjects'] as $sub): ?><th><?= e($sub['code']) ?></th><?php endforeach; ?>
            <th>Average</th><th>Grade</th></tr>
        <?php foreach ($sheet['rows'] as $r): ?>
        <tr>
            <td><?= $r['rank'] !== null ? (int) $r['rank'] : '—' ?></td>
            <td><?= e($r['reg_number']) ?></td>
            <td><?= e($r['full_name']) ?></td>
            <?php foreach ($sheet['subjects'] as $sub):
                $cell = $r['scores'][(int) $sub['id']]['percentage'] ?? null; ?>
            <td><?= $cell !== null ? e((string) $cell) . '%' : '<span class="muted">—</span>' ?></td>
            <?php endforeach; ?>
            <td><strong><?= $r['average'] !== null ? e((string) $r['average']) . '%' : '—' ?></strong></td>
            <td><span class="badge badge-<?= e($r['letter']) ?>"><?= e($r['letter']) ?></span></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php else:
    $card = $studentId > 0 ? $controller->reportCard($studentId) : []; ?>
<div class="card">
    <h2><?= $isParent ? "Child's report card" : ($isStudent ? 'My report card' : 'Student report card') ?></h2>
    <?php if ($isParent && !empty($children)): ?>
    <form class="filters" method="get">
        <input type="hidden" name="tab" value="card">
        <div class="field"><label>Child</label>
            <select name="child" onchange="this.form.submit()">
                <?php foreach ($children as $c): ?>
                    <option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === $studentId ? ' selected' : '' ?>>
                        <?= e($c['full_name'] . ' (' . $c['reg_number'] . ')') ?>
                    </option>
                <?php endforeach; ?>
            </select></div>
        <noscript><button class="btn" type="submit">Show</button></noscript>
    </form>
    <?php elseif (!$isStudent && !$isParent): ?>
    <form class="filters" method="get">
        <input type="hidden" name="tab" value="card">
        <div class="field"><label>Student</label>
            <select name="student_id">
                <option value="0">— choose —</option>
                <?php foreach ($students as $s): ?>
                    <option value="<?= (int) $s['id'] ?>"<?= $studentId === (int) $s['id'] ? ' selected' : '' ?>>
                        <?= e($s['reg_number'] . ' — ' . $s['full_name']) ?></option>
                <?php endforeach; ?>
            </select></div>
        <button class="btn" type="submit">Show</button>
    </form>
    <?php elseif ($studentId === 0): ?>
        <p class="empty"><?= $isParent
            ? 'No child is linked to your account — ask the office to link your children.'
            : 'No student record is linked to your account — ask the office to link it.' ?></p>
    <?php endif; ?>
    <?php if ($studentId > 0 && !$card): ?>
        <p class="empty">Student not found.</p>
    <?php elseif ($card): ?>
        <h2 style="margin-bottom:4px"><?= e($card['student']['full_name']) ?>
            <span class="muted">(<?= e($card['student']['reg_number']) ?>)</span></h2>
        <p class="mt"><a class="btn btn-sm" href="report_card_print.php?student_id=<?= (int) $studentId ?>" target="_blank"><?= sms_icon('printer', 15) ?> Printable report card</a></p>
        <p class="muted" style="margin-bottom:14px">
            Attendance: <?= (int) $card['attendance']['present'] ?> present ·
            <?= (int) $card['attendance']['absent'] ?> absent ·
            <?= (int) $card['attendance']['late'] ?> late ·
            <?= (int) $card['attendance']['excused'] ?> excused
        </p>
        <?php if (!$card['terms']): ?>
            <p class="empty">No grades recorded for this student yet.</p>
        <?php else: foreach ($card['terms'] as $term => $subjects):
            $average = $subjects['_average'];
            unset($subjects['_average']); ?>
        <h3 style="margin:16px 0 8px"><?= e($term) ?>
            — weighted average:
            <span class="badge badge-<?= e(App\Services\GradeService::letter($average)) ?>"><?= e((string) $average) ?>%</span>
        </h3>
        <div class="table-wrap"><table>
            <tr>
                <th>Code</th>
                <th>Subject</th>
                <th>Credits</th>
                <th>Quizzes</th>
                <th>Assignments</th>
                <th>Exams</th>
                <th>Total Score</th>
                <th>Percentage</th>
                <th>Letter</th>
            </tr>
            <?php foreach ($subjects as $s):
                $qCat = $s['categories']['quiz'] ?? null;
                $aCat = $s['categories']['coursework'] ?? null;
                $eCat = $s['categories']['exam'] ?? null;
                $fmtScore = static fn(float $v): string => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') ?: '0';
            ?>
            <tr>
                <td><?= e($s['subject_code']) ?></td>
                <td><?= e($s['subject_name']) ?></td>
                <td><?= (int) $s['credits'] ?></td>
                <td><?= ($qCat && $qCat['count'] > 0) ? e($fmtScore($qCat['score_sum']) . '/' . $fmtScore($qCat['max_sum']) . ' (' . $qCat['percentage'] . '%)') : '<span class="muted">—</span>' ?></td>
                <td><?= ($aCat && $aCat['count'] > 0) ? e($fmtScore($aCat['score_sum']) . '/' . $fmtScore($aCat['max_sum']) . ' (' . $aCat['percentage'] . '%)') : '<span class="muted">—</span>' ?></td>
                <td><?= ($eCat && $eCat['count'] > 0) ? e($fmtScore($eCat['score_sum']) . '/' . $fmtScore($eCat['max_sum']) . ' (' . $eCat['percentage'] . '%)') : '<span class="muted">—</span>' ?></td>
                <td><?= isset($s['score_sum'], $s['max_sum']) && $s['max_sum'] > 0 ? e($fmtScore((float) $s['score_sum']) . ' / ' . $fmtScore((float) $s['max_sum'])) : '—' ?></td>
                <td><strong><?= e((string) $s['percentage']) ?>%</strong></td>
                <td><span class="badge badge-<?= e($s['letter']) ?>"><?= e($s['letter']) ?></span></td>
            </tr>
            <?php endforeach; ?>
        </table></div>
        <?php endforeach; endif; ?>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php layout_end(); ?>
