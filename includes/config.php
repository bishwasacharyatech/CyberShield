<?php
// ─── Database ───────────────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'cybershield');
define('BASE_URL', '/CYBERSHIELD');
define('UPLOAD_DIR', __DIR__ . '/../uploads/');

// ─── Login protection ──────────────────────────────────────────
define('MAX_ACCOUNT_FAILS', 5);
define('MAX_IP_FAILS', 10);
define('LOCK_MINUTES', 15);

// ─── Session timeout ───────────────────────────────────────────
define('SESSION_TIMEOUT', 1800);

// ─── Session cookie + start ────────────────────────────────────
ini_set('session.gc_maxlifetime', SESSION_TIMEOUT);
ini_set('session.use_strict_mode', '1');

// Never show PHP errors to visitors (they reveal server paths). See the PHP error log.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
set_exception_handler(function ($e) {
    error_log('[APP] ' . $e);
    if (!headers_sent()) http_response_code(500);
    echo 'Something went wrong. Please go back and try again.';
});
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => !empty($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// ─── Security headers ──────────────────────────────────────────
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
}

// ─── Database connection ───────────────────────────────────────
function getDB() {
    static $c = null;
    if ($c === null) {
        try {
            $c = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
            $c->set_charset('utf8mb4');
        } catch (mysqli_sql_exception $e) {
            error_log('[DB] ' . $e->getMessage());
            http_response_code(500);
            die('Database connection failed. Check that MySQL is running and the settings in includes/config.php.');
        }
    }
    return $c;
}

// ─── Temporary IP block ────────────────────────────────────────
function isLocalIp($ip) {
    return in_array($ip, ['127.0.0.1', '::1'], true);
}

// Called after a failed login: 5 fails on one username or 10 overall from this IP
function blockIpIfNeeded($username, $attempted) {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0';
    if (isLocalIp($ip)) return;
    if (failsByUser($username) < MAX_ACCOUNT_FAILS && failsByIp($ip) < MAX_IP_FAILS) return;
    try {
        $s = getDB()->prepare('REPLACE INTO ip_blocks (ip_address, blocked_until) VALUES (?, NOW() + INTERVAL ' . LOCK_MINUTES . ' MINUTE)');
        $s->bind_param('s', $ip);
        $s->execute();
        siemEvent('blocked_ip', 'guest', 'IP blocked for ' . LOCK_MINUTES . ' minutes after failed logins', $attempted);
    } catch (mysqli_sql_exception $e) {
        error_log('[IPBLOCK] ' . $e->getMessage());
    }
}

// At most one log row per minute, so a blocked IP cannot flood the database
function recentlyLoggedBlock($ip) {
    $s = getDB()->prepare("SELECT 1 FROM siem_logs WHERE ip_address = ? AND message = 'Login attempt from a blocked IP' AND created_at > (NOW() - INTERVAL 1 MINUTE) LIMIT 1");
    $s->bind_param('s', $ip);
    $s->execute();
    return (bool) $s->get_result()->fetch_row();
}

function enforceIpBlock() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0';
    if (PHP_SAPI === 'cli' || isLocalIp($ip)) return;
    try {
        $s = getDB()->prepare('SELECT TIMESTAMPDIFF(SECOND, NOW(), blocked_until) AS left_s FROM ip_blocks WHERE ip_address = ? AND blocked_until > NOW()');
        $s->bind_param('s', $ip);
        $s->execute();
        $row = $s->get_result()->fetch_assoc();
    } catch (mysqli_sql_exception $e) {
        error_log('[IPBLOCK] ' . $e->getMessage()); // e.g. migration not run yet
        return;
    }
    if (!$row) return;
    // Record who was tried if a blocked IP still submits the login form
    if (is_string($_POST['username'] ?? null) && !recentlyLoggedBlock($ip)) {
        siemEvent('blocked_ip', 'guest', 'Login attempt from a blocked IP', trim($_POST['username']));
    }
    http_response_code(403);
    header('Retry-After: ' . max(1, (int) $row['left_s']));
    die('Access from your network is temporarily blocked after too many failed logins. Try again later.');
}

