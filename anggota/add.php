<?php
// Dinonaktifkan: form ini memakai kolom yang tidak ada di tabel `users` dan bisa membuat akun ber-role admin
// di tabel member. Member mendaftar sendiri lewat register.php; admin dikelola di tabel `admins`.
require_once '../includes/auth_admin.php';
header('Location: index.php');
exit;
