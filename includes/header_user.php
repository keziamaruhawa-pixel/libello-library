<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/path.php';
$ROOT = libello_root_prefix();

// Count unread public announcement notifications
$notif_count = 0;
try {
    if (!isset($pdo)) {
        require_once __DIR__ . '/../db.php';
    }
    $uid = (int)($_SESSION['user_id'] ?? 0);
    $pdo->exec("CREATE TABLE IF NOT EXISTS ann_read_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        announcement_id INT NOT NULL,
        read_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_user_ann (user_id, announcement_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    try {
        require_once __DIR__ . '/functions.php';
        announcements_ensure_schema($pdo);
    } catch (Throwable $e) {
    }

    $nc = $pdo->prepare("
        SELECT COUNT(*) FROM announcements
        WHERE anggota_id IS NULL
          AND id NOT IN (SELECT announcement_id FROM ann_read_log WHERE user_id = ?)
    ");
    $nc->execute([$uid]);
    $notif_count = (int)$nc->fetchColumn();
} catch (Exception $e) {
    $notif_count = 0;
}

// Personal notifications from admin
try {
    require_once __DIR__ . '/notifications.php';
    $notif_count += notif_unread_count($pdo, (int)($_SESSION['user_id'] ?? 0));
} catch (Throwable $e) {
}

// Sound effects configuration (assets/sfx.js)
$sfx_cfg = [
    'uid'           => (int)($_SESSION['user_id'] ?? 0),
    'notice'        => null,
    'ann'           => 0,
    'onload'        => $sfx_on_load ?? null,
    'poll'          => $ROOT . 'user/notif_poll.php',
    'announcements' => $ROOT . 'user/announcements.php',
];
try {
    $sfx_state = notif_state($pdo, $sfx_cfg['uid']);
    $sfx_cfg['notice'] = $sfx_state['notice'];
    $sfx_cfg['ann']    = $sfx_state['ann'];
} catch (Throwable $e) {
}

// Resolve top-bar profile avatar (supports permanent Base64 Data URI and legacy paths)
$hdr_avatar_src = '';
$hdr_initial    = strtoupper(substr((string)($_SESSION['username'] ?? '?'), 0, 1));
try {
    $as = $pdo->prepare("SELECT avatar FROM users WHERE id = ? LIMIT 1");
    $as->execute([(int)($_SESSION['user_id'] ?? 0)]);
    $rawAvatar = trim((string)($as->fetchColumn() ?: ''));

    if ($rawAvatar !== '') {
        if (strpos($rawAvatar, 'data:image/') === 0 || preg_match('#^https?://#i', $rawAvatar)) {
            $hdr_avatar_src = $rawAvatar;
        } else {
            $fileName = basename($rawAvatar);
            if (is_file(__DIR__ . '/../uploads/profile/' . $fileName)) {
                $hdr_avatar_src = $ROOT . 'uploads/profile/' . rawurlencode($fileName);
            } elseif (is_file(__DIR__ . '/../uploads/profiles/' . $fileName)) {
                $hdr_avatar_src = $ROOT . 'uploads/profiles/' . rawurlencode($fileName);
            }
        }
    }
} catch (Throwable $e) {
    $hdr_avatar_src = '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= $page_title ?? $judul_halaman ?? 'User Dashboard' ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=Lato:wght@300;400;700&family=Caveat:wght@600&display=swap" rel="stylesheet">
    <style>
        /* ══ COZY LIBRARY THEME ══ */
        :root {
            --coklat-dark:   #3F1628;
            --coklat-main:   #5E233C;
            --coklat-mid:    #886945;
            --coklat-light:  #CDBF98;
            --coklat-cream:  #F4EFE0;
            --coklat-hover:  #733050;
            --coklat-border: #886945;
            --coklat-text:   #E6DCC0;
            --paper:         #F1ECDD;
            --paper-2:       #E8E0C8;
            --paper-3:       #FAF7EE;
            --sage:          #525844;
            --lamp:          #CDBF98;
            --ink:           #533B26;
            --line:          #D9CEAA;
        }

        * { box-sizing: border-box; }
        body {
            font-family: 'Lato', sans-serif;
            color: var(--ink);
            background-color: var(--paper);
            background-image:
                radial-gradient(1200px 500px at 85% -10%, rgba(217,200,147,.28), transparent 60%),
                radial-gradient(900px 500px at -10% 110%, rgba(118,126,97,.12), transparent 60%),
                repeating-linear-gradient(0deg, rgba(111,53,80,.025) 0 1px, transparent 1px 3px);
            background-attachment: fixed;
        }
        h1, h2, h3, h4, h5, h6 { font-family: 'Playfair Display', serif; color: var(--coklat-dark); }
        a { color: var(--coklat-mid); }
        a:hover { color: var(--coklat-dark); }

        /* ── SIDEBAR ── */
        .sidebar {
            min-height: 100vh;
            background:
                repeating-linear-gradient(90deg, rgba(0,0,0,.07) 0 2px, transparent 2px 9px),
                linear-gradient(180deg, #351322 0%, #46192c 55%, #562037 100%);
            padding-top: 0;
            box-shadow: 4px 0 18px rgba(53,19,34,.35);
            border-right: 3px solid var(--coklat-border);
        }
        .sidebar-brand {
            background: rgba(0,0,0,.18);
            padding: 20px 16px 16px;
            border-bottom: 2px solid var(--coklat-border);
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .sidebar-brand span.brand-icon { font-size: 1.7rem; font-weight: 700; font-family: "Playfair Display", serif; }
        .sidebar-brand span.brand-text {
            font-family: 'Playfair Display', serif;
            color: var(--coklat-cream);
            font-size: 1.1rem;
            font-weight: 700;
            letter-spacing: .4px;
        }
        .sidebar-brand span.brand-sub {
            display: block;
            font-size: .62rem;
            color: var(--coklat-light);
            font-family: 'Lato', sans-serif;
            font-weight: 300;
            letter-spacing: 1.6px;
            text-transform: uppercase;
            margin-top: 1px;
        }
        .sidebar .list-group { padding: 6px 8px; }
        .sidebar .list-group-item {
            color: var(--coklat-text);
            background: transparent;
            border: none;
            border-radius: 10px !important;
            padding: 10px 14px;
            margin-bottom: 2px;
            font-size: .88rem;
            transition: background .18s, padding-left .18s, transform .18s;
        }
        .sidebar .list-group-item:hover { background: rgba(217,200,147,.12); color: #ffffff; padding-left: 20px; }
        .sidebar .list-group-item.active {
            background: linear-gradient(90deg, rgba(145,114,76,.9), rgba(145,114,76,.55)) !important;
            color: #ffffff !important;
            font-weight: 700;
            box-shadow: inset 4px 0 0 var(--coklat-cream), 0 2px 8px rgba(0,0,0,.25);
        }
        .sidebar-divider { border-top: 1px dashed rgba(186,168,124,.35); margin: 10px 6px; }

        /* ── TOP BAR ── */
        .top-bar {
            background: linear-gradient(180deg, var(--paper-3), #f2e9ca);
            border-bottom: 3px double var(--coklat-light);
            padding: 12px 26px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 3px 12px rgba(86,32,55,.1);
        }
        .top-bar h4 { margin: 0; font-size: 1.2rem; color: var(--coklat-main); }
        .top-bar .top-right { display: flex; align-items: center; gap: 16px; }
        .top-bar .top-user { font-size: .85rem; color: #8b6c47; }
        .top-bar .top-user strong { color: var(--coklat-main); }

        .top-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            overflow: hidden;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, var(--coklat-main), var(--coklat-mid));
            color: #fff;
            font-weight: 700;
            font-size: .85rem;
            text-decoration: none;
            border: 2px solid var(--coklat-light);
            flex: none;
        }
        .top-avatar img { width: 100%; height: 100%; object-fit: cover; display: block; }

        /* ── NOTIFICATION BELL ── */
        .notif-bell-wrap { position: relative; display: inline-flex; align-items: center; text-decoration: none; }
        .notif-bell-wrap .bell-icon { font-size: 1.3rem; }
        .notif-badge {
            position: absolute;
            top: -5px;
            right: -9px;
            background: #af3852;
            color: #ffffff;
            font-size: .6rem;
            font-weight: 800;
            border-radius: 50%;
            min-width: 17px;
            height: 17px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0 3px;
            animation: notifPulse 2.4s ease-in-out infinite;
        }
        @keyframes notifPulse {
            0%, 100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(175,56,82,.45); }
            50% { transform: scale(1.1); box-shadow: 0 0 0 5px rgba(175,56,82,0); }
        }

        /* ── CONTENT ── */
        .konten { padding: 0; display: flex; flex-direction: column; min-height: 100vh; }
        .konten-inner { padding: 26px; flex: 1; }

        /* ── CARDS & FORMS ── */
        .konten-inner .card, .konten-inner .gs-card {
            background: var(--paper-3);
            border: 1px solid var(--line);
            border-radius: 16px;
            box-shadow: 0 3px 16px rgba(86,32,55,.09);
        }
        .konten-inner .modal-content { background: var(--paper-3); border-radius: 18px; border: 1px solid var(--line); }
        .form-control, .form-select { background-color: #f9f6ec; border: 1.5px solid var(--line); border-radius: 10px; }
        .form-control:focus, .form-select:focus {
            border-color: var(--coklat-border);
            box-shadow: 0 0 0 .22rem rgba(145,114,76,.2);
            background-color: #ffffff;
        }
        .alert { border-radius: 12px; }
        hr { border-color: var(--line); opacity: 1; }

        .coklat-header { background: linear-gradient(90deg, var(--coklat-main), var(--coklat-mid)) !important; color: #ffffff !important; }
        .card-header.bg-dark { background: linear-gradient(90deg, var(--coklat-dark), var(--coklat-main)) !important; }

        /* ── BUTTONS ── */
        .btn { border-radius: 10px; }
        .btn-coklat, .btn-primary {
            background: linear-gradient(135deg, var(--coklat-main), var(--coklat-mid)) !important;
            color: #ffffff !important;
            border: none !important;
            font-weight: 700;
        }
        .btn-coklat:hover, .btn-primary:hover {
            background: linear-gradient(135deg, var(--coklat-hover), var(--coklat-main)) !important;
            color: #ffffff !important;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(86,32,55,.3) !important;
        }
        .btn-outline-secondary { color: var(--coklat-mid); border-color: var(--coklat-light); }
        .btn-outline-secondary:hover { background: var(--coklat-mid); border-color: var(--coklat-mid); color: #ffffff; }

        /* ── TABLE ── */
        .table { --bs-table-bg: transparent; }
        .table-dark thead, thead.table-dark { background: linear-gradient(90deg, var(--coklat-dark), var(--coklat-main)) !important; }
        .table-dark th { background: transparent !important; }

        /* ── SCROLLBAR ── */
        ::-webkit-scrollbar { width: 8px; height: 8px; }
        ::-webkit-scrollbar-track { background: #e6dec5; }
        ::-webkit-scrollbar-thumb { background: var(--coklat-light); border-radius: 4px; }
    </style>
    <?php include __DIR__ . '/theme_palette.php'; ?>
    <link rel="stylesheet" href="<?= $ROOT ?>assets/responsive.css?v=1">
    <script src="<?= $ROOT ?>assets/responsive.js?v=1" defer></script>
    <script>window.LIBELLO_SFX = <?= json_encode($sfx_cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
    <script src="<?= $ROOT ?>assets/sfx.js?v=32" defer></script>
</head>
<body>
<div class="app-wrap">
<div class="app-shell">
    <!-- User Sidebar -->
    <aside class="sidebar" id="appSidebar" aria-label="Main menu">
        <div class="sidebar-brand">
            <span class="brand-icon">L</span>
            <div>
                <span class="brand-text">My Library</span>
                <span class="brand-sub">Libello Team</span>
            </div>
            <button type="button" class="sb-close" aria-label="Close menu">✕</button>
        </div>
        <?php include __DIR__ . '/sidebar_user.php'; ?>
    </aside>
    <div class="sb-backdrop" aria-hidden="true"></div>
    <!-- Content -->
    <div class="konten">
        <div class="top-bar">
            <button type="button" class="nav-toggle" aria-label="Open menu" aria-controls="appSidebar" aria-expanded="false"><span class="bars"></span></button>
            <h4><?= $page_title ?? $judul_halaman ?? '' ?></h4>
            <div class="top-right">
                <!-- Notification Bell -->
                <a href="<?= $ROOT ?>user/announcements.php" class="notif-bell-wrap"
                   title="<?= $notif_count > 0 ? "$notif_count new notifications" : 'Announcements' ?>">
                    <span class="bell-icon"><svg class="bell-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg></span>
                    <?php if ($notif_count > 0): ?>
                    <span class="notif-badge"><?= $notif_count > 9 ? '9+' : $notif_count ?></span>
                    <?php endif; ?>
                </a>
                <a href="<?= $ROOT ?>user/profile.php" class="top-avatar" title="My Profile"><?php if ($hdr_avatar_src !== ''): ?><img src="<?= htmlspecialchars($hdr_avatar_src, ENT_QUOTES, 'UTF-8') ?>" alt="Profile avatar"><?php else: ?><?= htmlspecialchars($hdr_initial, ENT_QUOTES, 'UTF-8') ?><?php endif; ?></a>
                <span class="top-user"><span class="hi-word">Welcome, </span><strong><?= htmlspecialchars($_SESSION['username'] ?? '') ?></strong></span>
            </div>
        </div>
        <div class="konten-inner">