// ─── CSRF ──────────────────────────────────────────────────────
function csrfToken() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrfCheck() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    $sent  = $_POST['csrf_token'] ?? '';
    $known = $_SESSION['csrf'] ?? '__no_token_yet__';
    if (!is_string($sent) || $sent === '' || !hash_equals($known, $sent)) {
        auditLog('CSRF_BLOCKED', 'Security', 'POST blocked, missing or wrong token on ' . ($_SERVER['REQUEST_URI'] ?? ''));
        siemEvent('csrf_blocked', $_SESSION['uname'] ?? 'guest', 'POST blocked on ' . ($_SERVER['REQUEST_URI'] ?? ''));
        http_response_code(403);
        die('Invalid request (security token missing or wrong). Go back, refresh the page and try again.');
    }
}

// Runs for every page that loads this file
enforceIpBlock();

// ─── Auth guard ────────────────────────────────────────────────
function requireAuth($role = null) {
    if (empty($_SESSION['uid'])) {
        if ($role !== null) {
            siemEvent('access_violation', 'guest', 'Guest tried to open a ' . $role . ' page: ' . ($_SERVER['REQUEST_URI'] ?? ''));
        }
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }

    // Idle timeout
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > SESSION_TIMEOUT) {
        session_unset();
        session_destroy();
        header('Location: ' . BASE_URL . '/login.php?timeout=1');
        exit;
    }
    $_SESSION['last_activity'] = time();

    // Re-check the account so suspensions and role changes apply at once
    $st = getDB()->prepare('SELECT role, status, password FROM users WHERE id = ?');
    $st->bind_param('i', $_SESSION['uid']);
    $st->execute();
    $acct = $st->get_result()->fetch_assoc();
    // A password change signs out every other session of that account
    if ($acct && !isset($_SESSION['pwh'])) $_SESSION['pwh'] = hash('sha256', $acct['password']);
    if (!$acct || $acct['status'] !== 'active' || !hash_equals($_SESSION['pwh'], hash('sha256', $acct['password']))) {
        session_unset();
        session_destroy();
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
    $_SESSION['role'] = $acct['role'];

    // CSRF on every POST
    csrfCheck();

    // Attack pattern scan
    scanInput($_POST);
    scanInput($_GET);

    // Role check
    if ($role && $_SESSION['role'] !== $role) {
        siemEvent('access_violation', $_SESSION['uname'] ?? 'guest', "{$_SESSION['role']} tried to open a {$role} page: " . ($_SERVER['REQUEST_URI'] ?? ''));
        header('Location: ' . BASE_URL . '/' . $_SESSION['role'] . '/dashboard.php');
        exit;
    }
}

// ─── Audit log ─────────────────────────────────────────────────
function auditLog($a, $m, $d, $reportId = null) {
    $ro = $_SESSION['role'] ?? 'unknown';
    $uid = $_SESSION['uid'] ?? null;
    $un = $_SESSION['uname'] ?? 'guest';
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0';
    $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);

    $db = getDB();
    $s = $db->prepare('INSERT INTO audit_logs (user_id, username, role, action, module, description, ip_address, user_agent) VALUES (?,?,?,?,?,?,?,?)');
    $s->bind_param('isssssss', $uid, $un, $ro, $a, $m, $d, $ip, $ua);
    $s->execute();

    // Notify every active administrator about successful data-changing actions.
    // Page views and routine authentication events are deliberately excluded.
    $notifyActions = ['CREATE', 'UPDATE', 'DELETE', 'APPROVE', 'REJECT', 'ASSIGN', 'UNLOCK', 'UPLOAD', 'REGISTER', 'LOCKOUT'];
    if (in_array(strtoupper((string) $a), $notifyActions, true)) {
        try {
            notifyAdmins('[Activity] ' . $un . ' (' . $ro . ') — ' . $m . ': ' . $d, $reportId);
        } catch (Throwable $e) {
            error_log('[NOTIFICATION] ' . $e->getMessage());
        }
    }

    // Copy normal activity into the SIEM log (failures are logged by their own rules)
    if ($a === 'LOGIN_FAILED' || $a === 'CSRF_BLOCKED') return;
    try {
        $type = substr($m . ': ' . $a, 0, 100);
        $l = $db->prepare("INSERT INTO siem_logs (severity, event_type, user_id, username, ip_address, message) VALUES ('Info',?,?,?,?,?)");
        $l->bind_param('sisss', $type, $uid, $un, $ip, $d);
        $l->execute();
    } catch (Throwable $e) {
        error_log('[SIEM] ' . $e->getMessage());
    }
}

