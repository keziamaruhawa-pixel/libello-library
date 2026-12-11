<?php
require_once '../includes/auth_admin.php';
require_once '../db.php';
require_once '../includes/functions.php';
require_once '../includes/notifications.php';

$judul_halaman = 'Loan Data';
$menu = 'pinjam';
$today = date('Y-m-d');
const FINE_PER_DAY = 10000;

function calculateLateInfo(?string $dueDate, string $today): array
{
    if (empty($dueDate) || $dueDate >= $today) {
        return ['days' => 0, 'amount' => 0];
    }
    $days = max(1, (int)((strtotime($today) - strtotime($dueDate)) / 86400));
    return ['days' => $days, 'amount' => $days * FINE_PER_DAY];
}

// ── 1. HANDLE AJAX APPLY / UPDATE DENDA ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    $action   = $_POST['action'];
    $pinjamId = (int)($_POST['pinjam_id'] ?? 0);

    if ($action === 'beri_denda' && $pinjamId > 0) {
        try {
            $stmt = $pdo->prepare("SELECT * FROM pinjam WHERE id = ?");
            $stmt->execute([$pinjamId]);
            $pinjam = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$pinjam || $pinjam['status'] !== 'dipinjam') {
                echo json_encode(['ok' => false, 'msg' => 'Invalid loan record or book already returned.']);
                exit;
            }

            $late = calculateLateInfo($pinjam['tgl_kembali'], $today);
            if ($late['days'] === 0) {
                echo json_encode(['ok' => false, 'msg' => 'This loan is not overdue yet.']);
                exit;
            }

            $cek = $pdo->prepare("SELECT id, status_bayar FROM denda WHERE pinjam_id = ?");
            $cek->execute([$pinjamId]);
            $existing = $cek->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                if ($existing['status_bayar'] === 'lunas') {
                    echo json_encode(['ok' => false, 'msg' => 'Fine is already marked as Paid and cannot be modified.']);
                    exit;
                }
                $pdo->prepare("UPDATE denda SET jumlah_denda = ?, status_bayar = 'belum' WHERE pinjam_id = ?")
                    ->execute([$late['amount'], $pinjamId]);
                $msg = 'Fine updated: Rp ' . number_format($late['amount'], 0, ',', '.');
            } else {
                $pdo->prepare("INSERT INTO denda (pinjam_id, jumlah_denda, status_bayar) VALUES (?, ?, 'belum')")
                    ->execute([$pinjamId, $late['amount']]);
                $msg = 'Fine applied: Rp ' . number_format($late['amount'], 0, ',', '.');
            }

            echo json_encode([
                'ok'    => true,
                'msg'   => $msg,
                'denda' => $late['amount'],
                'hari'  => $late['days']
            ]);
        } catch (Exception $e) {
            echo json_encode(['ok' => false, 'msg' => 'Database error: ' . $e->getMessage()]);
        }
        exit;
    }

    echo json_encode(['ok' => false, 'msg' => 'Unknown action.']);
    exit;
}

// ── 2. HANDLE RETURN BUKU ──
if (isset($_GET['action'], $_GET['id']) && $_GET['action'] === 'return') {
    $id = (int)$_GET['id'];
    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            "SELECT p.*, bk.judul AS judul_buku 
             FROM pinjam p 
             JOIN buku bk ON p.buku_id = bk.id 
             WHERE p.id = ? AND p.status = 'dipinjam'"
        );
        $stmt->execute([$id]);
        $loan = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($loan) {
            $late = calculateLateInfo($loan['tgl_kembali'], $today);
            if ($late['days'] > 0) {
                $cekDenda = $pdo->prepare("SELECT id, status_bayar FROM denda WHERE pinjam_id = ?");
                $cekDenda->execute([$id]);
                $denda = $cekDenda->fetch(PDO::FETCH_ASSOC);

                if (!$denda) {
                    $pdo->prepare("INSERT INTO denda (pinjam_id, jumlah_denda, status_bayar) VALUES (?, ?, 'belum')")
                        ->execute([$id, $late['amount']]);
                } elseif ($denda['status_bayar'] !== 'lunas') {
                    $pdo->prepare("UPDATE denda SET jumlah_denda = ? WHERE id = ?")
                        ->execute([$late['amount'], $denda['id']]);
                }
            }

            $pdo->prepare("UPDATE pinjam SET status = 'dikembalikan', tgl_kembali = CURDATE() WHERE id = ?")
                ->execute([$id]);
            $pdo->prepare("UPDATE buku SET stok = stok + 1 WHERE id = ?")
                ->execute([$loan['buku_id']]);

            try {
                $pdo->prepare("DELETE FROM announcements WHERE anggota_id = ? AND reminder_date IS NOT NULL AND isi LIKE ?")
                    ->execute([$loan['anggota_id'], '%' . $loan['judul_buku'] . '%']);
            } catch (Exception $e) {}
        }

        $pdo->commit();

        if ($loan) {
            mark_sudah_dibaca($pdo, (int)$loan['anggota_id'], (int)$loan['buku_id']);
            if (function_exists('notif_loan_event')) {
                notif_loan_event($pdo, 'book_returned', $id);
            }
        }

        header("Location: index.php?message=" . urlencode("Book returned successfully"));
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        header("Location: index.php?error=" . urlencode("Failed to return book: " . $e->getMessage()));
        exit;
    }
}

