<?php
/** Dipanggil popup pengumuman di dashboard (sebelumnya file ini tidak ada → "Mark as read" gagal). */
require_once '../includes/auth_user.php';
require_once '../db.php';
header('Content-Type: application/json; charset=utf-8');

$annId = (int)($_POST['announcement_id'] ?? 0);
$uid   = (int)($_SESSION['user_id'] ?? 0);
if ($annId <= 0 || $_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(400); echo json_encode(['ok' => false]); exit; }

try {
    $st = $pdo->prepare("SELECT id FROM anggota WHERE username = ?");
    $st->execute([$_SESSION['username'] ?? '']);
    $anggotaId = (int)($st->fetchColumn() ?: 0);

    $pdo->exec("CREATE TABLE IF NOT EXISTS ann_read_log (
        id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, announcement_id INT NOT NULL,
        read_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uniq_user_ann (user_id, announcement_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->prepare("INSERT IGNORE INTO ann_read_log (user_id, announcement_id) VALUES (?, ?)")->execute([$uid, $annId]);

    if ($anggotaId > 0) {
        $c = $pdo->prepare("SELECT 1 FROM announcement_reads WHERE anggota_id = ? AND announcement_id = ?");
        $c->execute([$anggotaId, $annId]);
        if (!$c->fetchColumn()) {
            $pdo->prepare("INSERT INTO announcement_reads (anggota_id, announcement_id) VALUES (?, ?)")->execute([$anggotaId, $annId]);
        }
    }
    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    http_response_code(500); echo json_encode(['ok' => false]);
}
