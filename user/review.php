<?php
// Form ulasan lama dihapus (kolomnya tidak cocok dengan tabel `reviews`).
// Rating & ulasan sekarang ada di detail buku pada menu Bookshelf.
require_once '../includes/auth_user.php';
$book_id = isset($_GET['book_id']) ? (int)$_GET['book_id'] : 0;
header('Location: rak_buku.php' . ($book_id ? '?open=' . $book_id : ''));
exit;