// ── 3. HANDLE DELETE RECORD ──
if (isset($_GET['action'], $_GET['id']) && $_GET['action'] === 'delete') {
    $delId = (int)$_GET['id'];
    try {
        $pdo->beginTransaction();
        $cek = $pdo->prepare("SELECT buku_id, status FROM pinjam WHERE id = ?");
        $cek->execute([$delId]);
        $loanDel = $cek->fetch(PDO::FETCH_ASSOC);

        if ($loanDel && $loanDel['status'] === 'dipinjam') {
            $pdo->prepare("UPDATE buku SET stok = stok + 1 WHERE id = ?")->execute([$loanDel['buku_id']]);
        }
        $pdo->prepare("DELETE FROM denda WHERE pinjam_id = ?")->execute([$delId]);
        $pdo->prepare("DELETE FROM pinjam WHERE id = ?")->execute([$delId]);
        $pdo->commit();

        header("Location: index.php?message=" . urlencode("Loan record deleted"));
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        header("Location: index.php?error=" . urlencode("Failed to delete record"));
    }
    exit;
}

// ── 4. LOAD DATA TABEL ──
$filter = $_GET['status'] ?? '';
try {
    $sql = "SELECT p.*, bk.judul AS book_title, a.nama AS member_name,
                   DATEDIFF(CURDATE(), p.tgl_kembali) AS hari_telat,
                   d.id AS denda_id, d.jumlah_denda, d.status_bayar
            FROM pinjam p
            JOIN buku bk ON p.buku_id = bk.id
            JOIN anggota a ON p.anggota_id = a.id
            LEFT JOIN denda d ON d.pinjam_id = p.id
            WHERE 1=1";

    if ($filter === 'dipinjam')         $sql .= " AND p.status = 'dipinjam'";
    elseif ($filter === 'dikembalikan') $sql .= " AND p.status = 'dikembalikan'";
    elseif ($filter === 'overdue')      $sql .= " AND p.status = 'dipinjam' AND p.tgl_kembali < CURDATE()";

    $sql .= " ORDER BY p.id DESC";
    $list = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $list = [];
    $dbError = $e->getMessage();
}

try {
    $cntOverdue = (int)$pdo->query("SELECT COUNT(*) FROM pinjam WHERE status = 'dipinjam' AND tgl_kembali < CURDATE()")->fetchColumn();
} catch (Exception $e) {
    $cntOverdue = 0;
}

require_once '../includes/header_admin.php';
?>

