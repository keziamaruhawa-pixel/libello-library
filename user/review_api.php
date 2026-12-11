<?php
/**
 * user/review_api.php — simpan / hapus rating & ulasan, tandai sudah dibaca.
 * Selalu membalas JSON valid (warning/notice PHP tidak akan merusak respons).
 */
ob_start();
require_once '../includes/auth_user.php';
require_once '../db.php';
require_once '../includes/functions.php';

function rv_out(array $data): void {
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') rv_out(['ok' => false, 'msg' => 'Invalid method.']);

try {
    reviews_ensure_schema($pdo);

    $aksi       = $_POST['aksi'] ?? 'simpan';
    $buku_id    = (int)($_POST['buku_id'] ?? 0);
    $user_id    = current_user_id($pdo);
    $anggota_id = current_anggota_id($pdo);

    if (!$buku_id)  rv_out(['ok' => false, 'msg' => 'Invalid book.']);
    if (!$user_id)  rv_out(['ok' => false, 'msg' => 'Login session expired. Please log in again.']);
    if (!$anggota_id) rv_out(['ok' => false, 'msg' => 'Member data for your account was not found. Contact the admin.']);

    $cek = $pdo->prepare("SELECT 1 FROM buku WHERE id = ?");
    $cek->execute([$buku_id]);
    if (!$cek->fetchColumn()) rv_out(['ok' => false, 'msg' => 'Book not found.']);

    // ── Tandai / batalkan "sudah dibaca" ─────────────────────────────────────
    if ($aksi === 'tandai_baca') {
        mark_sudah_dibaca($pdo, $anggota_id, $buku_id);
        rv_out(['ok' => true, 'msg' => 'Marked as read. You can now give a rating & review.']);
    }
    if ($aksi === 'batal_baca') {
        $pdo->prepare("DELETE FROM sudah_dibaca WHERE anggota_id = ? AND buku_id = ?")->execute([$anggota_id, $buku_id]);
        rv_out(['ok' => true, 'msg' => 'The read mark was removed.']);
    }

    // ── Hapus ulasan ─────────────────────────────────────────────────────────
    if ($aksi === 'hapus') {
        $pdo->prepare("DELETE FROM reviews WHERE buku_id = ? AND user_id = ?")->execute([$buku_id, $user_id]);
        $pdo->prepare("UPDATE sudah_dibaca SET rating = NULL WHERE buku_id = ? AND anggota_id = ?")->execute([$buku_id, $anggota_id]);
        rv_out(['ok' => true, 'msg' => 'Review deleted.']);
    }

    // ── Simpan ulasan: hanya yang pernah pinjam / sudah dibaca ───────────────
    $st = $pdo->prepare("SELECT 1 FROM pinjam WHERE buku_id = ? AND anggota_id = ? LIMIT 1");
    $st->execute([$buku_id, $anggota_id]);
    $boleh = (bool)$st->fetchColumn();
    if (!$boleh) {
        $st = $pdo->prepare("SELECT 1 FROM sudah_dibaca WHERE buku_id = ? AND anggota_id = ? LIMIT 1");
        $st->execute([$buku_id, $anggota_id]);
        $boleh = (bool)$st->fetchColumn();
    }
    if (!$boleh) {
        rv_out(['ok' => false, 'msg' => 'First mark this book as "Read" (or borrow it) to write a review.']);
    }

    $rating   = (int)($_POST['rating'] ?? 0);
    $komentar = trim((string)($_POST['komentar'] ?? ''));
    if ($rating < 1 || $rating > 5) rv_out(['ok' => false, 'msg' => 'Choose a rating of 1–5 stars.']);
    $len = function_exists('mb_strlen') ? mb_strlen($komentar) : strlen($komentar);
    if ($len > 1000) rv_out(['ok' => false, 'msg' => 'Reviews are limited to 1000 characters.']);

    $st = $pdo->prepare("SELECT id FROM reviews WHERE buku_id = ? AND user_id = ? ORDER BY id DESC LIMIT 1");
    $st->execute([$buku_id, $user_id]);
    $existing = $st->fetchColumn();

    if ($existing) {
        $pdo->prepare("UPDATE reviews SET rating = ?, komentar = ?, created_at = NOW() WHERE id = ?")
            ->execute([$rating, $komentar !== '' ? $komentar : null, $existing]);
    } else {
        $pdo->prepare("INSERT INTO reviews (user_id, buku_id, rating, komentar) VALUES (?,?,?,?)")
            ->execute([$user_id, $buku_id, $rating, $komentar !== '' ? $komentar : null]);
    }

    // Buku yang diulas otomatis ikut ditandai sudah dibaca + sinkron rating pribadi
    mark_sudah_dibaca($pdo, $anggota_id, $buku_id);
    $pdo->prepare("UPDATE sudah_dibaca SET rating = ? WHERE buku_id = ? AND anggota_id = ?")
        ->execute([$rating, $buku_id, $anggota_id]);

    rv_out(['ok' => true, 'msg' => $existing ? 'Review updated.' : 'Thank you for your review!']);
} catch (Throwable $e) {
    rv_out(['ok' => false, 'msg' => 'Failed to save: ' . $e->getMessage()]);
}
