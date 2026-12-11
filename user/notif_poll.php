<?php
/** Dipanggil efek suara (assets/sfx.js) tiap ±20 detik: ada notifikasi baru atau tidak? Hanya baca, hanya milik user yang login. */
require_once '../includes/auth_user.php';
require_once '../db.php';
require_once '../includes/notifications.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$uid = (int)($_SESSION['user_id'] ?? 0);
session_write_close(); // jangan menahan session supaya halaman lain tidak ikut menunggu
if ($uid <= 0) { http_response_code(401); echo json_encode(['ok' => false]); exit; }

echo json_encode(['ok' => true] + notif_state($pdo, $uid));
