<?php
/**
 * students.php — student management + Student List Attendance Table:
 *   - Attendance Table view (mark & track P / A / L / E directly on the student list table)
 *   - Student Directory view (CRUD + search + pagination + CSV import/export + login provisioning)
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('students');

$controller     = new App\Controllers\StudentController(db());
$attController  = new App\Controllers\AttendanceController(db());
$attModel       = new App\Models\Attendance(db());
$classes        = (new App\Controllers\ClassController(db()))->index();
$subjects       = (new App\Controllers\SubjectController(db()))->index();
$defaultYear    = (new App\Models\AcademicYear(db()))->currentName();
$perPage        = 15;

$query     = trim($_GET['q'] ?? $_POST['q'] ?? '');
$page      = max(1, (int) ($_GET['page'] ?? $_POST['page'] ?? 1));
$classId   = (int) ($_GET['class_id'] ?? $_POST['class_id'] ?? 0) ?: null;
$subjectId = (int) ($_GET['subject_id'] ?? $_POST['subject_id'] ?? 0);
$date      = trim($_GET['date'] ?? $_POST['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = date('Y-m-d');
}
$viewMode  = $_GET['view'] ?? $_POST['view'] ?? 'attendance';
if (!in_array($viewMode, ['attendance', 'directory', 'manage'], true)) {
    $viewMode = 'attendance';
}

// Template / export downloads
if (isset($_GET['template'])) {
    $controller->csvTemplate();
}
if (isset($_GET['export'])) {
    $controller->exportCsv($query);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_attendance') {
        $marks = [];
        foreach ($_POST['marks'] ?? [] as $studentId => $mark) {
            $marks[(int) $studentId] = [
                'status'  => $mark['status'] ?? 'present',
                'remarks' => trim($mark['remarks'] ?? ''),
            ];
        }
        $saved = $attController->saveSheet(
            $subjectId,
            $date,
            $marks,
            auth()->userId(),
            $defaultYear,
            $classId
        );
        flash("Attendance saved for {$saved} student(s).");
        redirect('students.php?view=attendance&q=' . urlencode($query)
            . '&class_id=' . (int) $classId
            . '&subject_id=' . $subjectId
            . '&att_page=' . max(1, (int) ($_POST['att_page'] ?? 1))
            . '&date=' . urlencode($date));
    }

    $data = [
        'reg_number'    => trim($_POST['reg_number'] ?? ''),
        'full_name'     => trim($_POST['full_name'] ?? ''),
        'email'         => trim($_POST['email'] ?? '') ?: null,
        'phone'         => trim($_POST['phone'] ?? '') ?: null,
        'course'        => trim($_POST['course'] ?? '') ?: null,
        'year_of_study' => trim($_POST['year_of_study'] ?? '') ?: null,
        'academic_year' => trim($_POST['academic_year'] ?? '') ?: null,
        'class_id'      => $_POST['class_id'] ?? '',
        'status'        => $_POST['status'] ?? 'active',
    ];
    try {
        if ($action === 'store' && $data['reg_number'] !== '' && $data['full_name'] !== '') {
            $controller->store($data);
            flash('Student added.');
        } elseif ($action === 'update' && !empty($_POST['id'])) {
            $controller->update((int) $_POST['id'], $data);
            flash('Student updated.');
        } elseif ($action === 'delete' && !empty($_POST['id'])) {
            $controller->destroy((int) $_POST['id']);
            flash('Student deleted.', 'warning');
        } elseif ($action === 'generate_account' && !empty($_POST['id'])) {
            $result = $controller->generateAccount((int) $_POST['id']);
            flash($result['created']
                ? "Login created — username '{$result['username']}', one-time password '{$result['password']}'. Ask the student to change it (My Profile)."
                : "Account already exists: '{$result['username']}'.");
        } elseif ($action === 'generate_accounts_all') {
            $result = $controller->generateAllAccounts();
            flash("Created {$result['created']} login(s); {$result['skipped']} already had one. Each account got a random one-time password.");
        } elseif ($action === 'import' && !empty($_FILES['csv']['tmp_name'])) {
            $import = $controller->importCsv(
                $_FILES['csv']['tmp_name'],
                $_FILES['csv']['name'] ?? 'import.csv'
            );
            flash(sprintf('Import finished: %d added, %d skipped (duplicates), %d failed%s',
                $import['imported'], $import['skipped'], $import['failed'],
                $import['errors'] ? ' — ' . implode(' ', array_slice($import['errors'], 0, 3)) : '.'),
                $import['failed'] > 0 ? 'warning' : 'success');
        } else {
            flash('Nothing to do — check the required fields.', 'error');
        }
    } catch (\RuntimeException $e) {
        flash($e->getMessage(), 'error');
    } catch (\PDOException $e) {
        flash($e->getCode() === '23000'
            ? 'A student with that registration number already exists.'
            : 'Database error: ' . $e->getMessage(), 'error');
    }
    redirect('students.php?view=' . urlencode($viewMode) . '&q=' . urlencode($query) . '&page=' . $page);
}

$result   = $controller->search($query, $page, $perPage);
$students = $result['rows'];
$total    = $result['total'];
$pages    = $result['pages'];

// Roster for the Attendance Table view
$attendanceRoster = $attController->sheet($subjectId, $date, $defaultYear, $classId, $query);

// Attendance summaries (P / A / L / E + rate %) for all students shown
$allVisibleIds = array_values(array_unique(array_merge(
    array_map(fn($s) => (int) $s['id'], $students),
    array_map(fn($s) => (int) $s['id'], $attendanceRoster)
)));
$attendanceRates = $attModel->ratesFor($allVisibleIds, $subjectId > 0 ? $subjectId : null);

// Fee position per student on this page (one batch query).
$feeSummaries = (new App\Models\FeeInvoice(db()))->summariesFor(
    array_map(fn($s) => (int) $s['id'], $students)
);

$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : null;
$edit = $editId ? $controller->show($editId) : null;
if ($edit) {
    $viewMode = 'manage';
}

// Count statuses in current attendance sheet
$sheetCounts = ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
foreach ($attendanceRoster as $r) {
    $st = $r['status'] ?? 'present';
    if (isset($sheetCounts[$st])) {
        $sheetCounts[$st]++;
    }
}

// Paginate the Attendance Table rows for rendering only — the counts above
// and the tab badge keep the full-sheet numbers; saving posts one page at a time.
$attPerPage = 50;
$attPage = max(1, (int) ($_GET['att_page'] ?? $_POST['att_page'] ?? 1));
$attPages = max(1, (int) ceil(count($attendanceRoster) / $attPerPage));
if ($attPage > $attPages) {
    $attPage = $attPages;
}
$attOffset = ($attPage - 1) * $attPerPage;
$attRosterPage = array_slice($attendanceRoster, $attOffset, $attPerPage);
$attPageUrl = 'students.php?view=attendance&q=' . urlencode($query)
    . '&class_id=' . (int) $classId . '&subject_id=' . $subjectId
    . '&date=' . urlencode($date) . '&att_page=';

require __DIR__ . '/partials/layout.php';
layout_start('Students', 'students');
?>

<div class="view-tabs-bar">
    <div class="view-tabs" role="tablist">
        <a class="view-tab <?= $viewMode === 'attendance' ? 'active' : '' ?>"
           href="students.php?view=attendance&amp;q=<?= urlencode($query) ?>&amp;class_id=<?= (int) $classId ?>&amp;subject_id=<?= $subjectId ?>&amp;date=<?= urlencode($date) ?>">
            <?= sms_icon('calendar-check', 18) ?>
            <span>Attendance Table</span>
            <span class="tab-count"><?= count($attendanceRoster) ?></span>
        </a>
        <a class="view-tab <?= $viewMode === 'directory' ? 'active' : '' ?>"
           href="students.php?view=directory&amp;q=<?= urlencode($query) ?>&amp;page=<?= (int) $page ?>">
            <?= sms_icon('graduation-cap', 18) ?>
            <span>Student Directory</span>
            <span class="tab-count"><?= (int) $total ?></span>
        </a>
        <a class="view-tab <?= $viewMode === 'manage' ? 'active' : '' ?>"
           href="students.php?view=manage&amp;q=<?= urlencode($query) ?>">
            <?= sms_icon('plus', 18) ?>
            <span><?= $edit ? 'Edit student #' . (int) $edit['id'] : 'Manage / Add Student' ?></span>
        </a>
    </div>
    <div class="view-tabs-actions">
        <a class="btn btn-outline btn-sm" href="students.php?export=1&amp;q=<?= urlencode($query) ?>">
            <?= sms_icon('file-text', 15) ?> Export CSV
        </a>
        <a class="btn btn-outline btn-sm" href="attendance.php">
            <?= sms_icon('calendar', 15) ?> Monthly overview
        </a>
    </div>
</div>

<?php if ($viewMode === 'attendance'): ?>
<!-- ==================== STUDENT LIST AS ATTENDANCE TABLE ==================== -->
<div class="card">
    <div class="card-header-flex">
        <div>
            <h2><?= sms_icon('table', 18, 'icon-info') ?> Student Attendance Table</h2>
            <p class="muted">Mark daily or subject attendance directly from the student list table.</p>
        </div>
        <div class="att-summary-pills" id="studentAttSummary">
            <span class="att-pill att-pill-total">
                <span>Total</span>: <strong id="cnt-total"><?= count($attendanceRoster) ?></strong>
            </span>
            <span class="att-pill att-pill-present">
                <span>Present</span>: <strong id="cnt-present"><?= $sheetCounts['present'] ?></strong>
            </span>
            <span class="att-pill att-pill-absent">
                <span>Absent</span>: <strong id="cnt-absent"><?= $sheetCounts['absent'] ?></strong>
            </span>
            <span class="att-pill att-pill-late">
                <span>Late</span>: <strong id="cnt-late"><?= $sheetCounts['late'] ?></strong>
            </span>
            <span class="att-pill att-pill-excused">
                <span>Excused</span>: <strong id="cnt-excused"><?= $sheetCounts['excused'] ?></strong>
            </span>
        </div>
    </div>

    <form class="filters att-filters-bar" method="get" action="students.php">
        <input type="hidden" name="view" value="attendance">
        <div class="field" style="min-width:200px; flex:1">
            <label>Search (name, reg number, course)</label>
            <input type="text" name="q" id="quickFilterInput" value="<?= e($query) ?>" placeholder="Filter table by name or reg #…">
        </div>
        <div class="field">
            <label>Class</label>
            <select name="class_id" onchange="this.form.submit()">
                <option value="0">All classes</option>
                <?= select_options($classes, 'id', 'name', (string) ($classId ?? '')) ?>
            </select>
        </div>
        <div class="field">
            <label>Subject</label>
            <select name="subject_id" onchange="this.form.submit()">
                <option value="0">All subjects (General / Daily)</option>
                <?php foreach ($subjects as $sub): ?>
                    <option value="<?= (int) $sub['id'] ?>"<?= (int) $sub['id'] === $subjectId ? ' selected' : '' ?>>
                        <?= e($sub['code'] . ' — ' . $sub['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label>Date</label>
            <input type="date" name="date" value="<?= e($date) ?>" onchange="this.form.submit()">
        </div>
        <button class="btn" type="submit"><?= sms_icon('search', 15) ?> Search</button>
        <a class="btn btn-outline" href="students.php?view=attendance">Clear</a>
    </form>

    <?php if (!$attendanceRoster): ?>
        <p class="empty">No students match.</p>
    <?php else: ?>
    <form method="post" action="students.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_attendance">
        <input type="hidden" name="view" value="attendance">
        <input type="hidden" name="q" value="<?= e($query) ?>">
        <input type="hidden" name="class_id" value="<?= (int) $classId ?>">
        <input type="hidden" name="subject_id" value="<?= $subjectId ?>">
        <input type="hidden" name="att_page" value="<?= $attPage ?>">
        <input type="hidden" name="date" value="<?= e($date) ?>">

        <div class="att-toolbar">
            <div class="att-toolbar-left">
                <button type="button" class="btn btn-sm btn-outline" id="btn-all-present">
                    <?= sms_icon('check-circle', 14, 'icon-success') ?> Mark all present
                </button>
                <button type="button" class="btn btn-sm btn-outline" id="btn-all-absent">
                    <?= sms_icon('x-circle', 14, 'icon-danger') ?> Mark all absent
                </button>
                <span class="muted att-kbd-hint">
                    <kbd>P</kbd> Present · <kbd>A</kbd> Absent · <kbd>L</kbd> Late · <kbd>E</kbd> Excused
                </span>
            </div>
            <div class="att-toolbar-right">
                <button class="btn" type="submit"><?= sms_icon('check-circle', 16) ?> Save attendance</button>
            </div>
        </div>

        <div class="table-wrap">
            <table class="att-table" id="student-attendance-table">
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
                        <th style="width:155px">Remarks</th>
                        <th class="right" style="width:68px">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $idx = $attOffset + 1; foreach ($attRosterPage as $row):
                        $sid = (int) $row['id'];
                        $st  = $row['status'] ?? 'present';
                        $rt  = $attendanceRates[$sid] ?? ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0, 'total' => 0, 'rate' => null];
                        $rateVal = $rt['rate'];
                        $rateBadge = $rateVal === null ? 'badge-muted' : ($rateVal >= 90 ? 'badge-success' : ($rateVal >= 75 ? 'badge-info' : ($rateVal >= 60 ? 'badge-warning' : 'badge-danger')));
                    ?>
                    <tr class="att-row status-row-<?= e($st) ?>" data-student-id="<?= $sid ?>" data-search="<?= e(strtolower($row['reg_number'] . ' ' . $row['full_name'] . ' ' . ($row['class_name'] ?? ''))) ?>">
                        <td class="center muted"><?= $idx++ ?></td>
                        <td><code class="reg-code"><?= e($row['reg_number']) ?></code></td>
                        <td class="att-student-cell">
                            <div class="student-cell-name"><?= e($row['full_name']) ?></div>
                            <?php if (!empty($row['course'])): ?>
                                <small class="att-student-sub"><?= e($row['course']) ?></small>
                            <?php endif; ?>
                        </td>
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
                        ] as $statusKey => [$shortCode, $statusLabel]): ?>
                        <td class="center att-choice-cell">
                            <label class="att-radio-pill att-pill-<?= $statusKey ?>" title="<?= e($statusLabel) ?>">
                                <input type="radio"
                                       name="marks[<?= $sid ?>][status]"
                                       value="<?= $statusKey ?>"
                                       <?= $st === $statusKey ? 'checked' : '' ?>>
                                <span class="att-radio-box">
                                    <span class="att-letter"><?= $shortCode ?></span>
                                    <span class="att-word"><?= e($statusLabel) ?></span>
                                </span>
                            </label>
                        </td>
                        <?php endforeach; ?>
                        <td class="center att-rate-cell">
                            <span class="badge <?= $rateBadge ?>"><?= $rateVal !== null ? e((string) $rateVal) . '%' : '—' ?></span>
                            <div class="att-mini-counts" title="Present / Absent / Late / Excused">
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
                        <td class="right att-actions-cell">
                            <a class="btn btn-sm btn-outline" href="students.php?edit=<?= $sid ?>&amp;q=<?= urlencode($query) ?>">Edit</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="att-footer-bar mt">
            <span class="muted"><?= count($attendanceRoster) ?> student(s)<?= $attPages > 1 ? ' · page ' . $attPage . ' of ' . $attPages : '' ?></span>
            <button class="btn" type="submit"><?= sms_icon('check-circle', 16) ?> Save attendance</button>
        </div>
        <?php if ($attPages > 1): ?>
        <div style="display:flex; gap:8px; margin-top:8px">
            <?php if ($attPage > 1): ?>
                <a class="btn btn-outline btn-sm" href="<?= e($attPageUrl . ($attPage - 1)) ?>">← Prev</a>
            <?php endif; ?>
            <?php if ($attPage < $attPages): ?>
                <a class="btn btn-outline btn-sm" href="<?= e($attPageUrl . ($attPage + 1)) ?>">Next →</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </form>
    <?php endif; ?>
</div>

<script>
(function () {
    var table = document.getElementById('student-attendance-table');
    if (!table) { return; }

    var KEYMAP = { p: 'present', a: 'absent', l: 'late', e: 'excused' };
    var activeRow = null;

    function updateSummaryCounts() {
        var counts = { present: 0, absent: 0, late: 0, excused: 0, total: 0 };
        var rows = table.querySelectorAll('tbody tr.att-row');
        rows.forEach(function (tr) {
            if (tr.style.display === 'none') { return; }
            counts.total++;
            var checked = tr.querySelector('input[type="radio"]:checked');
            var val = checked ? checked.value : 'present';
            if (counts.hasOwnProperty(val)) { counts[val]++; }
            tr.className = 'att-row status-row-' + val + (tr === activeRow ? ' mark-active' : '');
        });
        ['total', 'present', 'absent', 'late', 'excused'].forEach(function (k) {
            var el = document.getElementById('cnt-' + k);
            if (el) { el.textContent = String(counts[k]); }
        });
    }

    function setActive(tr) {
        if (activeRow) { activeRow.classList.remove('mark-active'); }
        activeRow = tr;
        if (tr) { tr.classList.add('mark-active'); }
    }

    table.addEventListener('change', function (e) {
        if (e.target && e.target.type === 'radio') {
            updateSummaryCounts();
        }
    });

    table.addEventListener('click', function (e) {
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
            updateSummaryCounts();
        }
        e.preventDefault();
    });

    var btnPresent = document.getElementById('btn-all-present');
    if (btnPresent) {
        btnPresent.addEventListener('click', function () {
            table.querySelectorAll('tbody tr.att-row').forEach(function (tr) {
                if (tr.style.display === 'none') { return; }
                var inp = tr.querySelector('input[value="present"]');
                if (inp) { inp.checked = true; }
            });
            updateSummaryCounts();
        });
    }

    var btnAbsent = document.getElementById('btn-all-absent');
    if (btnAbsent) {
        btnAbsent.addEventListener('click', function () {
            table.querySelectorAll('tbody tr.att-row').forEach(function (tr) {
                if (tr.style.display === 'none') { return; }
                var inp = tr.querySelector('input[value="absent"]');
                if (inp) { inp.checked = true; }
            });
            updateSummaryCounts();
        });
    }

    var quickInput = document.getElementById('quickFilterInput');
    if (quickInput) {
        quickInput.addEventListener('input', function () {
            var q = this.value.trim().toLowerCase();
            table.querySelectorAll('tbody tr.att-row').forEach(function (tr) {
                var hay = tr.getAttribute('data-search') || '';
                tr.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
            });
            updateSummaryCounts();
        });
    }
})();
</script>
<?php endif; ?>

<?php if ($viewMode === 'manage'): ?>
<!-- ==================== ADD / EDIT / IMPORT / LOGINS ==================== -->
<div class="card">
    <h2><?= $edit ? 'Edit student #' . (int) $edit['id'] : 'Add a student' ?></h2>
    <form method="post" action="students.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $edit ? 'update' : 'store' ?>">
        <input type="hidden" name="view" value="directory">
        <input type="hidden" name="q" value="<?= e($query) ?>">
        <input type="hidden" name="page" value="<?= (int) $page ?>">
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
        <div class="form-grid">
            <div class="field"><label>Reg number *</label>
                <input type="text" name="reg_number" required value="<?= e($edit['reg_number'] ?? '') ?>"></div>
            <div class="field"><label>Full name *</label>
                <input type="text" name="full_name" required value="<?= e($edit['full_name'] ?? '') ?>"></div>
            <div class="field"><label>Email</label>
                <input type="email" name="email" value="<?= e($edit['email'] ?? '') ?>"></div>
            <div class="field"><label>Phone</label>
                <input type="text" name="phone" value="<?= e($edit['phone'] ?? '') ?>"></div>
            <div class="field"><label>Course</label>
                <input type="text" name="course" value="<?= e($edit['course'] ?? '') ?>"></div>
            <div class="field"><label>Year of study</label>
                <input type="text" name="year_of_study" value="<?= e($edit['year_of_study'] ?? '') ?>" placeholder="e.g. Year 2"></div>
            <div class="field"><label>Academic year</label>
                <input type="text" name="academic_year" value="<?= e($edit['academic_year'] ?? date('Y') . '/' . (date('Y') + 1)) ?>"></div>
            <div class="field"><label>Class</label>
                <select name="class_id">
                    <option value="">— none —</option>
                    <?= select_options($classes, 'id', 'name', $edit['class_id'] ?? '') ?>
                </select></div>
            <div class="field"><label>Status</label>
                <select name="status">
                    <?php foreach (['active', 'inactive', 'graduated'] as $s): ?>
                        <option value="<?= $s ?>"<?= ($edit['status'] ?? 'active') === $s ? ' selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select></div>
        </div>
        <button class="btn" type="submit"><?= $edit ? 'Save changes' : 'Add student' ?></button>
        <a class="btn btn-outline" href="students.php?view=attendance&amp;q=<?= urlencode($query) ?>">Cancel</a>
    </form>
</div>

<div class="grid-2">
    <div class="card">
        <h2>Import from CSV</h2>
        <p class="muted">Upload a .csv with the header row
            <code>reg_number,full_name,email,phone,course,year_of_study,academic_year,class_code</code>.
            Existing registration numbers are skipped.</p>
        <form method="post" enctype="multipart/form-data" class="filters mt">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="import">
            <input type="hidden" name="view" value="directory">
            <div class="field" style="min-width:220px; flex:1"><label>CSV file</label>
                <input type="file" name="csv" accept=".csv" required></div>
            <button class="btn" type="submit">Import</button>
            <a class="btn btn-outline" href="students.php?template=1">Download template</a>
        </form>
    </div>

    <div class="card">
        <h2>Student logins</h2>
        <p class="muted">Creates a <code>student</code>-role account linked to each student —
            username = registration number, password = a random one-time value the office
            must hand to the student. Students must change it on first login (My Profile).</p>
        <form method="post" class="mt">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="generate_accounts_all">
            <input type="hidden" name="view" value="directory">
            <button class="btn" type="submit">Generate logins for all students without one</button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($viewMode === 'directory'): ?>
<!-- ==================== STUDENT DIRECTORY TABLE ==================== -->
<div class="card">
    <h2>Find students</h2>
    <form class="filters" method="get">
        <input type="hidden" name="view" value="directory">
        <div class="field" style="flex:1; min-width:260px"><label>Search (name, reg number, course)</label>
            <input type="text" name="q" value="<?= e($query) ?>" placeholder="Type and press Enter…"></div>
        <button class="btn" type="submit">Search</button>
        <a class="btn btn-outline" href="students.php?view=directory">Clear</a>
        <a class="btn btn-outline" href="students.php?export=1&amp;q=<?= urlencode($query) ?>">Export CSV</a>
    </form>
    <p class="muted"><?= (int) $total ?> student(s)<?= $pages > 1 ? ' · page ' . (int) $page . ' of ' . (int) $pages : '' ?></p>
    <?php if ($pages > 1): ?>
    <div style="display:flex; gap:8px; margin-top:8px">
        <?php if ($page > 1): ?>
            <a class="btn btn-outline btn-sm" href="students.php?view=directory&amp;q=<?= urlencode($query) ?>&amp;page=<?= $page - 1 ?>">← Prev</a>
        <?php endif; ?>
        <?php if ($page < $pages): ?>
            <a class="btn btn-outline btn-sm" href="students.php?view=directory&amp;q=<?= urlencode($query) ?>&amp;page=<?= $page + 1 ?>">Next →</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Students (<?= (int) $total ?>)</h2>
    <?php if (!$students): ?><p class="empty">No students match.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr>
            <th>Reg #</th>
            <th>Name</th>
            <th>Class</th>
            <th>Course</th>
            <th>Year</th>
            <th class="center">Attendance</th>
            <th>Fees</th>
            <th>Status</th>
            <th>Login</th>
            <th class="right">Actions</th>
        </tr>
        <?php foreach ($students as $s):
            $sid = (int) $s['id'];
            $fs = $feeSummaries[$sid] ?? null;
            $feeState = $fs !== null ? App\Models\FeeInvoice::overallStatusOf($fs) : 'none';
            $due = $fs !== null ? App\Models\FeeInvoice::dueInfo($fs['next_due']) : null;
            $rt = $attendanceRates[$sid] ?? ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0, 'total' => 0, 'rate' => null];
            $rateVal = $rt['rate'];
            $rateBadge = $rateVal === null ? 'badge-muted' : ($rateVal >= 90 ? 'badge-success' : ($rateVal >= 75 ? 'badge-info' : ($rateVal >= 60 ? 'badge-warning' : 'badge-danger')));
        ?>
        <tr>
            <td><code class="reg-code"><?= e($s['reg_number']) ?></code></td>
            <td><strong><?= e($s['full_name']) ?></strong></td>
            <td><?= e($s['class_name'] ?? '—') ?></td>
            <td><?= e($s['course'] ?? '—') ?></td>
            <td><?= e($s['year_of_study'] ?? '—') ?></td>
            <td class="center">
                <span class="badge <?= $rateBadge ?>"><?= $rateVal !== null ? e((string) $rateVal) . '%' : '—' ?></span>
                <div class="att-mini-counts">
                    <span class="c-p"><?= (int) $rt['present'] ?>P</span> ·
                    <span class="c-a"><?= (int) $rt['absent'] ?>A</span> ·
                    <span class="c-l"><?= (int) $rt['late'] ?>L</span> ·
                    <span class="c-e"><?= (int) $rt['excused'] ?>E</span>
                </div>
            </td>
            <td>
                <?php if ($feeState === 'none'): ?>
                    <span class="muted">no invoice</span>
                <?php else: ?>
                    <span class="badge badge-<?= ['paid' => 'success', 'partial' => 'warning', 'unpaid' => 'danger'][$feeState] ?>">
                        <?= ['paid' => 'Paid', 'partial' => 'Partial', 'unpaid' => 'Not paid'][$feeState] ?>
                    </span>
                    <?php if ($feeState !== 'paid'): ?>
                        <div class="muted" style="font-size:12.5px;margin-top:2px">
                            <?= e(money($fs['balance'])) ?> · due <?= e((string) $fs['next_due']) ?>
                            <?php if ($due): ?>
                                · <?= $due['overdue']
                                    ? '<span style="color:var(--danger);font-weight:700">' . e($due['label']) . '</span>'
                                    : e($due['label']) ?>
                            <?php endif; ?>
                        </div>
                        <a class="btn btn-sm btn-outline" href="fees.php?tab=view&amp;invoice_id=<?= (int) $fs['next_invoice_id'] ?>"><?= sms_icon('banknote', 15) ?> Collect</a>
                    <?php else: ?>
                        <div class="muted" style="font-size:12.5px;margin-top:2px">settled in full</div>
                    <?php endif; ?>
                <?php endif; ?>
            </td>
            <td><span class="badge badge-<?= e($s['status']) ?>"><?= e(ucfirst($s['status'])) ?></span></td>
            <td>
                <?php if (!empty($s['account_username'])): ?>
                    <span class="badge badge-info" data-no-i18n><?= e($s['account_username']) ?></span>
                    <?php if (auth()->role() === 'admin' && !empty($s['account_password'])): ?>
                        <div style="margin-top:3px"><small class="muted">pwd:</small> <code class="reg-code" data-no-i18n><?= e($s['account_password']) ?></code></div>
                    <?php endif; ?>
                <?php else: ?>
                    <span class="muted">none</span>
                <?php endif; ?>
            </td>
            <td class="right">
                <a class="btn btn-sm btn-outline" href="students.php?edit=<?= $sid ?>&amp;q=<?= urlencode($query) ?>&amp;page=<?= (int) $page ?>">Edit</a>
                <?php if (!$s['account_username']): ?>
                <form class="inline" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="generate_account">
                    <input type="hidden" name="view" value="directory">
                    <input type="hidden" name="id" value="<?= $sid ?>">
                    <button class="btn btn-sm btn-outline" type="submit">Create login</button>
                </form>
                <?php endif; ?>
                <form class="inline" method="post" onsubmit="return confirm('Delete this student?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="view" value="directory">
                    <input type="hidden" name="id" value="<?= $sid ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php layout_end(); ?>
