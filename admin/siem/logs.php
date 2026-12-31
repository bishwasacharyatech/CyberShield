<?php
require_once '../../includes/config.php';
requireAuth('admin');
require_once '../../includes/layout.php';

$db = getDB();
$get = fn($k) => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
$f = [];
foreach (['ip', 'username', 'event', 'severity', 'from', 'to'] as $k) $f[$k] = $get($k);

$where = [];
$params = [];
$types = '';
$add = function ($cond, $value) use (&$where, &$params, &$types) {
    $where[] = $cond;
    $params[] = $value;
    $types .= 's';
};
if ($f['ip'] !== '')       $add('ip_address = ?', $f['ip']);
if ($f['username'] !== '') { // matches the account or what was typed
    $where[] = '(username LIKE ? OR attempted_input LIKE ?)';
    $like = '%' . $f['username'] . '%';
    array_push($params, $like, $like);
    $types .= 'ss';
}
if ($f['event'] !== '')    $add('event_type = ?', $f['event']);
if ($f['severity'] !== '') $add('severity = ?', $f['severity']);
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['from'])) $add('created_at >= ?', $f['from'] . ' 00:00:00');
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['to']))   $add('created_at <= ?', $f['to'] . ' 23:59:59');
// Default view shows threats only; routine activity is under "All activity"
$view = $get('view') === 'all' ? 'all' : '';
if (!$view) $where[] = 'rule_id IS NOT NULL';
$cond = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$run = function ($sql) use ($db, $params, $types) {
    $s = $db->prepare($sql);
    if ($params) $s->bind_param($types, ...$params);
    $s->execute();
    return $s->get_result();
};
$perPage = 25;
$total = (int) $run('SELECT COUNT(*) c FROM siem_logs' . $cond)->fetch_assoc()['c'];
$pages = max(1, (int) ceil($total / $perPage));
$page = min($pages, max(1, (int) $get('page')));
$offset = ($page - 1) * $perPage;
$logs = $run("SELECT * FROM siem_logs{$cond} ORDER BY id DESC LIMIT {$perPage} OFFSET {$offset}")->fetch_all(MYSQLI_ASSOC);
$eventTypes = $db->query('SELECT DISTINCT event_type FROM siem_logs ORDER BY event_type')->fetch_all(MYSQLI_ASSOC);

$link = fn($p) => BASE_URL . '/admin/siem/logs.php?' . http_build_query(array_filter($f + ['view' => $view], 'strlen') + ['page' => $p]);

pageStart('SIEM Logs', 'admin');
sidebar('admin', 'siem/logs');
?>

<div class="pg-title">Security Logs</div>
<div class="pg-sub"><?= $total ?> event(s) found</div>

<form method="GET" class="srchbar">
    <select name="view" class="srch-i">
        <option value="">Security events</option>
        <option value="all" <?= $view === 'all' ? 'selected' : '' ?>>All activity</option>
    </select>
    <input type="text" name="ip" value="<?= e($f['ip']) ?>" placeholder="IP address" class="srch-i">
    <input type="text" name="username" value="<?= e($f['username']) ?>" placeholder="User or attempted input" class="srch-i">
    <select name="event" class="srch-i">
        <option value="">All events</option>
        <?php foreach ($eventTypes as $t): ?>
            <option <?= $f['event'] === $t['event_type'] ? 'selected' : '' ?>><?= e($t['event_type']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="severity" class="srch-i">
        <option value="">All severity</option>
        <?php foreach (['Critical', 'High', 'Medium', 'Info'] as $sev): ?>
            <option <?= $f['severity'] === $sev ? 'selected' : '' ?>><?= $sev ?></option>
        <?php endforeach; ?>
    </select>
    <input type="date" name="from" value="<?= e($f['from']) ?>" class="srch-i" title="From date">
    <input type="date" name="to" value="<?= e($f['to']) ?>" class="srch-i" title="To date">
    <button type="submit" class="btn btn-cy btn-sm">Filter</button>
    <a href="<?= BASE_URL ?>/admin/siem/logs.php" class="btn btn-gy btn-sm">Reset</a>
</form>

<div class="card">
    <div class="tw">
        <table>
            <thead><tr><th>Time</th><th>Severity</th><th>Event</th><th>User</th><th>Attempted Input</th><th>IP</th><th>Message</th></tr></thead>
            <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?= e(substr($log['created_at'], 0, 16)) ?></td>
                        <td><?= sevBadge($log['severity']) ?></td>
                        <td><?= e($log['event_type']) ?></td>
                        <td><?= ($log['user_id'] ? e($log['username']) : 'Unknown / Unauthenticated') ?></td>
                        <td><?= e($log['attempted_input'] ?? '-') ?></td>
                        <td><?= e($log['ip_address']) ?></td>
                        <td><?= e($log['message']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$logs): ?>
                    <tr><td colspan="7">No logs found</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div style="display:flex;gap:10px;align-items:center;margin-top:12px">
        <?php if ($page > 1): ?><a class="btn btn-gy btn-sm" href="<?= e($link($page - 1)) ?>">← Newer</a><?php endif; ?>
        <span style="font-size:12px;color:var(--mu)">Page <?= $page ?> of <?= $pages ?></span>
        <?php if ($page < $pages): ?><a class="btn btn-gy btn-sm" href="<?= e($link($page + 1)) ?>">Older →</a><?php endif; ?>
    </div>
</div>

<?php pageEnd(); ?>
