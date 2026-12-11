<?php
require_once '../includes/auth_admin.php';
require_once '../db.php';

$id = $_GET['id'] ?? null;
if (!$id) { header("Location: index.php"); exit; }

$pdo->prepare("DELETE FROM kategori WHERE id = ?")->execute([$id]);
header("Location: index.php?message=Category successfully deleted");
exit;
