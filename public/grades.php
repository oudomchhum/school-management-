<?php
/**
 * grades.php — three views by role:
 *   student → my grades with letters and per-term averages
 *   teacher → mark sheet for MY subjects, enrolled students only
 *   admin/registrar → any subject
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('grades');

$role        = auth()->role();
$controller  = new App\Controllers\GradeController(db());
$subjectCtrl = new App\Controllers\SubjectController(db());
$studentCtrl = new App\Controllers\StudentController(db());

// ---------------- STUDENT / PARENT: personal grades ----------------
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
    $student   = $studentId ? $studentCtrl->show($studentId) : null;
    $grades    = $studentId ? $controller->forStudent($studentId) : [];

    // Collate per term → subject with full Quiz / Assignment / Exam breakdown.
    $byTerm = [];
    foreach ($grades as $g) {
        $t = $g['term'];
        $sid = (int) $g['subject_id'];
        $byTerm[$t][$sid] ??= [
            'code'    => $g['subject_code'],
            'name'    => $g['subject_name'],
            'credits' => max(1, (int) ($g['credits'] ?? 1)),
            'rows'    => [],
        ];
        $byTerm[$t][$sid]['rows'][] = $g;
    }

    require __DIR__ . '/partials/layout.php';
    layout_start($role === 'parent' ? "Child's Grades" : 'My Grades', 'grades');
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
    <?php elseif (!$byTerm): ?>
        <p class="empty">No grades recorded for you yet.</p>
    <?php else: foreach ($byTerm as $term => $subjects): ?>
        <div class="card">
            <h2><?= e($term) ?></h2>
            <div class="table-wrap"><table>
                <tr>
                    <th>Code</th>
                    <th>Subject</th>
                    <th>Quizzes (All)</th>
                    <th>Assignments / Projects</th>
                    <th>Exams</th>
                    <th>Total Score</th>
                    <th>Percentage</th>
                    <th>Letter</th>
                </tr>
                <?php foreach ($subjects as $s):
                    $sum = App\Services\GradeService::summarizeStudentGrades($s['rows']);
                    $qCat = $sum['categories']['quiz'];
                    $aCat = $sum['categories']['coursework'];
                    $eCat = $sum['categories']['exam'];
                    $pct = $sum['percentage'];
                    $letter = $sum['letter'];
                    $fmtScore = static fn(float $v): string => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') ?: '0';
                ?>
                <tr>
                    <td><code><?= e($s['code']) ?></code></td>
                    <td><strong><?= e($s['name']) ?></strong></td>
                    <td>
                        <?php if ($qCat['count'] > 0): ?>
                            <div><strong><?= e($fmtScore($qCat['score_sum']) . ' / ' . $fmtScore($qCat['max_sum'])) ?></strong> (<?= e((string) $qCat['percentage']) ?>%)</div>
                            <div class="muted" style="font-size:11.5px">
                                <?= e(implode(' · ', array_map(static fn($it) => $it['name'] . ': ' . $fmtScore($it['score']) . '/' . $fmtScore($it['max_score']), $qCat['items']))) ?>
                            </div>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($aCat['count'] > 0): ?>
                            <div><strong><?= e($fmtScore($aCat['score_sum']) . ' / ' . $fmtScore($aCat['max_sum'])) ?></strong> (<?= e((string) $aCat['percentage']) ?>%)</div>
                            <div class="muted" style="font-size:11.5px">
                                <?= e(implode(' · ', array_map(static fn($it) => $it['name'] . ': ' . $fmtScore($it['score']) . '/' . $fmtScore($it['max_score']), $aCat['items']))) ?>
                            </div>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($eCat['count'] > 0): ?>
                            <div><strong><?= e($fmtScore($eCat['score_sum']) . ' / ' . $fmtScore($eCat['max_sum'])) ?></strong> (<?= e((string) $eCat['percentage']) ?>%)</div>
                            <div class="muted" style="font-size:11.5px">
                                <?= e(implode(' · ', array_map(static fn($it) => $it['name'] . ': ' . $fmtScore($it['score']) . '/' . $fmtScore($it['max_score']), $eCat['items']))) ?>
                            </div>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td><strong><?= $sum['max_sum'] > 0 ? e($fmtScore($sum['score_sum']) . ' / ' . $fmtScore($sum['max_sum'])) : '—' ?></strong></td>
                    <td><strong><?= $pct !== null ? e((string) $pct) . '%' : '—' ?></strong></td>
                    <td><span class="badge badge-<?= e($letter) ?>"><?= e($letter) ?></span></td>
                </tr>
                <?php endforeach; ?>
            </table></div>
        </div>
    <?php endforeach; endif; ?>
    <?php layout_end();
    exit;
}

// ---------------- TEACHER / ADMIN: mark sheet ----------------
$teacherId = auth()->teacherId();
$subjects = $teacherId !== null
    ? (new App\Models\Subject(db()))->allForTeacher($teacherId)
    : $subjectCtrl->index();

$defaultYear = (new App\Models\AcademicYear(db()))->currentName();
$defaultTerm = $defaultYear . ' - Term 1';

$subjectId = (int) ($_GET['subject_id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $subjectId === 0 && !empty($subjects)) {
    $subjectId = (int) $subjects[0]['id'];
}
$term             = trim($_GET['term'] ?? $defaultTerm);
$year             = trim($_GET['year'] ?? explode(' - ', $term, 2)[0]) ?: $defaultYear;
$activeAssessment = trim($_GET['assessment'] ?? '');
$userId           = auth()->userId();

// A teacher may only open their own subjects.
if ($teacherId !== null && $subjectId > 0 && !in_array($subjectId, array_map(fn($s) => (int) $s['id'], $subjects), true)) {
    http_response_code(403);
    exit('Forbidden: that subject is not assigned to you.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // POST-side re-check: the hidden form fields are client-controlled,
    // so verify ownership here too — a teacher may only write grades
    // for subjects assigned to them.
    if ($teacherId !== null) {
        $ownSubjectIds = array_map(static fn($s) => (int) $s['id'], $subjects);
        if ($action === 'store' || $action === 'save_sheet') {
            $postedSubjectId = (int) ($_POST['subject_id'] ?? 0);
            if (!in_array($postedSubjectId, $ownSubjectIds, true)) {
                http_response_code(403);
                exit('Forbidden: that subject is not assigned to you.');
            }
        } elseif (($action === 'update' || $action === 'delete') && !empty($_POST['id'])) {
            $grade = (new App\Models\Grade(db()))->find((int) $_POST['id']);
            if (!$grade || !in_array((int) $grade['subject_id'], $ownSubjectIds, true)) {
                http_response_code(403);
                exit('Forbidden: that grade belongs to a subject not assigned to you.');
            }
        }
    }

    $redirectAssessment = '';
    try {
        if ($action === 'save_sheet') {
            $postedSubjectId = (int) ($_POST['subject_id'] ?? 0);
            $postedTerm      = trim($_POST['term'] ?? $defaultTerm);
            $postedYear      = trim(explode(' - ', $postedTerm, 2)[0]) ?: $defaultYear;
            $pickedAssess    = trim($_POST['sheet_assessment'] ?? '');
            $newAssess       = trim($_POST['new_assessment'] ?? '');
            $assessLabel     = ($pickedAssess === '__new__' || $pickedAssess === '') ? $newAssess : $pickedAssess;
            if ($newAssess !== '' && $pickedAssess === '__new__') {
                $assessLabel = $newAssess;
            }
            $assessType      = trim($_POST['assessment_type'] ?? 'exam');
            $maxScore        = (float) ($_POST['max_score'] ?? 100);
            $scoresInput     = is_array($_POST['scores'] ?? null) ? $_POST['scores'] : [];
            $remarksInput    = is_array($_POST['remarks'] ?? null) ? $_POST['remarks'] : [];

            $enrolledRoster = (new App\Models\Student(db()))->bySubject($postedSubjectId, $postedYear);
            $enrolledIds = array_flip(array_map(static fn($s) => (int) $s['id'], $enrolledRoster));

            $rows = [];
            foreach ($scoresInput as $sid => $val) {
                $sid = (int) $sid;
                if (!isset($enrolledIds[$sid])) {
                    continue;
                }
                $rows[$sid] = [
                    'score'   => $val,
                    'remarks' => $remarksInput[$sid] ?? null,
                ];
            }

            $res = $controller->saveSheet(
                $postedSubjectId,
                $postedTerm,
                $assessLabel,
                $assessType,
                $maxScore,
                $rows,
                $userId
            );
            $redirectAssessment = $assessLabel;
            flash("Scores saved ({$res['total']} student" . ($res['total'] === 1 ? '' : 's') . " updated/recorded).");
        } elseif ($action === 'store') {
            // Resolve the assessment: pick from the catalogue, or create
            // a new definition when "new_assessment" is filled in.
            $assessmentId = (int) ($_POST['assessment_id'] ?? 0);
            $newName = trim($_POST['new_assessment'] ?? '');
            $label = '';
            if ($newName !== '') {
                $assessmentId = 0;
                $label = $newName;
                $type = trim($_POST['assessment_type'] ?? 'exam');
            } elseif ($assessmentId > 0) {
                $a = (new App\Models\Assessment(db()))->find($assessmentId);
                if (!$a || (int) $a['subject_id'] !== (int) ($_POST['subject_id'] ?? 0) || $a['term'] !== trim($_POST['term'] ?? '')) {
                    throw new \InvalidArgumentException('That assessment does not belong to this subject & term.');
                }
                $label = $a['name'];
                $_POST['max_score'] = $_POST['max_score'] ?: $a['max_score'];
            } else {
                throw new \InvalidArgumentException('Choose an assessment or define a new one.');
            }

            $controller->store([
                'student_id'      => (int) ($_POST['student_id'] ?? 0),
                'subject_id'      => (int) ($_POST['subject_id'] ?? 0),
                'term'            => trim($_POST['term'] ?? ''),
                'assessment'      => $label,
                'assessment_type' => $type ?? null,
                'assessment_id'   => $assessmentId ?: null,
                'score'           => (float) ($_POST['score'] ?? 0),
                'max_score'       => (float) ($_POST['max_score'] ?? 100),
                'remarks'         => trim($_POST['remarks'] ?? '') ?: null,
            ], $userId);
            $redirectAssessment = $label;
            flash('Grade recorded.');
        } elseif ($action === 'update' && !empty($_POST['id'])) {
            $controller->update((int) $_POST['id'], [
                'score'     => (float) ($_POST['score'] ?? 0),
                'max_score' => (float) ($_POST['max_score'] ?? 100),
                'remarks'   => trim($_POST['remarks'] ?? '') ?: null,
            ]);
            flash('Grade updated.');
        } elseif ($action === 'delete' && !empty($_POST['id'])) {
            $controller->destroy((int) $_POST['id']);
            flash('Grade deleted.', 'warning');
        }
    } catch (\InvalidArgumentException $e) {
        flash($e->getMessage(), 'error');
    } catch (\PDOException $e) {
        flash('Database error: ' . $e->getMessage(), 'error');
    }
    $redirUrl = 'grades.php?subject_id=' . (int) ($_POST['subject_id'] ?? $subjectId)
              . '&term=' . urlencode($_POST['term'] ?? $term)
              . '&grade_page=' . max(1, (int) ($_POST['grade_page'] ?? 1));
    if ($redirectAssessment !== '') {
        $redirUrl .= '&assessment=' . urlencode($redirectAssessment);
    }
    redirect($redirUrl);
}

$grades = ($subjectId > 0) ? $controller->forSubject($subjectId, $term) : [];
// Only students enrolled in the selected subject may be graded.
$roster = ($subjectId > 0)
    ? (new App\Models\Student(db()))->bySubject($subjectId, $year)
    : $studentCtrl->index();
// DB-driven term suggestions ("2026/2027 - Term 1", …) — migration 019.
$termOptions = (new App\Models\Semester(db()))->termOptions();
$assessments = ($subjectId > 0) ? (new App\Models\Assessment(db()))->forSubject($subjectId, $term) : [];

// Build assessment choices & lookup map of existing grades: [strtolower(assessment)][student_id] => grade row
$assessmentCatalog = [];
foreach ($assessments as $a) {
    $aName = trim((string) $a['name']);
    $key = strtolower($aName);
    if ($key !== '') {
        $assessmentCatalog[$key] = [
            'key'       => $key,
            'name'      => $aName,
            'type'      => App\Models\Assessment::inferType($aName, $a['type'] ?? null),
            'max_score' => (float) ($a['max_score'] ?? 100),
        ];
    }
}
$gradesByAssessment = [];
foreach ($grades as $g) {
    $aName = trim((string) ($g['assessment'] ?? 'exam'));
    $key   = strtolower($aName);
    $inferredType = App\Models\Assessment::inferType($aName, $g['assessment_type'] ?? null);
    if ($key !== '') {
        if (!isset($assessmentCatalog[$key])) {
            $assessmentCatalog[$key] = [
                'key'       => $key,
                'name'      => $aName,
                'type'      => $inferredType,
                'max_score' => (float) ($g['max_score'] ?? 100),
            ];
        } else {
            // Keep max_score synced with the latest grade rows if modified
            $assessmentCatalog[$key]['max_score'] = (float) ($g['max_score'] ?? $assessmentCatalog[$key]['max_score']);
            $assessmentCatalog[$key]['type']      = $inferredType;
        }
    }
    $gradesByAssessment[$key][(int) $g['student_id']] = [
        'id'        => (int) $g['id'],
        'score'     => (float) $g['score'],
        'max_score' => (float) $g['max_score'],
        'remarks'   => (string) ($g['remarks'] ?? ''),
    ];
}
foreach ([
    'quiz 1'       => ['key' => 'quiz 1',       'name' => 'Quiz 1',       'type' => 'quiz',       'max_score' => 100.0],
    'quiz 2'       => ['key' => 'quiz 2',       'name' => 'Quiz 2',       'type' => 'quiz',       'max_score' => 100.0],
    'quiz 3'       => ['key' => 'quiz 3',       'name' => 'Quiz 3',       'type' => 'quiz',       'max_score' => 100.0],
    'quiz 4'       => ['key' => 'quiz 4',       'name' => 'Quiz 4',       'type' => 'quiz',       'max_score' => 100.0],
    'quiz 5'       => ['key' => 'quiz 5',       'name' => 'Quiz 5',       'type' => 'quiz',       'max_score' => 100.0],
    'assignment 1' => ['key' => 'assignment 1', 'name' => 'Assignment 1', 'type' => 'assignment', 'max_score' => 100.0],
    'assignment 2' => ['key' => 'assignment 2', 'name' => 'Assignment 2', 'type' => 'assignment', 'max_score' => 100.0],
    'midterm'      => ['key' => 'midterm',      'name' => 'Midterm',      'type' => 'exam',       'max_score' => 100.0],
    'final'        => ['key' => 'final',        'name' => 'Final',        'type' => 'exam',       'max_score' => 100.0],
] as $presetKey => $presetInfo) {
    if (!isset($assessmentCatalog[$presetKey])) {
        $assessmentCatalog[$presetKey] = $presetInfo;
    }
}

$assessmentCatalog = App\Services\GradeService::sortAssessmentCatalog($assessmentCatalog);
$nextQuizNum       = App\Services\GradeService::nextQuizNumber($assessmentCatalog, 5);
$calcMatrix        = ($subjectId > 0) ? App\Services\GradeService::buildSubjectCalculationMatrix($roster, $grades) : null;

// Paginate the score sheet + calculation matrix for rendering (50 students
// per page) — saving posts the visible page of scores, and the save handler
// validates every posted student against the subject's enrolled roster.
$gradePerPage = 50;
$gradePage = max(1, (int) ($_GET['grade_page'] ?? $_POST['grade_page'] ?? 1));
$gradePages = max(1, (int) ceil(count($roster) / $gradePerPage));
if ($gradePage > $gradePages) {
    $gradePage = $gradePages;
}
$gradeOffset = ($gradePage - 1) * $gradePerPage;
$rosterPage = array_slice($roster, $gradeOffset, $gradePerPage);

if ($activeAssessment === '') {
    $firstExisting = array_key_first($gradesByAssessment);
    $activeAssessment = $firstExisting !== null && isset($assessmentCatalog[$firstExisting])
        ? $assessmentCatalog[$firstExisting]['name']
        : 'Quiz 1';
}
$activeKey = strtolower($activeAssessment);
$activeMeta = $assessmentCatalog[$activeKey] ?? [
    'key'       => $activeKey,
    'name'      => $activeAssessment,
    'type'      => App\Models\Assessment::inferType($activeAssessment),
    'max_score' => 100.0,
];
$activeGrades = $gradesByAssessment[$activeKey] ?? [];

$currentSubject = null;
foreach ($subjects as $sub) {
    if ((int) $sub['id'] === $subjectId) {
        $currentSubject = $sub;
        break;
    }
}

require __DIR__ . '/partials/layout.php';
layout_start('Grades', 'grades');
?>

<div class="card">
    <h2><?= $teacherId !== null ? 'Open a mark sheet — my subjects' : 'Open a mark sheet' ?></h2>
    <?php if (!$subjects): ?>
        <p class="empty">No subjects are assigned to you yet.</p>
    <?php else: ?>
    <form class="filters" method="get" style="margin-bottom:0">
        <div class="field" style="min-width: 260px"><label>Subject</label>
            <select name="subject_id" onchange="this.form.submit()">
                <option value="0">— choose —</option>
                <?php foreach ($subjects as $sub): ?>
                    <option value="<?= (int) $sub['id'] ?>"<?= (int) $sub['id'] === $subjectId ? ' selected' : '' ?>>
                        <?= e($sub['code'] . ' — ' . $sub['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select></div>
        <div class="field" style="min-width: 240px"><label>Term</label>
            <input type="text" name="term" list="termOptions" value="<?= e($term) ?>" placeholder="<?= e($defaultTerm) ?>">
            <?php if ($termOptions): ?>
            <datalist id="termOptions">
                <?php foreach ($termOptions as $t): ?>
                    <option value="<?= e($t) ?>">
                <?php endforeach; ?>
            </datalist>
            <?php endif; ?></div>
        <button class="btn" type="submit">Load</button>
    </form>
    <?php endif; ?>
</div>

<?php if ($subjectId > 0): ?>
<div class="card">
    <div class="card-header-flex">
        <div>
            <h2 style="margin-bottom:2px">
                <span>Teacher Score Input Table</span>
                <?php if ($currentSubject): ?>
                    — <span><?= e($currentSubject['code'] . ': ' . $currentSubject['name']) ?></span>
                <?php endif; ?>
            </h2>
            <p class="muted" style="margin:0; font-size:12.5px">
                <span>Term:</span> <strong><?= e($term) ?></strong> &middot;
                <span>Enrolled students:</span> <strong><?= count($roster) ?></strong>
            </p>
        </div>
        <div class="att-stats-bar">
            <span class="att-stat-pill att-stat-p"><span>Entered</span>: <strong id="scoreEnteredCount"><?= count($activeGrades) ?></strong> / <?= count($roster) ?></span>
            <span class="att-stat-pill att-stat-e"><span>Class Avg</span>: <strong id="scoreAvgDisplay">—</strong></span>
        </div>
    </div>

    <?php if (!$roster): ?>
        <p class="empty">No students enrolled in this subject for <?= e($year) ?> — grades can only be entered for enrolled students.</p>
    <?php else: ?>
    <form method="post" id="scoreSheetForm">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_sheet">
        <input type="hidden" name="subject_id" value="<?= $subjectId ?>">
        <input type="hidden" name="term" value="<?= e($term) ?>">
        <input type="hidden" name="grade_page" value="<?= $gradePage ?>">

        <div class="filters att-filters-bar" style="margin-bottom: 14px">
            <div class="field" style="min-width: 220px">
                <label>Assessment *</label>
                <select name="sheet_assessment" id="sheetAssessmentSelect">
                    <?php foreach ($assessmentCatalog as $k => $meta):
                        $enteredForThis = isset($gradesByAssessment[$k]) ? count($gradesByAssessment[$k]) : 0;
                    ?>
                        <option value="<?= e($meta['name']) ?>"
                                data-type="<?= e($meta['type']) ?>"
                                data-max="<?= e((string) $meta['max_score']) ?>"
                                <?= $k === $activeKey ? 'selected' : '' ?>>
                            <?= e(ucfirst($meta['name'])) ?> (<?= e($meta['type']) ?>)<?= $enteredForThis > 0 ? ' — ' . $enteredForThis . ' graded' : '' ?>
                        </option>
                    <?php endforeach; ?>
                    <option value="__new__">+ Define new assessment...</option>
                </select>
            </div>
            <div class="field" style="align-self: flex-end">
                <button class="btn btn-outline" type="button" id="addNextQuizBtn" data-next-quiz="<?= (int) $nextQuizNum ?>" title="Add another quiz (Quiz <?= (int) $nextQuizNum ?>, <?= (int) ($nextQuizNum + 1) ?>, ...)">
                    + Add Quiz <?= (int) $nextQuizNum ?>
                </button>
            </div>
            <div class="field" id="newAssessmentField" style="min-width: 190px; display: none">
                <label>New assessment name *</label>
                <input type="text" name="new_assessment" id="sheetNewAssessment" placeholder="e.g. Quiz <?= (int) $nextQuizNum ?>">
            </div>
            <div class="field" style="min-width: 150px">
                <label>Type</label>
                <select name="assessment_type" id="sheetAssessmentType">
                    <?php foreach (['quiz', 'assignment', 'exam', 'project'] as $aType): ?>
                        <option value="<?= $aType ?>"<?= ($activeMeta['type'] ?? 'exam') === $aType ? ' selected' : '' ?>><?= ucfirst($aType) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field" style="width: 130px">
                <label>Out of (max) *</label>
                <input type="number" name="max_score" id="sheetMaxScore" step="0.01" min="1" value="<?= e(rtrim(rtrim((string) ($activeMeta['max_score'] ?? 100), '0'), '.') ?: '100') ?>" required>
            </div>
            <div class="field" style="margin-left: auto; align-self: flex-end">
                <button class="btn" type="submit">Save all scores</button>
            </div>
        </div>

        <div class="table-wrap">
            <table class="att-sheet-table" id="scoreInputTable">
                <thead>
                    <tr>
                        <th class="right" style="width:44px">#</th>
                        <th style="width:125px">Reg #</th>
                        <th>Student Name</th>
                        <th style="width:115px">Class</th>
                        <th style="width:135px">Score</th>
                        <th style="width:85px">Out of</th>
                        <th class="right" style="width:85px">Percentage</th>
                        <th style="width:80px; text-align:center">Letter</th>
                        <th style="width:220px">Remarks</th>
                        <th style="width:95px; text-align:center">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $rowNum = $gradeOffset + 1; foreach ($rosterPage as $st):
                        $sid = (int) $st['id'];
                        $saved = $activeGrades[$sid] ?? null;
                        $scoreVal = $saved !== null ? rtrim(rtrim(number_format((float) $saved['score'], 2, '.', ''), '0'), '.') : '';
                        $maxVal   = (float) ($saved['max_score'] ?? $activeMeta['max_score'] ?? 100);
                        $pctVal   = ($saved !== null && $maxVal > 0) ? round((float) $saved['score'] / $maxVal * 100, 1) : null;
                        $letterVal = App\Services\GradeService::letter($pctVal);
                    ?>
                    <tr data-student-id="<?= $sid ?>" class="<?= $saved !== null ? 'att-row-saved' : '' ?>">
                        <td class="right muted"><?= $rowNum++ ?></td>
                        <td><code><?= e($st['reg_number']) ?></code></td>
                        <td style="font-weight:600"><?= e($st['full_name']) ?></td>
                        <td><?= e($st['class_name'] ?? $st['course'] ?? '—') ?></td>
                        <td>
                            <input type="number"
                                   class="score-row-input"
                                   name="scores[<?= $sid ?>]"
                                   step="0.01"
                                   min="0"
                                   max="<?= e((string) $maxVal) ?>"
                                   value="<?= e($scoreVal) ?>"
                                   placeholder="0 – <?= e(rtrim(rtrim((string) $maxVal, '0'), '.') ?: '100') ?>"
                                   style="width:100%; font-weight:600; text-align:right; padding:6px 8px">
                        </td>
                        <td class="muted">/ <span class="row-max-label"><?= e(rtrim(rtrim((string) $maxVal, '0'), '.') ?: '100') ?></span></td>
                        <td class="right" style="font-weight:600">
                            <span class="row-pct"><?= $pctVal !== null ? e((string) $pctVal) . '%' : '—' ?></span>
                        </td>
                        <td style="text-align:center">
                            <span class="badge badge-<?= e($letterVal) ?> row-letter"><?= e($letterVal) ?></span>
                        </td>
                        <td>
                            <input type="text"
                                   class="remarks-row-input att-remarks-input"
                                   name="remarks[<?= $sid ?>]"
                                   value="<?= e($saved['remarks'] ?? '') ?>"
                                   placeholder="Optional note...">
                        </td>
                        <td style="text-align:center">
                            <?php if ($saved !== null): ?>
                                <span class="badge badge-active row-status-badge">Saved</span>
                            <?php else: ?>
                                <span class="muted row-status-badge" style="font-size:11.5px">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="att-footer-bar" style="margin-top:12px">
            <span class="muted" style="font-size:12px">
                Tip: Press <kbd>Enter</kbd> or <kbd>&darr;</kbd> inside a score box to jump to the next student. Leave blank to skip a student.
            </span>
            <button class="btn" type="submit">Save all scores</button>
        </div>
        <?php if ($gradePages > 1): ?>
        <p class="muted" style="margin:8px 0 0"><?= count($roster) ?> student(s) · page <?= $gradePage ?> of <?= $gradePages ?></p>
        <div style="display:flex; gap:8px; margin-top:8px">
            <?php $gradePageUrl = 'grades.php?subject_id=' . $subjectId . '&term=' . urlencode($term) . '&assessment=' . urlencode($activeAssessment) . '&grade_page='; ?>
            <?php if ($gradePage > 1): ?>
                <a class="btn btn-outline btn-sm" href="<?= e($gradePageUrl . ($gradePage - 1)) ?>">← Prev</a>
            <?php endif; ?>
            <?php if ($gradePage < $gradePages): ?>
                <a class="btn btn-outline btn-sm" href="<?= e($gradePageUrl . ($gradePage + 1)) ?>">Next →</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </form>
    <?php endif; ?>
</div>

<?php if ($calcMatrix && !empty($calcMatrix['rows'])):
    $matrixRows = array_slice($calcMatrix['rows'], $gradeOffset, $gradePerPage);
    $quizCols = $calcMatrix['quiz_columns'];
    $assCols  = $calcMatrix['assignment_columns'];
    $examCols = $calcMatrix['exam_columns'];
    $fmtNum   = static fn(float $v): string => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') ?: '0';
?>
<div class="card">
    <div class="card-header-flex">
        <div>
            <h2 style="margin-bottom:2px">Subject Grade Calculation — All Quizzes, Assignments &amp; Exams</h2>
            <p class="muted" style="margin:0; font-size:12.5px">
                Combines every recorded Quiz (Quiz 1, 2, 3, 4, 5, ...), Assignment/Project, and Exam into each student's overall subject percentage and letter grade.
            </p>
        </div>
        <div class="att-stats-bar">
            <span class="att-stat-pill att-stat-p">Quizzes: <strong><?= count($quizCols) ?></strong></span>
            <span class="att-stat-pill att-stat-l">Assignments: <strong><?= count($assCols) ?></strong></span>
            <span class="att-stat-pill att-stat-e">Exams: <strong><?= count($examCols) ?></strong></span>
        </div>
    </div>

    <?php if (empty($calcMatrix['assessments'])): ?>
        <p class="empty">No assessments have been recorded for this subject &amp; term yet. Enter scores above to see the full calculation.</p>
    <?php else: ?>
    <div class="table-wrap">
        <table class="att-sheet-table">
            <thead>
                <tr>
                    <th class="right" style="width:40px">#</th>
                    <th style="width:115px">Reg #</th>
                    <th>Student Name</th>
                    <?php foreach ($quizCols as $qc): ?>
                        <th class="right" title="Click to load <?= e($qc['name']) ?> in the score table">
                            <button type="button" class="btn btn-sm btn-outline js-load-assessment" data-assessment="<?= e($qc['name']) ?>" style="padding:2px 6px; font-size:11px">
                                <?= e(ucfirst($qc['name'])) ?> <span class="muted">(/<?= e($fmtNum($qc['max_score'])) ?>)</span>
                            </button>
                        </th>
                    <?php endforeach; ?>
                    <th class="right" style="background:rgba(37,99,235,0.06)">Quizzes Total</th>
                    <th class="right">Assignments</th>
                    <th class="right">Exams</th>
                    <th class="right" style="background:rgba(22,163,74,0.08)">Overall Score</th>
                    <th class="right" style="background:rgba(22,163,74,0.08)">Overall %</th>
                    <th style="text-align:center; width:75px; background:rgba(22,163,74,0.08)">Grade</th>
                </tr>
            </thead>
            <tbody>
                <?php $rIdx = $gradeOffset + 1; foreach ($matrixRows as $row):
                    $st   = $row['student'];
                    $sum  = $row['summary'];
                    $qCat = $sum['categories']['quiz'];
                    $aCat = $sum['categories']['coursework'];
                    $eCat = $sum['categories']['exam'];
                ?>
                <tr>
                    <td class="right muted"><?= $rIdx++ ?></td>
                    <td><code><?= e($st['reg_number']) ?></code></td>
                    <td style="font-weight:600"><?= e($st['full_name']) ?></td>
                    <?php foreach ($quizCols as $qc):
                        $qItem = $row['by_key'][$qc['key']] ?? null;
                    ?>
                        <td class="right">
                            <?php if ($qItem !== null): ?>
                                <strong><?= e($fmtNum($qItem['score'])) ?></strong><span class="muted">/<?= e($fmtNum($qItem['max_score'])) ?></span>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                    <td class="right" style="background:rgba(37,99,235,0.04)">
                        <?php if ($qCat['count'] > 0): ?>
                            <strong><?= e($fmtNum($qCat['score_sum']) . '/' . $fmtNum($qCat['max_sum'])) ?></strong>
                            <div class="muted" style="font-size:11px"><?= e((string) $qCat['percentage']) ?>% (<?= (int) $qCat['count'] ?>)</div>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="right">
                        <?php if ($aCat['count'] > 0): ?>
                            <strong><?= e($fmtNum($aCat['score_sum']) . '/' . $fmtNum($aCat['max_sum'])) ?></strong>
                            <div class="muted" style="font-size:11px"><?= e((string) $aCat['percentage']) ?>%</div>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="right">
                        <?php if ($eCat['count'] > 0): ?>
                            <strong><?= e($fmtNum($eCat['score_sum']) . '/' . $fmtNum($eCat['max_sum'])) ?></strong>
                            <div class="muted" style="font-size:11px"><?= e((string) $eCat['percentage']) ?>%</div>
                        <?php else: ?>
                            <span class="muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="right" style="font-weight:700; background:rgba(22,163,74,0.05)">
                        <?= $sum['max_sum'] > 0 ? e($fmtNum($sum['score_sum']) . ' / ' . $fmtNum($sum['max_sum'])) : '—' ?>
                    </td>
                    <td class="right" style="font-weight:700; background:rgba(22,163,74,0.05)">
                        <?= $sum['percentage'] !== null ? e((string) $sum['percentage']) . '%' : '—' ?>
                    </td>
                    <td style="text-align:center; background:rgba(22,163,74,0.05)">
                        <span class="badge badge-<?= e($sum['letter']) ?>"><?= e($sum['letter']) ?></span>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($gradePages > 1): ?>
    <p class="muted" style="margin:8px 0 0"><?= count($calcMatrix['rows']) ?> student(s) · page <?= $gradePage ?> of <?= $gradePages ?></p>
    <div style="display:flex; gap:8px; margin-top:8px">
        <?php $gradePageUrl = 'grades.php?subject_id=' . $subjectId . '&term=' . urlencode($term) . '&assessment=' . urlencode($activeAssessment) . '&grade_page='; ?>
        <?php if ($gradePage > 1): ?>
            <a class="btn btn-outline btn-sm" href="<?= e($gradePageUrl . ($gradePage - 1)) ?>">← Prev</a>
        <?php endif; ?>
        <?php if ($gradePage < $gradePages): ?>
            <a class="btn btn-outline btn-sm" href="<?= e($gradePageUrl . ($gradePage + 1)) ?>">Next →</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card">
    <details>
        <summary style="cursor:pointer; font-weight:600; font-size:14px; color:var(--text)">
            <span>Record a grade</span> — <span><?= e($term) ?></span>
        </summary>
        <div style="margin-top:14px">
            <?php if (!$roster): ?>
                <p class="empty">No students enrolled in this subject for <?= e($year) ?> — grades can only be entered for enrolled students.</p>
            <?php else: ?>
            <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="store">
                <input type="hidden" name="subject_id" value="<?= $subjectId ?>">
                <input type="hidden" name="term" value="<?= e($term) ?>">
                <div class="form-grid">
                    <div class="field"><label>Student *</label>
                        <select name="student_id" required>
                            <option value="">— choose —</option>
                            <?php foreach ($roster as $s): ?>
                                <option value="<?= (int) $s['id'] ?>"><?= e($s['reg_number'] . ' — ' . $s['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select></div>
                    <div class="field"><label>Assessment *</label>
                        <select name="assessment_id" id="assessmentPick">
                            <option value="0">— define new —</option>
                            <?php foreach ($assessments as $a): ?>
                                <option value="<?= (int) $a['id'] ?>" data-max="<?= e((string) $a['max_score']) ?>">
                                    <?= e($a['name']) ?> (<?= e($a['type']) ?>, max <?= e(rtrim(rtrim((string) $a['max_score'], '0'), '.')) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select></div>
                    <div class="field"><label>New assessment name</label>
                        <input type="text" name="new_assessment" id="singleNewAssessment" placeholder="e.g. Quiz 2"></div>
                    <div class="field"><label>New assessment type</label>
                        <select name="assessment_type" id="singleAssessmentType">
                            <?php foreach (['quiz', 'assignment', 'exam', 'project'] as $a): ?>
                                <option value="<?= $a ?>"><?= ucfirst($a) ?></option>
                            <?php endforeach; ?>
                        </select></div>
                    <div class="field"><label>Score *</label>
                        <input type="number" name="score" step="0.01" min="0" required></div>
                    <div class="field"><label>Out of (max) *</label>
                        <input type="number" name="max_score" step="0.01" min="1" value="100" required></div>
                    <div class="field"><label>Remarks</label>
                        <input type="text" name="remarks"></div>
                </div>
                <button class="btn" type="submit">Save grade</button>
            </form>
            <?php endif; ?>
        </div>
    </details>
</div>

<div class="card">
    <h2>Grades for this subject &amp; term (<?= count($grades) ?>)</h2>
    <?php if (!$grades): ?><p class="empty">No grades recorded yet for this selection.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>#</th><th>Student</th><th>Assessment</th><th>Type</th><th>Score</th><th>%</th><th>Letter</th><th>Remarks</th><th></th></tr>
        <?php $i = 1; foreach ($grades as $g):
            $pct = $g['max_score'] > 0 ? round((float) $g['score'] / (float) $g['max_score'] * 100, 1) : null;
            $letter = App\Services\GradeService::letter($pct);
            $gType = App\Models\Assessment::inferType((string) ($g['assessment'] ?? 'exam'), $g['assessment_type'] ?? null);
        ?>
        <tr>
            <td class="right"><?= $i++ ?></td>
            <td><span class="muted"><?= e($g['reg_number']) ?></span>&nbsp; <?= e($g['student_name']) ?></td>
            <td><?= e(ucfirst($g['assessment'])) ?></td>
            <td><span class="badge"><?= e($gType) ?></span></td>
            <td>
                <form class="inline" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" value="<?= (int) $g['id'] ?>">
                    <input type="hidden" name="subject_id" value="<?= $subjectId ?>">
                    <input type="hidden" name="term" value="<?= e($term) ?>">
                    <input type="number" name="score" step="0.01" min="0" style="width:80px" value="<?= e((string) $g['score']) ?>">
                    <span class="muted">/</span>
                    <input type="number" name="max_score" step="0.01" min="1" style="width:80px" value="<?= e((string) $g['max_score']) ?>">
                    <input type="text" name="remarks" style="width:140px" value="<?= e($g['remarks'] ?? '') ?>" placeholder="remarks">
                    <button class="btn btn-sm btn-outline" type="submit">Save</button>
                </form>
            </td>
            <td><?= $pct !== null ? e((string) $pct) . '%' : '—' ?></td>
            <td><span class="badge badge-<?= e($letter) ?>"><?= e($letter) ?></span></td>
            <td><?= e($g['remarks'] ?? '') ?></td>
            <td class="right">
                <form class="inline" method="post" onsubmit="return confirm('Delete this grade?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $g['id'] ?>">
                    <input type="hidden" name="subject_id" value="<?= $subjectId ?>">
                    <input type="hidden" name="term" value="<?= e($term) ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>
<?php endif; ?>

<script>
function inferAssessmentTypeJs(name) {
    const clean = String(name || '').trim().toLowerCase();
    if (!clean) return null;
    if (/\bquiz\b|^q\s*\d+\b/.test(clean)) return 'quiz';
    if (/\b(assign|assignment|homework|hw|task|coursework)\b/.test(clean)) return 'assignment';
    if (/\b(project|presentation|lab|practical)\b/.test(clean)) return 'project';
    if (/\b(exam|midterm|mid-term|final|test)\b/.test(clean)) return 'exam';
    return null;
}

// Picking a defined assessment in the single-grade form pre-fills max_score.
document.getElementById('assessmentPick')?.addEventListener('change', function () {
    const opt = this.selectedOptions[0];
    const form = this.closest('form');
    const max = form ? form.querySelector('input[name=max_score]') : null;
    if (opt && opt.dataset.max && max) { max.value = opt.dataset.max; }
});

document.getElementById('singleNewAssessment')?.addEventListener('input', function () {
    const t = inferAssessmentTypeJs(this.value);
    const typeSel = document.getElementById('singleAssessmentType');
    if (t && typeSel) typeSel.value = t;
});

(function () {
    const table = document.getElementById('scoreInputTable');
    if (!table) return;

    const gradesByAssessment = <?= json_encode($gradesByAssessment, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
    const selectEl     = document.getElementById('sheetAssessmentSelect');
    const addQuizBtn   = document.getElementById('addNextQuizBtn');
    const newFieldWrap = document.getElementById('newAssessmentField');
    const newInputEl   = document.getElementById('sheetNewAssessment');
    const typeEl       = document.getElementById('sheetAssessmentType');
    const maxEl        = document.getElementById('sheetMaxScore');
    const enteredEl    = document.getElementById('scoreEnteredCount');
    const avgEl        = document.getElementById('scoreAvgDisplay');

    function computeLetter(pct) {
        if (pct === null || isNaN(pct)) return '-';
        if (pct >= 90) return 'A';
        if (pct >= 80) return 'B';
        if (pct >= 70) return 'C';
        if (pct >= 60) return 'D';
        if (pct >= 50) return 'E';
        return 'F';
    }

    function recalcAll() {
        const maxVal = parseFloat(maxEl?.value || '100') || 100;
        const maxText = String(maxVal).replace(/\.00$/, '');
        let entered = 0;
        let pctSum = 0;

        table.querySelectorAll('tbody tr').forEach(function (tr) {
            const input = tr.querySelector('.score-row-input');
            const maxLbl = tr.querySelector('.row-max-label');
            const pctSpan = tr.querySelector('.row-pct');
            const letSpan = tr.querySelector('.row-letter');
            if (maxLbl) maxLbl.textContent = maxText;
            if (input) {
                input.max = String(maxVal);
                input.placeholder = '0 – ' + maxText;
            }

            const raw = input ? input.value.trim() : '';
            if (raw !== '' && !isNaN(parseFloat(raw))) {
                const score = parseFloat(raw);
                const pct = maxVal > 0 ? Math.round((score / maxVal) * 1000) / 10 : null;
                const letter = computeLetter(pct);
                if (pctSpan) pctSpan.textContent = pct !== null ? (pct + '%') : '—';
                if (letSpan) {
                    letSpan.textContent = letter;
                    letSpan.className = 'badge badge-' + letter + ' row-letter';
                }
                entered++;
                if (pct !== null) pctSum += pct;
            } else {
                if (pctSpan) pctSpan.textContent = '—';
                if (letSpan) {
                    letSpan.textContent = '-';
                    letSpan.className = 'badge badge-- row-letter';
                }
            }
        });

        if (enteredEl) enteredEl.textContent = String(entered);
        if (avgEl) {
            avgEl.textContent = entered > 0 ? (Math.round((pctSum / entered) * 10) / 10 + '%') : '—';
        }
    }

    function loadAssessmentIntoTable(assessmentKey) {
        const map = gradesByAssessment[assessmentKey] || {};
        table.querySelectorAll('tbody tr').forEach(function (tr) {
            const sid = tr.getAttribute('data-student-id');
            const rec = sid && map[sid] ? map[sid] : null;
            const scoreIn = tr.querySelector('.score-row-input');
            const remIn   = tr.querySelector('.remarks-row-input');
            const badge   = tr.querySelector('.row-status-badge');

            if (rec) {
                if (scoreIn) scoreIn.value = String(rec.score).replace(/\.00$/, '');
                if (remIn) remIn.value = rec.remarks || '';
                tr.classList.add('att-row-saved');
                if (badge) {
                    badge.className = 'badge badge-active row-status-badge';
                    badge.textContent = 'Saved';
                    if (badge.firstChild) badge.firstChild.__origText = 'Saved';
                }
            } else {
                if (scoreIn) scoreIn.value = '';
                if (remIn) remIn.value = '';
                tr.classList.remove('att-row-saved');
                if (badge) {
                    badge.className = 'muted row-status-badge';
                    badge.textContent = '—';
                    if (badge.firstChild) badge.firstChild.__origText = '—';
                }
            }
        });
        recalcAll();
        if (window.SMS_I18N && typeof window.SMS_I18N.refresh === 'function') {
            window.SMS_I18N.refresh();
        }
    }

    selectEl?.addEventListener('change', function () {
        const val = this.value;
        if (val === '__new__') {
            if (newFieldWrap) newFieldWrap.style.display = '';
            if (newInputEl) {
                newInputEl.required = true;
                newInputEl.focus();
            }
            loadAssessmentIntoTable('__none__');
        } else {
            if (newFieldWrap) newFieldWrap.style.display = 'none';
            if (newInputEl) {
                newInputEl.required = false;
                newInputEl.value = '';
            }
            const opt = this.selectedOptions[0];
            if (opt) {
                if (opt.dataset.type && typeEl) typeEl.value = opt.dataset.type;
                if (opt.dataset.max && maxEl) maxEl.value = opt.dataset.max.replace(/\.00$/, '');
            }
            loadAssessmentIntoTable(val.toLowerCase());
        }
    });

    newInputEl?.addEventListener('input', function () {
        const inferred = inferAssessmentTypeJs(this.value);
        if (inferred && typeEl) {
            typeEl.value = inferred;
        }
    });

    addQuizBtn?.addEventListener('click', function () {
        if (!selectEl) return;
        const nextNum = parseInt(this.getAttribute('data-next-quiz') || '6', 10) || 6;
        const quizName = 'Quiz ' + nextNum;
        const quizKey  = quizName.toLowerCase();

        let existingOpt = Array.from(selectEl.options).find(o => o.value.toLowerCase() === quizKey);
        if (!existingOpt) {
            existingOpt = document.createElement('option');
            existingOpt.value = quizName;
            existingOpt.dataset.type = 'quiz';
            existingOpt.dataset.max  = maxEl?.value || '100';
            existingOpt.textContent  = quizName + ' (quiz)';
            const newOpt = selectEl.querySelector('option[value="__new__"]');
            if (newOpt) {
                selectEl.insertBefore(existingOpt, newOpt);
            } else {
                selectEl.appendChild(existingOpt);
            }
        }
        selectEl.value = existingOpt.value;
        selectEl.dispatchEvent(new Event('change'));

        const afterNum = nextNum + 1;
        this.setAttribute('data-next-quiz', String(afterNum));
        this.textContent = '+ Add Quiz ' + afterNum;
        if (this.firstChild) this.firstChild.__origText = '+ Add Quiz ' + afterNum;
        if (newInputEl) {
            newInputEl.placeholder = 'e.g. Quiz ' + afterNum;
            newInputEl.__orig_placeholder = 'e.g. Quiz ' + afterNum;
        }
        if (window.SMS_I18N && typeof window.SMS_I18N.refresh === 'function') {
            window.SMS_I18N.refresh();
        }
        const firstScore = table.querySelector('.score-row-input');
        if (firstScore) firstScore.focus();
    });

    document.querySelectorAll('.js-load-assessment').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const targetName = (this.getAttribute('data-assessment') || '').trim();
            if (!targetName || !selectEl) return;
            const opt = Array.from(selectEl.options).find(o => o.value.toLowerCase() === targetName.toLowerCase());
            if (opt) {
                selectEl.value = opt.value;
                selectEl.dispatchEvent(new Event('change'));
                table.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    });

    maxEl?.addEventListener('input', recalcAll);

    const scoreInputs = Array.from(table.querySelectorAll('.score-row-input'));
    scoreInputs.forEach(function (inp, idx) {
        inp.addEventListener('input', recalcAll);
        inp.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter' || ev.key === 'ArrowDown') {
                ev.preventDefault();
                const next = scoreInputs[idx + 1];
                if (next) { next.focus(); next.select(); }
            } else if (ev.key === 'ArrowUp') {
                ev.preventDefault();
                const prev = scoreInputs[idx - 1];
                if (prev) { prev.focus(); prev.select(); }
            }
        });
    });

    recalcAll();
})();
</script>

<?php layout_end(); ?>
