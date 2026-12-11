<?php
ini_set('session.gc_maxlifetime', 86400);
ini_set('session.use_strict_mode', '1');
session_set_cookie_params([
    'lifetime' => 86400,
    'path'     => '/',
    'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
    'httponly' => true,
    'samesite' => 'Lax',
]);

session_start();
require_once 'db.php';
require_once __DIR__ . '/includes/otp_sender.php';

// Redirect if an active, verified session already exists
if (isset($_SESSION['role'], $_SESSION['auth_guard'])) {
    if ($_SESSION['role'] === 'admin' && $_SESSION['auth_guard'] === 'admin' && !empty($_SESSION['admin_id'])) {
        header("Location: index_admin.php");
        exit;
    }
    if ($_SESSION['role'] === 'user' && $_SESSION['auth_guard'] === 'user' && !empty($_SESSION['user_id'])) {
        header("Location: index_user.php");
        exit;
    }
}

function logUserLogin(PDO $pdo, int $userId, string $username, string $role): void
{
    try {
        $stmt = $pdo->prepare(
            "INSERT INTO login_history (user_id, username, role, login_time, ip_address, user_agent) 
             VALUES (?, ?, ?, NOW(), ?, ?)"
        );
        $stmt->execute([
            $userId,
            $username,
            $role,
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ]);
    } catch (Exception $e) {
        // Ignore logging errors so sign-in is never blocked
    }
}

function verifyPasswordFlexible(string $inputPassword, string $storedPassword): bool
{
    if ($storedPassword === '') {
        return false;
    }
    if (password_verify($inputPassword, $storedPassword)) {
        return true;
    }
    // Teks biasa hanya diterima untuk akun lama yang belum di-hash (lalu di-upgrade ke hash setelah login).
    // Kalau yang tersimpan sudah berupa hash, MENGETIK hash-nya sebagai password tidak boleh bisa login.
    if (empty(password_get_info($storedPassword)['algo'])) {
        return hash_equals($storedPassword, $inputPassword);
    }
    return false;
}

$error = null;
$successMsg = null;
$fpError = null;
$fpInfo = null;
$openForgotModal = false;
$fpStep = $_SESSION['fp_otp']['step'] ?? 1;

// Restart the two-step OTP flow if requested
if (isset($_POST['fp_restart'])) {
    unset($_SESSION['fp_otp']);
    $openForgotModal = true;
    $fpStep = 1;
}

// ── OTP helpers ──
function fp_mask_email(string $e): string {
    [$l, $d] = array_pad(explode('@', $e, 2), 2, '');
    return substr($l, 0, 2) . str_repeat('*', max(2, strlen($l) - 2)) . '@' . $d;
}
function fp_mask_phone(string $p): string {
    $p = otp_phone_local($p);
    return substr($p, 0, 4) . str_repeat('*', max(3, strlen($p) - 7)) . substr($p, -3);
}

