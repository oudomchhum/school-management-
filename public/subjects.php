<?php
/**
 * subjects.php — subject CRUD (the academic catalogue).
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('subjects');
$controller = new App\Controllers\SubjectController(db());
$classes    = (new App\Controllers\ClassController(db()))->index();
$teachers   = (new App\Controllers\TeacherController(db()))->index();

// Teachers see a read-only list of their own subjects.
$teacherId = auth()->teacherId();
$readOnly  = $teacherId !== null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$readOnly) {
    $action = $_POST['action'] ?? '';
    $data = [
        'code'       => trim($_POST['code'] ?? ''),
        'name'       => trim($_POST['name'] ?? ''),
        'class_id'   => $_POST['class_id'] ?? '',
        'teacher_id' => $_POST['teacher_id'] ?? '',
        'credits'    => max(1, (int) ($_POST['credits'] ?? 1)),
        'status'     => $_POST['status'] ?? 'active',
    ];
    try {
        if ($action === 'store' && $data['code'] !== '' && $data['name'] !== '') {
            $controller->store($data);
            flash('Subject added.');
        } elseif ($action === 'update' && !empty($_POST['id'])) {
            $controller->update((int) $_POST['id'], $data);
            flash('Subject updated.');
        } elseif ($action === 'delete' && !empty($_POST['id'])) {
            $controller->destroy((int) $_POST['id']);
            flash('Subject deleted.', 'warning');
        } else {
            flash('Nothing to do — check the required fields.', 'error');
        }
    } catch (\PDOException $e) {
        flash($e->getCode() === '23000'
            ? 'That subject code already exists.'
            : 'Database error: ' . $e->getMessage(), 'error');
    }
    redirect('subjects.php');
}

$subjects = $teacherId !== null
    ? (new App\Models\Subject(db()))->allForTeacher($teacherId)
    : $controller->index();
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : null;
$edit = ($editId && !$readOnly) ? $controller->show($editId) : null;

require __DIR__ . '/partials/layout.php';
layout_start($readOnly ? 'My Subjects' : 'Subjects', 'subjects');
?>

<?php if (!$readOnly): ?>
<div class="card">
    <h2><?= $edit ? 'Edit subject #' . (int) $edit['id'] : 'Add a subject' ?></h2>
    <form method="post" action="subjects.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $edit ? 'update' : 'store' ?>">
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
        <div class="form-grid">
            <div class="field"><label>Code *</label>
                <input type="text" name="code" required value="<?= e($edit['code'] ?? '') ?>" placeholder="e.g. MTH-101"></div>
            <div class="field"><label>Name *</label>
                <input type="text" name="name" required value="<?= e($edit['name'] ?? '') ?>"></div>
            <div class="field"><label>Class</label>
                <select name="class_id">
                    <option value="">— none —</option>
                    <?= select_options($classes, 'id', 'name', $edit['class_id'] ?? '') ?>
                </select></div>
            <div class="field"><label>Teacher</label>
                <select name="teacher_id">
                    <option value="">— none —</option>
                    <?= select_options($teachers, 'id', 'full_name', $edit['teacher_id'] ?? '') ?>
                </select></div>
            <div class="field"><label>Credits</label>
                <input type="number" name="credits" min="1" max="20" value="<?= (int) ($edit['credits'] ?? 1) ?>"></div>
            <div class="field"><label>Status</label>
                <select name="status">
                    <?php foreach (['active', 'inactive'] as $s): ?>
                        <option value="<?= $s ?>"<?= ($edit['status'] ?? 'active') === $s ? ' selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select></div>
        </div>
        <button class="btn" type="submit"><?= $edit ? 'Save changes' : 'Add subject' ?></button>
        <?php if ($edit): ?><a class="btn btn-outline" href="subjects.php">Cancel</a><?php endif; ?>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <h2><?= $readOnly ? 'My subjects' : 'All subjects' ?> (<?= count($subjects) ?>)</h2>
    <?php if (!$subjects): ?><p class="empty">No subjects <?= $readOnly ? 'are assigned to you' : 'yet' ?>.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Code</th><th>Name</th><th>Class</th><th>Teacher</th><th>Credits</th><th>Status</th><th></th></tr>
        <?php foreach ($subjects as $sub): ?>
        <tr>
            <td><?= e($sub['code']) ?></td>
            <td><?= e($sub['name']) ?></td>
            <td><?= e($sub['class_name'] ?? '—') ?></td>
            <td><?= e($sub['teacher_name'] ?? '—') ?></td>
            <td><?= (int) $sub['credits'] ?></td>
            <td><span class="badge badge-<?= e($sub['status']) ?>"><?= e(ucfirst($sub['status'])) ?></span></td>
            <td class="right">
                <?php if (!$readOnly): ?>
                <a class="btn btn-sm btn-outline" href="subjects.php?edit=<?= (int) $sub['id'] ?>">Edit</a>
                <form class="inline" method="post" onsubmit="return confirm('Delete this subject? Its grades and enrollments are removed too.')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $sub['id'] ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                </form>
                <?php else: ?>
                    <a class="btn btn-sm btn-outline" href="attendance.php?subject_id=<?= (int) $sub['id'] ?>">Register</a>
                    <a class="btn btn-sm btn-outline" href="grades.php?subject_id=<?= (int) $sub['id'] ?>">Grades</a>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
