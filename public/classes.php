<?php
/**
 * classes.php — class CRUD.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('classes');
$controller = new App\Controllers\ClassController(db());
$teachers   = (new App\Controllers\TeacherController(db()))->index();

// Teachers see a read-only list of their own classes.
$teacherId = auth()->teacherId();
$readOnly  = $teacherId !== null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$readOnly) {
    $action = $_POST['action'] ?? '';
    $data = [
        'code'        => trim($_POST['code'] ?? ''),
        'name'        => trim($_POST['name'] ?? ''),
        'description' => trim($_POST['description'] ?? '') ?: null,
        'teacher_id'  => $_POST['teacher_id'] ?? '',
        'status'      => $_POST['status'] ?? 'active',
    ];
    try {
        if ($action === 'store' && $data['code'] !== '' && $data['name'] !== '') {
            $controller->store($data);
            flash('Class added.');
        } elseif ($action === 'update' && !empty($_POST['id'])) {
            $controller->update((int) $_POST['id'], $data);
            flash('Class updated.');
        } elseif ($action === 'delete' && !empty($_POST['id'])) {
            $controller->destroy((int) $_POST['id']);
            flash('Class deleted.', 'warning');
        } else {
            flash('Nothing to do — check the required fields.', 'error');
        }
    } catch (\PDOException $e) {
        flash($e->getCode() === '23000'
            ? 'That class code already exists.'
            : 'Database error: ' . $e->getMessage(), 'error');
    }
    redirect('classes.php');
}

$classes = $teacherId !== null
    ? (new App\Models\ClassModel(db()))->allForTeacher($teacherId)
    : $controller->index();
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : null;
$edit = ($editId && !$readOnly) ? $controller->show($editId) : null;

require __DIR__ . '/partials/layout.php';
layout_start($readOnly ? 'My Classes' : 'Classes', 'classes');
?>

<?php if (!$readOnly): ?>
<div class="card">
    <h2><?= $edit ? 'Edit class #' . (int) $edit['id'] : 'Add a class' ?></h2>
    <form method="post" action="classes.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $edit ? 'update' : 'store' ?>">
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
        <div class="form-grid">
            <div class="field"><label>Code *</label>
                <input type="text" name="code" required value="<?= e($edit['code'] ?? '') ?>" placeholder="e.g. CS-201"></div>
            <div class="field"><label>Name *</label>
                <input type="text" name="name" required value="<?= e($edit['name'] ?? '') ?>"></div>
            <div class="field"><label>Class teacher</label>
                <select name="teacher_id">
                    <option value="">— none —</option>
                    <?= select_options($teachers, 'id', 'full_name', $edit['teacher_id'] ?? '') ?>
                </select></div>
            <div class="field"><label>Status</label>
                <select name="status">
                    <?php foreach (['active', 'inactive'] as $s): ?>
                        <option value="<?= $s ?>"<?= ($edit['status'] ?? 'active') === $s ? ' selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field" style="grid-column: 1 / -1"><label>Description</label>
                <textarea name="description" rows="2"><?= e($edit['description'] ?? '') ?></textarea></div>
        </div>
        <button class="btn" type="submit"><?= $edit ? 'Save changes' : 'Add class' ?></button>
        <?php if ($edit): ?><a class="btn btn-outline" href="classes.php">Cancel</a><?php endif; ?>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <h2><?= $readOnly ? 'My classes' : 'All classes' ?> (<?= count($classes) ?>)</h2>
    <?php if (!$classes): ?><p class="empty">No classes <?= $readOnly ? 'assigned to you' : 'yet' ?>.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Code</th><th>Name</th><th>Class teacher</th><th>Status</th><th></th></tr>
        <?php foreach ($classes as $c): ?>
        <tr>
            <td><?= e($c['code']) ?></td>
            <td><?= e($c['name']) ?></td>
            <td><?= e($c['teacher_name'] ?? '—') ?></td>
            <td><span class="badge badge-<?= e($c['status']) ?>"><?= e(ucfirst($c['status'])) ?></span></td>
            <td class="right">
                <?php if (!$readOnly): ?>
                <a class="btn btn-sm btn-outline" href="classes.php?edit=<?= (int) $c['id'] ?>">Edit</a>
                <form class="inline" method="post" onsubmit="return confirm('Delete this class?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                </form>
                <?php else: ?>
                    <a class="btn btn-sm btn-outline" href="subjects.php">Subjects</a>
                    <a class="btn btn-sm btn-outline" href="enrollments.php">Enrollments</a>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