// ── 1A. FORGOT PASSWORD STEP 1: VERIFY IDENTITY & SEND OTP (EMAIL / WHATSAPP) ──
if (isset($_POST['request_otp'])) {
    $openForgotModal = true;
    $fpStep    = 1;
    $fpUser    = trim($_POST['fp_username'] ?? '');
    $fpContact = trim($_POST['fp_contact'] ?? '');
    $ip        = substr((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45);
    otp_ensure_table($pdo);

    if ($fpUser === '' || $fpContact === '') {
        $fpError = "Please enter your Username and registered Email or Phone Number.";
    } elseif (otp_count($pdo, 'ip', $ip) >= 8) {
        $fpError = "Too many attempts from your connection. Please try again in 15 minutes.";
    } elseif (!empty($_SESSION['fp_last_sent']) && time() - $_SESSION['fp_last_sent'] < 60) {
        $fpError = "Please wait " . (60 - (time() - $_SESSION['fp_last_sent'])) . " seconds before requesting another code.";
    } else {
        $stmtFp = $pdo->prepare("SELECT id, nama, username, email, no_hp, phone FROM users WHERE LOWER(username) = LOWER(?) AND role = 'user' LIMIT 1");
        $stmtFp->execute([$fpUser]);
        $userFp = $stmtFp->fetch(PDO::FETCH_ASSOC);

        // Kontak yang diketik harus sama dengan email / nomor HP yang terdaftar (nomor dibandingkan setelah dinormalkan)
        $isEmail = otp_looks_like_email($fpContact);
        $match = false;
        if ($userFp) {
            if ($isEmail) {
                $match = !empty($userFp['email']) && strcasecmp($userFp['email'], $fpContact) === 0;
            } else {
                $given = otp_phone_local($fpContact);
                $match = $given !== '' && (
                    ($given === otp_phone_local($userFp['no_hp'])) || ($given === otp_phone_local($userFp['phone']))
                );
            }
        }

        if (!$match) {
            otp_log_request($pdo, null, false);
            $fpError = "Username and Email/Phone Number do not match our records.";
        } elseif (otp_count($pdo, 'user_id', (int)$userFp['id']) >= 3) {
            $fpError = "Too many codes were requested for this account. Please try again in 15 minutes.";
        } else {
            $otpCode = (string)random_int(100000, 999999);
            $name    = $userFp['nama'] ?: $userFp['username'];
            $ready   = otp_channels_ready();

            if ($isEmail) {
                $channel = 'Email';
                $masked  = fp_mask_email($userFp['email']);
                [$sent, $why] = $ready['email'] ? otp_send_email($userFp['email'], $name, $otpCode, 5) : [false, 'email provider not configured'];
            } else {
                $channel = 'WhatsApp';
                $masked  = fp_mask_phone($fpContact);
                [$sent, $why] = $ready['whatsapp'] ? otp_send_whatsapp($fpContact, $name, $otpCode, 5) : [false, 'WhatsApp provider not configured'];
            }

            // Mode debug lokal: provider belum diisi → kode hanya ditulis ke log server, TIDAK ke layar.
            $debugOnly = false;
            if (!$sent && APP_DEBUG && !($isEmail ? $ready['email'] : $ready['whatsapp'])) {
                error_log("[Libello OTP debug] {$userFp['username']} via {$channel}: {$otpCode}");
                $sent = true; $debugOnly = true;
            }

            otp_log_request($pdo, (int)$userFp['id'], $sent);

            if (!$sent) {
                error_log("[Libello OTP] send failed for user #{$userFp['id']} via {$channel}: {$why}");
                $fpError = "We couldn't send the code right now. Please try again later or contact the library admin.";
            } else {
                $salt = bin2hex(random_bytes(8));
                $_SESSION['fp_otp'] = [
                    'step'       => 2,
                    'user_id'    => (int)$userFp['id'],
                    'username'   => $userFp['username'],
                    'masked'     => $masked,
                    'channel'    => $channel,
                    'salt'       => $salt,
                    'code_hash'  => hash('sha256', $salt . $otpCode),   // kode asli tidak disimpan
                    'attempts'   => 0,
                    'expires_at' => time() + 300,
                ];
                $_SESSION['fp_last_sent'] = time();
                $fpStep = 2;
                $fpInfo = "A 6-digit code has been sent via <strong>{$channel}</strong> to <strong>" . htmlspecialchars($masked) . "</strong>. It is valid for 5 minutes."
                        . ($debugOnly ? "<br><small>(Debug mode: delivery is not configured, the code was written to the server log.)</small>" : "");
            }
        }
    }
}

// ── 1B. FORGOT PASSWORD STEP 2: VERIFY OTP & SAVE NEW PASSWORD ──
if (isset($_POST['verify_and_reset'])) {
    $openForgotModal = true;
    $fpStep    = 2;
    $inputOtp  = trim($_POST['fp_otp_code'] ?? '');
    $fpNewPass = trim($_POST['fp_new_password'] ?? '');
    $fpConfirm = trim($_POST['fp_confirm_password'] ?? '');
    $otpData   = $_SESSION['fp_otp'] ?? null;

    if (!$otpData || time() > ($otpData['expires_at'] ?? 0)) {
        unset($_SESSION['fp_otp']);
        $fpStep  = 1;
        $fpError = "The code has expired. Please request a new verification code.";
    } elseif (($otpData['attempts'] ?? 0) >= 5) {
        unset($_SESSION['fp_otp']);
        $fpStep  = 1;
        $fpError = "Too many wrong codes. Please request a new verification code.";
    } elseif (!hash_equals($otpData['code_hash'], hash('sha256', $otpData['salt'] . $inputOtp))) {
        $_SESSION['fp_otp']['attempts'] = ($otpData['attempts'] ?? 0) + 1;
        $left = 5 - $_SESSION['fp_otp']['attempts'];
        $fpError = "Invalid code. " . ($left > 0 ? "You have {$left} attempt" . ($left > 1 ? 's' : '') . " left." : "Please request a new code.");
        if ($left <= 0) { unset($_SESSION['fp_otp']); $fpStep = 1; }
    } elseif (strlen($fpNewPass) < 6) {
        $fpError = "New password must be at least 6 characters.";
    } elseif ($fpNewPass !== $fpConfirm) {
        $fpError = "Password confirmation does not match.";
    } else {
        $hashedPassword = password_hash($fpNewPass, PASSWORD_DEFAULT);

        $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")
            ->execute([$hashedPassword, $otpData['user_id']]);
        $pdo->prepare("UPDATE anggota SET password = ? WHERE LOWER(username) = LOWER(?)")
            ->execute([$hashedPassword, $otpData['username']]);

        $verifiedUsername = $otpData['username'];
        unset($_SESSION['fp_otp'], $_SESSION['fp_last_sent']);
        $openForgotModal = false;
        $fpStep = 1;
        $successMsg = "Verification successful! Password for <strong>" . htmlspecialchars($verifiedUsername) . "</strong> has been updated. Please sign in.";
    }
}

// ── 2. SIGN-IN PROCESSING ──
if (isset($_POST['login'])) {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (login_throttle_blocked($pdo, $username)) {
        $error = "Too many failed attempts. Please wait 10 minutes, or use \"Forgot password\".";
        $username = $password = '';
    }
}
if (isset($_POST['login']) && !$error) {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    // A. Authenticate against the separated ADMINS table
    $stmtAdm = $pdo->prepare("SELECT * FROM admins WHERE LOWER(username) = LOWER(?) OR LOWER(email) = LOWER(?) LIMIT 1");
    $stmtAdm->execute([$username, $username]);
    $admin = $stmtAdm->fetch(PDO::FETCH_ASSOC);

    if ($admin && verifyPasswordFlexible($password, $admin['password'])) {
        session_regenerate_id(true);
        $_SESSION = [
            'role'       => 'admin',
            'auth_guard' => 'admin',
            'admin_id'   => (int)$admin['id'],
            'username'   => $admin['username'],
            'name'       => $admin['nama'] ?? $admin['username'],
        ];

        if ($password === $admin['password']) {
            $pdo->prepare("UPDATE admins SET password = ? WHERE id = ?")
                ->execute([password_hash($password, PASSWORD_DEFAULT), $admin['id']]);
        }

        logUserLogin($pdo, (int)$admin['id'], $admin['username'], 'admin');
        login_throttle_clear($pdo, $username);
        header("Location: index_admin.php");
        exit;
    }

    // B. Authenticate against the USERS table (with automatic fallback sync from anggota)
    $stmtUsr = $pdo->prepare("SELECT * FROM users WHERE (LOWER(username) = LOWER(?) OR LOWER(email) = LOWER(?)) AND role = 'user' LIMIT 1");
    $stmtUsr->execute([$username, $username]);
    $user = $stmtUsr->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        $stmtAng = $pdo->prepare("SELECT * FROM anggota WHERE LOWER(username) = LOWER(?) OR LOWER(email) = LOWER(?) LIMIT 1");
        $stmtAng->execute([$username, $username]);
        $member = $stmtAng->fetch(PDO::FETCH_ASSOC);

        if ($member && verifyPasswordFlexible($password, $member['password'])) {
            $parts     = explode(' ', trim($member['nama']), 2);
            $firstName = $parts[0] ?? $member['username'];
            $lastName  = $parts[1] ?? '';

            $pdo->prepare(
                "INSERT IGNORE INTO users (nama, firstname, lastname, email, no_hp, phone, username, password, role)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'user')"
            )->execute([
                $member['nama'],
                $firstName,
                $lastName,
                $member['email'],
                $member['no_hp'],
                $member['no_hp'],
                $member['username'],
                $member['password']
            ]);

            $stmtUsr->execute([$member['username'], $member['username']]);
            $user = $stmtUsr->fetch(PDO::FETCH_ASSOC);
        }
    }

    if ($user && verifyPasswordFlexible($password, $user['password'])) {
        $pdo->prepare("INSERT IGNORE INTO anggota (nama, email, no_hp, username, password) VALUES (?, ?, ?, ?, ?)")
            ->execute([
                $user['nama'] ?? $user['username'],
                $user['email'],
                $user['no_hp'] ?? $user['phone'],
                $user['username'],
                $user['password']
            ]);

        if ($password === $user['password']) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$newHash, $user['id']]);
            $pdo->prepare("UPDATE anggota SET password = ? WHERE username = ?")->execute([$newHash, $user['username']]);
        }

        session_regenerate_id(true);
        $_SESSION = [
            'role'       => 'user',
            'auth_guard' => 'user',
            'user_id'    => (int)$user['id'],
            'username'   => $user['username'],
            'name'       => $user['nama'] ?? $user['username'],
        ];

        logUserLogin($pdo, (int)$user['id'], $user['username'], 'user');
        login_throttle_clear($pdo, $username);
        header("Location: index_user.php");
        exit;
    }

    login_throttle_fail($pdo, $username);
    $error = "Wrong username or password!";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - Libello Library</title>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/auth.css">
    <style>
        .forgot-row { display: flex; justify-content: flex-end; margin: -6px 0 14px; }
        .forgot-link { background: none; border: none; color: #7a2e43; font-size: 0.83rem; font-weight: 700; cursor: pointer; text-decoration: underline; padding: 0; }
        .forgot-link:hover { color: #4d1928; }
        .fp-backdrop { display: none; position: fixed; inset: 0; background: rgba(38, 16, 26, 0.65); z-index: 999; align-items: center; justify-content: center; padding: 16px; backdrop-filter: blur(4px); }
        .fp-backdrop.show { display: flex; }
        .fp-modal { background: #fffdf8; border: 1px solid #e6dcc2; border-radius: 18px; width: min(420px, 95vw); padding: 26px 26px 22px; box-shadow: 0 24px 60px rgba(0,0,0,0.3); position: relative; }
        .fp-modal h3 { font-family: 'Playfair Display', serif; color: #3e1627; margin: 0 0 6px; font-size: 1.35rem; }
        .fp-modal p { color: #6f4e5c; font-size: 0.84rem; margin: 0 0 14px; line-height: 1.45; }
        .fp-close { position: absolute; top: 14px; right: 16px; background: #f3ece0; border: none; width: 30px; height: 30px; border-radius: 50%; cursor: pointer; font-weight: 700; color: #5a3444; }
        .fp-steps { display: flex; gap: 6px; margin-bottom: 14px; }
        .fp-step-pill { flex: 1; text-align: center; font-size: 0.72rem; font-weight: 700; padding: 5px 8px; border-radius: 20px; background: #f2ead9; color: #8c6d7a; }
        .fp-step-pill.active { background: #61263f; color: #ffffff; }
        .fp-info-box { background: #f5efe0; border: 1px solid #dfd2b5; border-radius: 10px; padding: 10px 12px; font-size: 0.82rem; color: #4d2234; margin-bottom: 12px; line-height: 1.45; }
        .fp-group { margin-bottom: 12px; }
        .fp-group label { display: block; font-size: 0.78rem; font-weight: 700; color: #5a3444; margin-bottom: 4px; }
        .fp-group input { width: 100%; padding: 10px 12px; border: 1.5px solid #dfd3b8; border-radius: 10px; font-size: 0.9rem; background: #ffffff; box-sizing: border-box; }
        .fp-group input:focus { outline: none; border-color: #7a2e43; }
        .fp-otp-input { letter-spacing: 6px; font-size: 1.15rem !important; font-weight: 700; text-align: center; }
        .fp-back-btn { background: none; border: none; color: #7a2e43; font-size: 0.78rem; font-weight: 700; cursor: pointer; text-decoration: underline; margin-top: 8px; display: inline-block; }
    </style>
</head>
<body>
<div class="auth">
    <?php $stage_title = 'Where every book is a quiet garden.'; include __DIR__ . '/includes/auth_stage.php'; ?>

    <main class="panel">
        <div class="card">
            <h2>Welcome back</h2>
            <p class="sub">Sign in to continue to your library.</p>

            <?php if (!empty($_GET['registered'])): ?>
                <div class="msg ok"><span>Registration successful<?= !empty($_GET['u']) ? ', username: <strong>' . htmlspecialchars($_GET['u']) . '</strong>' : '' ?>. Please sign in.</span></div>
            <?php endif; ?>
            <?php if ($successMsg): ?>
                <div class="msg ok"><span><?= $successMsg ?></span></div>
            <?php endif; ?>
            <?php if ($error): ?>
                <div class="msg err"><span><?= htmlspecialchars($error) ?></span></div>
            <?php endif; ?>

            <form method="POST" autocomplete="on">
                <div class="field">
                    <input type="text" id="u" name="username" placeholder=" " value="<?= htmlspecialchars($_POST['username'] ?? ($_GET['u'] ?? '')) ?>" required autofocus autocomplete="username">
                    <label for="u">Username or email</label>
                    <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg>
                </div>
                <div class="field">
                    <input type="password" id="p" name="password" placeholder=" " required autocomplete="current-password">
                    <label for="p">Password</label>
                    <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="4" y="10" width="16" height="11" rx="3"/><path d="M8 10V7a4 4 0 018 0v3"/></svg>
                    <button type="button" class="eye" aria-label="Show password"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button>
                </div>
                <div class="forgot-row">
                    <button type="button" class="forgot-link" onclick="toggleForgotModal(true)">Forgot password?</button>
                </div>
                <div class="hint">⇪ Caps Lock is on</div>
                <button type="submit" name="login" class="btn" data-label="Sign In" data-loading="Signing in…">Sign In</button>
            </form>

            <p class="alt">New to Libello? <a href="register.php">Create an account</a></p>
        </div>
        <div class="foot">&copy; <?= date('Y') ?> Libello Team</div>
    </main>
</div>

<!-- TWO-STEP RESET PASSWORD MODAL -->
<div class="fp-backdrop <?= $openForgotModal ? 'show' : '' ?>" id="fpModal">
    <div class="fp-modal">
        <button type="button" class="fp-close" onclick="toggleForgotModal(false)" aria-label="Close">✕</button>
        <h3>Reset Password</h3>
        <div class="fp-steps">
            <div class="fp-step-pill <?= $fpStep === 1 ? 'active' : '' ?>">1. Verify Identity</div>
            <div class="fp-step-pill <?= $fpStep === 2 ? 'active' : '' ?>">2. OTP & New Password</div>
        </div>

        <?php if ($fpError): ?>
            <div class="msg err" style="margin-bottom:12px;"><span><?= htmlspecialchars($fpError) ?></span></div>
        <?php endif; ?>

        <?php if ($fpStep === 1): ?>
            <p>Enter your registered <strong>Username</strong> and <strong>Email or Phone Number</strong>. We will send a 6-digit code to that email, or to that number via <strong>WhatsApp</strong>.</p>
            <form method="POST">
                <div class="fp-group">
                    <label for="fp_username">Username</label>
                    <input type="text" id="fp_username" name="fp_username" value="<?= htmlspecialchars($_POST['fp_username'] ?? '') ?>" placeholder="Enter your username" required>
                </div>
                <div class="fp-group">
                    <label for="fp_contact">Registered Email or Phone Number</label>
                    <input type="text" id="fp_contact" name="fp_contact" value="<?= htmlspecialchars($_POST['fp_contact'] ?? '') ?>" placeholder="e.g. you@email.com or 0812... (WhatsApp)" required>
                </div>
                <button type="submit" name="request_otp" class="btn" style="margin-top:6px;">Send OTP Code</button>
            </form>
        <?php else: ?>
            <?php if ($fpInfo): ?>
                <div class="fp-info-box"><?= $fpInfo ?></div>
            <?php elseif (!empty($_SESSION['fp_otp'])): ?>
                <div class="fp-info-box">
                    Enter the 6-digit code sent via <strong><?= htmlspecialchars($_SESSION['fp_otp']['channel']) ?></strong>
                    to <strong><?= htmlspecialchars($_SESSION['fp_otp']['masked']) ?></strong>.
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="fp-group">
                    <label for="fp_otp_code">6-Digit OTP Verification Code</label>
                    <input type="text" id="fp_otp_code" name="fp_otp_code" class="fp-otp-input" maxlength="6" pattern="[0-9]{6}" placeholder="••••••" required autofocus>
                </div>
                <div class="fp-group">
                    <label for="fp_new_password">New Password (min. 6 characters)</label>
                    <input type="password" id="fp_new_password" name="fp_new_password" placeholder="Enter new password" minlength="6" required>
                </div>
                <div class="fp-group">
                    <label for="fp_confirm_password">Confirm New Password</label>
                    <input type="password" id="fp_confirm_password" name="fp_confirm_password" placeholder="Re-enter new password" minlength="6" required>
                </div>
                <button type="submit" name="verify_and_reset" class="btn" style="margin-top:6px;">Verify OTP & Reset Password</button>
            </form>
            <form method="POST" style="text-align:center;">
                <button type="submit" name="fp_restart" class="fp-back-btn">← Change username or request a new code</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<script src="assets/auth.js"></script>
<script>
function toggleForgotModal(show) {
    document.getElementById('fpModal').classList.toggle('show', show);
}
document.getElementById('fpModal').addEventListener('click', function(e) {
    if (e.target === this) toggleForgotModal(false);
});
</script>
</body>
</html>