<?php

function pageStart(string $title, string $role): void
{
    $rc = ['admin' => '#e0333f', 'analyst' => '#7c6ff2', 'user' => '#3b6fe8'][$role] ?? '#3b6fe8';
    $fn = e($_SESSION['fname'] ?? '');
    $base = BASE_URL;
    $unread = getUnread();
    $escTitle = e($title);

    // Auto-inject CSRF token into every POST form on the page
    $token = csrfToken();
    ob_start(function ($html) use ($token) {
        return preg_replace(
            '/(<form[^>]*method=["\']post["\'][^>]*>)/i',
            '$1<input type="hidden" name="csrf_token" value="' . $token . '">',
            $html
        );
    });

    echo '<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>' . $escTitle . ' — CyberShield</title>
    <link rel="stylesheet" href="' . BASE_URL . '/assets/style.css">
    <script src="' . BASE_URL . '/assets/theme.js"></script>
    <style>
        :root { --rc: ' . $rc . '; }
    </style>
</head>
<body>
    <div class="topbar">
        <button class="hamb" id="hambBtn" onclick="document.getElementById(\'sbEl\').classList.toggle(\'open\');document.getElementById(\'ovEl\').classList.toggle(\'show\')">☰</button>
        <div class="logo"><span class="c-cyber">Cyber</span><span class="c-shield">Shield</span></div>
        <span class="rpill">' . $role . '</span>
        <span class="dot" style="margin-left:4px"></span>
        <div class="ml" style="display:flex;align-items:center;gap:10px">
            <a href="' . $base . '/' . $role . '/notifications.php" class="notif-btn">
                🔔' . ($unread > 0 ? '<span class="nbadge">' . $unread . '</span>' : '') . '
            </a>
            <span style="font-size:13px;color:var(--mu)">👤 <strong style="color:var(--wh)">' . $fn . '</strong></span>
            <form method="post" action="' . $base . '/logout.php" style="margin:0"><button class="btn btn-gy btn-sm">🚪 Logout</button></form>
        </div>
    </div>
    <div class="overlay" id="ovEl" onclick="document.getElementById(\'sbEl\').classList.remove(\'open\');this.classList.remove(\'show\')"></div>
    <div class="wrap">';
}

function sidebar(string $role, string $active = ''): void
{
    $base = BASE_URL;
    $pendingAnalystReqs = ($role === 'admin') ? getPendingAnalystRequests() : 0;

    $links = [
        'user' => [
            ['dashboard', 'Dashboard'],
            ['report', 'Submit Report'],
            ['my-reports', 'My Reports'],
            ['apply-analyst', 'Apply as Analyst'],
            ['notifications', 'Notifications'],
            ['edit-profile', 'Edit Profile'],
            ['change-password', 'Change Password'],
        ],
        'analyst' => [
            ['dashboard', 'Dashboard'],
            ['assigned', 'My Cases'],
            ['notifications', 'Notifications'],
            ['edit-profile', 'Edit Profile'],
            ['change-password', 'Change Password'],
        ],
        'admin' => [
            ['dashboard', 'Dashboard'],
            ['notifications', 'Notifications'],
            ['reports', 'All Reports'],
            ['users', 'Manage Users'],
            ['analyst-requests', 'Analyst Requests'],
            ['assign', 'Assign Reports'],
            ['categories', 'Categories'],
            ['audit', 'Audit Trail'],
            ['siem/dashboard', 'SIEM Dashboard'],
            ['siem/logs', 'SIEM Logs'],
            ['siem/alerts', 'SIEM Alerts'],
            ['siem/rules', 'Detection Rules'],
            ['security', 'Security Overrides'],
        ],
    ];

    echo '<div class="sidebar" id="sbEl">
        <div class="sb-sec">📋 Menu</div>';

    foreach ($links[$role] ?? [] as $link) {
        [$page, $label] = $link;
        $href = $base . '/' . $role . '/' . $page . '.php';
        $activeClass = ($active === $page) ? ' active' : '';

        $badge = '';
        if ($page === 'analyst-requests' && $pendingAnalystReqs > 0) {
            $badge = ' <span class="nbadge" style="position:static;margin-left:6px">' . $pendingAnalystReqs . '</span>';
        }

        echo '<a href="' . $href . '" class="sb-a' . $activeClass . '">'
            . $label . $badge .
        '</a>';
    }

    echo '<div class="sb-bot">
            <form method="post" action="' . $base . '/logout.php" style="margin:0"><button class="sb-a" style="background:none;border:0;width:100%;text-align:left;cursor:pointer;font:inherit">🚪 Logout</button></form>
        </div>
    </div>
    <div class="content">';
}

function pageEnd(): void
{
    echo '</div></div>
    <footer class="global-footer" style="margin-top:30px; border-top:1px solid var(--bd); padding:16px; text-align:center; font-size:0.8rem; color:var(--mu);">
        <p>&copy; 2026 CyberShield — Cybersecurity Incident Management System</p>
    </footer>
    </body></html>';
}