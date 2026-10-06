<?php
/**
 * enrollments.php — enroll students into subjects for an academic year.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('enrollments');
$controller    = new App\Controllers\EnrollmentController(db());
$studentCtrl   = new App\Controllers\StudentController(db());
$subjectCtrl   = new App\Controllers\SubjectController(db());

// Teachers get a read-only view limited to their own subjects.
$teacherId = auth()->teacherId();
$readOnly  = $teacherId !== null;

$defaultYear = date('Y') . '/' . (date('Y') + 1);
$yearFilter  = trim($_GET['year'] ?? $defaultYear);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$readOnly) {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'store') {
            $id = $controller->store([
                'student_id'    => (int) ($_POST['student_id'] ?? 0),
                'subject_id'    => (int) ($_POST['subject_id'] ?? 0),
                'academic_year' => trim($_POST['academic_year'] ?? ''),
                'status'        => $_POST['status'] ?? 'enrolled',
            ]);
            flash($id > 0
                ? 'Student enrolled.'
                : 'That student is already enrolled in this subject for the given year.', $id > 0 ? 'success' : 'warning');
        } elseif ($action === 'status' && !empty($_POST['id'])) {
            $controller->updateStatus((int) $_POST['id'], $_POST['status'] ?? 'enrolled');
            flash('Enrollment status updated.');
        } elseif ($action === 'delete' && !empty($_POST['id'])) {
            $controller->destroy((int) $_POST['id']);
            flash('Enrollment removed.', 'warning');
        }
    } catch (\PDOException $e) {
        flash('Database error: ' . $e->getMessage(), 'error');
    }
    redirect('enrollments.php?year=' . urlencode($yearFilter));
}

$students    = $studentCtrl->index();
$mySubjectIds = $teacherId !== null
    ? array_map(fn($s) => (int) $s['id'], (new App\Models\Subject(db()))->allForTeacher($teacherId))
    : null;
$subjects = $mySubjectIds !== null
    ? array_values(array_filter($subjectCtrl->index(), fn($s) => in_array((int) $s['id'], $mySubjectIds, true)))
    : $subjectCtrl->index();
$years        = $subjectCtrl->academicYears();
$enrollments  = $controller->index($yearFilter);
if ($mySubjectIds !== null) {
    $enrollments = array_values(array_filter(
        $enrollments, fn($en) => in_array((int) $en['subject_id'], $mySubjectIds, true)));
}

require __DIR__ . '/partials/layout.php';
layout_start('Enrollments', 'enrollments');
?>

<?php if (!$readOnly): ?>
<div class="card">
    <h2>Enroll a student in a subject</h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="store">
        <div class="form-grid">
            <div class="field"><label>Student *</label>
                <select name="student_id" required>
                    <option value="">— choose —</option>
                    <?php foreach ($students as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"><?= e($s['reg_number'] . ' — ' . $s['full_name']) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field"><label>Subject *</label>
                <select name="subject_id" required>
                    <option value="">— choose —</option>
                    <?php foreach ($subjects as $sub): ?>
                        <option value="<?= (int) $sub['id'] ?>"><?= e($sub['code'] . ' — ' . $sub['name']) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field"><label>Academic year *</label>
                <input type="text" name="academic_year" required value="<?= e($defaultYear) ?>" placeholder="2026/2027"></div>
            <div class="field"><label>Status</label>
                <select name="status">
                    <?php foreach (['enrolled', 'completed', 'dropped'] as $s): ?>
                        <option value="<?= $s ?>"><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select></div>
        </div>
        <button class="btn" type="submit">Enroll</button>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <h2>Enrollments<?= $readOnly ? ' — my subjects' : '' ?><?= $yearFilter ? ' — ' . e($yearFilter) : '' ?></h2>
    <form class="filters" method="get">
        <div class="field"><label>Academic year</label>
            <select name="year">
                <?php foreach ($years as $y): ?>
                    <option value="<?= e($y) ?>"<?= $y === $yearFilter ? ' selected' : '' ?>><?= e($y) ?></option>
                <?php endforeach; ?>
            </select></div>
        <button class="btn btn-outline" type="submit">Filter</button>
    </form>
    <?php if (!$enrollments): ?><p class="empty">No enrollments for this year yet.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Student</th><th>Subject</th><th>Year</th><th>Status</th><th>Enrolled on</th><th></th></tr>
        <?php foreach ($enrollments as $en): ?>
        <tr>
            <td><?= e($en['reg_number'] . ' — ' . $en['student_name']) ?></td>
            <td><?= e($en['subject_code'] . ' — ' . $en['subject_name']) ?></td>
            <td><?= e($en['academic_year']) ?></td>
            <td>
                <?php if (!$readOnly): ?>
                <form class="inline" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="status">
                    <input type="hidden" name="id" value="<?= (int) $en['id'] ?>">
                    <select name="status" onchange="this.form.submit()">
                        <?php foreach (['enrolled', 'completed', 'dropped'] as $s): ?>
                            <option value="<?= $s ?>"<?= $en['status'] === $s ? ' selected' : '' ?>><?= ucfirst($s) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
                <?php else: ?>
                    <span class="badge badge-<?= e($en['status']) ?>"><?= e(ucfirst($en['status'])) ?></span>
                <?php endif; ?>
            </td>
            <td><?= e(substr((string) $en['created_at'], 0, 10)) ?></td>
            <td class="right">
                <?php if (!$readOnly): ?>
                <form class="inline" method="post" onsubmit="return confirm('Remove this enrollment?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $en['id'] ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Remove</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
