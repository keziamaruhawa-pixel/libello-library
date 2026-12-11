<?php
require_once '../includes/auth_user.php';
require_once '../db.php';

header('Content-Type: application/json');

if (($_POST['action'] ?? '') !== 'lapor_rusak') {
    echo json_encode(['ok'=>false,'msg'=>'Invalid action.']); exit;
}

$user_id    = $_SESSION['user_id'];
$buku_id    = (int)($_POST['buku_id'] ?? 0);
$keterangan = trim($_POST['keterangan'] ?? '');

if (!$buku_id)              { echo json_encode(['ok'=>false,'msg'=>'Invalid book ID.']); exit; }
if (strlen($keterangan) < 10) { echo json_encode(['ok'=>false,'msg'=>'The damage description must be at least 10 characters.']); exit; }

try {
    // Cari anggota_id dari user ini (via username)
    $stmtA = $pdo->prepare("SELECT a.id FROM anggota a JOIN users u ON a.username = u.username WHERE u.id = ?");
    $stmtA->execute([$user_id]);
    $anggota_id = $stmtA->fetchColumn();

    if (!$anggota_id) {
        echo json_encode(['ok'=>false,'msg'=>'Member data not found. Contact the admin.']); exit;
    }

    // Cek laporan pending yang sama
    $cek = $pdo->prepare("SELECT id FROM damaged_books WHERE buku_id=? AND dilaporkan_oleh=? AND status='pending'");
    $cek->execute([$buku_id, $anggota_id]);
    if ($cek->fetch()) {
        echo json_encode(['ok'=>false,'msg'=>'You already have a pending report for this book.']); exit;
    }

    // Insert laporan — pakai kolom yang ada di DB: buku_id, keterangan, tgl_lapor, dilaporkan_oleh, status
    $pdo->prepare("INSERT INTO damaged_books (buku_id, keterangan, tgl_lapor, dilaporkan_oleh, status) VALUES (?,?,CURDATE(),?,'pending')")
        ->execute([$buku_id, $keterangan, $anggota_id]);

    echo json_encode(['ok'=>true]);

} catch (Exception $e) {
    echo json_encode(['ok'=>false,'msg'=>'Error: '.$e->getMessage()]);
}
