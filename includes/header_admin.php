<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/path.php';
$ROOT = libello_root_prefix();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= $judul_halaman ?? $page_title ?? 'Admin Dashboard' ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --coklat-dark:   #3F1628;
            --coklat-main:   #5E233C;
            --coklat-mid:    #886945;
            --coklat-light:  #CDBF98;
            --coklat-cream:  #F4EFE0;
            --coklat-hover:  #733050;
            --coklat-border: #886945;
            --coklat-text:   #E6DCC0;
        }

        * { box-sizing: border-box; }
        body {
            background: #eee8d5;
            font-family: 'Lato', sans-serif;
        }

        /* ── SIDEBAR ── */
        .sidebar {
            min-height: 100vh;
            background: linear-gradient(180deg, var(--coklat-dark) 0%, var(--coklat-main) 100%);
            padding-top: 0;
            box-shadow: 3px 0 12px rgba(62,22,39,.35);
        }
        .sidebar-brand {
            background: var(--coklat-dark);
            padding: 18px 16px 14px;
            border-bottom: 2px solid var(--coklat-border);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .sidebar-brand span.brand-icon { font-size: 1.6rem; }
        .sidebar-brand span.brand-text {
            font-family: 'Playfair Display', serif;
            color: var(--coklat-cream);
            font-size: 1.05rem;
            font-weight: 700;
            letter-spacing: .4px;
        }
        .sidebar-brand span.brand-sub {
            display: block;
            font-size: .65rem;
            color: var(--coklat-light);
            font-family: 'Lato', sans-serif;
            font-weight: 300;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-top: 1px;
        }
        .sidebar .list-group-item {
            color: var(--coklat-text);
            background: transparent;
            border: none;
            border-radius: 0 !important;
            padding: 10px 18px;
            font-size: .88rem;
            transition: background .15s, padding-left .15s;
        }
        .sidebar .list-group-item:hover {
            background: rgba(255,255,255,.08);
            color: #ffffff;
            padding-left: 24px;
        }
        .sidebar .list-group-item.active {
            background: var(--coklat-border) !important;
            color: #ffffff !important;
            font-weight: 700;
            border-left: 4px solid var(--coklat-cream) !important;
        }
        .sidebar-divider {
            border-top: 1px solid rgba(190,172,129,.25);
            margin: 8px 0;
        }

        /* ── TOP BAR ── */
        .top-bar {
            background: #ffffff;
            border-bottom: 3px solid var(--coklat-light);
            padding: 12px 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0;
            box-shadow: 0 2px 8px rgba(97,38,63,.1);
        }
        .top-bar h4 {
            margin: 0;
            font-family: 'Playfair Display', serif;
            font-size: 1.15rem;
            color: var(--coklat-main);
        }
        .top-bar .top-user {
            font-size: .85rem;
            color: #997b89;
        }
        .top-bar .top-user strong {
            color: var(--coklat-main);
        }

        /* ── CONTENT ── */
        .konten {
            padding: 0;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }
        .konten-inner {
            padding: 24px;
            flex: 1;
        }

        /* ── CARD HEADERS ── */
        .coklat-header {
            background: linear-gradient(90deg, var(--coklat-main), var(--coklat-mid)) !important;
            color: #ffffff !important;
        }
        .card-header.bg-dark {
            background: linear-gradient(90deg, var(--coklat-dark), var(--coklat-main)) !important;
        }

        /* ── BUTTONS ── */
        .btn-coklat {
            background: linear-gradient(135deg, var(--coklat-main), var(--coklat-mid));
            color: #ffffff;
            border: none;
            font-weight: 700;
        }
        .btn-coklat:hover {
            background: linear-gradient(135deg, var(--coklat-hover), var(--coklat-main));
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(97,38,63,.3);
        }

        /* ── TABLE HEADERS ── */
        .table-dark thead, thead.table-dark {
            background: linear-gradient(90deg, var(--coklat-dark), var(--coklat-main)) !important;
        }
        .table-dark th {
            background: transparent !important;
        }

        /* ── BADGE OVERRIDES ── */
        .badge.bg-primary { background: var(--coklat-mid) !important; }

        /* ── SCROLLBAR ── */
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: #ece5d0; }
        ::-webkit-scrollbar-thumb { background: var(--coklat-light); border-radius: 3px; }
    </style>
    <?php include __DIR__ . '/theme_palette.php'; ?>
    <link rel="stylesheet" href="<?= $ROOT ?>assets/responsive.css?v=1">
    <script src="<?= $ROOT ?>assets/responsive.js?v=1" defer></script>
</head>
<body>
<div class="app-wrap">
<div class="app-shell">
    <!-- Admin Sidebar -->
    <aside class="sidebar" id="appSidebar" aria-label="Main menu">
        <div class="sidebar-brand">
            <span class="brand-icon">L</span>
            <div>
                <span class="brand-text">Libello</span>
                <span class="brand-sub">Library System</span>
            </div>
            <button type="button" class="sb-close" aria-label="Close menu">✕</button>
        </div>
        <?php include __DIR__ . '/sidebar_admin.php'; ?>
    </aside>
    <div class="sb-backdrop" aria-hidden="true"></div>
    <!-- Content -->
    <div class="konten">
        <div class="top-bar">
            <button type="button" class="nav-toggle" aria-label="Open menu" aria-controls="appSidebar" aria-expanded="false"><span class="bars"></span></button>
            <h4><?= $judul_halaman ?? $page_title ?? '' ?></h4>
            <span class="top-user"><span class="hi-word">Hello, </span><strong><?= htmlspecialchars($_SESSION['username'] ?? '') ?></strong></span>
        </div>
        <div class="konten-inner">