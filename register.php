<?php
require_once 'includes/config.php';

// CSRF + SIEM scan run before anything else on POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_SESSION['csrf']))
        csrfToken();
    csrfCheck();
    scanInput($_POST);
}

if (!empty($_SESSION['uid'])) {
    header('Location: ' . BASE_URL . '/' . $_SESSION['role'] . '/dashboard.php');
    exit;
}

$err = $success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $uname = trim($_POST['username'] ?? '');
    $pw = $_POST['password'] ?? '';
    $pw2 = $_POST['confirm_password'] ?? '';
    $phone = trim($_POST['phone'] ?? '');
    $wantsAnalyst = isset($_POST['is_analyst']);
    $role = 'user';

    $reservedUsernames = ['analyst', 'admin', 'user'];

    if (!$name || !$email || !$uname || !$pw || !$phone) {
        $err = 'All required fields must be filled out.';
    } elseif (strlen($name) < 3 || !preg_match('/^[A-Za-z_ ]+$/', $name)) {
        $err = 'Full name must contain at least 3 letters (only letters and spaces).';
    } elseif (!preg_match('/^[A-Za-z]{3,20}$/', $uname)) {
        $err = 'Username must be 3–20 characters and contain only English letters (A–Z).';
    } elseif (in_array(strtolower($uname), $reservedUsernames, true)) {
        $err = 'This username is reserved. Please choose another username.';
    } elseif (!preg_match('/^[A-Za-z0-9]+@gmail\.com$/', $email)) {
        $err = 'Email must be like User123@gmail.com (Gmail only).';
    } elseif (!preg_match('/^[0-9]{10}$/', $phone)) {
        $err = 'Phone number must be exactly 10 digits.';
    } elseif (strlen($pw) < 8) {
        $err = 'Password must be at least 8 characters.';
    } elseif (
        !preg_match('/[A-Z]/', $pw) ||
        !preg_match('/[a-z]/', $pw) ||
        !preg_match('/[0-9]/', $pw) ||
        !preg_match('/[^a-zA-Z0-9]/', $pw)
    ) {
        $err = 'Password must contain uppercase, lowercase, number, and a symbol.';
    } elseif ($pw !== $pw2) {
        $err = 'Passwords do not match.';
    } elseif (!isset($_POST['agree'])) {
        $err = 'You must accept the Terms and Conditions.';
    } else {
        $db = getDB();

        $chk = $db->prepare('SELECT id FROM users WHERE email = ? OR username = ?');
        $chk->bind_param('ss', $email, $uname);
        $chk->execute();

        if ($chk->get_result()->num_rows > 0) {
            $err = 'That email or username may already be in use. Try logging in instead.';
        } else {
            $hash = password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12]);

            $stmt = $db->prepare(
                'INSERT INTO users (full_name, email, username, password, phone, role)
                 VALUES (?,?,?,?,?,?)'
            );

            $stmt->bind_param('ssssss', $name, $email, $uname, $hash, $phone, $role);

            if ($stmt->execute()) {
                $userId = $db->insert_id;

                if ($wantsAnalyst) {
                    $reqStmt = $db->prepare(
                        'INSERT INTO analyst_requests (user_id, reason, skills)
                         VALUES (?, "Applied during registration", "")'
                    );
                    $reqStmt->bind_param('i', $userId);
                    $reqStmt->execute();

                    $admins = $db->query(
                        "SELECT id FROM users WHERE role='admin'"
                    )->fetch_all(MYSQLI_ASSOC);

                    foreach ($admins as $admin) {
                        addNotif(
                            $admin['id'],
                            null,
                            "New analyst request from {$name} (during registration)"
                        );
                    }
                }

                session_regenerate_id(true);

                $_SESSION = [
                    'uid' => $userId,
                    'uname' => $uname,
                    'fname' => $name,
                    'role' => $role,
                    'last_activity' => time(),
                ];

                auditLog(
                    'REGISTER',
                    'Auth',
                    "New user: {$uname} from {$_SERVER['REMOTE_ADDR']}" .
                        ($wantsAnalyst ? ' (analyst request)' : '')
                );

                $success = $wantsAnalyst
                    ? 'Account created! Your analyst request is pending admin review.'
                    : 'Account created successfully!';

                header(
                    'Location: ' . BASE_URL .
                        '/user/dashboard.php?msg=' . urlencode($success)
                );
                exit;
            } else {
                $err = 'Registration failed due to a system error.';
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account — CyberShield</title>
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/style.css">
    <script src="<?= BASE_URL ?>/assets/theme.js"></script>

    <style>
        .auth-card {
            max-width: 443px;
            padding: 1.25rem 1.5rem;
        }

        .brand-header {
            margin-bottom: 0.75rem;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.5rem 0.75rem;
        }

        .form-group {
            margin-bottom: 0.4rem;
        }

        .full-width {
            grid-column: span 2;
        }

        @media (max-width: 480px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .full-width {
                grid-column: span 1;
            }
        }

        .password-group {
            position: relative;
        }

        .password-group input {
            padding-right: 42px !important;
        }

        #togglePassword {
            position: absolute;
            right: 12px;
            top: 36px;
            background: none;
            border: none;
            color: #9ca3af;
            cursor: pointer;
            font-size: 16px;
            padding: 4px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: color .2s;
            z-index: 5;
        }

        #togglePassword:hover {
            color: var(--cy) !important;
        }

        .role-box {
            background: var(--bg3);
            border: 1px solid var(--bd);
            border-radius: 8px;
            padding: 8px 12px;
            margin: 2px 0 10px;
        }

        .role-option {
            display: flex;
            align-items: center;
            gap: 10px;
            cursor: pointer;
            font-size: 13px;
            color: var(--text);
        }

        .role-option input[type="checkbox"] {
            width: 16px;
            height: 16px;
            accent-color: var(--cy);
            cursor: pointer;
        }

        .role-option strong {
            color: var(--pu);
        }

        .role-note {
            font-size: 11px;
            color: var(--mu);
            margin-top: 2px;
            margin-left: 26px;
        }

        .terms-option {
            font-size: 13px;
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .divider {
            margin: 0.75rem 0;
        }

        .input-hint {
            font-size: .7rem;
            color: var(--mu);
            margin-top: 2px;
            display: none;
        }

        .input-hint.visible {
            display: block;
        }

        .input-hint.error {
            color: var(--re);
        }

        .input-hint.success {
            color: var(--gr);
        }

        .form-group.error input {
            border-color: var(--re) !important;
            box-shadow: 0 0 0 3px rgba(248, 81, 73, .15) !important;
        }

        .form-group.success input {
            border-color: var(--gr) !important;
            box-shadow: 0 0 0 3px rgba(63, 185, 80, .15) !important;
        }
    </style>
</head>

<body class="auth-body">
    <div class="auth-card">
        <div class="brand-header">
            <a href="<?= BASE_URL ?>/landing.php" class="brand-logo-link">
                <div class="brand-logo">
                    <span class="c-cyber">Cyber</span><span class="c-shield">Shield</span>
                </div>
            </a>
            <div class="brand-subtitle">Register a new account</div>
        </div>

        <?php if ($success): ?>
            <div
                style="background:rgba(63,185,80,.1);border:1px solid #3fb950;color:#3fb950;padding:.5rem;border-radius:6px;font-size:.8rem;margin-bottom:0.75rem">
            <?= e($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($err): ?>
            <div class="alert-error" style="padding: 0.5rem; margin-bottom: 0.75rem;">
                <span><?= e($err) ?></span>
            </div>
        <?php endif; ?>

        <form method="POST" id="regForm" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

            <div class="form-grid">
                <div class="form-group">
                    <label for="full_name">Full Name *</label>
                    <input type="text" id="full_name" name="full_name" placeholder="bishwas acharya" required
                        pattern="[A-Za-z_ ]{3,}" value="<?= e($_POST['full_name'] ?? '') ?>">
                    <div class="input-hint" id="name-hint">Letters & spaces only.</div>
                </div>

                <div class="form-group">
                    <label for="phone">Phone Number *</label>
                    <input type="text" inputmode="numeric" id="phone" name="phone" placeholder="10-digit number"
                        maxlength="10" required pattern="[0-9]{10}" value="<?= e($_POST['phone'] ?? '') ?>">
                    <div class="input-hint" id="phone-hint">10 digits required.</div>
                </div>

                <div class="form-group full-width">
                    <label for="email">Email Address *</label>
                    <input type="text" inputmode="email" id="email" name="email" placeholder="User123@gmail.com"
                        required pattern="[A-Za-z0-9]+@gmail\.com" value="<?= e($_POST['email'] ?? '') ?>">
                    <div class="input-hint" id="email-hint">
                        Must be a Gmail address (letters/numbers + @gmail.com).
                    </div>
                </div>

                <div class="form-group full-width">
                    <label for="username">Username *</label>
                    <input type="text" id="username" name="username" placeholder="Choose a unique handle" required
                        pattern="[A-Za-z]{3,20}"
                        title="Use 3–20 English letters only. Numbers and symbols are not allowed."
                        value="<?= e($_POST['username'] ?? '') ?>">
                    <div class="input-hint" id="user-hint">
                        Use 3–20 English letters only. No numbers or symbols.
                        Analyst, admin and user are reserved.
                    </div>
                </div>

                <div class="form-group password-group">
                    <label for="password">Password *</label>
                    <input type="password" id="password" name="password" placeholder="Min. 8 chars" required
                        pattern="(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^a-zA-Z0-9]).{8,}">
                    <button type="button" id="togglePassword" aria-label="Toggle password visibility">👁️</button>
                    <div class="input-hint" id="pw-hint">
                        Min. 8 chars, uppercase, lowercase, number & symbol.
                    </div>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm Password *</label>
                    <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter password"
                        required>
                    <div class="input-hint" id="pw2-hint">
                        Passwords do not match.
                    </div>
                </div>
            </div>

            <div class="role-box">
                <label class="role-option">
                    <input type="checkbox" name="is_analyst" value="1"
                        <?= isset($_POST['is_analyst']) ? 'checked' : '' ?>>
                    <span>Register as a <strong>SOC Analyst</strong> (request reviewed by admin)</span>
                </label>
                <div class="role-note">
                    🔒 You'll log in as regular user until approved.
                </div>
            </div>

            <label class="terms-option">
                <input type="checkbox" name="agree" value="1" required <?= isset($_POST['agree']) ? 'checked' : '' ?>>
                <span>
                    I accept the
                    <a href="<?= BASE_URL ?>/terms.php">Terms and Conditions</a>
                </span>
            </label>

            <button type="submit" class="btn-submit">Create Account</button>
        </form>

        <hr class="divider">

        <div class="auth-footer">
            Already registered?
            <a href="<?= BASE_URL ?>/login.php">Sign in here</a>
        </div>
    </div>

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
        document.querySelectorAll('.form-group input:not([type="checkbox"])').forEach(inp => {
            const grp = inp.closest('.form-group');
            const hint = grp?.querySelector('.input-hint');

            inp.addEventListener('focus', () => hint?.classList.add('visible'));

            inp.addEventListener('blur', () => {
                if (inp.checkValidity()) hint?.classList.remove('visible');
            });

            inp.addEventListener('input', () => {
                const valid = inp.checkValidity();

                grp?.classList.toggle('error', !valid);
                grp?.classList.toggle('success', valid);

                if (hint) {
                    hint.classList.toggle('error', !valid);
                    hint.classList.toggle('success', valid);
                    hint.classList.toggle('visible', !valid);
                }
            });
        });

        const toggle = document.getElementById('togglePassword');
        const pwd = document.getElementById('password');

        toggle?.addEventListener('click', () => {
            const type = pwd.getAttribute('type') === 'password' ? 'text' : 'password';
            pwd.setAttribute('type', type);
            toggle.textContent = type === 'password' ? '👁️' : '🙈';
        });

        const cf = document.getElementById('confirm_password');

        cf?.addEventListener('input', function () {
            const pw = document.getElementById('password');
            const hint = document.getElementById('pw2-hint');
            const grp = this.closest('.form-group');

            const match = pw.value === this.value && this.value.length > 0;

            grp?.classList.toggle('error', !match && this.value.length > 0);
            grp?.classList.toggle('success', match);

            if (hint) {
                hint.textContent = match
                    ? '✅ Passwords match.'
                    : (this.value.length
                            ? '❌ Passwords do not match.'
                            : 'Passwords do not match.');

                hint.classList.toggle('error', !match && this.value.length > 0);
                hint.classList.toggle('success', match);
                hint.classList.toggle('visible', match || this.value.length > 0);
            }
        });
    </script>
</body>

</html>