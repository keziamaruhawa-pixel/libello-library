<?php
require_once '../includes/auth_admin.php';
require_once '../db.php';
require_once '../includes/profile.php';

$id = $_GET['id'] ?? null;
if (!$id) { header("Location: index.php"); exit; }

// hapus foto profil & banner member dari server supaya tidak jadi file yatim
$st = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'user'");
$st->execute([$id]);
if ($u = $st->fetch(PDO::FETCH_ASSOC)) profile_delete_all_files($u);

$pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'user'")->execute([$id]);
header("Location: index.php?message=Member successfully deleted");
exit;
