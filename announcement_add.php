<?php
require_once 'includes/auth_admin.php';
require_once 'db.php';
require_once 'includes/functions.php';

$page_title = 'Add Announcement';
$judul_halaman = 'Add Announcement';
$menu = 'announcement';
$ROOT = '';
$errors = [];

// Pastikan tabel/kolom siap SEBELUM INSERT (kompatibel MySQL 8 & MariaDB)
try { announcements_ensure_schema($pdo); } catch (Throwable $e) {}

if ($msg = post_overflow_message()) $errors[] = $msg;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($errors)) {
    $judul = trim($_POST['judul'] ?? '');
    $isi   = trim($_POST['isi'] ?? '');

    if ($judul === '') $errors[] = 'Announcement title is required.';
    if ($isi === '')   $errors[] = 'Announcement content is required.';
    if (strlen($judul) > 200) $judul = safe_substr($judul, 200);

    $foto_path = null;
    if (empty($errors)) {
        [$fname, $upErr] = save_uploaded_image($_FILES['foto'] ?? [], __DIR__ . '/uploads/announcements', 'ann_');
        if ($upErr) $errors[] = $upErr;
        elseif ($fname) $foto_path = 'uploads/announcements/' . $fname;
    }

    if (empty($errors)) {
        try {
            // anggota_id dibiarkan NULL = pengumuman umum untuk semua anggota
            $stmt = $pdo->prepare("INSERT INTO announcements (judul, isi, foto, anggota_id, created_at) VALUES (?, ?, ?, NULL, NOW())");
            $stmt->execute([$judul, $isi, $foto_path]);
            header("Location: announcement_list.php?msg=" . urlencode('Announcement added successfully'));
            exit;
        } catch (Throwable $e) {
            $errors[] = 'Failed to save announcement: ' . db_error_text($e);
        }
    }
}

require_once 'includes/header_admin.php';
?>

<div class="row justify-content-center">
  <div class="col-md-7">
    <div class="card shadow-sm" style="border-top:3px solid #775a3b;">
      <div class="card-header d-flex align-items-center gap-2 coklat-header">
       <strong>Add Announcement</strong>
      </div>
      <div class="card-body">
        <?php foreach ($errors as $e): ?>
          <div class="alert alert-danger"><?= htmlspecialchars($e) ?></div>
        <?php endforeach; ?>

        <form method="POST" enctype="multipart/form-data">
          <div class="mb-3">
            <label class="form-label fw-bold">Announcement Title <span class="text-danger">*</span></label>
            <input type="text" name="judul" class="form-control"
                   value="<?= htmlspecialchars($_POST['judul'] ?? '') ?>"
                   placeholder="Example: Library Holiday Schedule" required>
          </div>
          <div class="mb-3">
            <label class="form-label fw-bold">Announcement Content <span class="text-danger">*</span></label>
            <textarea name="isi" class="form-control" rows="5" required
              placeholder="Write the announcement content here..."><?= htmlspecialchars($_POST['isi'] ?? '') ?></textarea>
            <div class="form-text">This announcement will be visible to all members on the Announcements page.</div>
          </div>
          <div class="mb-3">
            <label class="form-label fw-bold">Photo / Banner <span class="text-muted fw-normal">(optional)</span></label>
            <input type="file" name="foto" class="form-control" accept="image/*" id="fotoInput">
            <div class="form-text">Formats: JPG, PNG, GIF, WEBP. Max 5MB.</div>
            <div id="fotoPreview" class="mt-2" style="display:none;">
              <img id="previewImg" src="" alt="Preview"
                   style="max-width:100%;max-height:200px;border-radius:8px;border:2px solid #beac81;">
            </div>
          </div>
          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-coklat">Publish</button>
            <a href="announcement_list.php" class="btn btn-outline-secondary">Cancel</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
document.getElementById('fotoInput').addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file && file.type.startsWith('image/')) {
        const reader = new FileReader();
        reader.onload = function(ev) {
            document.getElementById('previewImg').src = ev.target.result;
            document.getElementById('fotoPreview').style.display = 'block';
        };
        reader.readAsDataURL(file);
    } else {
        document.getElementById('fotoPreview').style.display = 'none';
    }
});
</script>

<?php require_once 'includes/footer.php'; ?>
