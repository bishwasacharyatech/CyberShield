<?php
require_once 'includes/config.php';
requireAuth();

$id = (int) ($_GET['id'] ?? 0);
$s = getDB()->prepare('SELECT f.*, r.user_id, r.assigned_to, r.ticket_no FROM evidence_files f JOIN reports r ON r.id = f.report_id WHERE f.id = ?');
$s->bind_param('i', $id);
$s->execute();
$f = $s->get_result()->fetch_assoc();

$uid = (int) $_SESSION['uid'];
$role = $_SESSION['role'];
$allowed = $f && ($role === 'admin'
    || ($role === 'user' && (int) $f['user_id'] === $uid)
    || ($role === 'analyst' && (int) $f['assigned_to'] === $uid));

if (!$allowed) {
    siemEvent('access_violation', $_SESSION['uname'], "Blocked evidence download #{$id}");
    http_response_code(403);
    die('Access denied.');
}

$path = UPLOAD_DIR . basename($f['stored_name']);
if (!is_file($path)) {
    http_response_code(404);
    die('File not found.');
}

auditLog('DOWNLOAD', 'Evidence', "Downloaded evidence #{$id} from #{$f['ticket_no']}");

$name = preg_replace('/[^A-Za-z0-9._ -]/', '_', $f['original_name']);
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store');
readfile($path);
