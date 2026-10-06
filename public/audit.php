<?php
/**
 * audit.php — read-only audit trail (admin only), filterable by
 * action, entity, user and date range.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('audit');

$controller = new App\Controllers\AuditController(db());
$options = $controller->filterOptions();

$filters = [
    'action'   => trim($_GET['action'] ?? ''),
    'entity'   => trim($_GET['entity'] ?? ''),
    'username' => trim($_GET['username'] ?? ''),
    'from'     => trim($_GET['from'] ?? ''),
    'to'       => trim($_GET['to'] ?? ''),
];
$logs = $controller->index($filters, 200);

require __DIR__ . '/partials/layout.php';
layout_start('Audit Log', 'audit');
?>

<div class="card">
    <h2>Filters</h2>
    <form class="filters" method="get">
        <div class="field"><label>Action</label>
            <select name="action">
                <option value="">— all —</option>
                <?php foreach ($options['actions'] as $a): ?>
                    <option value="<?= e($a) ?>"<?= $a === $filters['action'] ? ' selected' : '' ?>><?= e($a) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="field"><label>Entity</label>
            <select name="entity">
                <option value="">— all —</option>
                <?php foreach ($options['entities'] as $en): ?>
                    <option value="<?= e($en) ?>"<?= $en === $filters['entity'] ? ' selected' : '' ?>><?= e($en) ?></option>
                <?php endforeach; ?>
            </select></div>
        <div class="field"><label>Username contains</label>
            <input type="text" name="username" value="<?= e($filters['username']) ?>"></div>
        <div class="field"><label>From</label>
            <input type="date" name="from" value="<?= e($filters['from']) ?>"></div>
        <div class="field"><label>To</label>
            <input type="date" name="to" value="<?= e($filters['to']) ?>"></div>
        <button class="btn" type="submit">Filter</button>
        <a class="btn btn-outline" href="audit.php">Reset</a>
    </form>
</div>

<div class="card">
    <h2>Trail (latest <?= count($logs) ?>)</h2>
    <?php if (!$logs): ?><p class="empty">No entries match these filters.</p><?php else: ?>
    <div class="table-wrap"><table>
        <tr><th>When</th><th>User</th><th>Action</th><th>Entity</th><th>Details</th><th>IP</th></tr>
        <?php foreach ($logs as $log): ?>
        <tr>
            <td><?= e($log['created_at']) ?></td>
            <td><?= e($log['username'] ?? 'system') ?></td>
            <td><span class="badge
                <?php
                    $badge = 'badge-info';
                    if (str_starts_with($log['action'], 'delete')) { $badge = 'badge-danger'; }
                    elseif (str_starts_with($log['action'], 'create') || $log['action'] === 'backup_create') { $badge = 'badge-success'; }
                    elseif ($log['action'] === 'login_failed' || $log['action'] === 'access_denied') { $badge = 'badge-warning'; }
                    elseif (str_starts_with($log['action'], 'update')) { $badge = 'badge-C'; }
                ?>"><?= e($log['action']) ?></span></td>
            <td><?= e($log['entity']) ?><?= $log['entity_id'] !== null ? ' #' . (int) $log['entity_id'] : '' ?></td>
            <td><?= e($log['details'] ?? '') ?></td>
            <td><?= e($log['ip_address'] ?? '—') ?></td>
        </tr>
        <?php endforeach; ?>
    </table></div>
    <?php endif; ?>
</div>

<?php layout_end(); ?>
