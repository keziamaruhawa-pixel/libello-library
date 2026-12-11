<?php
// Cegah dimuat dua kali
if (!defined('LIBELLO_INC_NOTIFICATIONS')) {
define('LIBELLO_INC_NOTIFICATIONS', true);
/**
 * includes/notifications.php — notifikasi pribadi dari admin ke member (v32)
 * Dipakai untuk memberi tahu member beserta ALASAN saat admin menghapus foto profil / banner.
 * Tabel `user_notifications` dibuat otomatis (tidak wajib migrasi).
 */

function notif_ensure_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS user_notifications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            admin_id INT NULL,
            type VARCHAR(30) NOT NULL DEFAULT 'info',
            title VARCHAR(200) NOT NULL,
            message TEXT NULL,
            reason TEXT NULL,
            is_read TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_user_read (user_id, is_read),
            KEY idx_user_created (user_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) { /* abaikan; fungsi lain akan gagal diam-diam */ }
    $done = true;
}

/** Buat notifikasi untuk satu member. Return id notifikasi. Melempar exception bila gagal. */
function notif_create(PDO $pdo, int $userId, string $type, string $title, string $message, ?string $reason = null, ?int $adminId = null): int {
    $st = $pdo->prepare("INSERT INTO user_notifications (user_id, admin_id, type, title, message, reason) VALUES (?,?,?,?,?,?)");
    $st->execute([$userId, $adminId, $type, $title, $message, $reason]);
    return (int)$pdo->lastInsertId();
}

/** Jumlah notifikasi admin yang belum dibaca member. */
function notif_unread_count(PDO $pdo, int $userId): int {
    if ($userId <= 0) return 0;
    try {
        notif_ensure_schema($pdo);
        $st = $pdo->prepare("SELECT COUNT(*) FROM user_notifications WHERE user_id = ? AND is_read = 0");
        $st->execute([$userId]);
        return (int)$st->fetchColumn();
    } catch (Throwable $e) { return 0; }
}

/** Daftar notifikasi member (terbaru dulu). */
function notif_list(PDO $pdo, int $userId, int $limit = 50, bool $onlyUnread = false): array {
    if ($userId <= 0) return [];
    try {
        notif_ensure_schema($pdo);
        $sql = "SELECT * FROM user_notifications WHERE user_id = ?" . ($onlyUnread ? " AND is_read = 0" : "")
             . " ORDER BY created_at DESC, id DESC LIMIT " . max(1, (int)$limit);
        $st = $pdo->prepare($sql);
        $st->execute([$userId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return []; }
}

/** Tandai dibaca: satu notifikasi ($id) atau semuanya ($id = null). Hanya milik member itu sendiri. */
function notif_mark_read(PDO $pdo, int $userId, ?int $id = null): void {
    if ($userId <= 0) return;
    try {
        notif_ensure_schema($pdo);
        if ($id === null) {
            $pdo->prepare("UPDATE user_notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0")->execute([$userId]);
        } else {
            $pdo->prepare("UPDATE user_notifications SET is_read = 1 WHERE user_id = ? AND id = ?")->execute([$userId, $id]);
        }
    } catch (Throwable $e) { /* abaikan */ }
}

/** Ikon kecil per jenis notifikasi (dipakai di halaman Announcements & popup). */
function notif_icon(string $type): string {
    switch ($type) {
        case 'fine_paid':     return '';
        case 'book_returned': return '';
        case 'avatar_removed':
        case 'banner_removed': return '';
        default:              return '';
    }
}

/**
 * Kirim notifikasi otomatis ke member saat admin menyelesaikan sesuatu pada pinjamannya.
 *   $event = 'fine_paid'     → denda dikonfirmasi lunas
 *   $event = 'book_returned' → buku sudah diterima / pengembalian selesai
 * Tidak pernah melempar error: kegagalan notifikasi tidak boleh menggagalkan aksi admin.
 */
function notif_loan_event(PDO $pdo, string $event, int $pinjamId, ?int $amount = null): void {
    try {
        notif_ensure_schema($pdo);
        $st = $pdo->prepare("SELECT b.judul, u.id AS user_id
                             FROM pinjam p
                             JOIN buku b ON b.id = p.buku_id
                             JOIN anggota a ON a.id = p.anggota_id
                             JOIN users u ON u.username = a.username
                             WHERE p.id = ? LIMIT 1");
        $st->execute([$pinjamId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) return;
        $book = (string)$r['judul'];
        if ($event === 'fine_paid') {
            $title = 'Your fine payment is confirmed';
            $msg   = 'The admin confirmed your fine' . ($amount ? ' of Rp ' . number_format($amount, 0, ',', '.') : '')
                   . ' for "' . $book . '" as paid. Thank you!';
        } elseif ($event === 'book_returned') {
            $title = 'Your book return is complete';
            $msg   = '"' . $book . '" has been received by the library and your loan is now completed. Thank you!';
        } else {
            return;
        }
        notif_create($pdo, (int)$r['user_id'], $event, $title, $msg, null, (int)($_SESSION['user_id'] ?? 0) ?: null);
    } catch (Throwable $e) { /* abaikan */ }
}

/**
 * Keadaan notifikasi terkini untuk satu member (dipakai header + polling efek suara):
 *   total  = pengumuman umum belum dibaca + notifikasi admin belum dibaca (angka di lonceng)
 *   notice = notifikasi admin belum dibaca yang paling baru [id,type,title] atau null
 *   ann    = id pengumuman umum belum dibaca yang paling baru (0 bila tidak ada)
 */
function notif_state(PDO $pdo, int $uid): array {
    $out = ['total' => 0, 'notice' => null, 'ann' => 0];
    if ($uid <= 0) return $out;
    try {
        notif_ensure_schema($pdo);
        $st = $pdo->prepare("SELECT id, type, title FROM user_notifications WHERE user_id = ? AND is_read = 0 ORDER BY id DESC LIMIT 1");
        $st->execute([$uid]);
        if ($r = $st->fetch(PDO::FETCH_ASSOC)) $out['notice'] = ['id' => (int)$r['id'], 'type' => (string)$r['type'], 'title' => (string)$r['title']];
        $out['total'] += notif_unread_count($pdo, $uid);
    } catch (Throwable $e) {}
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS ann_read_log (
            id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, announcement_id INT NOT NULL,
            read_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY uniq_user_ann (user_id, announcement_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $st = $pdo->prepare("SELECT COUNT(*), COALESCE(MAX(id), 0) FROM announcements
                             WHERE anggota_id IS NULL AND id NOT IN (SELECT announcement_id FROM ann_read_log WHERE user_id = ?)");
        $st->execute([$uid]);
        [$c, $m] = $st->fetch(PDO::FETCH_NUM);
        $out['total'] += (int)$c;
        $out['ann']    = (int)$m;
    } catch (Throwable $e) {}
    return $out;
}

} // end guard LIBELLO_INC_NOTIFICATIONS
