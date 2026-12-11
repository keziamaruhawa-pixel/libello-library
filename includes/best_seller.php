<?php
// Cegah dimuat dua kali (di macOS path beda huruf besar/kecil dianggap file berbeda oleh require_once)
if (!defined('LIBELLO_INC_BEST_SELLER')) {
define('LIBELLO_INC_BEST_SELLER', true);
/**
 * includes/best_seller.php — query Top-N buku paling sering dipinjam.
 * (Versi lama memakai tabel `borrow`/`book` yang tidak ada di database ini.)
 */
function get_best_sellers(PDO $pdo, int $limit = 10): array {
    $limit = max(1, min(50, $limit));
    $st = $pdo->query("
        SELECT b.id, b.judul AS title, b.pengarang AS author, b.cover_image, b.stok,
               COUNT(p.id) AS total_borrowed
        FROM buku b
        LEFT JOIN pinjam p ON p.buku_id = b.id
        GROUP BY b.id, b.judul, b.pengarang, b.cover_image, b.stok
        ORDER BY total_borrowed DESC, b.id ASC
        LIMIT $limit
    ");
    return $st->fetchAll();
}

} // end guard LIBELLO_INC_BEST_SELLER
