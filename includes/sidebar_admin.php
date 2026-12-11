<?php $ROOT = $ROOT ?? ''; ?>
<div class="list-group mt-2">
    <a href="<?= $ROOT ?>index_admin.php"
       class="list-group-item list-group-item-action <?= $menu == 'home' ? 'active' : '' ?>">
       Dashboard
    </a>

    <a href="<?= $ROOT ?>fines.php"
       class="list-group-item list-group-item-action <?= $menu == 'fines' ? 'active' : '' ?>">
       <?php
       try {
           // Badge untuk denda yang belum dibayar
           $cntFines = $pdo->query("SELECT COUNT(*) FROM denda WHERE status_bayar='belum'")->fetchColumn();
       } catch(Exception $e){ $cntFines = 0; }
       ?>
       Fines
       <?php if ($cntFines > 0): ?>
         <span class="badge ms-1" style="background:#beac81;color:#3e1627;"><?= $cntFines ?></span>
       <?php endif; ?>
    </a>

    <a href="<?= $ROOT ?>rak_buku.php"
       class="list-group-item list-group-item-action <?= $menu == 'rak_buku' ? 'active' : '' ?>">
       Bookshelf
    </a>

    <a href="<?= $ROOT ?>anggota/index.php"
       class="list-group-item list-group-item-action <?= $menu == 'anggota' ? 'active' : '' ?>">
       Members
    </a>

    <a href="<?= $ROOT ?>pinjam/index.php"
       class="list-group-item list-group-item-action <?= $menu == 'pinjam' ? 'active' : '' ?>">
       Loans
    </a>
    
    <a href="<?= $ROOT ?>pinjam/requests.php"
       class="list-group-item list-group-item-action <?= $menu == 'pinjam_request' ? 'active' : '' ?>"
       style="padding-left:28px;font-size:.85rem;">
       <?php
       try {
           $cntReq = $pdo->query("SELECT COUNT(*) FROM pinjam_request WHERE status='menunggu'")->fetchColumn();
       } catch(Exception $e){ $cntReq = 0; }
       ?>
       Borrow Requests
       <?php if ($cntReq > 0): ?>
         <span class="badge ms-1" style="background:#beac81;color:#3e1627;"><?= $cntReq ?></span>
       <?php endif; ?>
    </a>

    <a href="<?= $ROOT ?>admin_gosend.php"
       class="list-group-item list-group-item-action <?= $menu == 'gosend' ? 'active' : '' ?>"
       style="padding-left:28px;font-size:.85rem;">
       <?php
       try {
           $cntGs = $pdo->query("SELECT COUNT(*) FROM gosend_return WHERE status IN ('diajukan','dalam_pengiriman')")->fetchColumn();
       } catch(Exception $e){ $cntGs = 0; }
       ?>
       GoSend / Grab Returns
       <?php if ($cntGs > 0): ?>
         <span class="badge ms-1" style="background:#beac81;color:#3e1627;"><?= $cntGs ?></span>
       <?php endif; ?>
    </a>

    <a href="<?= $ROOT ?>damaged_books.php"
       class="list-group-item list-group-item-action <?= $menu == 'damaged_books' ? 'active' : '' ?>">
       <?php
       try {
           $cntDamaged = $pdo->query("SELECT COUNT(*) FROM damaged_books WHERE status='pending'")->fetchColumn();
       } catch(Exception $e){ $cntDamaged = 0; }
       ?>
       Damaged Books
       <?php if ($cntDamaged > 0): ?>
         <span class="badge ms-1" style="background:#beac81;color:#3e1627;"><?= $cntDamaged ?></span>
       <?php endif; ?>
    </a>

    <div class="sidebar-divider"></div>
    <a href="<?= $ROOT ?>announcement_list.php"
       class="list-group-item list-group-item-action <?= $menu == 'announcement' ? 'active' : '' ?>">
       Announcements
    </a>
    <a href="<?= $ROOT ?>visitor_logs.php"
       class="list-group-item list-group-item-action <?= $menu == 'visitor_logs' ? 'active' : '' ?>">
       Visitor Logs
    </a>
    <div class="sidebar-divider"></div>
    <a href="<?= $ROOT ?>admin_account.php" class="list-group-item list-group-item-action <?= ($menu ?? '') == 'account' ? 'active' : '' ?>">
        My Account
    </a>
    <a href="<?= $ROOT ?>logout.php" class="list-group-item list-group-item-action" style="color:#f1d1d8;">
        Logout
    </a>
</div>