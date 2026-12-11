<?php
require_once 'includes/auth_admin.php';
require_once 'db.php';

header('Location: index_admin.php');
exit;

$judul_halaman = 'My Account';
$menu = 'account';
$msg = ''; $type = 'success';

if (empty($_SESSION['csrf_admin'])) $_SESSION['csrf_admin'] = bin2hex(random_bytes(32));
$adminId = (int)($_SESSION['admin_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = (string)($_POST['old'] ?? ''); $new = (string)($_POST['new'] ?? ''); $new2 = (string)($_POST['new2'] ?? '');
    $st = $pdo->prepare("SELECT password FROM admins WHERE id = ?");
    $st->execute([$adminId]);
    $stored = (string)$st->fetchColumn();
    $hashed = !empty(password_get_info($stored)['algo']);
    $okOld  = $hashed ? password_verify($old, $stored) : ($stored !== '' && hash_equals($stored, $old));

    if (!hash_equals($_SESSION['csrf_admin'], (string)($_POST['csrf'] ?? ''))) { $msg = 'Session expired. Please try again.'; $type = 'danger'; }
    elseif (!$okOld)           { $msg = 'Current password is incorrect.'; $type = 'danger'; }
    elseif (strlen($new) < 8)  { $msg = 'New password must be at least 8 characters.'; $type = 'danger'; }
    elseif ($new === $old)     { $msg = 'The new password must be different from the current one.'; $type = 'danger'; }
    elseif ($new !== $new2)    { $msg = 'New passwords do not match.'; $type = 'danger'; }
    else {
        $pdo->prepare("UPDATE admins SET password = ? WHERE id = ?")->execute([password_hash($new, PASSWORD_DEFAULT), $adminId]);
        $msg = 'Password changed successfully.';
    }
}
require_once 'includes/header_admin.php';
?>
<div class="row justify-content-center"><div class="col-md-5">
<div class="card">
  <div class="card-header"><strong>Change Password — <?= htmlspecialchars($_SESSION['username'] ?? '') ?></strong></div>
  <div class="card-body">
    <?php if ($msg): ?><div class="alert alert-<?= $type ?>"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <form method="POST" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf_admin']) ?>">
      <div class="mb-3"><label class="form-label">Current password</label><input type="password" name="old" class="form-control" required></div>
      <div class="mb-3"><label class="form-label">New password (min. 8 characters)</label><input type="password" name="new" class="form-control" minlength="8" required></div>
      <div class="mb-3"><label class="form-label">Confirm new password</label><input type="password" name="new2" class="form-control" minlength="8" required></div>
      <button class="btn btn-primary">Save</button>
    </form>
  </div>
</div></div></div>
<?php require_once 'includes/footer.php'; ?>