// ─── Escape ────────────────────────────────────────────────────
function e($s) {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

// ─── Ticket number ─────────────────────────────────────────────
function genTicket() {
    return 'CS-' . strtoupper(bin2hex(random_bytes(4)));
}

// ─── Badges ────────────────────────────────────────────────────
function sevBadge($s) {
    $colors = ['Critical'=>'#e0333f', 'High'=>'#f2a93c', 'Medium'=>'#3b6fe8', 'Low'=>'#22c55e'];
    $c = $colors[$s] ?? '#5c7291';
    return "<span style='background:{$c}18;color:{$c};padding:3px 10px;border-radius:4px;font-size:11px;font-weight:700;border:1px solid {$c}33'>{$s}</span>";
}

function statusBadge($s) {
    $m = [
        'New' => '#3b6fe8', 'Assigned' => '#7c6ff2', 'Under Review' => '#f2a93c',
        'In Progress' => '#f2751a', 'Resolved' => '#22c55e', 'Closed' => '#5c7291',
        'active' => '#22c55e', 'suspended' => '#e0333f'
    ];
    $c = $m[$s] ?? '#5c7291';
    return "<span style='background:{$c}18;color:{$c};padding:3px 10px;border-radius:4px;font-size:11px;font-weight:700;border:1px solid {$c}44'>{$s}</span>";
}

// ─── Upload validation (hardened) ──────────────────────────────
function validateUpload($file) {
    $allowed   = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'txt', 'doc', 'docx'];
    $dangerous = ['php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'phar', 'exe', 'sh', 'bat', 'cmd', 'js', 'vbs', 'jar', 'pl', 'py', 'asp', 'aspx', 'cgi', 'html', 'htm'];
    $max  = 5 * 1024 * 1024;
    $name = $file['name'];
    $un   = $_SESSION['uname'] ?? 'guest';
    if (!is_string($name) || $file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'err' => 'Upload failed. The file may be too large.'];
    }

    // Filename XSS scan (SIEM only)
    if (preg_match('/<script|\bon[a-z]+\s*=|javascript:/i', $name)) {
        siemEvent('xss', $un, "XSS pattern in uploaded filename '{$name}'");
    }

    // 1. Dangerous extension anywhere between the dots
    $parts = explode('.', strtolower($name));
    array_shift($parts);
    foreach ($parts as $part) {
        if (in_array($part, $dangerous, true)) {
            siemEvent('dangerous_upload', $un, "Blocked upload '{$name}' (contains .{$part})");
            return ['ok' => false, 'err' => 'This file type is not allowed for security reasons.'];
        }
    }

    if ($file['size'] > $max) return ['ok' => false, 'err' => 'File too large. Max 5MB.'];

    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed)) return ['ok' => false, 'err' => 'Allowed types: ' . implode(', ', $allowed)];

    // 2. Real MIME type must match extension
    $real = 'application/octet-stream';
    if (!empty($file['tmp_name']) && is_file($file['tmp_name']) && function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $real = finfo_file($fi, $file['tmp_name']);
        finfo_close($fi);

        $okTypes = [
            'jpg'  => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png'  => ['image/png'],
            'gif'  => ['image/gif'],
            'pdf'  => ['application/pdf'],
            'txt'  => ['text/plain', 'application/x-empty'],
            'doc'  => ['application/msword', 'application/vnd.ms-office', 'application/CDFV2'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
        ];
        if (!in_array($real, $okTypes[$ext] ?? [])) {
            siemEvent('file_mismatch', $un, "File '{$name}' is named .{$ext} but its real type is {$real}");
            return ['ok' => false, 'err' => 'The file content does not match its extension.'];
        }
    }

    return ['ok' => true, 'ext' => $ext, 'mime' => $real];
}

// ─── Notifications ─────────────────────────────────────────────
function addNotif($uid, $rid, $msg) {
    $db = getDB();
    $uid = (int) $uid;
    $s = $db->prepare('INSERT INTO notifications (user_id, report_id, message) VALUES (?,?,?)');
    $s->bind_param('iis', $uid, $rid, $msg);
    $s->execute();
}

// Send one application-activity notification to every active administrator.
function notifyAdmins($message, $reportId = null) {
    $db = getDB();
    $admins = $db->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetch_all(MYSQLI_ASSOC);
    foreach ($admins as $admin) {
        addNotif((int) $admin['id'], $reportId, $message);
    }
}

