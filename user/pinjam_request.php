<?php
require_once '../includes/auth_user.php';
require_once '../db.php';
require_once '../includes/functions.php';

$page_title = 'Request Borrow Book';
$menu = 'pinjam_request';
$ROOT = '../';

$user_id = current_user_id($pdo);
$success = $error = '';
$old = ['buku_id' => 0, 'tgl' => '', 'catatan' => ''];

// Pre-select buku dari redirect rak buku / dashboard
$preselect_buku_id = (int)($_GET['buku_id'] ?? 0);

// ── Notifikasi setelah request terkirim (Post/Redirect/Get) ──
// Setelah submit, user DIKEMBALIKAN ke halaman form ini dengan pemberitahuan
// bahwa request tinggal menunggu konfirmasi admin (refresh tidak kirim ulang).
$sentInfo = null;
if (!empty($_GET['sent'])) {
    $st = $pdo->prepare("SELECT pr.id, pr.status, pr.tgl_kembali_rencana, b.judul, b.pengarang
                         FROM pinjam_request pr JOIN buku b ON pr.buku_id = b.id
                         WHERE pr.id = ? AND pr.user_id = ?");
    $st->execute([(int)$_GET['sent'], $user_id]);
    $sentInfo = $st->fetch() ?: null;
}

// Handle submit request (diproses SEBELUM ada output HTML supaya redirect bisa jalan)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $buku_id  = (int)($_POST['buku_id'] ?? 0);
    $tgl_plan = $_POST['tgl_kembali_rencana'] ?? '';
    $catatan  = trim($_POST['catatan'] ?? '');
    $old = ['buku_id' => $buku_id, 'tgl' => $tgl_plan, 'catatan' => $catatan];

    $tgl_max = date('Y-m-d', strtotime('+7 days'));
    $tgl_min = date('Y-m-d', strtotime('+1 day'));

    if (!$user_id) { $error = 'Invalid login session, please log in again.'; }
    elseif (!$buku_id) { $error = 'Please select a book first.'; }
    elseif (!$tgl_plan) { $error = 'Return date is required.'; }
    elseif ($tgl_plan < $tgl_min) { $error = 'Return date must be tomorrow at the earliest.'; }
    elseif ($tgl_plan > $tgl_max) { $error = 'Return date can be at most 7 days from today (' . date('d M Y', strtotime('+7 days')) . ').'; }
    else {
        try {
            db_ensure_auto_increment($pdo, 'pinjam_request');

            $bk = $pdo->prepare("SELECT stok FROM buku WHERE id = ?");
            $bk->execute([$buku_id]);
            $stokBuku = $bk->fetchColumn();

            $cek = $pdo->prepare("SELECT id FROM pinjam_request WHERE user_id=? AND buku_id=? AND status='menunggu'");
            $cek->execute([$user_id, $buku_id]);

            if ($stokBuku === false) {
                $error = 'Book not found.';
            } elseif ((int)$stokBuku <= 0) {
                $error = 'Sorry, this book is currently out of stock.';
            } elseif ($cek->fetch()) {
                $error = 'You already have a request awaiting confirmation for this book.';
            } else {
                $pdo->prepare("INSERT INTO pinjam_request (user_id, buku_id, tgl_request, tgl_kembali_rencana, catatan, status)
                               VALUES (?,?,CURDATE(),?,?, 'menunggu')")
                    ->execute([$user_id, $buku_id, $tgl_plan, $catatan !== '' ? $catatan : null]);
                $newId = (int)$pdo->lastInsertId();
                // Kembali ke form Borrow Book Request + pemberitahuan menunggu konfirmasi admin
                header('Location: pinjam_request.php?sent=' . $newId);
                exit;
            }
        } catch (Throwable $e) {
            $error = 'Failed to send the request. ' . ((defined('APP_DEBUG') && APP_DEBUG) ? $e->getMessage() : 'Please try again later.');
        }
    }
    if ($old['buku_id']) $preselect_buku_id = $old['buku_id'];
}

// Load buku tersedia + tandai yang sedang menunggu konfirmasi admin
$bukuList = $pdo->query("SELECT id, judul, pengarang, stok FROM buku WHERE stok > 0 ORDER BY judul")->fetchAll();
$pendingIds = [];
if ($user_id) {
    $pp = $pdo->prepare("SELECT buku_id FROM pinjam_request WHERE user_id=? AND status='menunggu'");
    $pp->execute([$user_id]);
    $pendingIds = array_map('intval', $pp->fetchAll(PDO::FETCH_COLUMN));
}

// Load request milik user ini
$myRequests = $pdo->prepare("
    SELECT pr.*, b.judul, b.pengarang
    FROM pinjam_request pr
    JOIN buku b ON pr.buku_id = b.id
    WHERE pr.user_id = ?
    ORDER BY pr.created_at DESC, pr.id DESC
");
$myRequests->execute([$user_id]);
$myRequests = $myRequests->fetchAll();
$pendingCount = count(array_filter($myRequests, fn($r) => $r['status'] === 'menunggu'));

require_once '../includes/header_user.php';
?>

<style>
/* CSS tetap estetik sesuai kode lo */
.req-card{background:#ffffff;border-radius:16px;box-shadow:0 2px 14px rgba(0,0,0,.07);overflow:hidden;margin-bottom:24px;}
.req-card-hdr{padding:16px 22px;border-bottom:1px solid #f2eddc;font-weight:700;color:#493440;font-size:.95rem;}
.req-form{padding:20px 22px;}
.rf-group{margin-bottom:16px;}
.rf-label{font-size:.8rem;font-weight:700;color:#997b89;text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;display:block;}
.rf-input{width:100%;padding:10px 14px;border:1.5px solid #eee7d4;border-radius:10px;font-size:.9rem;outline:none;transition:.18s;box-sizing:border-box;}
.rf-input:focus{border-color:#61263f;}
.btn-req{padding:11px 28px;background:linear-gradient(135deg,#61263f,#876844);color:#ffffff;border:none;border-radius:10px;font-weight:700;font-size:.9rem;cursor:pointer;}
.sent-banner{display:flex;gap:14px;align-items:flex-start;border-radius:14px;border:1.5px solid #bec5ad;box-shadow:0 4px 16px rgba(49,55,39,.12);animation:sentPop .5s ease;}
.sent-ico{font-size:1.8rem;line-height:1;}
@keyframes sentPop{from{opacity:0;transform:translateY(-12px) scale(.98)}to{opacity:1;transform:none}}
tr.row-new td{background:#f4efe0;animation:rowFlash 2.4s ease;}
@keyframes rowFlash{0%,60%{background:#e6daaf}100%{background:#f4efe0}}
.status-pending{background:#efe6c4;color:#644d2d;border:1px solid #9f8047;padding:3px 10px;border-radius:10px;font-size:.75rem;font-weight:700;}
.status-approved{background:#dee2d2;color:#313727;border:1px solid #bec5ad;padding:3px 10px;border-radius:10px;font-size:.75rem;font-weight:700;}
.status-rejected{background:#f6e1e5;color:#84223a;border:1px solid #f2d3da;padding:3px 10px;border-radius:10px;font-size:.75rem;font-weight:700;}
table.rt{width:100%;border-collapse:collapse;}
table.rt th{background:#f7f1f4;padding:10px 16px;font-size:.76rem;color:#997b89;text-transform:uppercase;border-bottom:1px solid #f2eddc;}
table.rt td{padding:12px 16px;font-size:.86rem;border-bottom:1px solid #f6f2e6;color:#503946;vertical-align:middle;}
</style>

<div class="container py-4">
    <?php if ($sentInfo): ?>
    <div class="alert alert-success sent-banner" id="sentBanner" role="alert">
     
      <div>
        <strong>Request sent successfully!</strong><br>
        The book <strong>“<?= htmlspecialchars($sentInfo['judul']) ?>”</strong> is now in the queue —
        <strong>now awaiting admin confirmation</strong>. You will see its status change under
        “My Request History” below once the admin approves or rejects it.
        <?php if (!empty($sentInfo['tgl_kembali_rencana'])): ?>
          <div style="font-size:.82rem;margin-top:4px;opacity:.85;">Planned return: <?= date('d M Y', strtotime($sentInfo['tgl_kembali_rencana'])) ?></div>
        <?php endif; ?>
      </div>
      <button type="button" class="btn-close ms-auto" onclick="document.getElementById('sentBanner').remove()" aria-label="Close"></button>
    </div>
    <?php endif; ?>
    <?php if ($pendingCount > 0 && !$sentInfo): ?>
    <div class="alert alert-warning" style="border-radius:10px;">You have <strong><?= $pendingCount ?></strong> request(s) awaiting admin confirmation.</div>
    <?php endif; ?>
    <?php if ($error): ?>
    <div class="alert alert-danger" style="border-radius:10px;"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="req-card">
      <div class="req-card-hdr">Submit a Borrow Request</div>
      <form method="POST" class="req-form">
        <div class="rf-group">
          <label class="rf-label">Select Book *</label>
          <select name="buku_id" class="rf-input" required>
            <option value="">— Select the book you want to borrow —</option>
            <?php foreach ($bukuList as $b): ?>
              <?php $isPending = in_array((int)$b['id'], $pendingIds, true); ?>
              <option value="<?= $b['id'] ?>" <?= $isPending ? 'disabled' : '' ?> <?= (!$isPending && $preselect_buku_id == $b['id']) ? 'selected' : '' ?>><?= htmlspecialchars($b['judul']) ?> — <?= htmlspecialchars($b['pengarang']) ?> (Stock: <?= $b['stok'] ?>)<?= $isPending ? ' — awaiting admin confirmation' : '' ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="rf-group">
          <label class="rf-label">Return Date <span style="color:#c76276">*</span></label>
          <input type="date" name="tgl_kembali_rencana" class="rf-input" required
                 min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                 max="<?= date('Y-m-d', strtotime('+7 days')) ?>"
                 value="<?= htmlspecialchars($old['tgl']) ?>"
                 id="inputTglBack">
          <div style="margin-top:6px;font-size:.78rem;color:#997b89;display:flex;align-items:center;gap:6px;">
           
            <span>Maximum loan <strong>7 days</strong> — latest return date <strong><?= date('d M Y', strtotime('+7 days')) ?></strong></span>
          </div>
          <div id="sisa-hari-info" style="margin-top:4px;font-size:.8rem;font-weight:700;color:#61263f;display:none;"></div>
        </div>
        <div class="rf-group">
          <label class="rf-label">Notes (optional)</label>
          <textarea name="catatan" class="rf-input" rows="2" placeholder="e.g. for research purposes..."><?= htmlspecialchars($old['catatan']) ?></textarea>
        </div>
        <button type="submit" class="btn-req">Submit Request</button>
      </form>
    </div>

    <div class="req-card">
      <div class="req-card-hdr">My Request History</div>
      <div style="overflow-x:auto;">
      <table class="rt">
        <thead>
          <tr><th>#</th><th>Book</th><th>Request Date</th><th>Planned Return</th><th>Status</th><th>Admin Note</th></tr>
        </thead>
        <tbody>
        <?php if (empty($myRequests)): ?>
          <tr><td colspan="6" style="text-align:center;padding:28px;color:#b69ba7;">No requests yet</td></tr>
        <?php else: foreach ($myRequests as $i => $r): ?>
          <tr<?= ($sentInfo && (int)$sentInfo['id'] === (int)$r['id']) ? ' class="row-new"' : '' ?>>
            <td><?= $i+1 ?></td>
            <td>
              <strong><?= htmlspecialchars($r['judul']) ?></strong><br>
              <small style="color:#b69ba7;"><?= htmlspecialchars($r['pengarang']) ?></small>
            </td>
            <td><?= date('d M Y', strtotime($r['created_at'])) ?></td>
            <td><?= $r['tgl_kembali_rencana'] ? date('d M Y', strtotime($r['tgl_kembali_rencana'])) : '—' ?></td>
            <td>
              <?php if ($r['status']==='menunggu'): ?>
                <span class="status-pending">Awaiting admin confirmation</span>
              <?php elseif ($r['status']==='disetujui'): ?>
                <span class="status-approved">Approved</span>
              <?php else: ?>
                <span class="status-rejected">Rejected</span>
              <?php endif; ?>
            </td>
            <td style="font-size:.8rem;color:#997b89;"><?= htmlspecialchars($r['admin_note'] ?? '—') ?></td>
          </tr>
        <?php endforeach; endif; ?>
        </tbody>
      </table>
      </div>
    </div>
</div>

<script>
const sb = document.getElementById('sentBanner'); if (sb) sb.scrollIntoView({behavior:'smooth', block:'center'});
const inputTgl = document.getElementById('inputTglBack');
const sisaInfo = document.getElementById('sisa-hari-info');
const today    = new Date(); today.setHours(0,0,0,0);

if (inputTgl) {
  inputTgl.addEventListener('change', function() {
    if (!this.value) { sisaInfo.style.display='none'; return; }
    const pilihan = new Date(this.value);
    const diff = Math.round((pilihan - today) / (1000*60*60*24));
    if (diff > 0 && diff <= 7) {
      sisaInfo.textContent = 'Loan duration: ' + diff + ' day(s)';
      sisaInfo.style.color = diff <= 3 ? '#646b51' : diff <= 5 ? '#9f8047' : '#c76276';
      sisaInfo.style.display = 'block';
    } else {
      sisaInfo.style.display = 'none';
    }
  });
}
</script>

<?php require_once '../includes/footer.php'; ?>