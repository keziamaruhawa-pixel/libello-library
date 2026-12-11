<?php
/** Dipanggil popup dashboard: tandai notifikasi dari admin sebagai sudah dibaca (hanya milik user yang login). */
require_once '../includes/auth_user.php';
require_once '../db.php';
require_once '../includes/notifications.php';
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['ok' => false]); exit; }
$uid = (int)($_SESSION['user_id'] ?? 0);
if ($uid <= 0) { http_response_code(401); echo json_encode(['ok' => false]); exit; }

notif_mark_read($pdo, $uid, null);
echo json_encode(['ok' => true]);