function getUnread() {
    if (empty($_SESSION['uid'])) return 0;
    $db = getDB();
    $uid = (int) $_SESSION['uid'];
    $r = $db->prepare('SELECT COUNT(*) c FROM notifications WHERE user_id=? AND is_read=0');
    $r->bind_param('i', $uid);
    $r->execute();
    $count = (int) ($r->get_result()->fetch_assoc()['c'] ?? 0);

    // The bell counts unread notification records only. SIEM alerts have their own
    // status (New / Acknowledged / Resolved) and are shown separately on the page.
    return $count;
}

function getPendingAnalystRequests() {
    $db = getDB();
    $r = $db->query("SELECT COUNT(*) c FROM analyst_requests WHERE status = 'pending'");
    return $r->fetch_assoc()['c'] ?? 0;
}

function timeAgo($dt) {
    $d = time() - strtotime($dt);
    if ($d < 60) return $d . 's ago';
    if ($d < 3600) return floor($d / 60) . 'm ago';
    if ($d < 86400) return floor($d / 3600) . 'h ago';
    return floor($d / 86400) . 'd ago';
}

// ─── User-Agent parsing ────────────────────────────────────────
function parseUserAgent($ua, $asString = true) {
    if (empty($ua)) {
        return $asString ? 'Unknown' : ['browser' => 'Unknown', 'os' => 'Unknown', 'device' => 'Unknown'];
    }
    $browser = 'Unknown';
    if (stripos($ua, 'Firefox') !== false) $browser = 'Firefox';
    elseif (stripos($ua, 'Chrome') !== false && stripos($ua, 'Edg') === false && stripos($ua, 'OPR') === false) $browser = 'Chrome';
    elseif (stripos($ua, 'Safari') !== false && stripos($ua, 'Chrome') === false && stripos($ua, 'Android') === false) $browser = 'Safari';
    elseif (stripos($ua, 'Edge') !== false || stripos($ua, 'Edg') !== false) $browser = 'Edge';
    elseif (stripos($ua, 'Opera') !== false || stripos($ua, 'OPR') !== false) $browser = 'Opera';
    elseif (stripos($ua, 'MSIE') !== false || stripos($ua, 'Trident') !== false) $browser = 'IE';
    elseif (stripos($ua, 'SamsungBrowser') !== false) $browser = 'Samsung Internet';

    $os = 'Unknown';
    if (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false || stripos($ua, 'iPod') !== false) $os = 'iOS';
    elseif (stripos($ua, 'Android') !== false) $os = 'Android';
    elseif (stripos($ua, 'Windows') !== false) $os = 'Windows';
    elseif (stripos($ua, 'Mac OS X') !== false || stripos($ua, 'Macintosh') !== false) $os = 'macOS';
    elseif (stripos($ua, 'Ubuntu') !== false) $os = 'Ubuntu';
    elseif (stripos($ua, 'Linux') !== false) $os = 'Linux';

    $device = 'Desktop';
    if (stripos($ua, 'Mobile') !== false) {
        $device = 'Mobile';
        if (stripos($ua, 'iPad') !== false || stripos($ua, 'Tablet') !== false) $device = 'Tablet';
    } elseif (stripos($ua, 'iPad') !== false || stripos($ua, 'Tablet') !== false) $device = 'Tablet';
    elseif (stripos($ua, 'Android') !== false && stripos($ua, 'Mobile') === false) $device = 'Tablet';

    if ($asString) return $browser . ' / ' . $os . ' / ' . $device;
    return ['browser' => $browser, 'os' => $os, 'device' => $device];
}

function getDeviceCode($ua) {
    if (empty($ua)) return '';
    if (preg_match('/Android [\d.]+;\s*([^;)]+)/', $ua, $m)) return trim($m[1]);
    if (preg_match('/(iPhone|iPad|iPod)/', $ua, $m)) return $m[1];
    if (preg_match('/Windows NT ([\d.]+)/', $ua, $m)) {
        $ver = ['10.0'=>'10/11', '6.3'=>'8.1', '6.2'=>'8', '6.1'=>'7', '6.0'=>'Vista'][$m[1]] ?? $m[1];
        return 'Windows ' . $ver;
    }
    if (preg_match('/Mac OS X ([\d_]+)/', $ua, $m)) return 'macOS ' . str_replace('_', '.', $m[1]);
    if (stripos($ua, 'Ubuntu') !== false) return 'Ubuntu';
    if (stripos($ua, 'Linux') !== false) return 'Linux';
    return '';
}

