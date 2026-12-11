<?php
/**
 * user/book_detail_api.php — ringkasan rating, ulasan, dan penanda (sudah dibaca / pernah dipinjam).
 */
ob_start();
require_once '../includes/auth_user.php';
require_once '../db.php';
require_once '../includes/functions.php';

function bd_out(array $data): void {
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function bd_date($d): string { return $d ? date('d M Y', strtotime($d)) : ''; }

try {
    reviews_ensure_schema($pdo);

    $buku_id    = (int)($_GET['id'] ?? 0);
    $user_id    = current_user_id($pdo);
    $anggota_id = current_anggota_id($pdo);
    if (!$buku_id) bd_out(['ok' => false, 'msg' => 'Invalid book.']);

    // Ringkasan rating
    $st = $pdo->prepare("SELECT COUNT(*) c, AVG(rating) a FROM reviews WHERE buku_id = ? AND rating BETWEEN 1 AND 5");
    $st->execute([$buku_id]);
    $sum = $st->fetch();
    $count = (int)$sum['c'];
    $avg   = $count ? round((float)$sum['a'], 1) : 0;

    // Distribusi bintang 5..1
    $dist = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
    $st = $pdo->prepare("SELECT rating, COUNT(*) c FROM reviews WHERE buku_id = ? AND rating BETWEEN 1 AND 5 GROUP BY rating");
    $st->execute([$buku_id]);
    foreach ($st->fetchAll() as $r) $dist[(int)$r['rating']] = (int)$r['c'];

    // Ulasan terbaru (maks 20)
    $st = $pdo->prepare("
        SELECT r.id, r.user_id, r.rating, r.komentar, r.created_at,
               COALESCE(NULLIF(u.nama,''), NULLIF(TRIM(CONCAT(COALESCE(u.firstname,''),' ',COALESCE(u.lastname,''))),''), u.username, 'Member') AS nama
        FROM reviews r
        LEFT JOIN users u ON u.id = r.user_id
        WHERE r.buku_id = ? AND r.rating BETWEEN 1 AND 5
        ORDER BY r.created_at DESC, r.id DESC
        LIMIT 20
    ");
    $st->execute([$buku_id]);
    $reviews = []; $mine = null;
    foreach ($st->fetchAll() as $r) {
        $item = [
            'nama'     => $r['nama'],
            'rating'   => (int)$r['rating'],
            'komentar' => $r['komentar'] ?? '',
            'tanggal'  => bd_date($r['created_at']),
            'saya'     => $user_id && (int)$r['user_id'] === $user_id,
        ];
        if ($item['saya'] && !$mine) $mine = $item;
        $reviews[] = $item;
    }
    if (!$mine && $user_id) { // ulasan saya mungkin di luar 20 terbaru
        $st = $pdo->prepare("SELECT rating, komentar, created_at FROM reviews WHERE buku_id=? AND user_id=? ORDER BY id DESC LIMIT 1");
        $st->execute([$buku_id, $user_id]);
        if ($m = $st->fetch()) {
            $mine = ['rating' => (int)$m['rating'], 'komentar' => $m['komentar'] ?? '', 'tanggal' => bd_date($m['created_at']), 'saya' => true];
        }
    }

    // Penanda: pernah pinjam / sudah dibaca / mau dibaca
    $pernah = ['kali' => 0, 'terakhir' => null, 'sedang' => false, 'selesai' => 0];
    $sudahBaca = false; $mauBaca = false; $tglBaca = null;
    if ($anggota_id) {
        $st = $pdo->prepare("SELECT COUNT(*) c, MAX(tgl_pinjam) t, COALESCE(SUM(status='dipinjam'),0) s, COALESCE(SUM(status='dikembalikan'),0) k FROM pinjam WHERE buku_id=? AND anggota_id=?");
        $st->execute([$buku_id, $anggota_id]);
        $p = $st->fetch();
        $pernah = [
            'kali'     => (int)$p['c'],
            'terakhir' => $p['t'] ? bd_date($p['t']) : null,
            'sedang'   => (int)$p['s'] > 0,
            'selesai'  => (int)$p['k'],
        ];
        $st = $pdo->prepare("SELECT tgl_selesai FROM sudah_dibaca WHERE buku_id=? AND anggota_id=? LIMIT 1");
        $st->execute([$buku_id, $anggota_id]);
        $row = $st->fetch();
        if ($row) { $sudahBaca = true; $tglBaca = $row['tgl_selesai'] ? bd_date($row['tgl_selesai']) : null; }
        $st = $pdo->prepare("SELECT 1 FROM mau_dibaca WHERE buku_id=? AND anggota_id=? LIMIT 1");
        $st->execute([$buku_id, $anggota_id]);
        $mauBaca = (bool)$st->fetchColumn();
    }

    bd_out([
        'ok'        => true,
        'avg'       => $avg,
        'count'     => $count,
        'dist'      => $dist,
        'reviews'   => $reviews,
        'mine'      => $mine,
        'pernah'    => $pernah,
        'sudahBaca' => $sudahBaca,
        'tglBaca'   => $tglBaca,
        'mauBaca'   => $mauBaca,
        'bolehUlas' => ($pernah['kali'] > 0 || $sudahBaca),
    ]);
} catch (Throwable $e) {
    bd_out(['ok' => false, 'msg' => 'Failed to load details: ' . $e->getMessage()]);
}
