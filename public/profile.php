<?php
/**
 * profile.php — own account: identity, linked student/teacher record,
 * and self-service password change (everyone gets here; students use it
 * to change the generated default password).
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('profile');

$user    = auth()->user();
$role    = $user['role'];
$student = $role === 'student' ? (new App\Models\Student(db()))->findByUserId((int) $user['id']) : null;
$teacher = $role === 'teacher' ? (new App\Models\Teacher(db()))->findByUserId((int) $user['id']) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password') {
    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!auth()->verifyCurrentPassword((int) $user['id'], $current)) {
        flash('Your current password is wrong.', 'error');
    } elseif (strlen($new) < 8) {
        flash('The new password must be at least 8 characters.', 'error');
    } elseif ($new !== $confirm) {
        flash('The two new passwords do not match.', 'error');
    } else {
        (new App\Models\User(db()))->updatePassword((int) $user['id'], $new);
        App\Services\AuditService::log('password_change', 'user', (int) $user['id'], 'Self-service password change');
        flash('Password changed.');
    }
    redirect('profile.php');
}

require __DIR__ . '/partials/layout.php';
layout_start('My Profile', 'profile');
?>

<?php if (isset($_GET['must_change']) && !empty($user['must_change_password'])): ?>
<div class="card" style="border: 2px solid #e74c3c; background-color: #fdeaea;">
    <h2 style="color: #c0392b">⚠️ Password Change Required</h2>
    <p>You must change your password before continuing to use the system. This is a security requirement for all new accounts.</p>
</div>
<?php endif; ?>

<div class="grid-2">
    <div class="card">
        <h2>My account</h2>
        <div class="table-wrap"><table>
            <tr><th>Username</th><td><?= e($user['username']) ?></td></tr>
            <tr><th>Full name</th><td><?= e($user['full_name'] ?? '—') ?></td></tr>
            <tr><th>Email</th><td><?= e($user['email']) ?></td></tr>
            <tr><th>Role</th><td><span class="badge badge-info"><?= e(ucfirst($role)) ?></span></td></tr>
            <tr><th>Last login</th><td class="muted"><?= e($user['last_login_at'] ?? '—') ?></td></tr>
            <?php if ($student): ?>
            <tr><th>Student record</th><td><?= e($student['reg_number'] . ' — ' . $student['full_name']) ?></td></tr>
            <?php endif; ?>
            <?php if ($teacher): ?>
            <tr><th>Teacher record</th><td><?= e($teacher['staff_number'] . ' — ' . $teacher['full_name']) ?></td></tr>
            <?php endif; ?>
        </table></div>
        <?php if (($role === 'student' && !$student) || ($role === 'teacher' && !$teacher)): ?>
            <p class="muted mt">No <?= $role ?> record is linked to your account — ask the office to link it so you see your own data.</p>
        <?php endif; ?>
    </div>

    <div class="card">
        <h2>Change my password</h2>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="change_password">
            <div class="field"><label>Current password *</label>
                <input type="password" name="current_password" required></div>
            <div class="field"><label>New password * <span class="muted">(min 8 characters)</span></label>
                <input type="password" name="new_password" required minlength="8"></div>
            <div class="field"><label>Repeat new password *</label>
                <input type="password" name="confirm_password" required minlength="8"></div>
            <button class="btn" type="submit">Change password</button>
        </form>
    </div>
</div>

<?php layout_end(); ?>
