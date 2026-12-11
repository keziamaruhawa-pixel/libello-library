<?php
$menu = $menu ?? '';
$R = $ROOT ?? '';
?>
<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div class="brand-icon">L</div>
    <div>
      <div class="brand-name">Libello</div>
      <div class="brand-sub">LIBRARY SYSTEM</div>
    </div>
  </div>

  <nav class="sidebar-nav">
    <a href="<?= $R ?>index_admin.php" class="<?= $menu === 'dashboard' ? 'active' : '' ?>">Dashboard</a>
    <a href="<?= $R ?>fines.php" class="<?= $menu === 'fines' ? 'active' : '' ?>">Fines</a>
    <a href="<?= $R ?>bookshelf.php" class="<?= $menu === 'bookshelf' ? 'active' : '' ?>">Bookshelf</a>
    <a href="<?= $R ?>anggota/index.php" class="<?= $menu === 'anggota' ? 'active' : '' ?>">Members</a>

    <div class="nav-group">
      <a href="<?= $R ?>pinjam/index.php" class="<?= $menu === 'pinjam' ? 'active' : '' ?>">Loans</a>
      <div class="nav-sub">
        <a href="<?= $R ?>pinjam/requests.php" class="<?= $menu === 'requests' ? 'active' : '' ?>">Borrow Requests</a>
        <a href="<?= $R ?>admin_gosend.php" class="<?= $menu === 'gosend' ? 'active' : '' ?>">GoSend / Grab Returns</a>
      </div>
    </div>

    <a href="<?= $R ?>damaged_books.php" class="<?= $menu === 'damaged' ? 'active' : '' ?>">Damaged Books</a>

    <div class="nav-divider"></div>

    <a href="<?= $R ?>announcement_list.php" class="<?= $menu === 'announcement' ? 'active' : '' ?>">Announcements</a>
    <a href="<?= $R ?>visitor_logs.php" class="<?= $menu === 'visitor_logs' ? 'active' : '' ?>">Visitor Logs</a>

    <div class="nav-divider"></div>

    <a href="<?= $R ?>logout.php" class="nav-logout" onclick="return confirm('Logout from admin account?')">Logout</a>
  </nav>
</aside>