<style>
.badge-overdue{background:#faedf0;color:#ad3651;border:1px solid #f2d3da;padding:3px 10px;border-radius:10px;font-size:.72rem;font-weight:700;}
.badge-dipinjam{background:#f3edde;color:#a08148;border:1px solid #d7c48d;padding:3px 10px;border-radius:10px;font-size:.72rem;font-weight:700;}
.badge-kembali{background:#eceee3;color:#646b51;border:1px solid #c4cab3;padding:3px 10px;border-radius:10px;font-size:.72rem;font-weight:700;}
.badge-denda{background:#efe6c4;color:#644d2d;border:1px solid #9f8047;padding:3px 10px;border-radius:10px;font-size:.72rem;font-weight:700;}
.badge-lunas{background:#eceee3;color:#646b51;border:1px solid #c4cab3;padding:3px 10px;border-radius:10px;font-size:.72rem;font-weight:700;}
.btn-denda{padding:5px 11px;background:linear-gradient(135deg,#c76276,#ad3651);color:#ffffff;border:none;border-radius:6px;font-size:.78rem;font-weight:700;cursor:pointer;transition:.18s;white-space:nowrap;}
.btn-denda:hover{opacity:.85;}
.btn-denda:disabled{opacity:.45;cursor:not-allowed;}
.hari-telat{color:#ad3651;font-weight:700;font-size:.82rem;}
.modal-bg{display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:500;align-items:center;justify-content:center;}
.modal-bg.open{display:flex;}
.modal-box{background:#ffffff;border-radius:18px;width:min(400px,95vw);overflow:hidden;box-shadow:0 24px 60px rgba(0,0,0,.3);animation:mIn .3s ease;}
@keyframes mIn{from{transform:scale(.85) translateY(20px);opacity:0}to{transform:scale(1) translateY(0);opacity:1}}
.modal-hdr{background:linear-gradient(135deg,#c76276,#ad3651);padding:18px 22px;color:#ffffff;font-weight:700;font-size:.95rem;}
.modal-body{padding:20px 22px;}
.denda-big{font-size:2rem;font-weight:900;color:#ad3651;text-align:center;margin:14px 0;}
.modal-info-row{display:flex;justify-content:space-between;font-size:.85rem;padding:6px 0;border-bottom:1px solid #f5f0e2;color:#634957;}
.modal-info-row:last-child{border:none;}
.modal-info-label{color:#997b89;}
.modal-btns{display:flex;gap:8px;margin-top:18px;}
.modal-btn{flex:1;padding:10px;border:none;border-radius:10px;font-weight:700;font-size:.9rem;cursor:pointer;transition:.18s;}
.modal-btn-confirm{background:linear-gradient(135deg,#c76276,#ad3651);color:#ffffff;}
.modal-btn-confirm:hover{opacity:.88;}
.modal-btn-cancel{background:#f2eddc;color:#785b6a;}
</style>

<?php if (isset($_GET['message'])): ?>
<div class="alert alert-success"><?= htmlspecialchars($_GET['message']) ?></div>
<?php endif; ?>
<?php if (isset($_GET['error'])): ?>
<div class="alert alert-danger"><?= htmlspecialchars($_GET['error']) ?></div>
<?php endif; ?>
<?php if (isset($dbError)): ?>
<div class="alert alert-danger">DB Error: <?= htmlspecialchars($dbError) ?></div>
<?php endif; ?>

<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <strong>Loan Records</strong>
    <div class="d-flex gap-2 align-items-center flex-wrap">
      <div class="btn-group btn-group-sm">
        <a href="index.php" class="btn btn-outline-secondary <?= !$filter ? 'active' : '' ?>">All</a>
        <a href="?status=dipinjam" class="btn btn-outline-warning <?= $filter === 'dipinjam' ? 'active' : '' ?>">Borrowed</a>
        <a href="?status=dikembalikan" class="btn btn-outline-success <?= $filter === 'dikembalikan' ? 'active' : '' ?>">Returned</a>
        <a href="?status=overdue" class="btn btn-outline-danger <?= $filter === 'overdue' ? 'active' : '' ?>">
          Overdue <?php if ($cntOverdue > 0): ?><span class="badge bg-danger ms-1"><?= $cntOverdue ?></span><?php endif; ?>
        </a>
      </div>
      <a href="add.php" class="btn btn-primary btn-sm">+ Add Loan</a>
    </div>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
    <table class="table mb-0 align-middle">
      <thead class="table-light">
        <tr>
          <th>#</th><th>Book Title</th><th>Borrower</th>
          <th>Borrow Date</th><th>Due Date</th><th>Status</th>
          <th>Late</th><th>Fine</th><th>Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php if (empty($list)): ?>
        <tr><td colspan="9" class="text-center py-4 text-muted">No data</td></tr>
      <?php else: foreach ($list as $i => $p):
        $isOverdue = ($p['status'] === 'dipinjam' && !empty($p['tgl_kembali']) && $p['tgl_kembali'] < $today);
        $hariTelat = $isOverdue ? max(0, (int)$p['hari_telat']) : 0;
        $dendaOtomatis = $hariTelat * FINE_PER_DAY;
        $isPaid = (($p['status_bayar'] ?? '') === 'lunas');
      ?>
        <tr <?= $isOverdue ? 'style="background:#fcf4f5;"' : '' ?>>
          <td class="text-muted" style="font-size:.8rem;"><?= $i + 1 ?></td>
          <td>
            <strong><?= htmlspecialchars($p['book_title']) ?></strong>
            <?php if ($isOverdue): ?><br><small class="text-danger">Late <?= $hariTelat ?> days</small><?php endif; ?>
          </td>
          <td><?= htmlspecialchars($p['member_name']) ?></td>
          <td style="font-size:.82rem;"><?= date('d/m/Y', strtotime($p['tgl_pinjam'])) ?></td>
          <td style="font-size:.82rem;<?= $isOverdue ? 'color:#ad3651;font-weight:700;' : '' ?>">
            <?= $p['tgl_kembali'] ? date('d/m/Y', strtotime($p['tgl_kembali'])) : '-' ?>
          </td>
          <td>
            <?php if ($isOverdue): ?>
              <span class="badge-overdue">Overdue</span>
            <?php elseif ($p['status'] === 'dipinjam'): ?>
              <span class="badge-dipinjam">Borrowed</span>
            <?php else: ?>
              <span class="badge-kembali">Returned</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($isOverdue): ?>
              <span class="hari-telat"><?= $hariTelat ?> days</span>
            <?php else: ?>
              <span class="text-muted" style="font-size:.8rem;">—</span>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($p['denda_id']): ?>
              <?php if ($isPaid): ?>
                <span class="badge-lunas">Paid</span><br>
                <small style="color:#646b51;font-size:.74rem;">Rp <?= number_format($p['jumlah_denda'], 0, ',', '.') ?></small>
              <?php else: ?>
                <span class="badge-denda">Unpaid</span><br>
                <small style="color:#ad3651;font-weight:700;font-size:.78rem;">Rp <?= number_format($p['jumlah_denda'], 0, ',', '.') ?></small>
              <?php endif; ?>
            <?php elseif ($isOverdue): ?>
              <small style="color:#b69ba7;font-size:.76rem;">Estimate:<br>Rp <?= number_format($dendaOtomatis, 0, ',', '.') ?></small>
            <?php else: ?>
              <span class="text-muted" style="font-size:.8rem;">—</span>
            <?php endif; ?>
          </td>
          <td>
            <div class="d-flex gap-1 flex-wrap align-items-center">
              <?php if ($p['status'] === 'dipinjam'): ?>
                <a href="?action=return&id=<?= $p['id'] ?>"
                   onclick="return confirm('Confirm the return of this book?')"
                   class="btn btn-sm btn-success">Return</a>
                <?php if ($isOverdue && !$isPaid): ?>
                  <button type="button" class="btn-denda"
                          onclick="openDendaModal(<?= $p['id'] ?>, '<?= htmlspecialchars($p['book_title'], ENT_QUOTES) ?>', '<?= htmlspecialchars($p['member_name'], ENT_QUOTES) ?>', <?= $hariTelat ?>, <?= $dendaOtomatis ?>, <?= $p['denda_id'] ? 1 : 0 ?>)">
                    <?= $p['denda_id'] ? 'Update' : 'Apply' ?> Denda
                  </button>
                <?php endif; ?>
              <?php endif; ?>
              <a href="?action=delete&id=<?= $p['id'] ?>"
                 onclick="return confirm('Delete this loan record?')"
                 class="btn btn-sm btn-outline-danger">Delete</a>
            </div>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
    </div>
  </div>
</div>

<!-- MODAL APPLY / UPDATE FINE -->
<div class="modal-bg" id="modalDenda">
  <div class="modal-box">
    <div class="modal-hdr">Apply Late Fine</div>
    <div class="modal-body">
      <div id="mdAlert" style="display:none;padding:10px 14px;border-radius:8px;font-size:.84rem;font-weight:600;margin-bottom:12px;"></div>
      <div class="modal-info-row"><span class="modal-info-label">Book</span><strong id="mdBuku" style="max-width:200px;text-align:right;"></strong></div>
      <div class="modal-info-row"><span class="modal-info-label">Borrower</span><strong id="mdAnggota"></strong></div>
      <div class="modal-info-row"><span class="modal-info-label">Days Late</span><span id="mdHari" class="hari-telat"></span></div>
      <div class="modal-info-row"><span class="modal-info-label">Fine Rate</span>Rp 10.000 / day</div>
      <div class="denda-big" id="mdTotal">Rp 0</div>
      <div id="mdUpdateInfo" style="display:none;background:#efe6c4;border:1px solid #9f8047;border-radius:8px;padding:8px 12px;font-size:.8rem;color:#644d2d;margin-bottom:10px;text-align:center;">
        The previous fine will be updated to the current amount
      </div>
      <div class="modal-btns">
        <button class="modal-btn modal-btn-confirm" id="mdConfirmBtn" onclick="submitFine()">Apply Fine</button>
        <button class="modal-btn modal-btn-cancel" onclick="closeDendaModal()">Cancel</button>
      </div>
    </div>
  </div>
</div>

<script>
let activeLoanId = null;

function openDendaModal(id, bookTitle, memberName, lateDays, totalFine, isUpdate) {
  activeLoanId = id;
  document.getElementById('mdBuku').textContent = bookTitle;
  document.getElementById('mdAnggota').textContent = memberName;
  document.getElementById('mdHari').textContent = lateDays + ' days';
  document.getElementById('mdTotal').textContent = 'Rp ' + totalFine.toLocaleString('id-ID');
  document.getElementById('mdUpdateInfo').style.display = isUpdate ? 'block' : 'none';
  document.getElementById('mdAlert').style.display = 'none';
  document.getElementById('mdConfirmBtn').textContent = isUpdate ? 'Update Fine' : 'Apply Fine';
  document.getElementById('mdConfirmBtn').disabled = false;
  document.getElementById('modalDenda').classList.add('open');
}

function closeDendaModal() {
  document.getElementById('modalDenda').classList.remove('open');
}

async function submitFine() {
  const btn = document.getElementById('mdConfirmBtn');
  const alertEl = document.getElementById('mdAlert');
  btn.textContent = 'Processing...';
  btn.disabled = true;

  const formData = new FormData();
  formData.append('action', 'beri_denda');
  formData.append('pinjam_id', activeLoanId);

  try {
    const response = await fetch('index.php', { method: 'POST', body: formData });
    const result = await response.json();

    alertEl.style.display = 'block';
    if (result.ok) {
      alertEl.style.cssText = 'display:block;background:#eceee3;color:#646b51;border:1px solid #c4cab3;padding:10px 14px;border-radius:8px;font-size:.84rem;font-weight:600;margin-bottom:12px;';
      alertEl.textContent = result.msg;
      btn.textContent = 'Success!';
      setTimeout(() => { closeDendaModal(); location.reload(); }, 1100);
    } else {
      alertEl.style.cssText = 'display:block;background:#faedf0;color:#ad3651;border:1px solid #f2d3da;padding:10px 14px;border-radius:8px;font-size:.84rem;font-weight:600;margin-bottom:12px;';
      alertEl.textContent = result.msg;
      btn.textContent = 'Apply Fine';
      btn.disabled = false;
    }
  } catch (err) {
    alertEl.style.cssText = 'display:block;background:#faedf0;color:#ad3651;border:1px solid #f2d3da;padding:10px 14px;border-radius:8px;font-size:.84rem;font-weight:600;margin-bottom:12px;';
    alertEl.textContent = 'Could not connect to the server.';
    btn.textContent = 'Apply Fine';
    btn.disabled = false;
  }
}

document.getElementById('modalDenda').addEventListener('click', (e) => {
  if (e.target === e.currentTarget) closeDendaModal();
});
</script>

<?php require_once '../includes/footer.php'; ?>