// ─── Login protection ──────────────────────────────────────────
function logAttempt($username, $success) {
    $db = getDB();
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0';
    $ok = $success ? 1 : 0;
    $s = $db->prepare('INSERT INTO login_attempts (username, ip_address, success) VALUES (?,?,?)');
    $s->bind_param('ssi', $username, $ip, $ok);
    $s->execute();
}

// Counted per username AND IP, so a stranger cannot lock someone else out
function failsByUser($username) {
    $db = getDB();
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0';
    $s = $db->prepare('SELECT COUNT(*) c FROM login_attempts WHERE username = ? AND ip_address = ? AND success = 0 AND cleared = 0 AND created_at > (NOW() - INTERVAL ' . LOCK_MINUTES . ' MINUTE)');
    $s->bind_param('ss', $username, $ip);
    $s->execute();
    return (int) $s->get_result()->fetch_assoc()['c'];
}

function failsByIp($ip) {
    $db = getDB();
    $s = $db->prepare('SELECT COUNT(*) c FROM login_attempts WHERE ip_address = ? AND success = 0 AND cleared = 0 AND created_at > (NOW() - INTERVAL ' . LOCK_MINUTES . ' MINUTE)');
    $s->bind_param('s', $ip);
    $s->execute();
    return (int) $s->get_result()->fetch_assoc()['c'];
}

function isAccountLocked($username) {
    return failsByUser($username) >= MAX_ACCOUNT_FAILS;
}

function isIpBlocked() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0';

    if (isLocalIp($ip)) {
        return false;
    }

    return failsByIp($ip) >= MAX_IP_FAILS;
}
function clearFails($username) {
    $db = getDB();
    $s = $db->prepare('UPDATE login_attempts SET cleared = 1 WHERE username = ? AND success = 0');
    $s->bind_param('s', $username);
    $s->execute();
}

// ─── SIEM ──────────────────────────────────────────────────────
// Brute force = N failed logins from one IP inside the rule's time window
function checkBruteForce($attempted) {
    $db = getDB();
    $rule = $db->query("SELECT threshold, window_minutes FROM siem_rules WHERE code = 'brute_force'")->fetch_assoc();
    if (!$rule) return;
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0';
    $min = (int) $rule['window_minutes'];
    $s = $db->prepare('SELECT COUNT(*) c FROM login_attempts WHERE ip_address = ? AND success = 0 AND cleared = 0 AND created_at > (NOW() - INTERVAL ? MINUTE)');
    $s->bind_param('si', $ip, $min);
    $s->execute();
    $fails = (int) $s->get_result()->fetch_assoc()['c'];
    if ($fails >= (int) $rule['threshold']) {
        siemEvent('brute_force', 'guest', "{$fails} failed logins from this IP in {$min} minutes", $attempted);
    }
}

