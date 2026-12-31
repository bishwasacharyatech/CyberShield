<?php
require_once '../../includes/config.php';
requireAuth('admin');
require_once '../../includes/layout.php';

$db = getDB();

$stats = $db->query("
    SELECT
        (SELECT COUNT(*) FROM siem_logs WHERE rule_id IS NOT NULL) AS events,
        (SELECT COUNT(*) FROM siem_alerts) AS alerts,
        (SELECT COUNT(*) FROM siem_alerts WHERE severity = 'Critical') AS critical,
        (SELECT COUNT(*) FROM siem_alerts WHERE severity = 'High') AS high,
        (SELECT COUNT(*) FROM siem_alerts WHERE severity = 'Medium') AS medium,
        (SELECT COUNT(*) FROM siem_alerts WHERE status <> 'Resolved') AS unresolved
")->fetch_assoc();

$events = $db->query('SELECT * FROM siem_logs WHERE rule_id IS NOT NULL ORDER BY id DESC LIMIT 10')->fetch_all(MYSQLI_ASSOC);

$alerts = $db->query('SELECT * FROM siem_alerts ORDER BY id DESC LIMIT 6')->fetch_all(MYSQLI_ASSOC);

pageStart('SIEM Dashboard', 'admin');
sidebar('admin', 'siem/dashboard');
?>

<div class="pg-title">SIEM Dashboard</div>
<div class="pg-sub">Security events and alerts across the platform (all time).</div>

<div class="grid g4">
    <?php foreach ([['Total Events','events','m-cy'], ['Total Alerts','alerts','m-pu'], ['Critical Alerts','critical','m-re'],
                    ['High Alerts','high','m-am'], ['Medium Alerts','medium','m-cy'], ['Unresolved','unresolved','m-re']] as [$label, $key, $class]): ?>
        <div class="metric <?= $class ?>">
            <div class="m-lbl"><?= $label ?></div>
            <div class="m-val"><?= (int) $stats[$key] ?></div>
        </div>
    <?php endforeach; ?>
</div>

<div class="card">
    <div class="ch">
        <span class="ct">Recent Alerts</span>
        <a href="<?= BASE_URL ?>/admin/siem/alerts.php" class="btn btn-gy btn-sm">All alerts →</a>
    </div>
    <?php foreach ($alerts as $a): ?>
        <div style="display:flex;gap:10px;align-items:center;padding:8px 0;border-bottom:1px solid var(--bd)">
            <?= sevBadge($a['severity']) ?>
            <a style="flex:1;font-size:12px;color:var(--wh)" href="<?= BASE_URL ?>/admin/siem/alerts.php?id=<?= (int) $a['id'] ?>"><?= e($a['message']) ?></a>
            <span style="font-size:11px;color:var(--mu)"><?= e($a['status']) ?> · <?= timeAgo($a['created_at']) ?></span>
        </div>
    <?php endforeach; ?>
    <?php if (!$alerts): ?><div>No alerts yet</div><?php endif; ?>
</div>

<div class="card">
    <div class="ch">
        <span class="ct">Recent Security Events</span>
        <a href="<?= BASE_URL ?>/admin/siem/logs.php" class="btn btn-gy btn-sm">All logs →</a>
    </div>
    <div class="tw">
        <table>
            <thead><tr><th>Time</th><th>Event</th><th>User</th><th>Attempted Input</th><th>IP</th><th>Severity</th></tr></thead>
            <tbody>
                <?php foreach ($events as $row): ?>
                    <tr>
                        <td><?= e(substr($row['created_at'], 0, 16)) ?></td>
                        <td><?= e($row['event_type']) ?></td>
                        <td><?= ($row['user_id'] ? e($row['username']) : 'Unknown / Unauthenticated') ?></td>
                        <td><?= e($row['attempted_input'] ?? '-') ?></td>
                        <td><?= e($row['ip_address']) ?></td>
                        <td><?= sevBadge($row['severity']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$events): ?>
                    <tr><td colspan="6">No events yet</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php pageEnd(); ?>
