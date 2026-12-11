<?php 
$ROOT = $ROOT ?? ''; 
$menu = $menu ?? '';
require_once __DIR__ . '/../db.php';

// 1. Notif Pengumuman
$ann_notif = 0;
$uid = $_SESSION['user_id'] ?? 0;
$uname = $_SESSION['username'] ?? '';
try {
    $nc = $pdo->prepare("
        SELECT COUNT(*) FROM announcements 
        WHERE (anggota_id IS NULL OR anggota_id = (SELECT id FROM anggota WHERE username=? LIMIT 1))
          AND id NOT IN (SELECT announcement_id FROM ann_read_log WHERE user_id=?)
    ");
    $nc->execute([$uname, $uid]);
    $ann_notif = (int)$nc->fetchColumn();
} catch(Exception $e){ $ann_notif = 0; }
// + notifikasi pribadi dari admin yang belum dibaca
try {
    require_once __DIR__ . '/notifications.php';
    $ann_notif += notif_unread_count($pdo, (int)$uid);
} catch (Throwable $e) {}

// 2. Notif Denda/Overdue (Baru)
$overdue_count = 0;
try {
    $stmtO = $pdo->prepare("
        SELECT COUNT(*) FROM pinjam 
        WHERE anggota_id = (SELECT id FROM anggota WHERE username=? LIMIT 1) 
        AND status='dipinjam' AND tgl_kembali < CURDATE()
    ");
    $stmtO->execute([$uname]);
    $overdue_count = (int)$stmtO->fetchColumn();
} catch(Exception $e){ $overdue_count = 0; }
?>

<div class="list-group mt-2">
    <a href="<?= $ROOT ?>index_user.php" class="list-group-item list-group-item-action <?= $menu == 'dashboard' ? 'active' : '' ?>">Dashboard</a>
    <a href="<?= $ROOT ?>user/rak_buku.php" class="list-group-item list-group-item-action <?= $menu == 'rak_buku' ? 'active' : '' ?>">Bookshelf</a>
    <a href="<?= $ROOT ?>user/pinjam_request.php" class="list-group-item list-group-item-action <?= $menu == 'pinjam_request' ? 'active' : '' ?>">Borrow Request</a>
    
    <a href="<?= $ROOT ?>user/loans.php" class="list-group-item list-group-item-action <?= $menu == 'loans' ? 'active' : '' ?>" style="display:flex; justify-content:space-between; align-items:center;">
        <span>My Loans</span>
        <?php if ($overdue_count > 0): ?>
            <span class="badge bg-danger" style="font-size:0.6rem;"><?= $overdue_count ?> Overdue</span>
        <?php endif; ?>
    </a>

    <a href="<?= $ROOT ?>user/announcements.php" class="list-group-item list-group-item-action <?= $menu == 'announcements' ? 'active' : '' ?>" style="display:flex; justify-content:space-between; align-items:center;">
        <span>Announcements</span>
        <?php if ($ann_notif > 0): ?>
            <span class="badge bg-danger" style="border-radius:50%;"><?= $ann_notif ?></span>
        <?php endif; ?>
    </a>

    <a href="<?= $ROOT ?>user/profile.php" class="list-group-item list-group-item-action <?= $menu == 'profile' ? 'active' : '' ?>">My Profile</a>
    
    <div class="sidebar-divider"></div>
    <a href="<?= $ROOT ?>logout.php" class="list-group-item list-group-item-action" style="color:#f1d1d8;">Logout</a>
</div>