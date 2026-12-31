<?php
require_once 'includes/config.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Terms and Conditions — CyberShield</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css">
    <script src="<?= BASE_URL ?>/assets/theme.js"></script>
</head>
<body class="auth-body">

<main class="container">

    <div class="terms-header">
        <div class="brand-logo" style="font-size:22px; margin-bottom:4px;">
            <span class="c-cyber">Cyber</span><span class="c-shield">Shield</span>
        </div>
        <h1>Terms of Service</h1>
        <p>Last updated: August 2026</p>
        <span class="badge">📜 Legal Agreement</span>
    </div>

    <div class="term-section">
        <h2><span class="num">1.</span> Acceptance of Terms</h2>
        <p>By creating an account or using CyberShield ("the Platform"), you agree to be bound by these Terms and Conditions. If you do not agree, please do not use the Platform.</p>
    </div>

    <div class="term-section">
        <h2><span class="num">2.</span> Purpose &amp; Scope</h2>
        <p>CyberShield is a cybersecurity incident management platform designed for academic and organizational use. It enables users to:</p>
        <ul>
            <li><strong>Report</strong> cybersecurity incidents, vulnerabilities, and fraud.</li>
            <li><strong>Track</strong> the investigation lifecycle of reports.</li>
            <li><strong>Monitor</strong> security events through the audit and SIEM systems.</li>
        </ul>
    </div>

    <div class="term-section">
        <h2><span class="num">3.</span> User Accounts</h2>
        <ul>
            <li><strong>Accurate Information:</strong> You must provide truthful and complete information during registration.</li>
            <li><strong>Account Security:</strong> You are responsible for maintaining the confidentiality of your password.</li>
            <li><strong>One Account:</strong> Users are permitted one active account unless otherwise approved.</li>
            <li><strong>Lockout:</strong> Accounts are locked for 15 minutes after 5 failed login attempts.</li>
        </ul>
    </div>

    <div class="term-section">
        <h2><span class="num">4.</span> Data Privacy &amp; Evidence</h2>
        <ul>
            <li><strong>Confidentiality:</strong> All reports, evidence, and communications are strictly confidential.</li>
            <li><strong>Data Retention:</strong> Reports and evidence are retained for audit purposes.</li>
            <li><strong>No Sharing:</strong> You may not share, distribute, or publish any report content without explicit permission.</li>
        </ul>
    </div>

    <div class="term-section">
        <h2><span class="num">5.</span> Prohibited Activities</h2>
        <ul>
            <li>Submit false, misleading, or fraudulent reports.</li>
            <li>Access, modify, or delete data belonging to other users.</li>
            <li>Upload malicious files (viruses, malware, scripts).</li>
            <li>Attempt to bypass security controls, CSRF protection, or login restrictions.</li>
            <li>Inject malicious input (SQL injection, XSS, path traversal) into any form field.</li>
        </ul>
    </div>

    <div class="term-section">
        <h2><span class="num">6.</span> Account Termination</h2>
        <ul>
            <li><strong>By User:</strong> You may delete your account by contacting an Administrator.</li>
            <li><strong>By Platform:</strong> Accounts that violate these terms may be suspended or terminated without notice.</li>
        </ul>
    </div>

    <div class="term-section">
        <h2><span class="num">7.</span> Limitation of Liability</h2>
        <p>CyberShield is provided "as-is" for academic and demonstration purposes. Use of the Platform is at your own risk.</p>
    </div>

    <div class="term-section">
        <h2><span class="num">8.</span> Changes to Terms</h2>
        <p>These terms may be updated at any time without prior notice. Continued use constitutes acceptance of the revised terms.</p>
    </div>

    <div class="term-section">
        <h2><span class="num">9.</span> Governing Law</h2>
        <p>These terms are governed by the laws of Nepal. Any disputes shall be resolved in the courts of Kathmandu, Nepal.</p>
    </div>

    <div class="terms-footer">
        <a href="javascript:history.back()" class="back-btn">← Back</a>
        <span class="version">Version 2.0 &bull; CyberShield</span>
    </div>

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

</body>
</html>