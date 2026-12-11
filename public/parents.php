<?php
/**
 * parents.php — manage parents/guardians: records, children links and
 * login accounts (admin/registrar).
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('parents');

$controller  = new App\Controllers\ParentController(db());
$studentCtrl = new App\Controllers\StudentController(db());

// Filter / list options: text search (name, phone, child) + login status.
$q     = trim($_GET['q'] ?? '');
$login = trim($_GET['login'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $data = [
        'full_name' => trim($_POST['full_name'] ?? ''),
        'phone'     => trim($_POST['phone'] ?? '') ?: null,
    ];
    $childIds = array_map('intval', $_POST['children'] ?? []);
    try {
        if ($action === 'store' && $data['full_name'] !== '') {
            $controller->store($data, $childIds);
            flash('Parent added.');
        } elseif ($action === 'update' && !empty($_POST['id'])) {
            $controller->update((int) $_POST['id'], $data, $childIds);
            flash('Parent updated.');
        } elseif ($action === 'delete' && !empty($_POST['id'])) {
            $controller->destroy((int) $_POST['id']);
            flash('Parent deleted.', 'warning');
        } elseif ($action === 'generate_account' && !empty($_POST['id'])) {
            $result = $controller->generateAccount((int) $_POST['id']);
            flash($result['created']
                ? "Login created — username '{$result['username']}', one-time password '{$result['password']}'. Ask the parent to change it (My Profile)."
                : "Account already exists: '{$result['username']}'.");
        } else {
            flash('Nothing to do — the full name is required.', 'error');
        }
    } catch (\PDOException $e) {
        flash('Database error: ' . $e->getMessage(), 'error');
    }
    redirect('parents.php?q=' . urlencode($q) . '&login=' . urlencode($login));
}

$parents  = $controller->search($q, $login);
$students = $studentCtrl->index();

$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : null;
$edit = $editId ? $controller->show($editId) : null;
$editChildren = $editId ? array_map(fn($c) => (int) $c['id'], $controller->childrenOf($editId)) : [];

require __DIR__ . '/partials/layout.php';
layout_start('Parents & Guardians', 'parents');
?>

<div class="card">
    <h2><?= $edit ? 'Edit parent #' . (int) $edit['id'] : 'Add a parent / guardian' ?></h2>
    <form method="post" action="parents.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $edit ? 'update' : 'store' ?>">
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
        <div class="form-grid">
            <div class="field"><label>Full name *</label>
                <input type="text" name="full_name" required value="<?= e($edit['full_name'] ?? '') ?>"></div>
            <div class="field"><label>Phone</label>
                <input type="text" name="phone" value="<?= e($edit['phone'] ?? '') ?>"></div>
            <div class="field" style="grid-column: 1 / -1"><label>Children (ctrl-click to select several)</label>
                <select name="children[]" multiple size="6">
                    <?php foreach ($students as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"<?= in_array((int) $s['id'], $editChildren, true) ? ' selected' : '' ?>>
                            <?= e($s['reg_number'] . ' — ' . $s['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select></div>
        </div>
        <button class="btn" type="submit"><?= $edit ? 'Save changes' : 'Add parent' ?></button>
        <?php if ($edit): ?><a class="btn btn-outline" href="parents.php">Cancel</a><?php endif; ?>
    </form>
</div>

<div class="card">
    <h2>Find parents</h2>
    <form class="filters" method="get">
        <div class="field" style="flex:1; min-width:260px"><label>Search (name, phone, child name or reg number)</label>
            <input type="text" name="q" value="<?= e($q) ?>" placeholder="Type and press Enter…"></div>
        <div class="field"><label>Login account</label>
            <select name="login">
                <option value="">Any</option>
                <option value="has"<?= $login === 'has' ? ' selected' : '' ?>>With login</option>
                <option value="none"<?= $login === 'none' ? ' selected' : '' ?>>Without login</option>
            </select></div>
        <button class="btn" type="submit">Search</button>
        <a class="btn btn-outline" href="parents.php">Clear</a>
    </form>
    <p class="muted"><?= count($parents) ?> parent(s) found</p>
</div>

<div class="card">
    <h2>Parents (<?= count($parents) ?>)</h2>
    <?php if (!$parents): ?><p class="empty">No parents match.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Name</th><th>Phone</th><th>Children</th><th>Login</th><th></th></tr>
        <?php foreach ($parents as $p): ?>
        <tr>
            <td><?= e($p['full_name']) ?></td>
            <td><?= e($p['phone'] ?? '—') ?></td>
            <td>
                <?php $kids = $controller->childrenOf((int) $p['id']); ?>
                <?= $kids ? e(implode(', ', array_map(fn($k) => $k['full_name'], $kids))) : '<span class="muted">none</span>' ?>
            </td>
            <td>
                <?php if (!empty($p['account_username'])): ?>
                    <span class="badge badge-info" data-no-i18n><?= e($p['account_username']) ?></span>
                    <?php if (auth()->role() === 'admin' && !empty($p['account_password'])): ?>
                        <div style="margin-top:3px"><small class="muted">pwd:</small> <code class="reg-code" data-no-i18n><?= e($p['account_password']) ?></code></div>
                    <?php endif; ?>
                <?php else: ?>
                    <span class="muted">none</span>
                <?php endif; ?>
            </td>
            <td class="right">
                <a class="btn btn-sm btn-outline" href="parents.php?edit=<?= (int) $p['id'] ?>&amp;q=<?= urlencode($q) ?>&amp;login=<?= urlencode($login) ?>">Edit</a>
                <?php if (!$p['account_username']): ?>
                <form class="inline" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="generate_account">
                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                    <button class="btn btn-sm btn-outline" type="submit">Create login</button>
                </form>
                <?php endif; ?>
                <form class="inline" method="post" onsubmit="return confirm('Delete this parent?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                </form>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
