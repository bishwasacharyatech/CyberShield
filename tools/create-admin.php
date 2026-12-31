<?php
// Command line only:  php tools/create-admin.php
// Creates an admin, or resets the password if that admin already exists.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../includes/config.php';

function ask($q) { echo $q; return trim((string) fgets(STDIN)); }

$user  = ask('Admin username: ');
$email = ask('Admin email: ');
$pass  = ask('Password (min 10 characters, shown as you type): ');
if ($user === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 10) {
    exit("Invalid input. Nothing changed.\n");
}
$hash = password_hash($pass, PASSWORD_BCRYPT, ['cost' => 12]);
$db = getDB();
$s = $db->prepare('SELECT id, role FROM users WHERE username = ?');
$s->bind_param('s', $user);
$s->execute();
$row = $s->get_result()->fetch_assoc();
if ($row && $row['role'] !== 'admin') exit("That username belongs to a non-admin. Nothing changed.\n");
if ($row) {
    $s = $db->prepare('UPDATE users SET password = ? WHERE id = ?');
    $s->bind_param('si', $hash, $row['id']);
    $s->execute();
    echo "Password updated.\n";
} else {
    $s = $db->prepare("INSERT INTO users (full_name, email, username, password, role) VALUES ('System Admin', ?, ?, ?, 'admin')");
    $s->bind_param('sss', $email, $user, $hash);
    $s->execute();
    echo "Admin created.\n";
}
