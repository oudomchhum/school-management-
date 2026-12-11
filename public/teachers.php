<?php
/**
 * teachers.php — teacher CRUD.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('teachers');
$controller = new App\Controllers\TeacherController(db());

// Filter / list options: text search + status + login-account status.
$q      = trim($_GET['q'] ?? '');
$status = trim($_GET['status'] ?? '');
$login  = trim($_GET['login'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $data = [
        'staff_number'   => trim($_POST['staff_number'] ?? ''),
        'full_name'      => trim($_POST['full_name'] ?? ''),
        'email'          => trim($_POST['email'] ?? '') ?: null,
        'phone'          => trim($_POST['phone'] ?? '') ?: null,
        'department'     => trim($_POST['department'] ?? '') ?: null,
        'specialization' => trim($_POST['specialization'] ?? '') ?: null,
        'status'         => $_POST['status'] ?? 'active',
    ];
    try {
        if ($action === 'store' && $data['staff_number'] !== '' && $data['full_name'] !== '') {
            $controller->store($data);
            flash('Teacher added.');
        } elseif ($action === 'update' && !empty($_POST['id'])) {
            $controller->update((int) $_POST['id'], $data);
            flash('Teacher updated.');
        } elseif ($action === 'delete' && !empty($_POST['id'])) {
            $controller->destroy((int) $_POST['id']);
            flash('Teacher deleted.', 'warning');
        } elseif ($action === 'generate_account' && !empty($_POST['id'])) {
            $result = $controller->generateAccount((int) $_POST['id']);
            flash($result['created']
                ? "Login created — username '{$result['username']}', one-time password '{$result['password']}'. Ask the teacher to change it (My Profile)."
                : "Account already exists: '{$result['username']}'.");
        } else {
            flash('Nothing to do — check the required fields.', 'error');
        }
    } catch (\PDOException $e) {
        flash($e->getCode() === '23000'
            ? 'That staff number or email is already in use.'
            : 'Database error: ' . $e->getMessage(), 'error');
    }
    redirect('teachers.php?q=' . urlencode($q) . '&status=' . urlencode($status) . '&login=' . urlencode($login));
}

$teachers = $controller->search($q, $status, $login);
$departments = (new App\Models\Department(db()))->options();
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : null;
$edit = $editId ? $controller->show($editId) : null;

require __DIR__ . '/partials/layout.php';
layout_start('Teachers', 'teachers');
?>

<div class="card">
    <h2><?= $edit ? 'Edit teacher #' . (int) $edit['id'] : 'Add a teacher' ?></h2>
    <form method="post" action="teachers.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $edit ? 'update' : 'store' ?>">
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
        <div class="form-grid">
            <div class="field"><label>Staff number *</label>
                <input type="text" name="staff_number" required value="<?= e($edit['staff_number'] ?? '') ?>"></div>
            <div class="field"><label>Full name *</label>
                <input type="text" name="full_name" required value="<?= e($edit['full_name'] ?? '') ?>"></div>
            <div class="field"><label>Email</label>
                <input type="email" name="email" value="<?= e($edit['email'] ?? '') ?>"></div>
            <div class="field"><label>Phone</label>
                <input type="text" name="phone" value="<?= e($edit['phone'] ?? '') ?>"></div>
            <div class="field"><label>Department</label>
                <input type="text" name="department" list="departmentOptions" value="<?= e($edit['department'] ?? '') ?>">
                <datalist id="departmentOptions">
                    <?php foreach ($departments as $deptName): ?>
                        <option value="<?= e($deptName) ?>">
                    <?php endforeach; ?>
                </datalist></div>
            <div class="field"><label>Specialization</label>
                <input type="text" name="specialization" value="<?= e($edit['specialization'] ?? '') ?>"></div>
            <div class="field"><label>Status</label>
                <select name="status">
                    <?php foreach (['active', 'inactive'] as $s): ?>
                        <option value="<?= $s ?>"<?= ($edit['status'] ?? 'active') === $s ? ' selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select></div>
        </div>
        <button class="btn" type="submit"><?= $edit ? 'Save changes' : 'Add teacher' ?></button>
        <?php if ($edit): ?><a class="btn btn-outline" href="teachers.php">Cancel</a><?php endif; ?>
    </form>
</div>

<div class="card">
    <h2>Find teachers</h2>
    <form class="filters" method="get">
        <div class="field" style="flex:1; min-width:260px"><label>Search (name, staff number, department, email…)</label>
            <input type="text" name="q" value="<?= e($q) ?>" placeholder="Type and press Enter…"></div>
        <div class="field"><label>Status</label>
            <select name="status">
                <option value="">All</option>
                <option value="active"<?= $status === 'active' ? ' selected' : '' ?>>Active</option>
                <option value="inactive"<?= $status === 'inactive' ? ' selected' : '' ?>>Inactive</option>
            </select></div>
        <div class="field"><label>Login account</label>
            <select name="login">
                <option value="">Any</option>
                <option value="has"<?= $login === 'has' ? ' selected' : '' ?>>With login</option>
                <option value="none"<?= $login === 'none' ? ' selected' : '' ?>>Without login</option>
            </select></div>
        <button class="btn" type="submit">Search</button>
        <a class="btn btn-outline" href="teachers.php">Clear</a>
    </form>
    <p class="muted"><?= count($teachers) ?> teacher(s) found</p>
</div>

<div class="card">
    <h2>Teachers (<?= count($teachers) ?>)</h2>
    <?php if (!$teachers): ?><p class="empty">No teachers match.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Staff #</th><th>Name</th><th>Department</th><th>Specialization</th><th>Email</th><th>Status</th><th>Login</th><th></th></tr>
        <?php foreach ($teachers as $t): ?>
        <tr>
            <td><?= e($t['staff_number']) ?></td>
            <td><?= e($t['full_name']) ?></td>
            <td><?= e($t['department'] ?? '—') ?></td>
            <td><?= e($t['specialization'] ?? '—') ?></td>
            <td><?= e($t['email'] ?? '—') ?></td>
            <td><span class="badge badge-<?= e($t['status']) ?>"><?= e(ucfirst($t['status'])) ?></span></td>
            <td>
                <?php if (!empty($t['account_username'])): ?>
                    <span class="badge badge-info" data-no-i18n><?= e($t['account_username']) ?></span>
                    <?php if (auth()->role() === 'admin' && !empty($t['account_password'])): ?>
                        <div style="margin-top:3px"><small class="muted">pwd:</small> <code class="reg-code" data-no-i18n><?= e($t['account_password']) ?></code></div>
                    <?php endif; ?>
                <?php else: ?>
                    <span class="muted">none</span>
                <?php endif; ?>
            </td>
            <td class="right">
                <a class="btn btn-sm btn-outline" href="teachers.php?edit=<?= (int) $t['id'] ?>&amp;q=<?= urlencode($q) ?>&amp;status=<?= urlencode($status) ?>&amp;login=<?= urlencode($login) ?>">Edit</a>
                <?php if (!$t['account_username']): ?>
                <form class="inline" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="generate_account">
                    <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                    <button class="btn btn-sm btn-outline" type="submit">Create login</button>
                </form>
                <?php endif; ?>
                <form class="inline" method="post" onsubmit="return confirm('Delete this teacher?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
