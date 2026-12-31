<?php
require_once '../../includes/config.php';
requireAuth('admin');
require_once '../../includes/layout.php';

$db = getDB();
$statuses = ['New', 'Acknowledged', 'Resolved'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['alert_id'])) {
    $aid = (int) $_POST['alert_id'];
    $status = $_POST['status'] ?? '';
    $note = trim($_POST['note'] ?? '');
    if (in_array($status, $statuses, true)) {
        $u = $db->prepare('UPDATE siem_alerts SET status = ?, note = ? WHERE id = ?');
        $u->bind_param('ssi', $status, $note, $aid);
        $u->execute();
        auditLog('UPDATE', 'SIEM', "Alert #{$aid} set to {$status}");
    }
    header('Location: ' . BASE_URL . '/admin/siem/alerts.php?id=' . $aid);
    exit;
}

$open = null;
if (!empty($_GET['id'])) {
    $id = (int) $_GET['id'];
    $s = $db->prepare('SELECT a.*, r.name AS rule_name, l.username, l.user_id, l.attempted_input, l.event_type, l.created_at AS event_time
        FROM siem_alerts a LEFT JOIN siem_rules r ON r.id = a.rule_id LEFT JOIN siem_logs l ON l.id = a.log_id WHERE a.id = ?');
    $s->bind_param('i', $id);
    $s->execute();
    $open = $s->get_result()->fetch_assoc();
}

$fstat = $_GET['status'] ?? '';
$sql = 'SELECT a.*, r.name AS rule_name, l.username, l.user_id, l.attempted_input FROM siem_alerts a LEFT JOIN siem_rules r ON r.id = a.rule_id LEFT JOIN siem_logs l ON l.id = a.log_id';
if (in_array($fstat, $statuses, true)) $sql .= " WHERE a.status = '{$fstat}'"; // value is from the fixed list
$alerts = $db->query($sql . ' ORDER BY a.id DESC LIMIT 100')->fetch_all(MYSQLI_ASSOC);

pageStart('SIEM Alerts', 'admin');
sidebar('admin', 'siem/alerts');
?>

<div class="pg-title">Security Alerts</div>
<div class="pg-sub">Latest <?= count($alerts) ?> alert(s)</div>

<?php if ($open): ?>
<div class="card">
    <div class="ch"><span class="ct">Alert #<?= (int) $open['id'] ?> — <?= e($open['rule_name']) ?></span> <?= sevBadge($open['severity']) ?></div>
    <p><?= e($open['message']) ?></p>
    <p style="font-size:12px;color:var(--mu)">
        IP: <?= e($open['ip_address']) ?> · User: <?= ($open['user_id'] ? e($open['username']) : 'Unknown / Unauthenticated') ?> · Attempted input: <?= e($open['attempted_input'] ?? '-') ?> · Event: <?= e($open['event_type']) ?> at <?= e($open['event_time']) ?><br>
        Created: <?= e($open['created_at']) ?> · Status: <?= e($open['status']) ?>
    </p>
    <form method="POST">
        <input type="hidden" name="alert_id" value="<?= (int) $open['id'] ?>">
        <div class="fg">
            <label class="fl">Investigation note</label>
            <textarea name="note" class="fi" rows="3"><?= e($open['note']) ?></textarea>
        </div>
        <div class="fg">
            <label class="fl">Status</label>
            <select name="status" class="fi">
                <?php foreach ($statuses as $st): ?>
                    <option <?= $open['status'] === $st ? 'selected' : '' ?>><?= $st ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="btn btn-cy btn-sm">Save</button>
    </form>
</div>
<?php endif; ?>

<form method="GET" class="srchbar">
    <select name="status" class="srch-i">
        <option value="">All</option>
        <?php foreach ($statuses as $st): ?>
            <option <?= $fstat === $st ? 'selected' : '' ?>><?= $st ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-cy btn-sm">Filter</button>
</form>

<div class="card">
    <div class="tw">
        <table>
            <thead><tr><th>ID</th><th>Rule</th><th>IP</th><th>User</th><th>Attempted Input</th><th>Description</th><th>Severity</th><th>Created</th><th>Status</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($alerts as $a): ?>
                    <tr>
                        <td><?= (int) $a['id'] ?></td>
                        <td><?= e($a['rule_name']) ?></td>
                        <td><?= e($a['ip_address']) ?></td>
                        <td><?= ($a['user_id'] ? e($a['username']) : 'Unknown / Unauthenticated') ?></td>
                        <td><?= e($a['attempted_input'] ?? '-') ?></td>
                        <td><?= e($a['message']) ?></td>
                        <td><?= sevBadge($a['severity']) ?></td>
                        <td><?= e(substr($a['created_at'], 0, 16)) ?></td>
                        <td><?= e($a['status']) ?></td>
                        <td><a class="btn btn-gy btn-sm" href="<?= BASE_URL ?>/admin/siem/alerts.php?id=<?= (int) $a['id'] ?>">Open</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$alerts): ?>
                    <tr><td colspan="10">No alerts found</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php pageEnd(); ?>
