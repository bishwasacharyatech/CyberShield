<?php
require_once 'includes/config.php';

// Logout only by POST with a valid token
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}
csrfCheck();

if (!empty($_SESSION['uid'])) {
    $clientIp = $_SERVER['REMOTE_ADDR'] ?? '0';
    auditLog('LOGOUT', 'Auth', "Logged out from {$clientIp}");
}

// Clear session variables
$_SESSION = [];

// Delete the session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Destroy the session
session_destroy();

header('Location: ' . BASE_URL . '/login.php');
exit;