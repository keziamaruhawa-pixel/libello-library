<?php
require_once 'includes/auth_admin.php';
require_once 'db.php';
require_once 'includes/gosend.php';
require_once 'includes/notifications.php';
gosend_ensure_schema($pdo);

$judul_halaman = 'GoSend / Grab Returns';
$menu = 'gosend';
$msg = ''; $msgType = 'success';
$methods = gosend_payment_methods();

function gs_mark_denda_lunas(PDO $pdo, int $pinjamId): void {
    $pdo->prepare("UPDATE denda SET status_bayar='lunas', tgl_bayar=NOW() WHERE pinjam_id=?")->execute([$pinjamId]);
}

/*
 * Peran admin sekarang HANYA:
 *  1) mengonfirmasi uang denda sudah masuk  (aksi: verifikasi / tolak_bukti)
 *  2) mengonfirmasi buku sudah sampai di perpustakaan (aksi: terima)
 * Pemesanan kurir dilakukan user sendiri lewat aplikasi GoSend / Grab.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id   = (int)($_POST['id'] ?? 0);
    $aksi = $_POST['aksi'] ?? '';
    try {
        $st = $pdo->prepare("SELECT * FROM gosend_return WHERE id = ?");
        $st->execute([$id]);
        $gs = $st->fetch();
        if (!$gs) throw new Exception('Record not found.');
        $aktif = in_array($gs['status'], ['diajukan', 'dalam_pengiriman'], true);

        if ($aksi === 'verifikasi' && (int)$gs['denda'] > 0 && $gs['payment_status'] !== 'lunas' && $gs['status'] !== 'dibatalkan') {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE gosend_return SET payment_status='lunas', paid_at=NOW(), admin_note=NULL WHERE id=?")->execute([$id]);
            gs_mark_denda_lunas($pdo, (int)$gs['pinjam_id']);
            $pdo->commit();
            notif_loan_event($pdo, 'fine_paid', (int)$gs['pinjam_id'], (int)$gs['denda']);
            $msg = 'Fine payment confirmed as received (paid).';

        } elseif ($aksi === 'tolak_bukti' && $gs['payment_status'] === 'menunggu_verifikasi') {
            $note = trim($_POST['note'] ?? '') ?: 'Payment proof does not match / money has not arrived.';
            $pdo->prepare("UPDATE gosend_return SET payment_status='menunggu_bayar', payment_proof=NULL, admin_note=? WHERE id=?")
                ->execute([mb_substr($note, 0, 250), $id]);
            $msg = 'Proof rejected; the member has been asked to upload it again.';

        } elseif ($aksi === 'terima' && $aktif) {
            if ((int)$gs['denda'] > 0 && $gs['payment_status'] !== 'lunas') {
                throw new Exception('Fine ' . rupiah($gs['denda']) . ' has not been confirmed as received. Confirm the fine payment first, then mark the book as received.');
            }
            $pdo->beginTransaction();
            gosend_finalize_return($pdo, $gs);
            $pdo->prepare("UPDATE gosend_return SET status='diterima', kurir_status='sampai', received_at=NOW() WHERE id=?")->execute([$id]);
            $pdo->commit();
            notif_loan_event($pdo, 'book_returned', (int)$gs['pinjam_id']);
            $msg = 'Book received at the library & loan completed (stock increased, book marked as read by the member).';

        } elseif ($aksi === 'batal' && $aktif) {
            $pdo->prepare("UPDATE gosend_return SET status='dibatalkan', kurir_status='dibatalkan' WHERE id=?")->execute([$id]);
            $msg = 'Request cancelled.';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $msg = '' . $e->getMessage(); $msgType = 'danger';
    }
}

$filter = $_GET['status'] ?? 'aktif';
$where = '1=1';
if ($filter === 'aktif')      $where = "g.status IN ('diajukan','dalam_pengiriman')";
elseif ($filter === 'diterima')   $where = "g.status = 'diterima'";
elseif ($filter === 'dibatalkan') $where = "g.status = 'dibatalkan'";
elseif ($filter === 'bayar')      $where = "g.payment_status IN ('menunggu_verifikasi','menunggu_bayar','belum_dipilih') AND g.status <> 'dibatalkan'";

$rows = $pdo->query("
    SELECT g.*, b.judul, a.nama AS nama_anggota
    FROM gosend_return g
    JOIN pinjam p ON p.id = g.pinjam_id
    JOIN buku b ON b.id = p.buku_id
    JOIN anggota a ON a.id = g.anggota_id
    WHERE $where
    ORDER BY g.id DESC
")->fetchAll();

$cnt = [];
foreach (['aktif' => "status IN ('diajukan','dalam_pengiriman')", 'bayar' => "payment_status IN ('menunggu_verifikasi','menunggu_bayar','belum_dipilih') AND status <> 'dibatalkan'", 'diterima' => "status='diterima'", 'dibatalkan' => "status='dibatalkan'", 'all' => '1=1'] as $k => $w) {
    $cnt[$k] = (int)$pdo->query("SELECT COUNT(*) FROM gosend_return WHERE $w")->fetchColumn();
}

require_once 'includes/header_admin.php';
?>
<style>
.ftabs{display:flex;gap:6px;margin-bottom:16px;flex-wrap:wrap}
.ftab{padding:7px 16px;border-radius:20px;font-size:.8rem;font-weight:700;text-decoration:none;border:1.5px solid #e0d1d8;color:#785b6a}
.ftab:hover{border-color:#775a3b;color:#775a3b}
.ftab.active{background:#61263f;color:#ffffff;border-color:#61263f}
.gs-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,380px),1fr));gap:16px}
.gs-c{background:#ffffff;border-radius:14px;box-shadow:0 2px 14px rgba(0,0,0,.07);padding:18px 20px;font-size:.86rem}
.gs-c h6{margin:0 0 2px;font-weight:700;color:#493440}
.pill{display:inline-block;padding:2px 10px;border-radius:20px;font-size:.7rem;font-weight:700}
.pill.warn{background:#f3edde;color:#a08148;border:1px solid #d7c48d}
.pill.ok{background:#eceee3;color:#646b51;border:1px solid #c4cab3}
.pill.bad{background:#faedf0;color:#ad3651;border:1px solid #f2d3da}
.pill.info{background:#f3edf0;color:#614755;border:1px solid #e6d9df}
.kv{display:flex;justify-content:space-between;gap:10px;padding:3px 0;border-bottom:1px dashed #f1ebda}
.kv span:first-child{color:#a78895}
.kv span:last-child{text-align:right;word-break:break-word}
.step-box{background:#f5f1e3;border-radius:10px;padding:10px 12px;margin-top:10px}
.step-box .t{font-size:.74rem;font-weight:700;color:#775a3b;text-transform:uppercase;letter-spacing:.4px;margin-bottom:6px}
</style>

<?php if ($msg): ?><div class="alert alert-<?= $msgType ?>"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-1">
  <h4 class="mb-0">Returns via GoSend / Grab</h4>
</div>
<p class="text-muted mb-3" style="font-size:.85rem">Members book GoSend / GrabExpress themselves through the app. Admin tasks: confirm that the <strong>fine payment has arrived</strong> and that the <strong>book has reached</strong> the library.</p>

<div class="ftabs">
  <a class="ftab <?= $filter==='aktif'?'active':'' ?>" href="?status=aktif">Active (<?= $cnt['aktif'] ?>)</a>
  <a class="ftab <?= $filter==='bayar'?'active':'' ?>" href="?status=bayar">Payment needed (<?= $cnt['bayar'] ?>)</a>
  <a class="ftab <?= $filter==='diterima'?'active':'' ?>" href="?status=diterima">Received (<?= $cnt['diterima'] ?>)</a>
  <a class="ftab <?= $filter==='dibatalkan'?'active':'' ?>" href="?status=dibatalkan">Cancelled (<?= $cnt['dibatalkan'] ?>)</a>
  <a class="ftab <?= $filter==='all'?'active':'' ?>" href="?status=all">All (<?= $cnt['all'] ?>)</a>
</div>

<?php if (!$rows): ?>
  <div class="text-center text-muted py-5">No data.</div>
<?php else: ?>
<div class="gs-grid">
<?php foreach ($rows as $r):
    $aktif = in_array($r['status'], ['diajukan', 'dalam_pengiriman'], true);
    $pm = $r['payment_method'] ? ($methods[$r['payment_method']]['label'] ?? $r['payment_method']) : '-';
    $payPill = ['tidak_perlu'=>['No fine','ok'], 'belum_dipilih'=>['Method not chosen','warn'], 'menunggu_bayar'=>['Awaiting payment','warn'], 'menunggu_verifikasi'=>['Needs check: money received?','info'], 'lunas'=>['Paid','ok']][$r['payment_status']] ?? [$r['payment_status'],'warn'];
    $dendaBelum = (int)$r['denda'] > 0 && $r['payment_status'] !== 'lunas';
    $shipPill = $r['status']==='dalam_pengiriman' ? ['Member has shipped the book','info'] : ['Waiting for member to ship the book','warn'];
?>
  <div class="gs-c">
    <div class="d-flex justify-content-between gap-2 mb-2">
      <div><h6><?= htmlspecialchars($r['judul']) ?></h6><div class="text-muted">by <?= htmlspecialchars($r['nama_anggota']) ?> · #<?= (int)$r['id'] ?></div></div>
      <div class="text-end">
        <?php if ($r['status']==='diterima'): ?><span class="pill ok">Received</span>
        <?php elseif ($r['status']==='dibatalkan'): ?><span class="pill bad">Cancelled</span>
        <?php else: ?><span class="pill <?= $shipPill[1] ?>"><?= $shipPill[0] ?></span><?php endif; ?>
      </div>
    </div>

    <div class="kv"><span>Courier</span><span><?= htmlspecialchars(gosend_courier_label($r['courier_service'])) ?></span></div>
    <div class="kv"><span>Order no. / link</span><span>
      <?php if ($r['tracking_url']): ?><a href="<?= htmlspecialchars($r['tracking_url']) ?>" target="_blank" rel="noopener">Open tracking link ↗</a>
      <?php elseif ($r['courier_ref']): ?><?= htmlspecialchars($r['courier_ref']) ?>
      <?php else: ?>-<?php endif; ?></span></div>
    <?php if ($r['ship_proof']): ?><div class="kv"><span>Order screenshot</span><span><a href="uploads/payment_proof/<?= htmlspecialchars($r['ship_proof']) ?>" target="_blank">View ↗</a></span></div><?php endif; ?>
    <div class="kv"><span>Sender</span><span><?= htmlspecialchars($r['pickup_name']) ?> · <?= htmlspecialchars($r['pickup_phone']) ?></span></div>
    <div class="kv"><span>Planned shipping date</span><span><?= date('d M Y', strtotime($r['pickup_date'])) ?></span></div>
    <?php if ($r['shipped_at']): ?><div class="kv"><span>Marked as shipped</span><span><?= date('d M Y H:i', strtotime($r['shipped_at'])) ?></span></div><?php endif; ?>
    <?php if ($r['pickup_notes']): ?><div class="kv"><span>Notes</span><span><?= htmlspecialchars($r['pickup_notes']) ?></span></div><?php endif; ?>
    <div class="kv"><span>Fine</span>
      <span><?php if ((int)$r['denda'] > 0): ?><strong class="text-danger"><?= rupiah($r['denda']) ?></strong> (<?= (int)$r['hari_telat'] ?> days) <span class="pill <?= $payPill[1] ?>"><?= $payPill[0] ?></span><?php else: ?>-<?php endif; ?></span></div>
    <?php if ((int)$r['denda'] > 0): ?><div class="kv"><span>Payment method</span><span><?= htmlspecialchars($pm) ?></span></div><?php endif; ?>
    <?php if ($r['payment_proof']): ?><div class="kv"><span>Payment proof</span><span><a href="uploads/payment_proof/<?= htmlspecialchars($r['payment_proof']) ?>" target="_blank">View proof ↗</a></span></div><?php endif; ?>
    <?php if ($r['admin_note']): ?><div class="kv"><span>Admin note</span><span><?= htmlspecialchars($r['admin_note']) ?></span></div><?php endif; ?>

    <?php if ($aktif): ?>
    <?php if ((int)$r['denda'] > 0 && $r['status'] !== 'dibatalkan'): ?>
    <div class="step-box">
      <div class="t">1 · Confirm fine payment received</div>
      <?php if ($r['payment_status'] === 'lunas'): ?>
        <span class="pill ok">Fine confirmed as paid</span>
      <?php else: ?>
        <div class="d-flex flex-wrap gap-2">
          <form method="POST"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="aksi" value="verifikasi">
            <button class="btn btn-sm btn-success" onclick="return confirm('Make sure the <?= rupiah($r['denda']) ?> has arrived. Confirm as paid?')">Fine payment received</button></form>
          <?php if ($r['payment_status'] === 'menunggu_verifikasi'): ?>
          <form method="POST" class="d-flex gap-1"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="aksi" value="tolak_bukti">
            <input type="text" name="note" class="form-control form-control-sm" placeholder="Rejection reason" style="width:150px">
            <button class="btn btn-sm btn-outline-danger">Reject proof</button></form>
          <?php else: ?>
            <span class="text-muted align-self-center" style="font-size:.78rem">The member has not uploaded a payment proof yet.</span>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="step-box">
      <div class="t"><?= (int)$r['denda'] > 0 ? '2' : '1' ?> · Confirm the book arrived at the library</div>
      <form method="POST" class="d-flex flex-wrap gap-2 align-items-center">
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <button name="aksi" value="terima" class="btn btn-sm" style="background:#61263f;color:#ffffff" <?= $dendaBelum ? 'disabled title="Confirm the fine payment first"' : '' ?> onclick="return confirm('Mark the book as received & complete the loan?')">Book received</button>
        <button name="aksi" value="batal" class="btn btn-sm btn-outline-danger" onclick="return confirm('Cancel this request?')">Cancel request</button>
        <?php if ($dendaBelum): ?><span class="text-muted" style="font-size:.76rem">Enabled once the fine payment is confirmed.</span><?php endif; ?>
      </form>
    </div>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>
