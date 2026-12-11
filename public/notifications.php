<?php
/**
 * notifications.php — inbox for everyone; compose form for
 * admins & registrars. Read/delete per message.
 */
require __DIR__ . '/../bootstrap.php';

$permissions = new App\Middleware\PermissionMiddleware(auth());
$permissions->handle('notifications');

$controller = new App\Controllers\NotificationController(db());
$user = auth()->user();
$userId = (int) $user['id'];

$canSend = $permissions->allows('users') || $user['role'] === 'registrar';

// SMS SERVICE layer — opt-in checkbox shows only when SMS is enabled in config/sms.php.
$smsEnabled = function_exists('sms') ? sms()->enabled() : false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'send' && $canSend) {
        try {
            $result = $controller->send(
                trim($_POST['target'] ?? ''),
                trim($_POST['title'] ?? ''),
                trim($_POST['message'] ?? ''),
                $_POST['type'] ?? 'info',
                $userId,
                isset($_POST['send_sms']) // also deliver via the SMS SERVICE layer
            );
        } catch (\PDOException $e) {
            flash('Database error: ' . $e->getMessage(), 'error');
            redirect('notifications.php');
        } catch (\InvalidArgumentException $e) {
            flash($e->getMessage(), 'error');
            redirect('notifications.php');
        }
        $msg = $result['ok'] ? 'Notification sent.' : 'Pick a valid recipient.';
        if ($result['sms'] !== null) {
            $msg .= ' ' . $result['sms'];
        }
        flash($msg, $result['ok'] ? 'success' : 'error');
    } elseif ($action === 'read' && !empty($_POST['id'])) {
        $controller->markRead((int) $_POST['id'], $userId);
        flash('Marked as read.');
    } elseif ($action === 'read_all') {
        flash('Marked ' . $controller->markAllRead($userId) . ' notifications as read.');
    } elseif ($action === 'delete' && !empty($_POST['id'])) {
        $controller->destroy((int) $_POST['id'], $userId);
        flash('Notification deleted.', 'warning');
    }
    redirect('notifications.php');
}

$inbox = $controller->inbox($userId, $user['role']);
$unread = $controller->unreadCount($userId);

// Recipient picker: all users except myself (admins/registrar may broadcast).
$recipients = (new App\Models\User(db()))->all('username ASC');

require __DIR__ . '/partials/layout.php';
layout_start('Notifications', 'notifications');
?>

<?php if ($canSend): ?>
<div class="card">
    <h2>Send a notification</h2>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="send">
        <div class="form-grid">
            <div class="field"><label>Recipient *</label>
                <select name="target" required>
                    <option value="">— choose —</option>
                    <optgroup label="Broadcast to role">
                        <?php foreach (App\Middleware\PermissionMiddleware::roles() as $role => $label): ?>
                            <option value="role:<?= e($role) ?>">All <?= e($label) ?>s</option>
                        <?php endforeach; ?>
                    </optgroup>
                    <optgroup label="Single user">
                        <?php foreach ($recipients as $r): if ((int) $r['id'] === $userId) continue; ?>
                            <option value="user:<?= (int) $r['id'] ?>">
                                <?= e($r['username'] . ' (' . ucfirst($r['role']) . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </optgroup>
                </select></div>
            <div class="field"><label>Type</label>
                <select name="type">
                    <?php foreach (['info', 'success', 'warning', 'danger'] as $t): ?>
                        <option value="<?= $t ?>"><?= ucfirst($t) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="field" style="grid-column: 1 / -1"><label>Title *</label>
                <input type="text" name="title" required maxlength="150"></div>
            <div class="field" style="grid-column: 1 / -1"><label>Message *</label>
                <textarea name="message" rows="3" required></textarea></div>
        </div>
        <?php if ($smsEnabled): ?>
        <label class="mt"><input type="checkbox" name="send_sms" value="1"> Also send as SMS (to the recipient's phone on file)</label>
        <?php endif; ?>
        <button class="btn" type="submit">Send</button>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <h2>Inbox (<?= count($inbox) ?> · <?= $unread ?> unread)</h2>
    <?php if ($unread > 0): ?>
    <form class="inline mb" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="read_all">
        <button class="btn btn-outline btn-sm" type="submit">Mark all as read</button>
    </form>
    <?php endif; ?>
    <?php if (!$inbox): ?><p class="empty">Nothing here yet.</p><?php endif; ?>
    <?php foreach ($inbox as $n): ?>
    <div class="notification-item <?= $n['is_read'] ? '' : 'unread' ?>">
        <h3>
            <span class="badge badge-<?= e($n['type']) ?>"><?= e(ucfirst($n['type'])) ?></span>
            <?= e($n['title']) ?>
            <?php if (!$n['is_read']): ?><span class="badge badge-info">new</span><?php endif; ?>
        </h3>
        <div class="meta">
            From <?= e($n['author_name'] ?? 'system') ?> · <?= e($n['created_at']) ?>
            <?= $n['recipient_role'] ? ' · broadcast to ' . e(ucfirst($n['recipient_role'])) : '' ?>
        </div>
        <p><?= nl2br(e($n['message'])) ?></p>
        <div class="mt">
            <?php if (!$n['is_read']): ?>
            <form class="inline" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="read">
                <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                <button class="btn btn-sm btn-outline" type="submit">Mark as read</button>
            </form>
            <?php endif; ?>
            <form class="inline" method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                <button class="btn btn-sm btn-danger" type="submit">Delete</button>
            </form>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<?php layout_end(); ?>
