<?php
require_once '../includes/config.php';
requireAuth('admin');
require_once '../includes/layout.php';

$db = getDB();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['unlock_user'])) {
        $name = trim($_POST['unlock_user']);
        $u = $db->prepare('UPDATE login_attempts SET cleared = 1 WHERE username = ? AND success = 0');
        $u->bind_param('s', $name);
        $u->execute();
        auditLog('UNLOCK', 'Security', "Unlocked account '{$name}'");
        siemEvent('manual_unlock', $_SESSION['uname'], "Admin unlocked account '{$name}'");
        $msg = "Account '{$name}' unlocked.";
    } elseif (isset($_POST['unblock_ip'])) {
        $blockedIp = trim($_POST['unblock_ip']);
        $u = $db->prepare('UPDATE login_attempts SET cleared = 1 WHERE ip_address = ? AND success = 0');
        $u->bind_param('s', $blockedIp);
        $u->execute();
        $d = $db->prepare('DELETE FROM ip_blocks WHERE ip_address = ?');
        $d->bind_param('s', $blockedIp);
        $d->execute();
        auditLog('UNLOCK', 'Security', "Unblocked IP {$blockedIp}");
        siemEvent('manual_unlock', $_SESSION['uname'], "Admin unblocked IP {$blockedIp}");
        $msg = "IP {$blockedIp} unblocked.";
    }
}

// Only registered accounts are listed. Unknown names are still counted at login,
// so the login page behaves the same whether or not an account exists.
$lockedUsers = $db->query("
    SELECT a.username, a.ip_address, COUNT(*) AS fails, MAX(a.created_at) AS last_try
    FROM login_attempts a
    JOIN users u ON u.username = a.username
    WHERE a.success = 0 AND a.cleared = 0 AND a.created_at > (NOW() - INTERVAL " . LOCK_MINUTES . " MINUTE)
    GROUP BY a.username, a.ip_address
    HAVING fails >= " . MAX_ACCOUNT_FAILS . "
    ORDER BY last_try DESC
")->fetch_all(MYSQLI_ASSOC);

$blockedIps = $db->query("
    SELECT b.ip_address, b.blocked_until,
        (SELECT COUNT(*) FROM login_attempts l WHERE l.ip_address = b.ip_address AND l.success = 0 AND l.cleared = 0) AS fails
    FROM ip_blocks b
    WHERE b.blocked_until > NOW()
    ORDER BY b.blocked_until DESC
")->fetch_all(MYSQLI_ASSOC);

pageStart('Security Overrides', 'admin');
sidebar('admin', 'security');
?>

<div class="pg-title">Locked Accounts &amp; Blocked IPs</div>
<div class="pg-sub">Locks and blocks end by themselves after <?= LOCK_MINUTES ?> minutes. Use this page to clear one sooner.</div>

<?php if ($msg): ?>
    <div class="flash-ok">✅ <?= e($msg) ?></div>
<?php endif; ?>

<div class="card">
    <div class="ch">
        <span class="ct">🔒 Locked Accounts (<?= count($lockedUsers) ?>)</span>
    </div>
    <?php if ($lockedUsers): ?>
        <div class="tw">
            <table>
                <thead>
                    <tr><th>Username</th><th>Failed Attempts</th><th>Last Attempt</th><th></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($lockedUsers as $row): ?>
                        <tr>
                            <td style="font-family:monospace;color:var(--cy)"><?= e($row['username']) ?></td>
                            <td><?= (int) $row['fails'] ?></td>
                            <td style="font-size:12px;color:var(--mu)"><?= e(substr($row['last_try'], 0, 16)) ?></td>
                            <td>
                                <form method="POST" style="display:inline">
                                    <input type="hidden" name="unlock_user" value="<?= e($row['username']) ?>">
                                    <button class="btn btn-gr btn-sm">Unlock Now</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div style="text-align:center;padding:30px;color:var(--mu)">No locked accounts</div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="ch">
        <span class="ct">🚫 Blocked IPs (<?= count($blockedIps) ?>)</span>
    </div>
    <?php if ($blockedIps): ?>
        <div class="tw">
            <table>
                <thead>
                    <tr><th>IP Address</th><th>Failed Attempts</th><th>Blocked Until</th><th></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($blockedIps as $row): ?>
                        <tr>
                            <td style="font-family:monospace;color:var(--cy)"><?= e($row['ip_address']) ?></td>
                            <td><?= (int) $row['fails'] ?></td>
                            <td style="font-size:12px;color:var(--mu)"><?= e(substr($row['blocked_until'], 0, 16)) ?></td>
                            <td>
                                <form method="POST" style="display:inline">
                                    <input type="hidden" name="unblock_ip" value="<?= e($row['ip_address']) ?>">
                                    <button class="btn btn-gr btn-sm">Unblock Now</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div style="text-align:center;padding:30px;color:var(--mu)">No blocked IPs</div>
    <?php endif; ?>
</div>

<?php pageEnd(); ?>