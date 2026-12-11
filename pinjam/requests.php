<?php
// 1. Paksa error muncul biar gak blank
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../includes/auth_admin.php';
require_once '../db.php';

$judul_halaman = 'Borrow Requests';
$menu = 'pinjam_request';
$msg = ''; $msgType = '';

// Handle approve / reject
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $req_id = (int)($_POST['req_id'] ?? 0);
    $aksi   = $_POST['aksi'] ?? ''; 
    $note   = trim($_POST['admin_note'] ?? '');

    if ($req_id && in_array($aksi, ['disetujui','ditolak'])) {
        try {
            $pdo->beginTransaction();

            // Ambil data request + join ke users buat dapet username-nya
            $stmt = $pdo->prepare("
                SELECT pr.*, u.username 
                FROM pinjam_request pr 
                JOIN users u ON pr.user_id = u.id 
                WHERE pr.id = ? AND pr.status = 'menunggu'
            ");
            $stmt->execute([$req_id]);
            $req = $stmt->fetch();

            if ($req) {
                // Update status di pinjam_request
                $pdo->prepare("UPDATE pinjam_request SET status=?, admin_note=? WHERE id=?")
                    ->execute([$aksi, $note, $req_id]);

                if ($aksi === 'disetujui') {
                    // FIX: Cari ID Anggota lewat USERNAME (karena di tabel anggota lu gak ada user_id)
                    $angg = $pdo->prepare("SELECT id FROM anggota WHERE username = ?");
                    $angg->execute([$req['username']]);
                    $angg_id = $angg->fetchColumn();

                    if ($angg_id) {
                        // Cek stok buku
                        $stok = $pdo->prepare("SELECT stok FROM buku WHERE id=?");
                        $stok->execute([$req['buku_id']]);
                        $stokVal = (int)$stok->fetchColumn();

                        if ($stokVal <= 0) {
                            throw new Exception('Book is out of stock!');
                        } else {
                            // Insert ke tabel pinjam
                            $pdo->prepare("INSERT INTO pinjam (buku_id, anggota_id, tgl_pinjam, tgl_kembali, status) VALUES (?,?,CURDATE(),?,'dipinjam')")
                                ->execute([$req['buku_id'], $angg_id, $req['tgl_kembali_rencana']]);
                            
                            // Kurangi stok buku
                            $pdo->prepare("UPDATE buku SET stok=stok-1 WHERE id=? AND stok>0")
                                ->execute([$req['buku_id']]);

                            $pdo->commit();
                            $msg = 'Approved successfully & book stock reduced!';
                            $msgType = 'success';
                        }
                    } else {
                        throw new Exception('Failed: Username @' . $req['username'] . ' was not found in the members table.');
                    }
                } else {
                    $pdo->commit();
                    $msg = 'Request rejected.';
                    $msgType = 'warning';
                }
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $msg = 'Error: ' . $e->getMessage();
            $msgType = 'danger';
        }
    }
}

require_once '../includes/header_admin.php';

$filter_url = $_GET['status'] ?? 'pending';
$db_status = ($filter_url === 'approved') ? 'disetujui' : (($filter_url === 'rejected') ? 'ditolak' : 'menunggu');

// Query buat nampilin daftar request
$requests = $pdo->prepare("
    SELECT pr.*, b.judul, b.pengarang, b.cover_image, u.nama AS nama_user, u.username
    FROM pinjam_request pr
    JOIN buku b ON pr.buku_id = b.id
    JOIN users u ON pr.user_id = u.id
    WHERE pr.status = ?
    ORDER BY pr.created_at DESC
");
$requests->execute([$db_status]);
$requests = $requests->fetchAll();

// Hitung badge angka di tab
$rawCounts = $pdo->query("SELECT status, COUNT(*) AS n FROM pinjam_request GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
$counts = [
    'pending' => $rawCounts['menunggu'] ?? 0,
    'approved' => $rawCounts['disetujui'] ?? 0,
    'rejected' => $rawCounts['ditolak'] ?? 0
];
?>

<style>
:root{--ck:#3e1627;--cm:#61263f;--cl:#beac81;--cc:#efe6c4;}
.filter-tabs{display:flex;gap:8px;margin-bottom:20px;flex-wrap:wrap;margin-top:20px;}
.ftab{padding:8px 18px;border-radius:20px;font-size:.82rem;font-weight:700;text-decoration:none;border:1.5px solid #e0d1d8;color:#785b6a;transition:.18s;}
.ftab.active{background:var(--cm);color:#ffffff;border-color:var(--cm);}
.cnt-badge{display:inline-block;background:rgba(255,255,255,.3);border-radius:10px;padding:1px 7px;font-size:.72rem;margin-left:4px;}
.req-table{width:100%;border-collapse:collapse;background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 2px 14px rgba(0,0,0,.07);}
.req-table th{background:var(--ck);color:#ffffff;padding:12px 16px;font-size:.76rem;text-transform:uppercase;text-align:left;}
.req-table td{padding:13px 16px;font-size:.86rem;border-bottom:1px solid #f6f2e6;vertical-align:middle;}
.book-mini{width:35px;height:50px;border-radius:4px;object-fit:cover;}
.btn-approve{padding:6px 12px;background:#dee2d2;color:#313727;border:none;border-radius:6px;font-weight:700;cursor:pointer;}
.btn-reject{padding:6px 12px;background:#f6e1e5;color:#84223a;border:none;border-radius:6px;font-weight:700;cursor:pointer;}
/* Modal */
.modal-bg{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:999;align-items:center;justify-content:center;}
.modal-bg.open{display:flex;}
.modal-box{background:#ffffff;border-radius:12px;padding:25px;width:400px;box-shadow:0 10px 25px rgba(0,0,0,.2);}
.modal-input{width:100%;padding:10px;margin:10px 0;border:1px solid #e0d1d8;border-radius:6px;}
</style>

<?php if ($msg): ?>
<div class="alert alert-<?= $msgType ?> mb-3"><?= $msg ?></div>
<?php endif; ?>

<div class="filter-tabs">
  <a href="?status=pending" class="ftab <?= $filter_url==='pending'?'active':'' ?>">Pending <span class="cnt-badge"><?= $counts['pending'] ?></span></a>
  <a href="?status=approved" class="ftab <?= $filter_url==='approved'?'active':'' ?>">Approved <span class="cnt-badge"><?= $counts['approved'] ?></span></a>
  <a href="?status=rejected" class="ftab <?= $filter_url==='rejected'?'active':'' ?>">Rejected <span class="cnt-badge"><?= $counts['rejected'] ?></span></a>
</div>

<div class="table-responsive">
<table class="req-table">
  <thead>
    <tr>
      <th>Member</th>
      <th>Book</th>
      <th>Request Date</th>
      <th>Actions / Note</th>
    </tr>
  </thead>
  <tbody>
    <?php if (empty($requests)): ?>
      <tr><td colspan="4" style="text-align:center;padding:40px;color:#a78895;">No borrow requests found.</td></tr>
    <?php else: foreach ($requests as $r): ?>
      <tr>
        <td><strong><?= htmlspecialchars($r['nama_user']) ?></strong><br><small>@<?= htmlspecialchars($r['username']) ?></small></td>
        <td><?= htmlspecialchars($r['judul']) ?></td>
        <td><?= date('d M Y', strtotime($r['created_at'])) ?></td>
        <td>
          <?php if ($filter_url === 'pending'): ?>
            <button class="btn-approve" onclick="openModal(<?= $r['id'] ?>, 'disetujui', '<?= addslashes($r['judul']) ?>')">Approve</button>
            <button class="btn-reject" onclick="openModal(<?= $r['id'] ?>, 'ditolak', '<?= addslashes($r['judul']) ?>')">Reject</button>
          <?php else: ?>
            <small><?= htmlspecialchars($r['admin_note'] ?: '-') ?></small>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; endif; ?>
  </tbody>
</table>
</div>

<div class="modal-bg" id="modalBg">
  <div class="modal-box">
    <h5 id="modalTitle">Confirm</h5>
    <p id="modalBookName" style="font-weight:bold;"></p>
    <form method="POST">
      <input type="hidden" name="req_id" id="modalId">
      <input type="hidden" name="aksi" id="modalAksi">
      <textarea name="admin_note" class="modal-input" placeholder="Note for the member..." rows="3"></textarea>
      <div style="display:flex; gap:10px;">
        <button type="submit" class="btn-approve" style="flex:1; background:var(--cm); color:#ffffff;">Confirm</button>
        <button type="button" onclick="closeModal()" style="flex:1; cursor:pointer; border:none; border-radius:6px;">Cancel</button>
      </div>
    </form>
  </div>
</div>

<script>
function openModal(id, aksi, judul) {
    document.getElementById('modalId').value = id;
    document.getElementById('modalAksi').value = aksi;
    document.getElementById('modalBookName').innerText = judul;
    document.getElementById('modalTitle').innerText = (aksi === 'disetujui') ? "Approve this request?" : "Reject this request?";
    document.getElementById('modalBg').classList.add('open');
}
function closeModal() {
    document.getElementById('modalBg').classList.remove('open');
}
</script>

<?php require_once '../includes/footer.php'; ?>