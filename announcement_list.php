<?php
require_once 'includes/auth_admin.php';
require_once 'db.php';
require_once 'includes/functions.php';

$page_title = 'Announcement List';
$menu = 'announcement';
$ROOT = '';

try {
    announcements_ensure_schema($pdo);
} catch (Throwable $e) {
}

if (isset($_GET['delete'])) {
    $deleteId = (int)$_GET['delete'];
    $ann = $pdo->prepare("SELECT foto FROM announcements WHERE id = ? AND anggota_id IS NULL");
    $ann->execute([$deleteId]);
    $row = $ann->fetch();

    if ($row && !empty($row['foto']) && strpos((string)$row['foto'], 'data:') !== 0 && !preg_match('#^https?://#i', (string)$row['foto'])) {
        $fotoPath = __DIR__ . '/' . ltrim((string)$row['foto'], '/');
        if (is_file($fotoPath)) {
            @unlink($fotoPath);
        }
    }

    $pdo->prepare("DELETE FROM announcements WHERE id = ? AND anggota_id IS NULL")->execute([$deleteId]);
    header("Location: announcement_list.php?msg=" . urlencode('Announcement deleted successfully.'));
    exit;
}

$msg = $_GET['msg'] ?? '';
$announcements = $pdo->query("SELECT * FROM announcements WHERE anggota_id IS NULL ORDER BY created_at DESC")->fetchAll();

require_once 'includes/header_admin.php';
?>

<?php if ($msg): ?>
<div class="alert alert-success alert-dismissible fade show" role="alert">
  <?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?>
  <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

<div class="card shadow-sm">
  <div class="card-header coklat-header d-flex justify-content-between align-items-center">
    <div>
      <strong>Library Announcements</strong>
      <small class="opacity-75 ms-2">(shown to all members)</small>
    </div>
    <a href="announcement_add.php" class="btn btn-sm btn-warning fw-bold">+ Add Announcement</a>
  </div>
  <div class="card-body p-0">
    <?php if (empty($announcements)): ?>
      <p class="text-muted p-4 mb-0">No announcements yet.</p>
    <?php else: ?>
      <ul class="list-group list-group-flush">
        <?php foreach ($announcements as $a): ?>
        <li class="list-group-item">
          <div class="d-flex justify-content-between align-items-start gap-3">
            <?php if (!empty($a['foto'])): ?>
            <div class="flex-shrink-0">
              <img src="<?= htmlspecialchars((string)$a['foto'], ENT_QUOTES, 'UTF-8') ?>" alt="Announcement photo"
                   style="width:90px;height:65px;object-fit:cover;border-radius:8px;border:1px solid #e7dbe0;"
                   onerror="this.style.display='none'">
            </div>
            <?php endif; ?>
            <div class="flex-grow-1">
              <div class="fw-bold"><?= htmlspecialchars((string)($a['judul'] ?? $a['title'] ?? '(untitled)'), ENT_QUOTES, 'UTF-8') ?></div>
              <div class="text-muted small mt-1"><?= nl2br(htmlspecialchars((string)($a['isi'] ?? $a['content'] ?? ''), ENT_QUOTES, 'UTF-8')) ?></div>
              <div class="text-muted" style="font-size:.75rem;margin-top:4px">
                <?= date('d M Y H:i', strtotime((string)$a['created_at'])) ?>
              </div>
            </div>
            <a href="announcement_list.php?delete=<?= (int)$a['id'] ?>"
               class="btn btn-sm btn-outline-danger flex-shrink-0 align-self-start"
               onclick="return confirm('Delete this announcement?')">Delete</a>
          </div>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>

<?php require_once 'includes/footer.php'; ?>