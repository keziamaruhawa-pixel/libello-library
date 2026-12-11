<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$isValidUser = (
    ($_SESSION['role'] ?? '') === 'user' &&
    ($_SESSION['auth_guard'] ?? '') === 'user' &&
    !empty($_SESSION['user_id'])
);

if (!$isValidUser) {
    require_once __DIR__ . '/path.php';
    $prefix = libello_root_prefix();

    // Jika admin membuka halaman user, arahkan ke dashboard admin
    if (($_SESSION['role'] ?? '') === 'admin' && !empty($_SESSION['admin_id'])) {
        header("Location: " . $prefix . "index_admin.php");
        exit;
    }

    header("Location: " . $prefix . "login.php");
    exit;
}