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
$classes  = (new App\Controllers\ClassController(db()))->index();
$years    = $subjectCtrl->academicYears();
$defaultYear = (new App\Models\AcademicYear(db()))->currentName();

$subjectId = (int) ($_GET['subject_id'] ?? $_POST['subject_id'] ?? 0);
if ($teacherId !== null && $subjectId === 0 && !empty($subjects)) {
    $subjectId = (int) $subjects[0]['id'];
}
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
$session = $sessModel->findFor($subjectId, $classId, $date, $year);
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
        . '&reg_page=' . max(1, (int) ($_POST['reg_page'] ?? 1))
        . '&date=' . urlencode($date) . '&year=' . urlencode($year) . '&sort=' . urlencode($sort));
}

$roster = ($date !== '')
    ? $controller->sheet($subjectId, $date, $year, $classId)
    : [];

if ($sort === 'number') {
    usort($roster, fn($a, $b) => strnatcmp($a['reg_number'], $b['reg_number']));
}

$attModel = new App\Models\Attendance(db());
$attendanceRates = $attModel->ratesFor(
    array_map(fn($r) => (int) $r['id'], $roster),
    $subjectId > 0 ? $subjectId : null
);
$sheetCounts = ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
foreach ($roster as $r) {
    $st = $r['status'] ?? 'present';
    if (isset($sheetCounts[$st])) {
        $sheetCounts[$st]++;
    }
}

// Paginate the register rows for rendering only — the counts above keep the
// full-sheet numbers; saving posts one page of marks at a time.
$regPerPage = 50;
$regPage = max(1, (int) ($_GET['reg_page'] ?? $_POST['reg_page'] ?? 1));
$regPages = max(1, (int) ceil(count($roster) / $regPerPage));
if ($regPage > $regPages) {
    $regPage = $regPages;
}
$regOffset = ($regPage - 1) * $regPerPage;
$rosterPage = array_slice($roster, $regOffset, $regPerPage);
$regPageUrl = 'attendance.php?subject_id=' . $subjectId . '&class_id=' . (int) $classId
    . '&start=' . urlencode($timeFrom) . '&end=' . urlencode($timeTo)
    . '&date=' . urlencode($date) . '&year=' . urlencode($year)
    . '&sort=' . urlencode($sort) . '&reg_page=';

