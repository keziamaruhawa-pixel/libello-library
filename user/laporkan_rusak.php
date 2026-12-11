<?php
require_once '../includes/auth_user.php';
require_once '../db.php';

$judul_halaman = 'Report Damaged Book';
$menu = 'laporkan_rusak';
$ROOT = '../';

// Ambil anggota_id
$stmtA = $pdo->prepare("SELECT id FROM anggota WHERE username = ?");
$stmtA->execute([$_SESSION['username']]);
$anggota = $stmtA->fetch();
$anggota_id = $anggota ? $anggota['id'] : 0;

$success = $error = '';

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $buku_id    = (int)($_POST['buku_id'] ?? 0);
    $keterangan = trim($_POST['keterangan'] ?? '');

    if (!$buku_id)    { $error = 'Please select a book first.'; }
    elseif (!$keterangan) { $error = 'The damage description cannot be empty.'; }
    else {
        try {
            // Cek apakah sudah ada laporan pending untuk buku ini dari user ini
            $cek = $pdo->prepare("SELECT id FROM damaged_books WHERE buku_id = ? AND dilaporkan_oleh = ? AND status = 'pending'");
            $cek->execute([$buku_id, $anggota_id]);
            if ($cek->fetch()) {
                $error = 'You have already reported this book and it is pending admin confirmation.';
            } else {
                $pdo->prepare("INSERT INTO damaged_books (buku_id, keterangan, tgl_lapor, dilaporkan_oleh, status) VALUES (?,?,CURDATE(),?,'pending')")
                    ->execute([$buku_id, $keterangan, $anggota_id]);
                $success = 'Report sent successfully! The admin will follow up soon';
            }
        } catch (Exception $e) {
            // Kalau kolom belum ada, tambah dulu
            try {
                $pdo->exec("ALTER TABLE damaged_books ADD COLUMN IF NOT EXISTS dilaporkan_oleh INT DEFAULT NULL");
                $pdo->exec("ALTER TABLE damaged_books ADD COLUMN IF NOT EXISTS status VARCHAR(20) DEFAULT 'pending'");
                $pdo->prepare("INSERT INTO damaged_books (buku_id, keterangan, tgl_lapor, dilaporkan_oleh, status) VALUES (?,?,CURDATE(),?,'pending')")
                    ->execute([$buku_id, $keterangan, $anggota_id]);
                $success = 'Report sent successfully! The admin will follow up soon';
            } catch (Exception $e2) {
                $error = 'Terjadi kesalahan: ' . $e2->getMessage();
            }
        }
    }
}

