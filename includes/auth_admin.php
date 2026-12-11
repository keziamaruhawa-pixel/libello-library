<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isValidAdmin = (
    ($_SESSION['role'] ?? '') === 'admin' &&
    ($_SESSION['auth_guard'] ?? '') === 'admin' &&
    !empty($_SESSION['admin_id'])
);

if (!$isValidAdmin) {
    require_once __DIR__ . '/path.php';
    $prefix = libello_root_prefix();

    // Jika user biasa mencoba masuk ke halaman admin, arahkan kembali ke halaman user
    if (($_SESSION['role'] ?? '') === 'user' && !empty($_SESSION['user_id'])) {
        header("Location: " . $prefix . "index_user.php");
        exit;
    }

    header("Location: " . $prefix . "login.php");
    exit;
}