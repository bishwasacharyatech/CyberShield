<?php
require_once '../../includes/config.php';
requireAuth('admin');
require_once '../../includes/layout.php';

$db = getDB();
$levels = ['Critical', 'High', 'Medium', 'Info'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['rule_id'])) {
    $rid = (int) $_POST['rule_id'];
    $sev = in_array($_POST['severity'] ?? '', $levels, true) ? $_POST['severity'] : 'Medium';
    $threshold = max(1, min(1000, (int) ($_POST['threshold'] ?? 1)));
    $window = max(1, min(1440, (int) ($_POST['window_minutes'] ?? 5)));
    $active = isset($_POST['is_active']) ? 1 : 0;
    $u = $db->prepare('UPDATE siem_rules SET severity = ?, threshold = ?, window_minutes = ?, is_active = ? WHERE id = ?');
    $u->bind_param('siiii', $sev, $threshold, $window, $active, $rid);
    $u->execute();
    auditLog('UPDATE', 'SIEM', "Rule #{$rid}: {$sev}, threshold {$threshold}, window {$window}m, " . ($active ? 'on' : 'off'));
    header('Location: ' . BASE_URL . '/admin/siem/rules.php');
    exit;
}

$rules = $db->query('SELECT * FROM siem_rules ORDER BY id')->fetch_all(MYSQLI_ASSOC);

pageStart('Detection Rules', 'admin');
sidebar('admin', 'siem/rules');
?>

<div class="pg-title">Detection Rules</div>
<div class="pg-sub">An alert is raised when one IP reaches the threshold inside the time window. A rule that is off still logs events.</div>

<?php foreach ($rules as $rule): ?>
    <div class="card">
        <div class="ch"><span class="ct"><?= e($rule['name']) ?></span> <?= sevBadge($rule['severity']) ?></div>
        <div style="font-size:12px;color:var(--mu);margin-bottom:8px"><?= e($rule['description']) ?></div>
        <form method="POST" class="srchbar" style="margin:0">
            <input type="hidden" name="rule_id" value="<?= (int) $rule['id'] ?>">
            <label>Severity
                <select name="severity" class="srch-i">
                    <?php foreach ($levels as $l): ?><option <?= $rule['severity'] === $l ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
                </select>
            </label>
            <label>Threshold <input type="number" name="threshold" min="1" max="1000" value="<?= (int) $rule['threshold'] ?>" class="srch-i" style="width:80px"></label>
            <label>Window (min) <input type="number" name="window_minutes" min="1" max="1440" value="<?= (int) $rule['window_minutes'] ?>" class="srch-i" style="width:80px"></label>
            <label><input type="checkbox" name="is_active" <?= $rule['is_active'] ? 'checked' : '' ?>> On</label>
            <button class="btn btn-cy btn-sm">Save</button>
        </form>
    </div>
<?php endforeach; ?>

<?php pageEnd(); ?>
