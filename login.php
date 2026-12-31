<?php
require_once 'includes/config.php';

if (!empty($_SESSION['uid'])) {
    header('Location: ' . BASE_URL . '/' . $_SESSION['role'] . '/dashboard.php');
    exit;
}

$err = '';
if (isset($_GET['timeout'])) {
    $err = 'Session expired. Please login again.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfCheck();
    $un = trim($_POST['username'] ?? '');
    $pw = $_POST['password'] ?? '';
    scanInput(['username' => $un]);

    if ($un === '' || $pw === '') {
        $err = 'Please enter both username and password.';
    } elseif (isIpBlocked()) {
        $err = 'Too many failed attempts from your network. Try again in ' . LOCK_MINUTES . ' minutes.';
        siemEvent('blocked_ip', 'guest', 'Login attempt from a blocked IP', $un);
    } else {
        $db = getDB();
        $stmt = $db->prepare('SELECT * FROM users WHERE username = ? OR email = ?');
        $stmt->bind_param('ss', $un, $un);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();

        // Always key the lock counter by the real username
        $lockKey = $user ? $user['username'] : $un;

        // Spend the same time on unknown names, so timing does not reveal accounts
        if (!$user) password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12]);

        if (isAccountLocked($lockKey)) {
            $err = 'This account is locked after too many failed logins. Try again in ' . LOCK_MINUTES . ' minutes.';
            siemEvent('account_locked', 'guest', 'Login attempt on a locked login name', $un);
        } elseif ($user && password_verify($pw, $user['password']) && $user['status'] === 'active') {
            session_regenerate_id(true);
            $_SESSION['uid']   = $user['id'];
            $_SESSION['uname'] = $user['username'];
            $_SESSION['fname'] = $user['full_name'];
            $_SESSION['role']  = $user['role'];
            $_SESSION['last_activity'] = time();
            $_SESSION['pwh'] = hash('sha256', $user['password']);

            $ip = $_SERVER['REMOTE_ADDR'] ?? '0';
            clearFails($lockKey);
            logAttempt($lockKey, true);
            auditLog('LOGIN', 'Auth', "Successful login from {$ip}");

            header('Location: ' . BASE_URL . '/' . $user['role'] . '/dashboard.php');
            exit;
        } else {
            logAttempt($lockKey, false);
            auditLog('LOGIN_FAILED', 'Auth', "Failed login for '{$lockKey}'");
            siemEvent('failed_login', 'guest', 'Failed login', $un);
            checkBruteForce($un);
            blockIpIfNeeded($lockKey, $un);
            $err = 'Invalid username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — CyberShield</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css">
    <script src="<?= BASE_URL ?>/assets/theme.js"></script>
</head>
<body class="auth-body">

<main class="auth-card">
    <header class="brand-header">
        <a href="<?= BASE_URL ?>/landing.php" class="brand-logo-link">
            <div class="brand-logo">
                <span class="c-cyber">Cyber</span><span class="c-shield">Shield</span>
            </div>
        </a>
        <div class="brand-subtitle">Authorized Personnel Only</div>
    </header>

    <?php if ($err): ?>
        <div class="alert-error">
            <span>⚠ <?= e($err) ?></span>
        </div>
    <?php endif; ?>

    <form method="POST" action="">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <div class="form-group">
            <label for="username">Username or Email</label>
            <input type="text" id="username" name="username" placeholder="Enter username or email" required autofocus value="<?= e($_POST['username'] ?? '') ?>">
        </div>

        <div class="form-group password-group">
            <label for="password">Password</label>
            <div style="position:relative;">
                <input type="password" id="password" name="password" placeholder="Enter password" required>
                <button type="button" id="togglePassword"
                        style="position:absolute; right:10px; top:50%; transform:translateY(-50%);
                               background:none; border:none; color:#9ca3af; cursor:pointer; font-size:18px;">
                    👁️
                </button>
            </div>
        </div>

        <button type="submit" class="btn-submit">🔐 Sign In</button>
    </form>

    <hr class="divider">

    <footer class="auth-footer">
        New here? <a href="<?= BASE_URL ?>/register.php">Create an account</a>
    </footer>
</main>

<div class="theme-switch-fixed">
    <div class="theme-switch-wrap">
        <input type="checkbox" id="themeSwitch" class="theme-switch">
        <label for="themeSwitch" class="theme-switch-label" title="Toggle dark / light mode">
            <span class="theme-icon-dark">🌙</span>
            <span class="theme-icon-light">☀️</span>
            <span class="theme-switch-knob"></span>
        </label>
    </div>
</div>

<script>
    const togglePassword = document.getElementById('togglePassword');
    const password = document.getElementById('password');
    if (togglePassword && password) {
        togglePassword.addEventListener('click', function() {
            const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
            password.setAttribute('type', type);
            this.textContent = type === 'password' ? '👁️' : '🙈';
        });
    }
</script>

</body>
</html>