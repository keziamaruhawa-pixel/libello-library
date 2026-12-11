<?php
require_once '../includes/auth_admin.php';
require_once '../db.php';
require_once '../includes/functions.php';
require_once '../includes/notifications.php';

const FINE_RATE_PER_DAY = 10000;

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header("Location: index.php");
    exit;
}

$stmt = $pdo->prepare("
    SELECT p.*, b.judul AS judul_buku, a.nama AS nama_anggota
    FROM pinjam p
    JOIN buku b ON p.buku_id = b.id
    LEFT JOIN anggota a ON p.anggota_id = a.id
    WHERE p.id = ?
");
$stmt->execute([$id]);
$pinjam = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$pinjam) {
    header("Location: index.php?error=" . urlencode("Loan record not found"));
    exit;
}

if ($pinjam['status'] === 'dikembalikan') {
    header("Location: index.php?error=" . urlencode("Book has already been returned"));
    exit;
}

$today = date('Y-m-d');

try {
    $pdo->beginTransaction();

    if (!empty($pinjam['tgl_kembali']) && $pinjam['tgl_kembali'] < $today) {
        $hariTelat   = max(1, (int)((strtotime($today) - strtotime($pinjam['tgl_kembali'])) / 86400));
        $jumlahDenda = $hariTelat * FINE_RATE_PER_DAY;

        $cekDenda = $pdo->prepare("SELECT id, status_bayar FROM denda WHERE pinjam_id = ?");
        $cekDenda->execute([$id]);
        $denda = $cekDenda->fetch(PDO::FETCH_ASSOC);

        if (!$denda) {
            $pdo->prepare("INSERT INTO denda (pinjam_id, jumlah_denda, status_bayar) VALUES (?, ?, 'belum')")
                ->execute([$id, $jumlahDenda]);
        } elseif ($denda['status_bayar'] !== 'lunas') {
            $pdo->prepare("UPDATE denda SET jumlah_denda = ? WHERE id = ?")
                ->execute([$jumlahDenda, $denda['id']]);
        }
    }

    $pdo->prepare("UPDATE pinjam SET tgl_kembali = ?, status = 'dikembalikan' WHERE id = ? AND status = 'dipinjam'")
        ->execute([$today, $id]);
    $pdo->prepare("UPDATE buku SET stok = stok + 1 WHERE id = ?")
        ->execute([$pinjam['buku_id']]);

    try {
        $pdo->prepare("
            DELETE FROM announcements
            WHERE anggota_id = ?
              AND reminder_date IS NOT NULL
              AND isi LIKE ?
        ")->execute([$pinjam['anggota_id'], '%' . $pinjam['judul_buku'] . '%']);
    } catch (Exception $e) {}

    $pdo->commit();

    mark_sudah_dibaca($pdo, (int)$pinjam['anggota_id'], (int)$pinjam['buku_id']);
    if (function_exists('notif_loan_event')) {
        notif_loan_event($pdo, 'book_returned', $id);
    }

    header("Location: index.php?message=" . urlencode("Book returned successfully"));
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    header("Location: index.php?error=" . urlencode($e->getMessage()));
}
exit;