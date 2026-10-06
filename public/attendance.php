<?php
/**
 * attendance.php — three views by role:
 *   student → personal attendance history + rate
 *   teacher → register for MY subjects only
 *   admin/registrar → register for any subject
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('attendance');

$role        = auth()->role();
$controller  = new App\Controllers\AttendanceController(db());
$subjectCtrl = new App\Controllers\SubjectController(db());

// ---------------- STUDENT / PARENT: personal attendance ----------------
if ($role === 'student' || $role === 'parent') {
    if ($role === 'parent') {
        $parentId = auth()->parentId();
        $children = $parentId ? (new App\Models\ParentModel(db()))->childrenOf($parentId) : [];
        $childIds = array_map(fn($c) => (int) $c['id'], $children);
        $requested = (int) ($_GET['child'] ?? 0);
        $studentId = in_array($requested, $childIds, true) ? $requested : ($childIds[0] ?? 0);
    } else {
        $children = [];
        $studentId = auth()->studentId();
    }
    $student   = $studentId ? (new App\Controllers\StudentController(db()))->show($studentId) : null;
    $history   = $studentId ? $controller->forStudent($studentId) : [];
    $rate      = $studentId ? (new App\Models\Attendance(db()))->studentRate($studentId) : ['total' => 0, 'rate' => null];

    require __DIR__ . '/partials/layout.php';
    layout_start($role === 'parent' ? "Child's Attendance" : 'My Attendance', 'attendance');
    ?>
    <?php if ($role === 'parent' && $children): ?>
    <div class="card">
        <form class="filters" method="get" style="margin-bottom:0">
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
    </div>
    <?php endif; ?>
    <?php if (!$student): ?>
        <div class="flash flash-warning" style="margin:0 0 20px"><?= $role === 'parent'
            ? 'No child is linked to your account — ask the office to link your children.'
            : 'No student record is linked to your account — ask the office to link it.' ?></div>
    <?php else: ?>
    <div class="stat-grid">
        <div class="stat"><span class="icon"><?= sms_icon('check-circle', 28, 'icon-success') ?></span><div><div class="num"><?= (int) $rate['present'] ?></div><div class="lbl">Times present</div></div></div>
        <div class="stat"><span class="icon"><?= sms_icon('x-circle', 28, 'icon-danger') ?></span><div><div class="num"><?= (int) $rate['absent'] ?></div><div class="lbl">Times absent</div></div></div>
        <div class="stat"><span class="icon"><?= sms_icon('clock', 28, 'icon-warning') ?></span><div><div class="num"><?= (int) $rate['late'] ?></div><div class="lbl">Times late</div></div></div>
        <div class="stat"><span class="icon"><?= sms_icon('bar-chart-3', 28) ?></span><div><div class="num"><?= $rate['rate'] !== null ? e((string) $rate['rate']) . '%' : '—' ?></div><div class="lbl">My attendance rate</div></div></div>
    </div>
    <div class="card">
        <h2>My records</h2>
        <?php if (!$history): ?><p class="empty">No attendance recorded for you yet.</p><?php else: ?>
        <div class="table-wrap"><table>
            <tr><th>Date</th><th>Subject</th><th>Status</th><th>Remarks</th></tr>
            <?php foreach ($history as $h): ?>
            <tr>
                <td><?= e($h['attendance_date']) ?></td>
                <td><?= e($h['subject_code'] ? $h['subject_code'] . ' — ' . $h['subject_name'] : 'General') ?></td>
                <td><span class="badge badge-<?= e($h['status']) ?>"><?= e(ucfirst($h['status'])) ?></span></td>
                <td><?= e($h['remarks'] ?? '') ?></td>
            </tr>
            <?php endforeach; ?>
        </table></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php layout_end();
    exit;
}

// ---------------- TEACHER / ADMIN: register ----------------
$teacherId = auth()->teacherId();
$subjects = $teacherId !== null
    ? (new App\Models\Subject(db()))->allForTeacher($teacherId)
    : $subjectCtrl->index();
$years    = $subjectCtrl->academicYears();
$defaultYear = (new App\Models\AcademicYear(db()))->currentName();

$subjectId = (int) ($_GET['subject_id'] ?? $_POST['subject_id'] ?? 0);
$date      = $_GET['date'] ?? $_POST['date'] ?? date('Y-m-d');
$year      = trim($_GET['year'] ?? $_POST['year'] ?? $defaultYear);
$month     = trim($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    $month = date('Y-m');
}
// Class + slot time ride along when the register is opened from the
// timetable; both are optional filters on top of the subject+date key.
$classId   = (int) ($_GET['class_id'] ?? $_POST['class_id'] ?? 0) ?: null;
$timeFrom  = trim($_GET['start'] ?? $_POST['start'] ?? '');
$timeTo    = trim($_GET['end'] ?? $_POST['end'] ?? '');
foreach ([$timeFrom, $timeTo] as $t) {
    if ($t !== '' && !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $t)) {
        $timeFrom = $timeTo = '';
        break;
    }
}
// Sort the register by name or by reg number so the roll call is easy to follow.
$sort = $_GET['sort'] ?? 'name';
$sort = in_array($sort, ['name', 'number'], true) ? $sort : 'name';
$userId    = auth()->userId();

// The teacher's timetable for today — drives the quick-open card and
// resolves which class is in session right now. AttendanceSession merges
// each slot with its register state (submitted ✓ / not taken yet).
$today     = date('Y-m-d');
$dayNum    = (int) date('N');
$nowTime   = date('H:i:s');
$sessModel = new App\Models\AttendanceSession(db());
$todaysSlots = $teacherId !== null
    ? $sessModel->forTeacherDay($teacherId, $dayNum, $today, $year)
    : [];
$currentSlot = $teacherId !== null
    ? (new App\Models\Schedule(db()))->currentSlot($teacherId, $dayNum, $nowTime)
    : null;
$currentSlotId = $currentSlot ? (int) $currentSlot['id'] : null;
$slotLink = static function (array $slot): string {
    return 'attendance.php?subject_id=' . (int) $slot['subject_id']
        . '&class_id=' . (int) $slot['class_id']
        . '&date=' . urlencode(date('Y-m-d'))
        . '&start=' . urlencode(substr((string) $slot['start_time'], 0, 5))
        . '&end=' . urlencode(substr((string) $slot['end_time'], 0, 5));
};
$gradeLink = static function (array $slot) use ($year): string {
    return 'grades.php?subject_id=' . (int) $slot['subject_id']
        . '&class_id=' . (int) $slot['class_id']
        . '&year=' . urlencode($year);
};

// A teacher may only open their own subjects.
if ($teacherId !== null && $subjectId > 0 && !in_array($subjectId, array_map(fn($s) => (int) $s['id'], $subjects), true)) {
    http_response_code(403);
    exit('Forbidden: that subject is not assigned to you.');
}

// Has this register already been submitted? The banner shows who/when and
// which class/time context the saved session carries.
$session = ($subjectId > 0) ? $sessModel->findFor($subjectId, $classId, $date, $year) : null;
$subjectName = '';
foreach ($subjects as $sub) {
    if ((int) $sub['id'] === $subjectId) {
        $subjectName = ($sub['code'] ? $sub['code'] . ' — ' : '') . $sub['name'];
        break;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_sheet') {
    $marks = [];
    foreach ($_POST['marks'] ?? [] as $studentId => $mark) {
        $marks[$studentId] = [
            'status'  => $mark['status'] ?? 'present',
            'remarks' => trim($mark['remarks'] ?? ''),
        ];
    }
    $saved = $controller->saveSheet($subjectId, $date, $marks, $userId, $year, $classId, $timeFrom ?: null, $timeTo ?: null);
    flash("Attendance saved for {$saved} student(s).");
    redirect('attendance.php?subject_id=' . $subjectId . '&class_id=' . (int) $classId
        . '&start=' . urlencode($timeFrom) . '&end=' . urlencode($timeTo)
        . '&date=' . urlencode($date) . '&year=' . urlencode($year) . '&sort=' . urlencode($sort));
}

$roster = ($subjectId > 0 && $date !== '')
    ? $controller->sheet($subjectId, $date, $year, $classId)
    : [];

if ($sort === 'number') {
    usort($roster, fn($a, $b) => strnatcmp($a['reg_number'], $b['reg_number']));
}
$recent = $teacherId !== null
    ? (new App\Models\Attendance(db()))->recentBy($userId, 10)
    : $controller->recent(15);

require __DIR__ . '/partials/layout.php';
layout_start('Attendance', 'attendance');
?>

<?php if ($teacherId !== null && $todaysSlots): ?>
<div class="card">
    <h2>Today's classes — <?= e(\App\Models\Schedule::DAYS[$dayNum] ?? '') ?>, <?= e(date('H:i')) ?></h2>
    <div class="table-wrap"><table>
        <tr><th>Time</th><th>Subject</th><th>Class</th><th>Room</th><th>Register</th><th></th></tr>
        <?php foreach ($todaysSlots as $slot): ?>
        <?php
            $isNow = $currentSlotId !== null && (int) $slot['slot_id'] === $currentSlotId;
            $submitted = !empty($slot['session_id']);
        ?>
        <tr<?= $isNow ? ' class="slot-now"' : '' ?>>
            <td><span class="muted"><?= e(substr($slot['start_time'], 0, 5)) ?> – <?= e(substr($slot['end_time'], 0, 5)) ?></span></td>
            <td><?= $slot['subject_code'] ? e($slot['subject_code'] . ' — ' . $slot['subject_name']) : '<span class="muted">—</span>' ?>
                <?= $isNow ? ' <span class="badge badge-present">NOW</span>' : '' ?></td>
            <td><?= e($slot['class_name'] ?? '—') ?></td>
            <td><?= e($slot['room'] ?? '—') ?></td>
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
                <a class="btn btn-sm <?= $isNow ? '' : 'btn-outline' ?>" href="<?= e($slotLink($slot)) ?>">
                    <?= $submitted ? 'Edit register' : 'Open register' ?>
                </a>
                <a class="btn btn-sm btn-outline" href="<?= e($gradeLink($slot)) ?>"><?= sms_icon('pen-line', 13) ?> Grades</a>
                <?php else: ?><span class="muted">no subject</span><?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
</div>
<?php endif; ?>

<div class="card">
    <h2><?= $teacherId !== null ? 'Open a register — my subjects' : 'Open a register' ?></h2>
    <?php if (!$subjects): ?>
        <p class="empty">No subjects are assigned to you yet.</p>
    <?php else: ?>
    <form class="filters" method="get">
        <div class="field"><label>Subject</label>
            <select name="subject_id">
                <option value="0">— choose —</option>
                <?php foreach ($subjects as $sub): ?>
                    <option value="<?= (int) $sub['id'] ?>"<?= (int) $sub['id'] === $subjectId ? ' selected' : '' ?>>
                        <?= e($sub['code'] . ' — ' . $sub['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select></div>
        <div class="field"><label>Date</label>
            <input type="date" name="date" value="<?= e($date) ?>"></div>
        <div class="field"><label>Academic year</label>
            <select name="year">
                <?php foreach ($years as $y): ?>
                    <option value="<?= e($y) ?>"<?= $y === $year ? ' selected' : '' ?>><?= e($y) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="field"><label>Sort by</label>
            <select name="sort" onchange="this.form.submit()">
                <option value="name"<?= $sort === 'name' ? ' selected' : '' ?>>Name</option>
                <option value="number"<?= $sort === 'number' ? ' selected' : '' ?>>Reg number</option>
            </select></div>
        <button class="btn" type="submit">Load roster</button>
    </form>
    <?php endif; ?>
</div>

<?php if ($subjectId > 0): ?>
<div class="card">
    <h2>Register — <?= e($date) ?><?= $timeFrom !== '' ? ', ' . e(substr($timeFrom, 0, 5)) . '–' . e(substr($timeTo, 0, 5)) : '' ?>
        (academic year <?= e($year) ?>)</h2>
    <?php if ($session): ?>
        <div class="flash flash-success" style="margin:0 0 14px">
            <?= sms_icon('check-circle', 16, 'icon-success') ?>
            Register already submitted by <strong><?= e($session['taken_by_name'] ?? '—') ?></strong>
            — <strong><?= (int) $session['marks'] ?> student(s)</strong> recorded<?= $session['start_time'] ? ' for ' . e(substr($session['start_time'], 0, 5)) . '–' . e(substr($session['end_time'] ?? '', 0, 5)) : '' ?>.
            Saving again overwrites the marks below.
        </div>
    <?php endif; ?>
    <?php if (!$roster): ?>
        <p class="empty">No students enrolled in this subject for <?= e($year) ?>.
            Enroll them first on the Enrollments page.</p>
    <?php else: ?>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_sheet">
        <input type="hidden" name="subject_id" value="<?= $subjectId ?>">
        <input type="hidden" name="class_id" value="<?= (int) $classId ?>">
        <input type="hidden" name="start" value="<?= e($timeFrom) ?>">
        <input type="hidden" name="end" value="<?= e($timeTo) ?>">
        <input type="hidden" name="date" value="<?= e($date) ?>">
        <input type="hidden" name="year" value="<?= e($year) ?>">
        <p style="margin:0 0 10px">
            <button type="button" class="btn btn-sm btn-outline" id="mark-all-present"><?= sms_icon('check-circle', 13) ?> Mark all present</button>
            <span class="muted" style="margin-left:8px">Click a row then press <kbd>P</kbd>/<kbd>A</kbd>/<kbd>L</kbd>/<kbd>E</kbd> to mark it fast.</span>
        </p>
        <div class="table-wrap"><table id="register-sheet">
            <tr><th>#</th><th>Student</th><th>Status</th><th>Remarks</th></tr>
            <?php $i = 1; foreach ($roster as $row): ?>
            <tr data-student-id="<?= (int) $row['id'] ?>">
                <td class="right"><?= $i++ ?></td>
                <td><span class="muted"><?= e($row['reg_number']) ?></span>&nbsp; <?= e($row['full_name']) ?></td>
                <td>
                    <div class="markbtns" role="radiogroup" aria-label="Status for <?= e($row['full_name']) ?>">
                        <?php foreach (['present' => 'P', 'absent' => 'A', 'late' => 'L', 'excused' => 'E'] as $st => $letter): ?>
                        <label class="markbtn markbtn-<?= $st ?>" title="<?= ucfirst($st) ?>">
                            <input type="radio" name="marks[<?= (int) $row['id'] ?>][status]"
                                   value="<?= $st ?>"<?= $row['status'] === $st ? ' checked' : '' ?>>
                            <span><?= $letter ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </td>
                <td><input type="text" name="marks[<?= (int) $row['id'] ?>][remarks]" value="<?= e($row['remarks']) ?>"></td>
            </tr>
            <?php endforeach; ?>
        </table></div>
        <p class="mt"><button class="btn" type="submit">Save register</button></p>
    </form>
    <script>
    (function () {
        var sheet = document.getElementById('register-sheet');
        var allBtn = document.getElementById('mark-all-present');
        if (!sheet) { return; }
        var KEYMAP = { p: 'present', a: 'absent', l: 'late', e: 'excused' };

        // Selecting a row (click anywhere in its cells) highlights it and
        // makes the P/A/L/E keys affect that student — spreadsheet style.
        var activeRow = null;
        function setActive(tr) {
            if (activeRow) { activeRow.classList.remove('mark-active'); }
            activeRow = tr;
            if (tr) {
                tr.classList.add('mark-active');
                var first = tr.querySelector('.markbtn input');
                if (first) { first.focus({ preventScroll: true }); }
            }
        }
        sheet.addEventListener('focusin', function (e) {
            var tr = e.target.closest('tr');
            if (tr) { setActive(tr); }
        });
        sheet.addEventListener('click', function (e) {
            var tr = e.target.closest ? e.target.closest('tr') : null;
            if (tr) { setActive(tr); }
        });

        document.addEventListener('keydown', function (e) {
            if (!activeRow) { return; }
            var k = (e.key || '').toLowerCase();
            if (!KEYMAP[k]) { return; }
            if (e.target && /INPUT|TEXTAREA|SELECT/.test(e.target.nodeName) && e.target.type !== 'radio') { return; }
            var input = activeRow.querySelector('input[value="' + KEYMAP[k] + '"]');
            if (input) { input.checked = true; }
            e.preventDefault();
        });

        if (allBtn) {
            allBtn.addEventListener('click', function () {
                sheet.querySelectorAll('input[value="present"]').forEach(function (inp) { inp.checked = true; });
            });
        }
    })();
    </script>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($subjectId > 0): ?>
<?php $monthGrid = (new App\Models\Attendance(db()))->monthGrid($month, $classId, $subjectId); ?>
<div class="card">
    <h2>Monthly overview — <?= e(date('M Y', strtotime($month . '-01'))) ?><?= $subjectName !== '' ? ' · ' . e($subjectName) : '' ?></h2>
    <form class="filters" method="get" style="margin-bottom:14px">
        <div class="field"><label>Month</label>
            <input type="month" name="month" value="<?= e($month) ?>" onchange="this.form.submit()"></div>
        <input type="hidden" name="subject_id" value="<?= $subjectId ?>">
        <input type="hidden" name="class_id" value="<?= (int) $classId ?>">
        <input type="hidden" name="date" value="<?= e($date) ?>">
        <input type="hidden" name="year" value="<?= e($year) ?>">
        <noscript><button class="btn" type="submit">Show</button></noscript>
    </form>
    <?php if (!$monthGrid['rows']): ?>
        <p class="empty">No attendance recorded for <?= e($month) ?> yet.</p>
    <?php else: ?>
    <div class="table-wrap"><table class="month-grid">
        <thead>
        <tr>
            <th class="sticky">Student</th>
            <?php foreach ($monthGrid['days'] as $d): ?>
                <th class="center" title="<?= e($d) ?>"><?= e((int) substr((string) $d, 8, 2)) ?></th>
            <?php endforeach; ?>
            <th class="center" title="Present">P</th>
            <th class="center" title="Absent">A</th>
            <th class="center" title="Late">L</th>
            <th class="center" title="Excused">E</th>
            <th class="center">%</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($monthGrid['rows'] as $row): ?>
        <tr>
            <td class="sticky"><span class="muted"><?= e($row['reg_number']) ?></span>&nbsp; <?= e($row['full_name']) ?></td>
            <?php foreach ($monthGrid['days'] as $d): ?>
                <?php $st = $row['cells'][$d] ?? ''; ?>
                <td class="center cell-<?= $st ?>"><?= $st !== '' ? e(strtoupper(substr($st, 0, 1))) : '·' ?></td>
            <?php endforeach; ?>
            <td class="center"><strong><?= (int) $row['present'] ?></strong></td>
            <td class="center"><?= (int) $row['absent'] ?></td>
            <td class="center"><?= (int) $row['late'] ?></td>
            <td class="center"><?= (int) $row['excused'] ?></td>
            <td class="center"><strong><?= $row['rate'] !== null ? e((string) $row['rate']) . '%' : '—' ?></strong></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <p class="muted" style="margin:8px 0 0">P = present · A = absent · L = late · E = excused · · = no register that day. Cells show the last status recorded that day.</p>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card">
    <h2><?= $teacherId !== null ? 'My latest entries' : 'Latest entries' ?></h2>
    <?php if (!$recent): ?><p class="empty">Nothing recorded yet.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Date</th><th>Student</th><th>Subject</th><th>Status</th><th>Remarks</th></tr>
        <?php foreach ($recent as $r): ?>
        <tr>
            <td><?= e($r['attendance_date']) ?></td>
            <td><?= e($r['full_name']) ?> <span class="muted">(<?= e($r['reg_number']) ?>)</span></td>
            <td><?= e($r['subject_code'] ?? '—') ?></td>
            <td><span class="badge badge-<?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span></td>
            <td><?= e($r['remarks'] ?? '') ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
