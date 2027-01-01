<?php
require_once '../includes/config.php';
requireAuth('admin');
require_once '../includes/layout.php';

$db = getDB();
$uid = (int) $_SESSION['uid'];

// Do not mark everything read just because the page was opened.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_all_read'])) {
    $markRead = $db->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
    $markRead->bind_param('i', $uid);
    $markRead->execute();
    header('Location: ' . BASE_URL . '/admin/notifications.php');
    exit;
}

$stmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? AND message NOT LIKE '[SIEM]%' ORDER BY id DESC LIMIT 100");
$stmt->bind_param('i', $uid);
$stmt->execute();
$notifications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$siemStmt = $db->prepare("SELECT * FROM notifications WHERE user_id = ? AND message LIKE '[SIEM]%' ORDER BY id DESC LIMIT 100");
$siemStmt->bind_param('i', $uid);
$siemStmt->execute();
$siemNotifications = $siemStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$alerts = $db->query("SELECT a.*, r.name AS rule_name FROM siem_alerts a LEFT JOIN siem_rules r ON r.id = a.rule_id ORDER BY a.id DESC LIMIT 50")->fetch_all(MYSQLI_ASSOC);
$events = $db->query("SELECT l.*, r.name AS rule_name FROM siem_logs l LEFT JOIN siem_rules r ON r.id = l.rule_id WHERE l.rule_id IS NOT NULL ORDER BY l.id DESC LIMIT 30")->fetch_all(MYSQLI_ASSOC);
$unreadActivity = (int) $db->query("SELECT COUNT(*) c FROM notifications WHERE user_id = {$uid} AND is_read = 0 AND message NOT LIKE '[SIEM]%'")->fetch_assoc()['c'];
$unreadSiem = (int) $db->query("SELECT COUNT(*) c FROM notifications WHERE user_id = {$uid} AND is_read = 0 AND message LIKE '[SIEM]%'")->fetch_assoc()['c'];
$newAlerts = (int) $db->query("SELECT COUNT(*) c FROM siem_alerts WHERE status = 'New'")->fetch_assoc()['c'];

pageStart('Notifications', 'admin');
sidebar('admin', 'notifications');
?>

<div class="pg-title">Admin Notifications &amp; Security Events</div>
<div class="pg-sub">Application activity and SIEM security monitoring are shown separately.</div>

<div class="grid g4" style="margin-bottom:16px">
    <div class="metric m-cy"><div class="m-lbl">Unread Activity</div><div class="m-val"><?= $unreadActivity ?></div></div>
    <div class="metric m-re"><div class="m-lbl">Unread SIEM Notifications</div><div class="m-val"><?= $unreadSiem ?></div></div>
    <div class="metric m-re"><div class="m-lbl">New SIEM Alerts</div><div class="m-val"><?= $newAlerts ?></div></div>
    <div class="metric m-pu"><div class="m-lbl">Recent SIEM Events</div><div class="m-val"><?= count($events) ?></div></div>
</div>

