<?php
session_start();
require_once 'db.php';

if (isset($_SESSION['role'], $_SESSION['auth_guard'])) {
    if ($_SESSION['role'] === 'admin' && $_SESSION['auth_guard'] === 'admin') {
        header('Location: index_admin.php');
        exit;
    }
    if ($_SESSION['role'] === 'user' && $_SESSION['auth_guard'] === 'user') {
        header('Location: index_user.php');
        exit;
    }
}

$error = '';
$old = ['firstname' => '', 'lastname' => '', 'phone' => '', 'username' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['firstname'] = $fname = trim($_POST['firstname'] ?? '');
    $old['lastname']  = $lname = trim($_POST['lastname'] ?? '');
    $old['phone']     = $phone = trim($_POST['phone'] ?? '');
    $old['username']  = $username = trim($_POST['username'] ?? '');
    $old['email']     = $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirm  = trim($_POST['confirm'] ?? '');

    if ($fname === '' || $lname === '' || $phone === '' || $username === '' || $password === '') {
        $error = 'All fields are required (email is optional).';
    } elseif (!preg_match('/^[A-Za-z0-9_.]{3,30}$/', $username)) {
        $error = 'Username must be 3–30 characters: letters, numbers, dots, and underscores only (no spaces).';
    } elseif (!preg_match('/^[0-9+\-\s]{6,20}$/', $phone)) {
        $error = 'Invalid phone number (6–20 digits).';
    } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email format.';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match!';
    } else {
        try {
            $cek = $pdo->prepare("SELECT 1 FROM users WHERE LOWER(username) = LOWER(?) UNION SELECT 1 FROM anggota WHERE LOWER(username) = LOWER(?) UNION SELECT 1 FROM admins WHERE LOWER(username) = LOWER(?)");
            $cek->execute([$username, $username, $username]);
            if ($cek->fetch()) {
                $error = 'That username is already taken!';
            } elseif ($email !== '') {
                $cekE = $pdo->prepare("SELECT 1 FROM users WHERE LOWER(email) = LOWER(?) UNION SELECT 1 FROM anggota WHERE LOWER(email) = LOWER(?) UNION SELECT 1 FROM admins WHERE LOWER(email) = LOWER(?)");
                $cekE->execute([$email, $email, $email]);
                if ($cekE->fetch()) {
                    $error = 'That email is already registered!';
                }
            }

            if ($error === '') {
                $hash  = password_hash($password, PASSWORD_DEFAULT);
                $nama  = $fname . ' ' . $lname;
                $emailVal = ($email !== '') ? $email : null;

                $pdo->beginTransaction();

                $pdo->prepare(
                    "INSERT INTO users (nama, firstname, lastname, email, no_hp, phone, username, password, role)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'user')"
                )->execute([$nama, $fname, $lname, $emailVal, $phone, $phone, $username, $hash]);

                // Pastikan masuk ke tabel anggota juga (aman baik dengan maupun tanpa trigger)
                $pdo->prepare(
                    "INSERT IGNORE INTO anggota (nama, email, no_hp, username, password)
                     VALUES (?, ?, ?, ?, ?)"
                )->execute([$nama, $emailVal, $phone, $username, $hash]);

                $pdo->commit();

                header('Location: login.php?registered=1&u=' . urlencode($username));
                exit;
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $msg = $e->getMessage();
            if (stripos($msg, 'Duplicate') !== false) {
                $error = 'That username or email is already taken!';
            } else {
                $error = 'Registration failed: ' . $msg;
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
    <title>Create Account - Libello Library</title>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/auth.css">
</head>
<body>
<div class="auth">
    <?php $stage_title = 'Plant your first chapter with us.'; include __DIR__ . '/includes/auth_stage.php'; ?>

    <main class="panel">
        <div class="card">
            <h2>Create your account</h2>
            <p class="sub">Join Libello and start borrowing in minutes.</p>

            <?php if ($error !== ''): ?>
                <div class="msg err"><span><?= htmlspecialchars($error) ?></span></div>
            <?php endif; ?>

            <form method="POST" autocomplete="off">
                <div class="row2">
                    <div class="field"><input type="text" id="fn" name="firstname" placeholder=" " value="<?= htmlspecialchars($old['firstname']) ?>" required><label for="fn">First name</label>
                        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg></div>
                    <div class="field"><input type="text" id="ln" name="lastname" placeholder=" " value="<?= htmlspecialchars($old['lastname']) ?>" required><label for="ln">Last name</label>
                        <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg></div>
                </div>
                <div class="field"><input type="text" id="ph" name="phone" placeholder=" " value="<?= htmlspecialchars($old['phone']) ?>" required><label for="ph">Phone number</label>
                    <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2z"/></svg></div>
                <div class="field"><input type="email" id="em" name="email" placeholder=" " value="<?= htmlspecialchars($old['email']) ?>"><label for="em">Email (optional)</label>
                    <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="M3 7l9 6 9-6"/></svg></div>
                <div class="field"><input type="text" id="us" name="username" placeholder=" " value="<?= htmlspecialchars($old['username']) ?>" required autocomplete="off"><label for="us">Username</label>
                    <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M16 12v1.5a2.5 2.5 0 005 0V12a9 9 0 10-3.5 7"/></svg></div>
                <div class="field"><input type="password" id="pw" name="password" placeholder=" " minlength="6" required autocomplete="new-password"><label for="pw">Password (min. 6 characters)</label>
                    <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="4" y="10" width="16" height="11" rx="3"/><path d="M8 10V7a4 4 0 018 0v3"/></svg>
                    <button type="button" class="eye" aria-label="Show password"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button></div>
                <div class="strength"><i></i></div>
                <div class="field"><input type="password" id="pw2" name="confirm" placeholder=" " minlength="6" required autocomplete="new-password"><label for="pw2">Confirm password</label>
                    <svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 12l4 4 10-10"/></svg></div>
                <button type="submit" name="register" value="1" class="btn" data-label="Create Account" data-loading="Creating account…">Create Account</button>
            </form>

            <p class="alt">Already have an account? <a href="login.php">Sign in</a></p>
        </div>
        <div class="foot">&copy; <?= date('Y') ?> Libello Team</div>
    </main>
</div>
<script src="assets/auth.js"></script>
</body>
</html>