<?php
/**
 * sms_logs.php — SMS outbox from the sms_logs table (admin/registrar).
 * Every send attempt (sent / failed / skipped) is recorded by
 * SmsService; storage/logs/sms.log remains a file mirror.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('sms_logs');

$statusFilter = in_array($_GET['status'] ?? '', ['sent', 'failed', 'skipped'], true) ? $_GET['status'] : '';

$sql = 'SELECT sl.*, u.username AS sent_by_name
        FROM sms_logs sl
        LEFT JOIN users u ON u.id = sl.sent_by';
$params = [];
if ($statusFilter !== '') {
    $sql .= ' WHERE sl.status = :status';
    $params['status'] = $statusFilter;
}
$sql .= ' ORDER BY sl.id DESC LIMIT 100';
$stmt = db()->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$counts = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
foreach (db()->query('SELECT status, COUNT(*) c FROM sms_logs GROUP BY status')->fetchAll() as $r) {
    $counts[$r['status']] = (int) $r['c'];
}
$total = array_sum($counts);

require __DIR__ . '/partials/layout.php';
layout_start('SMS Log', 'sms_logs');
?>

<div class="stat-grid">
    <div class="stat"><span class="icon"><?= sms_icon('bell', 28) ?></span><div><div class="num"><?= $total ?></div><div class="lbl">Total messages</div></div></div>
    <div class="stat"><span class="icon"><?= sms_icon('check-circle', 28, 'icon-success') ?></span><div><div class="num"><?= $counts['sent'] ?></div><div class="lbl">Sent</div></div></div>
    <div class="stat"><span class="icon"><?= sms_icon('x-circle', 28, 'icon-danger') ?></span><div><div class="num"><?= $counts['failed'] ?></div><div class="lbl">Failed</div></div></div>
    <div class="stat"><span class="icon"><?= sms_icon('info', 28, 'icon-warning') ?></span><div><div class="num"><?= $counts['skipped'] ?></div><div class="lbl">Skipped</div></div></div>
</div>

<div class="card">
    <h2>Recent messages (latest 100)</h2>
    <form class="filters" method="get">
        <div class="field"><label>Status</label>
            <select name="status" onchange="this.form.submit()">
                <option value="">All</option>
                <?php foreach (['sent', 'failed', 'skipped'] as $s): ?>
                    <option value="<?= $s ?>"<?= $statusFilter === $s ? ' selected' : '' ?>><?= ucfirst($s) ?></option>
                <?php endforeach; ?>
            </select></div>
        <noscript><button class="btn" type="submit">Filter</button></noscript>
    </form>
    <?php if (!$logs): ?><p class="empty">No SMS recorded yet.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>When</th><th>To</th><th>Message</th><th>Driver</th><th>Status</th><th>Error</th><th>By</th></tr>
        <?php foreach ($logs as $l): ?>
        <tr>
            <td><?= e($l['created_at']) ?></td>
            <td><?= e($l['phone_to']) ?></td>
            <td><?= e(mb_substr((string) $l['message'], 0, 80)) . (mb_strlen((string) $l['message']) > 80 ? '…' : '') ?></td>
            <td><code><?= e($l['driver']) ?></code></td>
            <td><span class="badge badge-<?= $l['status'] === 'sent' ? 'success' : ($l['status'] === 'failed' ? 'danger' : 'warning') ?>">
                <?= e(ucfirst($l['status'])) ?></span></td>
            <td class="muted"><?= e($l['error'] ?? '') ?></td>
            <td><?= e($l['sent_by_name'] ?? '—') ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