// Load buku yang sedang dipinjam user ini (yang mungkin rusak)
$bukuPinjam = $pdo->prepare("
    SELECT b.id, b.judul, b.pengarang, b.cover_image
    FROM pinjam p
    JOIN buku b ON p.buku_id = b.id
    WHERE p.anggota_id = ? AND p.status = 'dipinjam'
    ORDER BY b.judul
");
$bukuPinjam->execute([$anggota_id]);
$bukuPinjam = $bukuPinjam->fetchAll();

// Load semua buku (untuk laporan buku di rak)
$semuaBuku = $pdo->query("SELECT id, judul, pengarang, cover_image FROM buku ORDER BY judul")->fetchAll();

// Load laporan milik user ini
$myReports = $pdo->prepare("
    SELECT d.*, b.judul, b.cover_image
    FROM damaged_books d
    JOIN buku b ON d.buku_id = b.id
    WHERE d.dilaporkan_oleh = ?
    ORDER BY d.tgl_lapor DESC
");
try {
    $myReports->execute([$anggota_id]);
    $myReports = $myReports->fetchAll();
} catch (Exception $e) {
    $myReports = [];
}

$pastelColors = ['#d2bfc8','#f6e1e5','#d9c7cf','#dbe0ce','#eae0b9'];

require_once '../includes/header_user.php';
?>

<style>
.dr-wrap{max-width:700px}
/* FORM CARD */
.dr-card{background:#ffffff;border-radius:18px;box-shadow:0 4px 20px rgba(0,0,0,.08);overflow:hidden;margin-bottom:24px}
.dr-card-hdr{padding:16px 22px;border-bottom:1px solid #f2eddc;font-weight:700;color:#493440;display:flex;align-items:center;gap:8px}
.dr-form{padding:20px 22px}
.dr-group{margin-bottom:16px}
.dr-label{font-size:.78rem;font-weight:700;color:#997b89;text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;display:block}
.dr-select,.dr-textarea{width:100%;padding:10px 14px;border:1.5px solid #eee7d4;border-radius:10px;font-size:.9rem;outline:none;transition:.18s;box-sizing:border-box;background:#f7f3e8;font-family:inherit}
.dr-select:focus,.dr-textarea:focus{border-color:#c76276;background:#ffffff}
.dr-textarea{resize:vertical;min-height:90px}
.btn-lapor{padding:11px 28px;background:linear-gradient(135deg,#c76276,#ad3651);color:#ffffff;border:none;border-radius:10px;font-weight:700;font-size:.9rem;cursor:pointer;transition:.2s;width:100%}
.btn-lapor:hover{opacity:.88;transform:translateY(-1px)}
/* BUKU PREVIEW */
.buku-preview{display:flex;align-items:center;gap:12px;background:#fcf2f4;border:1px solid #faedf0;border-radius:10px;padding:10px 14px;margin-top:8px;display:none}
.buku-preview.show{display:flex}
.bprev-cover{width:36px;height:50px;border-radius:4px;object-fit:cover;flex-shrink:0}
.bprev-cover-ph{width:36px;height:50px;border-radius:4px;display:flex;align-items:center;justify-content:center;font-size:1.2rem;flex-shrink:0}
.bprev-info .ttl{font-size:.85rem;font-weight:700;color:#493440}
.bprev-info .auth{font-size:.75rem;color:#b69ba7}
/* RIWAYAT */
.rep-item{display:flex;align-items:center;gap:12px;padding:12px 16px;border-bottom:1px solid #f6f2e6}
.rep-item:last-child{border-bottom:none}
.rep-cover{width:36px;height:50px;border-radius:4px;object-fit:cover;flex-shrink:0}
.rep-cover-ph{width:36px;height:50px;border-radius:4px;display:flex;align-items:center;justify-content:center;font-size:1rem;flex-shrink:0}
.rep-info{flex:1}
.rep-title{font-size:.88rem;font-weight:700;color:#493440}
.rep-ket{font-size:.78rem;color:#8b6d7c;margin-top:2px}
.rep-date{font-size:.72rem;color:#b69ba7;margin-top:2px}
.rep-status{padding:3px 10px;border-radius:10px;font-size:.72rem;font-weight:700;white-space:nowrap}
.st-pending{background:#efe6c4;color:#644d2d;border:1px solid #9f8047}
.st-confirmed{background:#faedf0;color:#ad3651;border:1px solid #f2d3da}
.st-resolved{background:#dee2d2;color:#313727;border:1px solid #bec5ad}
/* ALERT */
.alert-ok{background:#eceee3;color:#646b51;border:1px solid #c4cab3;padding:12px 18px;border-radius:10px;font-size:.88rem;margin-bottom:16px;font-weight:600}
.alert-err{background:#faedf0;color:#ad3651;border:1px solid #f2d3da;padding:12px 18px;border-radius:10px;font-size:.88rem;margin-bottom:16px;font-weight:600}
.empty-rep{text-align:center;padding:28px;color:#d5c3cc;font-size:.85rem}
</style>

<div class="dr-wrap">

<?php if ($success): ?>
<div class="alert-ok"><?= htmlspecialchars($success) ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert-err"><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<!-- FORM LAPOR -->
<div class="dr-card">
  <div class="dr-card-hdr">Report Damaged Book</div>
  <div class="dr-form">
    <form method="POST" id="formLapor">
      <div class="dr-group">
        <label class="dr-label">Select Book *</label>
        <select name="buku_id" class="dr-select" required onchange="previewBuku(this)">
          <option value="">— Select the damaged book —</option>
          <?php if (!empty($bukuPinjam)): ?>
            <optgroup label="Books you are currently borrowing">
              <?php foreach ($bukuPinjam as $b): ?>
                <option value="<?= $b['id'] ?>"
                  data-cover="<?= $b['cover_image'] ? '../uploads/covers/'.$b['cover_image'] : '' ?>"
                  data-author="<?= htmlspecialchars($b['pengarang']) ?>">
                  <?= htmlspecialchars($b['judul']) ?>
                </option>
              <?php endforeach; ?>
            </optgroup>
          <?php endif; ?>
          <optgroup label="All Books">
            <?php foreach ($semuaBuku as $b): ?>
              <option value="<?= $b['id'] ?>"
                data-cover="<?= $b['cover_image'] ? '../uploads/covers/'.$b['cover_image'] : '' ?>"
                data-author="<?= htmlspecialchars($b['pengarang']) ?>">
                <?= htmlspecialchars($b['judul']) ?>
              </option>
            <?php endforeach; ?>
          </optgroup>
        </select>
        <!-- Book preview -->
        <div class="buku-preview" id="bukuPreview">
          <div id="prevCoverWrap"></div>
          <div class="bprev-info">
            <div class="ttl" id="prevTitle"></div>
            <div class="auth" id="prevAuthor"></div>
          </div>
        </div>
      </div>
      <div class="dr-group">
        <label class="dr-label">Damage Description *</label>
        <textarea name="keterangan" class="dr-textarea" placeholder="Example: Pages 23-30 are torn, the cover is wet from water, the spine is broken..." required></textarea>
      </div>
      <button type="submit" class="btn-lapor" onclick="animasiLapor(event)">
        Submit Report
      </button>
    </form>
  </div>
</div>

<!-- RIWAYAT LAPORAN -->
<div class="dr-card">
  <div class="dr-card-hdr">My Report History</div>
  <?php if (empty($myReports)): ?>
    <div class="empty-rep">
     
      No reports submitted yet.
    </div>
  <?php else: ?>
    <?php foreach ($myReports as $r): ?>
    <?php $cover = !empty($r['cover_image']) ? '../uploads/covers/'.$r['cover_image'] : ''; ?>
    <div class="rep-item">
      <?php if ($cover): ?>
        <img class="rep-cover" src="<?= htmlspecialchars($cover) ?>" alt="">
      <?php else: ?>
        <div class="rep-cover-ph" style="background:#f6e1e5"></div>
      <?php endif; ?>
      <div class="rep-info">
        <div class="rep-title"><?= htmlspecialchars($r['judul']) ?></div>
        <div class="rep-ket"><?= htmlspecialchars(mb_strimwidth($r['keterangan'], 0, 60, '...')) ?></div>
        <div class="rep-date"><?= date('d M Y', strtotime($r['tgl_lapor'])) ?></div>
      </div>
      <?php
        $stClass = match($r['status'] ?? 'pending') {
          'confirmed','dikonfirmasi' => 'st-confirmed',
          'resolved','selesai'       => 'st-resolved',
          default                    => 'st-pending'
        };
        $stLabel = match($r['status'] ?? 'pending') {
          'confirmed','dikonfirmasi' => 'Confirmed',
          'resolved','selesai'       => 'Resolved',
          default                    => 'Pending'
        };
      ?>
      <div class="rep-status <?= $stClass ?>"><?= $stLabel ?></div>
    </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

</div>

<!-- ANIMASI SUBMIT -->
<div id="submitOverlay" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(38,24,32,.85);backdrop-filter:blur(8px);align-items:center;justify-content:center;flex-direction:column">
 
  <div style="color:#ffffff;font-size:1.2rem;font-weight:700;font-family:'Playfair Display',serif;margin-bottom:6px">Sending Report...</div>
  <div style="color:rgba(255,255,255,.6);font-size:.85rem">Please wait a moment</div>
</div>
<style>
@keyframes shake{0%,100%{transform:rotate(-5deg)}50%{transform:rotate(5deg)}}
</style>

<script>
// Preview buku yang dipilih
function previewBuku(sel) {
  const opt = sel.options[sel.selectedIndex];
  const cover = opt.dataset.cover || '';
  const author = opt.dataset.author || '';
  const title = opt.text;
  const prev = document.getElementById('bukuPreview');
  if (!sel.value) { prev.classList.remove('show'); return; }
  document.getElementById('prevTitle').textContent = title.split(' — ')[0];
  document.getElementById('prevAuthor').textContent = author;
  const wrap = document.getElementById('prevCoverWrap');
  if (cover) {
    wrap.innerHTML = `<img class="bprev-cover" src="${cover}" alt="">`;
  } else {
    wrap.innerHTML = `<div class="bprev-cover-ph" style="background:#f6e1e5"></div>`;
  }
  prev.classList.add('show');
}

// Animasi saat submit
function animasiLapor(e) {
  const form = document.getElementById('formLapor');
  if (!form.checkValidity()) return;
  e.preventDefault();
  const overlay = document.getElementById('submitOverlay');
  overlay.style.display = 'flex';
  setTimeout(() => form.submit(), 1200);
}
</script>

<?php require_once '../includes/footer.php'; ?>
