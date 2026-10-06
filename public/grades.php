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

    // Collate per term → subject for averages.
    $byTerm = [];
    foreach ($grades as $g) {
        $byTerm[$g['term']][$g['subject_id']] ??= [
            'code' => $g['subject_code'], 'name' => $g['subject_name'],
            'sum' => 0.0, 'max' => 0.0,
        ];
        $byTerm[$g['term']][$g['subject_id']]['sum'] += (float) $g['score'];
        $byTerm[$g['term']][$g['subject_id']]['max'] += (float) $g['max_score'];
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
                <tr><th>Code</th><th>Subject</th><th>Percentage</th><th>Letter</th></tr>
                <?php foreach ($subjects as $s):
                    $pct = $s['max'] > 0 ? round($s['sum'] / $s['max'] * 100, 1) : null;
                    $letter = App\Services\GradeService::letter($pct); ?>
                <tr>
                    <td><?= e($s['code']) ?></td>
                    <td><?= e($s['name']) ?></td>
                    <td><?= $pct !== null ? e((string) $pct) . '%' : '—' ?></td>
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

$defaultYear = date('Y') . '/' . (date('Y') + 1);
$defaultTerm = $defaultYear . ' - Term 1';

$subjectId = (int) ($_GET['subject_id'] ?? 0);
$term      = trim($_GET['term'] ?? $defaultTerm);
$year      = trim($_GET['year'] ?? $defaultYear);
$userId    = auth()->userId();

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
        if ($action === 'store') {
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

    try {
        if ($action === 'store') {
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
    redirect('grades.php?subject_id=' . (int) ($_POST['subject_id'] ?? $subjectId)
           . '&term=' . urlencode($_POST['term'] ?? $term));
}

$grades = ($subjectId > 0) ? $controller->forSubject($subjectId, $term) : [];
// Only students enrolled in the selected subject may be graded.
$roster = ($subjectId > 0)
    ? (new App\Models\Student(db()))->bySubject($subjectId, $year)
    : $studentCtrl->index();
// DB-driven term suggestions ("2026/2027 - Term 1", …) — migration 019.
$termOptions = (new App\Models\Semester(db()))->termOptions();
$assessments = ($subjectId > 0) ? (new App\Models\Assessment(db()))->forSubject($subjectId, $term) : [];

require __DIR__ . '/partials/layout.php';
layout_start('Grades', 'grades');
?>

<div class="card">
    <h2><?= $teacherId !== null ? 'Open a mark sheet — my subjects' : 'Open a mark sheet' ?></h2>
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
    <h2>Record a grade — <?= e($term) ?></h2>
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
                <input type="text" name="new_assessment" placeholder="e.g. Quiz 2"></div>
            <div class="field"><label>New assessment type</label>
                <select name="assessment_type">
                    <?php foreach (['exam', 'assignment', 'quiz', 'project'] as $a): ?>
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

<div class="card">
    <h2>Grades for this subject &amp; term (<?= count($grades) ?>)</h2>
    <?php if (!$grades): ?><p class="empty">No grades recorded yet for this selection.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>#</th><th>Student</th><th>Assessment</th><th>Score</th><th>%</th><th>Letter</th><th>Remarks</th><th></th></tr>
        <?php $i = 1; foreach ($grades as $g):
            $pct = $g['max_score'] > 0 ? round((float) $g['score'] / (float) $g['max_score'] * 100, 1) : null;
            $letter = App\Services\GradeService::letter($pct);
        ?>
        <tr>
            <td class="right"><?= $i++ ?></td>
            <td><span class="muted"><?= e($g['reg_number']) ?></span>&nbsp; <?= e($g['student_name']) ?></td>
            <td><?= e(ucfirst($g['assessment'])) ?></td>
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
// Picking a defined assessment pre-fills the max score from its definition.
document.getElementById('assessmentPick')?.addEventListener('change', function () {
    const opt = this.selectedOptions[0];
    const max = document.querySelector('input[name=max_score]');
    if (opt && opt.dataset.max && max) { max.value = opt.dataset.max; }
});
</script>

<?php layout_end(); ?>