// $attempted = what someone typed at login. It is never treated as who they are.
function siemEvent($code, $username, $message, $attempted = null) {
    try {
        $db = getDB();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0';
        // Drop query strings so tokens or payloads are not stored
        $message = mb_substr(preg_replace('/\?\S*/', '', $message), 0, 500);
        $username = mb_substr($username, 0, 100);
        $attempted = $attempted === null ? null : mb_substr($attempted, 0, 100);

        $s = $db->prepare('SELECT * FROM siem_rules WHERE code = ?');
        $s->bind_param('s', $code);
        $s->execute();
        $rule = $s->get_result()->fetch_assoc();
        if (!$rule) return;

        // 1. Always write a log
        $l = $db->prepare('INSERT INTO siem_logs (rule_id, severity, event_type, user_id, username, ip_address, message, attempted_input) VALUES (?,?,?,?,?,?,?,?)');
        $userId = $_SESSION['uid'] ?? null;
        $l->bind_param('ississss', $rule['id'], $rule['severity'], $rule['name'], $userId, $username, $ip, $message, $attempted);
        $l->execute();
        $logId = $db->insert_id;

        // Every SIEM security event is also an Admin notification, even when the
        // detection rule is inactive or its alert threshold has not yet been reached.
        // The SIEM log remains the source record; the notification is only the alerting surface.
        try {
            notifyAdmins('[SIEM][' . $rule['severity'] . '] ' . $rule['name'] . ': ' . $message);
        } catch (Throwable $notifyError) {
            error_log('[SIEM NOTIFICATION] ' . $notifyError->getMessage());
        }

        // 2. Rule off = log + Admin notification, but no SIEM alert.
        if (!$rule['is_active']) return;

        $min = (int) $rule['window_minutes'];

        // 3. Threshold (brute_force is already counted in checkBruteForce)
        if ($code !== 'brute_force' && $rule['threshold'] > 1) {
            $c = $db->prepare('SELECT COUNT(*) c FROM siem_logs WHERE rule_id = ? AND ip_address = ? AND created_at > (NOW() - INTERVAL ? MINUTE)');
            $c->bind_param('isi', $rule['id'], $ip, $min);
            $c->execute();
            if ((int) $c->get_result()->fetch_assoc()['c'] < $rule['threshold']) return;
        }

        // 4. Dedup: one open alert per rule + IP per time window
        $d = $db->prepare("SELECT id FROM siem_alerts WHERE rule_id = ? AND ip_address = ? AND status <> 'Resolved' AND created_at > (NOW() - INTERVAL ? MINUTE)");
        $d->bind_param('isi', $rule['id'], $ip, $min);
        $d->execute();
        if ($d->get_result()->num_rows > 0) return;

        $text = $rule['name'] . ': ' . $message;
        $a = $db->prepare('INSERT INTO siem_alerts (rule_id, log_id, ip_address, severity, message) VALUES (?,?,?,?,?)');
        $a->bind_param('iisss', $rule['id'], $logId, $ip, $rule['severity'], $text);
        $a->execute();
    } catch (Throwable $e) {
        error_log('[SIEM] code=' . $code . ' error=' . $e->getMessage());
    }
}

function scanInput($fields) {
    $un = $_SESSION['uname'] ?? 'guest';
    $page = strtok($_SERVER['REQUEST_URI'] ?? '', '?');
    $skipFields = ['password','pw','pass','passwd','pwd','new_password','old_password','confirm_password','password_confirm'];

    array_walk_recursive($fields, function ($value, $name) use ($un, $skipFields, $page) {
        if (!is_string($value) || $value === '') return;
        if (in_array(strtolower((string) $name), $skipFields, true)) return;

        $decoded = urldecode(urldecode($value));

        // SQL injection: match attack shapes, not ordinary words like "select" or "update"
        $sqli = '/\bunion\s+(all\s+)?select\b'
              . '|[\'"]\s*(or|and)\s+[\'"]?\w+[\'"]?\s*=\s*[\'"]?\w+'
              . '|\b(or|and)\s+(\d+)\s*=\s*\g{-1}\b'
              . '|[\'"]\s*(;|--|#)'
              . '|;\s*(drop|truncate|alter)\s+(table|database)\b'
              . '|\b(sleep|benchmark|extractvalue|updatexml|load_file)\s*\(\s*[\d\'"@]'
              . '|\bwaitfor\s+delay\s+[\'"]'
              . '|\bselect\s+(\*|@@\w+)\s*(from\b|$)/i';
        if (preg_match($sqli, $decoded)) {
            siemEvent('sql_injection', $un, "SQL injection pattern in field '{$name}' on {$page}");
        }

        // XSS
        if (preg_match(
            '/<script|<iframe|<svg|<object|<embed|<applet|<meta|<link\s+rel=["\']?import|srcdoc\s*=|\bon[a-z]+\s*=|javascript:|vbscript:|data:text\/html|<\s*img[^>]+src\s*=\s*["\']?x/i',
            $value
        )) {
            siemEvent('xss', $un, "XSS pattern in field '{$name}' on {$page}");
        }

        // Path traversal
        if (strpos($decoded, '../') !== false
            || strpos($decoded, '..\\') !== false
            || preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)#', $decoded)
            || preg_match('#^(/etc/|/proc/|/var/|/root/|/home/|C:\\\\|php://|file://|phar://|zip://|data://)#i', $decoded)
        ) {
            siemEvent('path_traversal', $un, "Path traversal pattern in field '{$name}' on {$page}");
        }
    });
}
?>