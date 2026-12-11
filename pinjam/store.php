<?php
require_once '../includes/auth_admin.php';
require_once '../db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $buku_id     = $_POST['buku_id'] ?? null;
    $anggota_id  = $_POST['anggota_id'] ?? null;
    $tgl_pinjam  = $_POST['tgl_pinjam'] ? date('Y-m-d', strtotime($_POST['tgl_pinjam'])) : null;
    $durasi_hari = max(1, min(7, (int)($_POST['durasi_hari'] ?? 3)));

    if (!$buku_id || !$anggota_id || !$tgl_pinjam) {
        header("Location: add.php?error=Incomplete data");
        exit;
    }

    // Hitung tgl_kembali otomatis dari durasi
    $tgl_kembali = date('Y-m-d', strtotime($tgl_pinjam . " +{$durasi_hari} days"));

    $stockStmt = $pdo->prepare("SELECT stok, judul FROM buku WHERE id = ?");
    $stockStmt->execute([$buku_id]);
    $buku = $stockStmt->fetch();

    if (!$buku || $buku['stok'] <= 0) {
        header("Location: add.php?error=Book is out of stock");
        exit;
    }

    // Ambil data anggota untuk notifikasi
    $anggotaStmt = $pdo->prepare("SELECT nama, username FROM anggota WHERE id = ?");
    $anggotaStmt->execute([$anggota_id]);
    $anggota = $anggotaStmt->fetch();

    try {
        $pdo->beginTransaction();

        // Save peminjaman
        $pdo->prepare("INSERT INTO pinjam (buku_id, anggota_id, tgl_pinjam, tgl_kembali, status) VALUES (?,?,?,?,'dipinjam')")
            ->execute([$buku_id, $anggota_id, $tgl_pinjam, $tgl_kembali]);

        // Kurangi stok
        $pdo->prepare("UPDATE buku SET stok = stok - 1 WHERE id = ? AND stok > 0")
            ->execute([$buku_id]);

        // Buat announcement H-1 otomatis (dijadwalkan untuk tgl_kembali - 1 hari)
        $tgl_reminder = date('Y-m-d', strtotime($tgl_kembali . ' -1 day'));
        $tgl_deadline_fmt = date('d M Y', strtotime($tgl_kembali));
        $judul_announce = "Book Return Reminder";
        $isi_announce   = "Hello " . ($anggota['nama'] ?? 'Member') . "! The book \"" . $buku['judul'] . "\" you borrowed is due back tomorrow, " . $tgl_deadline_fmt . ". Don't forget!";

        // Cek apakah kolom reminder_date ada
        try {
            $pdo->prepare("INSERT INTO announcements (judul, isi, reminder_date, anggota_id) VALUES (?,?,?,?)")
                ->execute([$judul_announce, $isi_announce, $tgl_reminder, $anggota_id]);
        } catch (Exception $e) {
            // Kalau kolom belum ada, tambah dulu
            $pdo->exec("ALTER TABLE announcements ADD COLUMN IF NOT EXISTS reminder_date DATE DEFAULT NULL");
            $pdo->exec("ALTER TABLE announcements ADD COLUMN IF NOT EXISTS anggota_id INT DEFAULT NULL");
            $pdo->prepare("INSERT INTO announcements (judul, isi, reminder_date, anggota_id) VALUES (?,?,?,?)")
                ->execute([$judul_announce, $isi_announce, $tgl_reminder, $anggota_id]);
        }

        $pdo->commit();

        $tgl_fmt = date('d M Y', strtotime($tgl_kembali));
        header("Location: index.php?message=Loan recorded! Due date: {$tgl_fmt}");
    } catch (PDOException $e) {
        $pdo->rollBack();
        header("Location: add.php?error=" . urlencode("Error: " . $e->getMessage()));
    }
    exit;
}

header("Location: add.php");
exit;
