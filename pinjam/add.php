<?php
require_once '../includes/auth_admin.php';
require_once '../db.php';

$judul_halaman = 'Add Loan';
$menu = 'pinjam';

$books   = $pdo->query("SELECT id, judul, stok FROM buku WHERE stok > 0 ORDER BY judul")->fetchAll();
$members = $pdo->query("SELECT id, nama FROM anggota ORDER BY nama")->fetchAll();

require_once '../includes/header_admin.php';
?>

<div class="row justify-content-center">
  <div class="col-md-6">
    <div class="card">
      <div class="card-header"><strong>Book Loan Form</strong></div>
      <div class="card-body">

        <?php if (isset($_GET['error'])): ?>
          <div class="alert alert-danger"><?= htmlspecialchars($_GET['error']) ?></div>
        <?php endif; ?>

        <form method="POST" action="store.php">
          <div class="mb-3">
            <label class="form-label">Book *</label>
            <select name="buku_id" class="form-select" required>
              <option value="">-- Select Book --</option>
              <?php foreach ($books as $b): ?>
                <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['judul']) ?> (Stock: <?= $b['stok'] ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label">Borrower *</label>
            <select name="anggota_id" class="form-select" required>
              <option value="">-- Select Member --</option>
              <?php foreach ($members as $m): ?>
                <option value="<?= $m['id'] ?>"><?= htmlspecialchars($m['nama']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label">Borrow Date *</label>
            <input type="date" name="tgl_pinjam" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>

          <div class="mb-3">
            <label class="form-label fw-semibold">Loan Period *</label>
            <div class="d-flex gap-2 flex-wrap mt-1" id="durasi-btns">
              <?php for ($i = 1; $i <= 7; $i++): ?>
              <button type="button"
                class="btn btn-outline-primary btn-sm durasi-btn <?= $i === 3 ? 'active' : '' ?>"
                data-hari="<?= $i ?>"
                onclick="pilihDurasi(<?= $i ?>, this)">
                <?= $i ?> Day(s)
              </button>
              <?php endfor; ?>
            </div>
            <input type="hidden" name="durasi_hari" id="durasi_hari" value="3">
            <div class="mt-2 text-muted small" id="info-deadline">
              Return due date: <strong id="tgl-deadline"><?= date('d M Y', strtotime('+3 days')) ?></strong>
            </div>
          </div>

          <div class="d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-primary">Save</button>
            <a href="index.php" class="btn btn-secondary">Cancel</a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<script>
const tglPinjamEl = document.querySelector('input[name="tgl_pinjam"]');

function pilihDurasi(hari, btn) {
  document.querySelectorAll('.durasi-btn').forEach(b => b.classList.remove('active'));
  btn.classList.add('active');
  document.getElementById('durasi_hari').value = hari;
  updateDeadline();
}

function updateDeadline() {
  const tgl = tglPinjamEl.value;
  const hari = parseInt(document.getElementById('durasi_hari').value);
  if (!tgl) return;
  const deadline = new Date(tgl);
  deadline.setDate(deadline.getDate() + hari);
  const opts = {day:'2-digit', month:'short', year:'numeric'};
  document.getElementById('tgl-deadline').textContent = deadline.toLocaleDateString('en-GB', opts);
}

tglPinjamEl.addEventListener('change', updateDeadline);
updateDeadline();
</script>

<?php require_once '../includes/footer.php'; ?>
