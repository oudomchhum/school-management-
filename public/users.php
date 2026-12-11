<?php
/**
 * users.php — manage login accounts & their roles (admin only).
 * This is where the AUTHORIZATION layer gets its data.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('users');

$controller = new App\Controllers\UserController(db());
$roles = App\Middleware\PermissionMiddleware::roles();

// The users module may be viewable by more roles (e.g. registrar), but
// every mutating operation — create/update/delete/unlock/password reset —
// is reserved for administrators.
$isAdmin = auth()->role() === 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isAdmin) {
        http_response_code(403);
        exit('Forbidden: only administrators may manage user accounts.');
    }

    $action = $_POST['action'] ?? '';
    $data = [
        'username'  => trim($_POST['username'] ?? ''),
        'email'     => trim($_POST['email'] ?? ''),
        'role'      => $_POST['role'] ?? 'student',
        'full_name' => trim($_POST['full_name'] ?? '') ?: null,
        'is_active' => isset($_POST['is_active']) ? 1 : 0,
    ];

    // Only ever write a role the authorization layer knows about — otherwise
    // MySQL truncates it and PDO surfaces the ENUM warning as an exception.
    if (!array_key_exists($data['role'], $roles)) {
        flash('Unknown role selected — nothing was saved.', 'error');
        redirect('users.php');
    }

    try {
        if ($action === 'store' && $data['username'] !== '' && $data['email'] !== '' && ($_POST['password'] ?? '') !== '') {
            $controller->store($data, $_POST['password']);
            flash('User created.');
        } elseif ($action === 'update' && !empty($_POST['id'])) {
            $controller->update((int) $_POST['id'], $data);
            $newPwd = trim($_POST['password'] ?? '');
            if ($newPwd !== '') {
                $controller->updatePassword((int) $_POST['id'], $newPwd);
            }
            flash('User updated.');
        } elseif ($action === 'password' && !empty($_POST['id']) && ($_POST['password'] ?? '') !== '') {
            $controller->updatePassword((int) $_POST['id'], $_POST['password']);
            flash('Password changed.');
        } elseif ($action === 'unlock' && !empty($_POST['id'])) {
            $ok = $controller->unlockAccount((int) $_POST['id']);
            flash($ok ? 'Account unlocked.' : 'Failed to unlock account.', $ok ? 'success' : 'error');
        } elseif ($action === 'delete' && !empty($_POST['id'])) {
            $ok = $controller->destroy((int) $_POST['id']);
            flash($ok ? 'User deleted.' : 'The default admin account cannot be deleted.', $ok ? 'success' : 'warning');
        } elseif ($action === 'grant' || $action === 'revoke') {
            // RBAC matrix maintenance: toggle one module for one role.
            // (RbacService writes the audit entry itself.)
            $rbac = new App\Services\RbacService(db());
            $roleSlug = $_POST['role'] ?? '';
            $module   = $_POST['module'] ?? '';
            $ok = $action === 'grant'
                ? $rbac->grant($roleSlug, $module)
                : $rbac->revoke($roleSlug, $module);
            if (!$ok) {
                flash('Cannot change that permission (unknown role/module, or the admin wildcard is protected).', 'error');
            }
        } else {
            flash('Nothing to do — username, email and password are required for new users.', 'error');
        }
    } catch (\PDOException $e) {
        flash($e->getCode() === '23000'
            ? 'That username or email is already taken.'
            : 'Database error: ' . $e->getMessage(), 'error');
    }
    redirect('users.php');
}

$users = $controller->index();

// Search + pagination for the user list (25 per page) — with thousands of
// accounts the full table is far too heavy to render at once.
$userQuery = trim($_GET['q'] ?? '');
$userPage = max(1, (int) ($_GET['page'] ?? 1));
$userPerPage = 25;
if ($userQuery !== '') {
    $needle = strtolower($userQuery);
    $users = array_values(array_filter($users, fn($u) => str_contains(
        strtolower(($u['username'] ?? '') . ' ' . ($u['email'] ?? '') . ' ' . ($u['full_name'] ?? '') . ' ' . ($u['role'] ?? '')),
        $needle
    )));
}
$userTotal = count($users);
$userPages = max(1, (int) ceil($userTotal / $userPerPage));
if ($userPage > $userPages) {
    $userPage = $userPages;
}
$usersPage = array_slice($users, ($userPage - 1) * $userPerPage, $userPerPage);

$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : null;
$edit = $editId ? $controller->show($editId) : null;

// DB-backed grant matrix for the Roles & Permissions panel.
$matrix = App\Middleware\PermissionMiddleware::matrix();
$moduleKeys = $matrix['admin'] ?? ['*'];
// union of every module granted anywhere
foreach ($matrix as $mods) {
    foreach ($mods as $mk) {
        if (!in_array($mk, $moduleKeys, true)) {
            $moduleKeys[] = $mk;
        }
    }
}
sort($moduleKeys);

require __DIR__ . '/partials/layout.php';
layout_start('Users & Roles', 'users');
?>

<div class="card">
    <h2><?= $edit ? 'Edit user #' . (int) $edit['id'] : 'Create a user' ?></h2>
    <?php if (!$isAdmin): ?>
        <p class="muted">Only administrators may create or edit user accounts.</p>
    <?php else: ?>
    <form method="post" action="users.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $edit ? 'update' : 'store' ?>">
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
        <div class="form-grid">
            <div class="field"><label>Username *</label>
                <input type="text" name="username" required value="<?= e($edit['username'] ?? '') ?>"></div>
            <div class="field"><label>Email *</label>
                <input type="email" name="email" required value="<?= e($edit['email'] ?? '') ?>"></div>
            <div class="field"><label>Full name</label>
                <input type="text" name="full_name" value="<?= e($edit['full_name'] ?? '') ?>"></div>
            <div class="field"><label>Role *</label>
                <select name="role">
                    <?php foreach ($roles as $role => $label): ?>
                        <option value="<?= e($role) ?>"<?= ($edit['role'] ?? 'student') === $role ? ' selected' : '' ?>>
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field"><label><?= $edit ? 'Password' : 'Password *' ?></label>
                <input type="text" name="password" <?= $edit ? '' : 'required' ?> minlength="6"
                       value="<?= e($edit['visible_password'] ?? '') ?>"
                       placeholder="<?= $edit ? 'Enter new password to change…' : 'Enter password…' ?>"></div>
            <div class="field" style="display:flex; align-items:center; gap:8px; padding-top:22px">
                <input type="checkbox" id="is_active" name="is_active" style="width:auto"
                       <?= (int) ($edit['is_active'] ?? 1) === 1 ? 'checked' : '' ?>>
                <label for="is_active" style="margin:0">Active (may log in)</label>
            </div>
        </div>
        <button class="btn" type="submit"><?= $edit ? 'Save changes' : 'Create user' ?></button>
        <?php if ($edit): ?><a class="btn btn-outline" href="users.php">Cancel</a><?php endif; ?>
    </form>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header-flex">
        <h2>All users (<?= (int) $userTotal ?>)</h2>
        <?php if ($isAdmin): ?>
        <div>
            <button type="button" class="btn btn-sm btn-outline" id="toggleAllPasswordsBtn">Hide passwords</button>
        </div>
        <?php endif; ?>
    </div>
    <form class="filters" method="get" style="margin-bottom:14px">
        <div class="field" style="flex:1; min-width:260px"><label>Find users</label>
            <input type="text" name="q" value="<?= e($userQuery) ?>" placeholder="Type and press Enter…"></div>
        <button class="btn" type="submit">Search</button>
        <a class="btn btn-outline" href="users.php">Clear</a>
    </form>
    <p class="muted"><?= (int) $userTotal ?> user(s)<?= $userPages > 1 ? ' · page ' . (int) $userPage . ' of ' . (int) $userPages : '' ?></p>
    <div class="table-wrap"><table id="usersTable">
        <tr>
            <th>Username</th>
            <?php if ($isAdmin): ?><th>Password</th><?php endif; ?>
            <th>Full name</th>
            <th>Email</th>
            <th>Role</th>
            <th>Status</th>
            <th>Security</th>
            <th>Last login</th>
            <th></th>
        </tr>
        <?php foreach ($usersPage as $u): ?>
        <tr>
            <td><code class="reg-code" data-no-i18n><?= e($u['username']) ?></code></td>
            <?php if ($isAdmin): ?>
            <td>
                <?php if (!empty($u['visible_password'])): ?>
                    <span class="pwd-cell-wrap" data-no-i18n>
                        <code class="reg-code pwd-code" data-pwd="<?= e($u['visible_password']) ?>"><?= e($u['visible_password']) ?></code>
                    </span>
                <?php else: ?>
                    <span class="muted">not set (reset to view)</span>
                <?php endif; ?>
            </td>
            <?php endif; ?>
            <td><?= e($u['full_name'] ?? '—') ?></td>
            <td><?= e($u['email']) ?></td>
            <td><span class="badge badge-info"><?= e($roles[$u['role']] ?? ucfirst($u['role'])) ?></span></td>
            <td><span class="badge badge-<?= (int) $u['is_active'] === 1 ? 'active' : 'inactive' ?>">
                <?= (int) $u['is_active'] === 1 ? 'Active' : 'Disabled' ?></span></td>
            <td>
                <?php if (!empty($u['locked_until']) && strtotime($u['locked_until']) > time()): ?>
                    <span class="badge badge-danger">Locked</span>
                <?php elseif ((int) $u['login_failures'] > 0): ?>
                    <span class="badge badge-warning"><?= (int) $u['login_failures'] ?> failures</span>
                <?php else: ?>
                    <span class="badge badge-success">OK</span>
                <?php endif; ?>
            </td>
            <td><?= e($u['last_login_at'] ?? 'never') ?></td>
            <td class="right">
                <?php if ($isAdmin): ?>
                <a class="btn btn-sm btn-outline" href="users.php?edit=<?= (int) $u['id'] ?>">Edit</a>
                <?php if (!empty($u['locked_until']) && strtotime($u['locked_until']) > time()): ?>
                <form class="inline" method="post" onsubmit="return confirm('Unlock this account?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="unlock">
                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                    <button class="btn btn-sm btn-success" type="submit">Unlock</button>
                </form>
                <?php endif; ?>
                <form class="inline" method="post" onsubmit="return submitPwd(this, <?= json_encode((string) ($u['visible_password'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="password">
                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                    <input type="hidden" name="password" value="">
                    <button class="btn btn-sm btn-outline" type="submit">Reset pwd</button>
                </form>
                <form class="inline" method="post" onsubmit="return confirm('Delete this user?')">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                    <button class="btn btn-sm btn-danger" type="submit">Delete</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php if ($userPages > 1): ?>
    <div style="display:flex; gap:8px; margin-top:8px">
        <?php if ($userPage > 1): ?>
            <a class="btn btn-outline btn-sm" href="users.php?q=<?= urlencode($userQuery) ?>&amp;page=<?= $userPage - 1 ?>">← Prev</a>
        <?php endif; ?>
        <?php if ($userPage < $userPages): ?>
            <a class="btn btn-outline btn-sm" href="users.php?q=<?= urlencode($userQuery) ?>&amp;page=<?= $userPage + 1 ?>">Next →</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<?php if ($isAdmin): ?>
<div class="card">
    <h2>Roles &amp; permissions <span class="muted" style="font-weight:normal">(stored in the database — roles, permissions, role_permissions)</span></h2>
    <p class="muted">Admin always holds the wildcard (*) and cannot be edited. Click a chip to grant or revoke a module for that role.</p>
    <?php if (!$matrix): ?>
        <p class="empty">RBAC tables are not migrated yet — the fallback matrix in config/permissions.php is in effect.</p>
    <?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>Module</th><?php foreach ($roles as $roleSlug => $label): if ($roleSlug === 'admin') continue; ?>
            <th><?= e($label) ?></th>
        <?php endforeach; ?></tr>
        <?php foreach ($moduleKeys as $mk): ?>
        <tr>
            <td><code><?= e($mk) ?></code></td>
            <?php foreach ($roles as $roleSlug => $label): if ($roleSlug === 'admin') continue;
                $has = in_array('*', $matrix[$roleSlug] ?? [], true) || in_array($mk, $matrix[$roleSlug] ?? [], true);
                // '*' rows: show as implicit for every non-admin role
                $wild = in_array('*', $matrix[$roleSlug] ?? [], true) && $mk !== '*';
            ?>
            <td>
                <?php if ($wild || ($mk === '*')): ?>
                    <span class="badge <?= $has ? 'badge-success' : 'badge-inactive' ?>"><?= $has ? 'via *' : '—' ?></span>
                <?php else: ?>
                <form class="inline" method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="<?= $has ? 'revoke' : 'grant' ?>">
                    <input type="hidden" name="role" value="<?= e($roleSlug) ?>">
                    <input type="hidden" name="module" value="<?= e($mk) ?>">
                    <button type="submit" class="btn btn-sm <?= $has ? 'btn-success' : 'btn-outline' ?>">
                        <?= $has ? 'granted' : 'revoked' ?>
                    </button>
                </form>
                <?php endif; ?>
            </td>
            <?php endforeach; ?>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>
<?php endif; ?>

<script>
// Password reset: ask for the new password, put it in the hidden field, submit.
function submitPwd(form, currentPwd) {
    const pwd = prompt('New password (min 6 chars):', currentPwd || '');
    if (!pwd || pwd.length < 6) { return false; }
    form.querySelector('[name=password]').value = pwd;
    return true;
}

(function () {
    var btn = document.getElementById('toggleAllPasswordsBtn');
    if (!btn) { return; }
    var hidden = false;
    btn.addEventListener('click', function () {
        hidden = !hidden;
        document.querySelectorAll('#usersTable .pwd-code').forEach(function (el) {
            var real = el.getAttribute('data-pwd') || '';
            el.textContent = hidden ? '••••••••' : real;
        });
        btn.textContent = hidden ? 'Show passwords' : 'Hide passwords';
        if (window.SMS_I18N && window.SMS_I18N.refresh) {
            window.SMS_I18N.refresh();
        }
    });
})();
</script>

<?php layout_end(); ?>