$recent = $teacherId !== null
    ? $attModel->recentBy($userId, 10)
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
    <form class="filters att-filters-bar" method="get">
        <div class="field"><label>Subject</label>
            <select name="subject_id" onchange="this.form.submit()">
                <?php if ($teacherId === null): ?>
                    <option value="0"<?= $subjectId === 0 ? ' selected' : '' ?>>All subjects (General / Daily)</option>
                <?php else: ?>
                    <option value="0">— choose —</option>
                <?php endif; ?>
                <?php foreach ($subjects as $sub): ?>
                    <option value="<?= (int) $sub['id'] ?>"<?= (int) $sub['id'] === $subjectId ? ' selected' : '' ?>>
                        <?= e($sub['code'] . ' — ' . $sub['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select></div>
        <div class="field"><label>Class</label>
            <select name="class_id" onchange="this.form.submit()">
                <option value="0">All classes</option>
                <?= select_options($classes, 'id', 'name', (string) ($classId ?? '')) ?>
            </select></div>
        <div class="field"><label>Date</label>
            <input type="date" name="date" value="<?= e($date) ?>" onchange="this.form.submit()"></div>
        <div class="field"><label>Academic year</label>
            <select name="year" onchange="this.form.submit()">
                <?php foreach ($years as $y): ?>
                    <option value="<?= e($y) ?>"<?= $y === $year ? ' selected' : '' ?>><?= e($y) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="field"><label>Sort by</label>
            <select name="sort" onchange="this.form.submit()">
                <option value="name"<?= $sort === 'name' ? ' selected' : '' ?>>Name</option>
                <option value="number"<?= $sort === 'number' ? ' selected' : '' ?>>Reg number</option>
            </select></div>
        <div class="field" style="flex:1; min-width:180px"><label>Search</label>
            <input type="text" id="registerQuickFilter" placeholder="Filter table by name or reg #…"></div>
        <button class="btn" type="submit">Load roster</button>
    </form>
</div>

<div class="card">
    <div class="card-header-flex">
        <div>
            <h2>Register — <?= e($date) ?><?= $timeFrom !== '' ? ', ' . e(substr($timeFrom, 0, 5)) . '–' . e(substr($timeTo, 0, 5)) : '' ?>
                (academic year <?= e($year) ?>)</h2>
            <p class="muted"><?= $subjectName !== '' ? e($subjectName) : 'General / Daily Attendance' ?></p>
        </div>
        <div class="att-summary-pills" id="registerAttSummary">
            <span class="att-pill att-pill-total">
                <span>Total</span>: <strong id="reg-cnt-total"><?= count($roster) ?></strong>
            </span>
            <span class="att-pill att-pill-present">
                <span>Present</span>: <strong id="reg-cnt-present"><?= $sheetCounts['present'] ?></strong>
            </span>
            <span class="att-pill att-pill-absent">
                <span>Absent</span>: <strong id="reg-cnt-absent"><?= $sheetCounts['absent'] ?></strong>
            </span>
            <span class="att-pill att-pill-late">
                <span>Late</span>: <strong id="reg-cnt-late"><?= $sheetCounts['late'] ?></strong>
            </span>
            <span class="att-pill att-pill-excused">
                <span>Excused</span>: <strong id="reg-cnt-excused"><?= $sheetCounts['excused'] ?></strong>
            </span>
        </div>
    </div>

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
        <input type="hidden" name="reg_page" value="<?= $regPage ?>">

        <div class="att-toolbar">
            <div class="att-toolbar-left">
                <button type="button" class="btn btn-sm btn-outline" id="mark-all-present">
                    <?= sms_icon('check-circle', 14, 'icon-success') ?> Mark all present
                </button>
                <button type="button" class="btn btn-sm btn-outline" id="mark-all-absent">
                    <?= sms_icon('x-circle', 14, 'icon-danger') ?> Mark all absent
                </button>
                <span class="muted att-kbd-hint">
                    <kbd>P</kbd> Present · <kbd>A</kbd> Absent · <kbd>L</kbd> Late · <kbd>E</kbd> Excused
                </span>
            </div>
            <div class="att-toolbar-right">
                <button class="btn" type="submit"><?= sms_icon('check-circle', 16) ?> Save register</button>
            </div>
        </div>

        <div class="table-wrap">
            <table class="att-table" id="register-sheet">
                <thead>
                    <tr>
                        <th class="center" style="width:38px">#</th>
                        <th style="width:94px">Reg #</th>
                        <th class="att-student-cell">Student Name</th>
                        <th style="width:88px">Class</th>
                        <th class="center att-col-head att-col-p">Present</th>
                        <th class="center att-col-head att-col-a">Absent</th>
                        <th class="center att-col-head att-col-l">Late</th>
                        <th class="center att-col-head att-col-e">Excused</th>
                        <th class="center" style="width:104px">Attendance rate</th>
                        <th style="width:165px">Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $i = $regOffset + 1; foreach ($rosterPage as $row):
                        $sid = (int) $row['id'];
                        $st  = $row['status'] ?? 'present';
                        $rt  = $attendanceRates[$sid] ?? ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0, 'total' => 0, 'rate' => null];
                        $rateVal = $rt['rate'];
                        $rateBadge = $rateVal === null ? 'badge-muted' : ($rateVal >= 90 ? 'badge-success' : ($rateVal >= 75 ? 'badge-info' : ($rateVal >= 60 ? 'badge-warning' : 'badge-danger')));
                    ?>
                    <tr class="att-row status-row-<?= e($st) ?>" data-student-id="<?= $sid ?>" data-search="<?= e(strtolower($row['reg_number'] . ' ' . $row['full_name'] . ' ' . ($row['class_name'] ?? ''))) ?>">
                        <td class="center muted"><?= $i++ ?></td>
                        <td><code class="reg-code"><?= e($row['reg_number']) ?></code></td>
                        <td class="att-student-cell"><div class="student-cell-name"><?= e($row['full_name']) ?></div></td>
                        <td>
                            <?php if (!empty($row['class_name'])): ?>
                                <span class="badge badge-info"><?= e($row['class_name']) ?></span>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                        <?php foreach ([
                            'present' => ['P', 'Present'],
                            'absent'  => ['A', 'Absent'],
                            'late'    => ['L', 'Late'],
                            'excused' => ['E', 'Excused'],
                        ] as $statusKey => [$letter, $statusLabel]): ?>
                        <td class="center att-choice-cell">
                            <label class="att-radio-pill att-pill-<?= $statusKey ?>" title="<?= e($statusLabel) ?>">
                                <input type="radio"
                                       name="marks[<?= $sid ?>][status]"
                                       value="<?= $statusKey ?>"
                                       <?= $st === $statusKey ? 'checked' : '' ?>>
                                <span class="att-radio-box">
                                    <span class="att-letter"><?= $letter ?></span>
                                    <span class="att-word"><?= e($statusLabel) ?></span>
                                </span>
                            </label>
                        </td>
                        <?php endforeach; ?>
                        <td class="center att-rate-cell">
                            <span class="badge <?= $rateBadge ?>"><?= $rateVal !== null ? e((string) $rateVal) . '%' : '—' ?></span>
                            <div class="att-mini-counts">
                                <span class="c-p"><?= (int) $rt['present'] ?>P</span> ·
                                <span class="c-a"><?= (int) $rt['absent'] ?>A</span> ·
                                <span class="c-l"><?= (int) $rt['late'] ?>L</span> ·
                                <span class="c-e"><?= (int) $rt['excused'] ?>E</span>
                            </div>
                        </td>
                        <td>
                            <input type="text"
                                   class="att-remark-input"
                                   name="marks[<?= $sid ?>][remarks]"
                                   value="<?= e($row['remarks'] ?? '') ?>"
                                   placeholder="Optional note / reason…">
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="att-footer-bar mt">
            <span class="muted"><?= count($roster) ?> student(s)<?= $regPages > 1 ? ' · page ' . $regPage . ' of ' . $regPages : '' ?></span>
            <button class="btn" type="submit"><?= sms_icon('check-circle', 16) ?> Save register</button>
        </div>
        <?php if ($regPages > 1): ?>
        <div style="display:flex; gap:8px; margin-top:8px">
            <?php if ($regPage > 1): ?>
                <a class="btn btn-outline btn-sm" href="<?= e($regPageUrl . ($regPage - 1)) ?>">← Prev</a>
            <?php endif; ?>
            <?php if ($regPage < $regPages): ?>
                <a class="btn btn-outline btn-sm" href="<?= e($regPageUrl . ($regPage + 1)) ?>">Next →</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </form>
    <script>
    (function () {
        var sheet = document.getElementById('register-sheet');
        var allBtn = document.getElementById('mark-all-present');
        var allAbsBtn = document.getElementById('mark-all-absent');
        var quickFilter = document.getElementById('registerQuickFilter');
        if (!sheet) { return; }
        var KEYMAP = { p: 'present', a: 'absent', l: 'late', e: 'excused' };
        var activeRow = null;

        function updateCounts() {
            var counts = { present: 0, absent: 0, late: 0, excused: 0, total: 0 };
            sheet.querySelectorAll('tbody tr.att-row').forEach(function (tr) {
                if (tr.style.display === 'none') { return; }
                counts.total++;
                var checked = tr.querySelector('input[type="radio"]:checked');
                var val = checked ? checked.value : 'present';
                if (counts.hasOwnProperty(val)) { counts[val]++; }
                tr.className = 'att-row status-row-' + val + (tr === activeRow ? ' mark-active' : '');
            });
            ['total', 'present', 'absent', 'late', 'excused'].forEach(function (k) {
                var el = document.getElementById('reg-cnt-' + k);
                if (el) { el.textContent = String(counts[k]); }
            });
        }

        function setActive(tr) {
            if (activeRow) { activeRow.classList.remove('mark-active'); }
            activeRow = tr;
            if (tr) { tr.classList.add('mark-active'); }
        }

        sheet.addEventListener('change', function (e) {
            if (e.target && e.target.type === 'radio') {
                updateCounts();
            }
        });

        sheet.addEventListener('click', function (e) {
            var tr = e.target.closest ? e.target.closest('tr.att-row') : null;
            if (tr) { setActive(tr); }
        });

        document.addEventListener('keydown', function (e) {
            if (!activeRow) { return; }
            var k = (e.key || '').toLowerCase();
            if (!KEYMAP[k]) { return; }
            if (e.target && /INPUT|TEXTAREA|SELECT/.test(e.target.nodeName) && e.target.type !== 'radio') { return; }
            var input = activeRow.querySelector('input[value="' + KEYMAP[k] + '"]');
            if (input) {
                input.checked = true;
                updateCounts();
            }
            e.preventDefault();
        });

        if (allBtn) {
            allBtn.addEventListener('click', function () {
                sheet.querySelectorAll('tbody tr.att-row').forEach(function (tr) {
                    if (tr.style.display === 'none') { return; }
                    var inp = tr.querySelector('input[value="present"]');
                    if (inp) { inp.checked = true; }
                });
                updateCounts();
            });
        }

        if (allAbsBtn) {
            allAbsBtn.addEventListener('click', function () {
                sheet.querySelectorAll('tbody tr.att-row').forEach(function (tr) {
                    if (tr.style.display === 'none') { return; }
                    var inp = tr.querySelector('input[value="absent"]');
                    if (inp) { inp.checked = true; }
                });
                updateCounts();
            });
        }

        if (quickFilter) {
            quickFilter.addEventListener('input', function () {
                var q = this.value.trim().toLowerCase();
                sheet.querySelectorAll('tbody tr.att-row').forEach(function (tr) {
                    var hay = tr.getAttribute('data-search') || '';
                    tr.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
                });
                updateCounts();
            });
        }
    })();
    </script>
    <?php endif; ?>
</div>

<?php $monthGrid = $attModel->monthGrid($month, $classId, $subjectId > 0 ? $subjectId : null); ?>
<?php
// Paginate the monthly grid rows for rendering (50 students per page).
$gridPerPage = 50;
$gridPage = max(1, (int) ($_GET['grid_page'] ?? 1));
$gridPages = max(1, (int) ceil(count($monthGrid['rows']) / $gridPerPage));
if ($gridPage > $gridPages) {
    $gridPage = $gridPages;
}
$gridRows = array_slice($monthGrid['rows'], ($gridPage - 1) * $gridPerPage, $gridPerPage);
$gridPageUrl = 'attendance.php?month=' . urlencode($month) . '&subject_id=' . $subjectId
    . '&class_id=' . (int) $classId . '&date=' . urlencode($date) . '&year=' . urlencode($year)
    . '&grid_page=';
?>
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
        <?php foreach ($gridRows as $row): ?>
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
    <?php if ($gridPages > 1): ?>
    <p class="muted" style="margin:8px 0 0"><?= count($monthGrid['rows']) ?> student(s) · page <?= $gridPage ?> of <?= $gridPages ?></p>
    <div style="display:flex; gap:8px; margin-top:8px">
        <?php if ($gridPage > 1): ?>
            <a class="btn btn-outline btn-sm" href="<?= e($gridPageUrl . ($gridPage - 1)) ?>">← Prev</a>
        <?php endif; ?>
        <?php if ($gridPage < $gridPages): ?>
            <a class="btn btn-outline btn-sm" href="<?= e($gridPageUrl . ($gridPage + 1)) ?>">Next →</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>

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
