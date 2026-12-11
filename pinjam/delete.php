<?php
require_once '../includes/auth_admin.php';
require_once '../db.php';

$id = $_GET['id'] ?? null;
if (!$id) { header("Location: index.php"); exit; }

$stmt = $pdo->prepare("SELECT * FROM pinjam WHERE id = ?");
$stmt->execute([$id]);
$pinjam = $stmt->fetch();

if ($pinjam && $pinjam['status'] === 'dipinjam') {
    $pdo->prepare("UPDATE buku SET stok = stok + 1 WHERE id = ?")->execute([$pinjam['buku_id']]);
}

$pdo->prepare("DELETE FROM pinjam WHERE id = ?")->execute([$id]);
header("Location: index.php?message=Loan record deleted successfully");
exit;