<div class="card">
    <div class="ch">
        <span class="ct">🔔 Application Activity</span>
        <?php if (($unreadActivity + $unreadSiem) > 0): ?>
            <form method="POST" style="margin:0"><button class="btn btn-gy btn-sm" name="mark_all_read" value="1">Mark all notifications as read</button></form>
        <?php endif; ?>
    </div>
    <?php if ($notifications): ?>
        <?php foreach ($notifications as $notif): ?>
            <div style="display:flex;gap:12px;padding:12px 0;border-bottom:1px solid var(--bd);align-items:flex-start;<?= empty($notif['is_read']) ? 'background:var(--bg3);padding-left:8px;padding-right:8px;' : '' ?>">
                <span style="font-size:20px;flex-shrink:0">🔔</span>
                <div style="flex:1">
                    <div style="font-size:13px;color:var(--wh);margin-bottom:4px"><?= e($notif['message']) ?></div>
                    <div style="font-size:11px;color:var(--mu)"><?= e(substr($notif['created_at'], 0, 16)) ?> — <?= e(timeAgo($notif['created_at'])) ?><?= empty($notif['is_read']) ? ' · Unread' : ' · Read' ?></div>
                </div>
                <?php if (!empty($notif['report_id'])): ?>
                    <a href="<?= BASE_URL ?>/admin/assign.php?id=<?= (int) $notif['report_id'] ?>" class="btn btn-gy btn-sm">View Report</a>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div style="text-align:center;padding:28px;color:var(--mu)">No application activity notifications yet.</div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="ch"><span class="ct">🚨 SIEM Notifications</span></div>
    <?php if ($siemNotifications): ?>
        <?php foreach ($siemNotifications as $notif): ?>
            <div style="display:flex;gap:12px;padding:12px 0;border-bottom:1px solid var(--bd);align-items:flex-start;<?= empty($notif['is_read']) ? 'background:var(--bg3);padding-left:8px;padding-right:8px;' : '' ?>">
                <span style="font-size:20px;flex-shrink:0">🛡️</span>
                <div style="flex:1">
                    <div style="font-size:13px;color:var(--wh);margin-bottom:4px"><?= e($notif['message']) ?></div>
                    <div style="font-size:11px;color:var(--mu)"><?= e(substr($notif['created_at'], 0, 16)) ?> — <?= e(timeAgo($notif['created_at'])) ?><?= empty($notif['is_read']) ? ' · Unread' : ' · Read' ?></div>
                </div>
                <a href="<?= BASE_URL ?>/admin/siem/logs.php" class="btn btn-gy btn-sm">View SIEM Logs</a>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div style="text-align:center;padding:28px;color:var(--mu)">No SIEM notifications yet.</div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="ch"><span class="ct">🛡️ SIEM Alerts</span><a href="<?= BASE_URL ?>/admin/siem/alerts.php" class="btn btn-gy btn-sm">Open SIEM Alerts →</a></div>
    <?php if ($alerts): ?>
        <?php foreach ($alerts as $alert): ?>
            <div style="padding:12px 0;border-bottom:1px solid var(--bd)">
                <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
                    <strong style="color:var(--wh)">Alert #<?= (int) $alert['id'] ?> — <?= e($alert['rule_name'] ?? 'Security event') ?></strong>
                    <?= sevBadge($alert['severity']) ?>
                    <?= statusBadge($alert['status']) ?>
                    <a href="<?= BASE_URL ?>/admin/siem/alerts.php?id=<?= (int) $alert['id'] ?>" class="btn btn-gy btn-sm" style="margin-left:auto">Investigate</a>
                </div>
                <div style="font-size:13px;margin-top:6px;color:var(--tx)"><?= e($alert['message']) ?></div>
                <div style="font-size:11px;color:var(--mu);margin-top:4px">IP: <?= e($alert['ip_address']) ?> · <?= e($alert['created_at']) ?></div>
            </div>
        <?php endforeach; ?>
    <?php else: ?>
        <div style="text-align:center;padding:28px;color:var(--mu)">No SIEM alerts recorded.</div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="ch"><span class="ct">📡 Recent SIEM Security Events</span><a href="<?= BASE_URL ?>/admin/siem/logs.php" class="btn btn-gy btn-sm">View all logs →</a></div>
    <?php if ($events): ?>
        <div class="tw"><table>
            <thead><tr><th>Event</th><th>Severity</th><th>User</th><th>IP</th><th>Details</th><th>Time</th></tr></thead>
            <tbody>
            <?php foreach ($events as $event): ?>
                <tr>
                    <td><?= e($event['rule_name'] ?? $event['event_type']) ?></td>
                    <td><?= sevBadge($event['severity']) ?></td>
                    <td><?= e($event['username']) ?></td>
                    <td><?= e($event['ip_address']) ?></td>
                    <td><?= e($event['message']) ?></td>
                    <td><?= e($event['created_at']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php else: ?>
        <div style="text-align:center;padding:28px;color:var(--mu)">No SIEM security events recorded.</div>
    <?php endif; ?>
</div>

<?php pageEnd(); ?>
