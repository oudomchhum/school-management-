<?php
/**
 * workers.php — non-teaching staff CRUD.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('workers');
$controller = new App\Controllers\WorkerController(db());

// Filter / list options: text search + status.
$q      = trim($_GET['q'] ?? '');
$status = trim($_GET['status'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $data = [
        'employee_id' => trim($_POST['employee_id'] ?? ''),
        'full_name'   => trim($_POST['full_name'] ?? ''),
        'email'       => trim($_POST['email'] ?? '') ?: null,
        'phone'       => trim($_POST['phone'] ?? '') ?: null,
        'department'  => trim($_POST['department'] ?? '') ?: null,
        'designation' => trim($_POST['designation'] ?? '') ?: null,
        'status'      => $_POST['status'] ?? 'active',
    ];
    try {
        if ($action === 'store' && $data['employee_id'] !== '' && $data['full_name'] !== '') {
            $controller->store($data);
            flash('Worker added.');
        } elseif ($action === 'update' && !empty($_POST['id'])) {
            $controller->update((int) $_POST['id'], $data);
            flash('Worker updated.');
        } elseif ($action === 'delete' && !empty($_POST['id'])) {
            $controller->destroy((int) $_POST['id']);
            flash('Worker deleted.', 'warning');
        } elseif ($action === 'generate_account' && !empty($_POST['id'])) {
            $result = $controller->generateAccount((int) $_POST['id']);
            flash($result['created']
                ? "Login created — username '{$result['username']}', one-time password '{$result['password']}'. Ask the worker to change it (My Profile)."
                : "Account already exists: '{$result['username']}'.");
        } elseif ($action === 'generate_accounts_all') {
            $result = $controller->generateAllAccounts();
            flash("Created {$result['created']} login(s); {$result['skipped']} already had one. Each account got a random one-time password.");
        } else {
            flash('Nothing to do — check the required fields.', 'error');
        }
    } catch (\PDOException $e) {
        flash($e->getCode() === '23000'
            ? 'That employee ID or email is already in use.'
            : 'Database error: ' . $e->getMessage(), 'error');
    }
    redirect('workers.php?q=' . urlencode($q) . '&status=' . urlencode($status));
}

$workers = $controller->search($q, $status);
$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : null;
$edit = $editId ? $controller->show($editId) : null;

require __DIR__ . '/partials/layout.php';
layout_start('Workers', 'workers');
?>

<div class="card">
    <h2><?= $edit ? 'Edit worker #' . (int) $edit['id'] : 'Add a worker' ?></h2>
    <form method="post" action="workers.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $edit ? 'update' : 'store' ?>">
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
        <div class="form-grid">
            <div class="field"><label>Employee ID *</label>
                <input type="text" name="employee_id" required value="<?= e($edit['employee_id'] ?? '') ?>"></div>
            <div class="field"><label>Full name *</label>
                <input type="text" name="full_name" required value="<?= e($edit['full_name'] ?? '') ?>"></div>
            <div class="field"><label>Email</label>
                <input type="email" name="email" value="<?= e($edit['email'] ?? '') ?>"></div>
            <div class="field"><label>Phone</label>
                <input type="text" name="phone" value="<?= e($edit['phone'] ?? '') ?>"></div>
            <div class="field"><label>Department</label>
                <input type="text" name="department" value="<?= e($edit['department'] ?? '') ?>"></div>
            <div class="field"><label>Designation</label>
                <input type="text" name="designation" value="<?= e($edit['designation'] ?? '') ?>" placeholder="e.g. Librarian"></div>
            <div class="field"><label>Status</label>
                <select name="status">
                    <?php foreach (['active', 'inactive'] as $s): ?>
                        <option value="<?= $s ?>"<?= ($edit['status'] ?? 'active') === $s ? ' selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select></div>
        </div>
        <button class="btn" type="submit"><?= $edit ? 'Save changes' : 'Add worker' ?></button>
        <?php if ($edit): ?><a class="btn btn-outline" href="workers.php">Cancel</a><?php endif; ?>
    </form>
</div>

<div class="card">
    <h2>Find workers</h2>
    <form class="filters" method="get">
        <div class="field" style="flex:1; min-width:260px"><label>Search (name, employee ID, department, designation, email…)</label>
            <input type="text" name="q" value="<?= e($q) ?>" placeholder="Type and press Enter…"></div>
        <div class="field"><label>Status</label>
            <select name="status">
                <option value="">All</option>
                <option value="active"<?= $status === 'active' ? ' selected' : '' ?>>Active</option>
                <option value="inactive"<?= $status === 'inactive' ? ' selected' : '' ?>>Inactive</option>
            </select></div>
        <button class="btn" type="submit">Search</button>
        <a class="btn btn-outline" href="workers.php">Clear</a>
    </form>
    <form class="inline" method="post" onsubmit="return confirm('Generate login accounts for all active workers without one?')">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="generate_accounts_all">
        <button class="btn btn-sm btn-success" type="submit">Generate accounts for all workers</button>
    </form>
    <p class="muted"><?= count($workers) ?> worker(s) found</p>
</div>

<div class="card">
    <h2>Workers (<?= count($workers) ?>)</h2>
    <?php if (!$workers): ?><p class="empty">No workers match.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Employee #</th><th>Name</th><th>Department</th><th>Designation</th><th>Email</th><th>Account</th><th>Status</th><th></th></tr>
        <?php foreach ($workers as $w): ?>
        <tr>
            <td><?= e($w['employee_id']) ?></td>
            <td><?= e($w['full_name']) ?></td>
            <td><?= e($w['department'] ?? '—') ?></td>
            <td><?= e($w['designation'] ?? '—') ?></td>
            <td><?= e($w['email'] ?? '—') ?></td>
            <td>
                <?php if (!empty($w['account_username'])): ?>
                    <span class="badge badge-success" data-no-i18n><?= e($w['account_username']) ?></span>
                    <?php if (auth()->role() === 'admin' && !empty($w['account_password'])): ?>
                        <div style="margin-top:3px"><small class="muted">pwd:</small> <code class="reg-code" data-no-i18n><?= e($w['account_password']) ?></code></div>
                    <?php endif; ?>
                <?php else: ?>
                    <span class="badge badge-warning">No account</span>
                <?php endif; ?>
            </td>
            <td><span class="badge badge-<?= e($w['status']) ?>"><?= e(ucfirst($w['status'])) ?></span></td>
            <td class="right">
                <a class="btn btn-sm btn-outline" href="workers.php?edit=<?= (int) $w['id'] ?>&amp;q=<?= urlencode($q) ?>&amp;status=<?= urlencode($status) ?>">Edit</a>
                <?php if (empty($w['account_username'])): ?>
                <form class="inline" method="post" onsubmit="return confirm('Generate login account for this worker?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="generate_account">
                    <input type="hidden" name="id" value="<?= (int) $w['id'] ?>">
                    <button class="btn btn-sm btn-success" type="submit">Account</button>
                </form>
                <?php endif; ?>
                <form class="inline" method="post" onsubmit="return confirm('Delete this worker?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $w['id'] ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
