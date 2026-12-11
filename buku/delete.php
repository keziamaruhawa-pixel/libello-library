<?php
require_once '../includes/auth_admin.php';
require_once '../db.php';

$id = (int)($_GET['id'] ?? 0);
if ($id) {
    // Delete cover image if exists
    $book = $pdo->prepare("SELECT cover_image FROM buku WHERE id = ?");
    $book->execute([$id]);
    $row = $book->fetch();
    if ($row && $row['cover_image'] && file_exists('../uploads/covers/' . $row['cover_image'])) {
        unlink('../uploads/covers/' . $row['cover_image']);
    }
    $pdo->prepare("DELETE FROM buku WHERE id = ?")->execute([$id]);
}
header('Location: index.php?msg=Book+deleted');
exit;
