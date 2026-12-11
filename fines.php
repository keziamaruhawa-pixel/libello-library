<?php
require_once 'includes/auth_admin.php';
require_once 'db.php';
require_once 'includes/gosend.php';
require_once 'includes/notifications.php';
try { gosend_ensure_schema($pdo); } catch (Throwable $e) {}

$judul_halaman = 'Fines Management';
$menu = 'fines';
$today = date('Y-m-d');
$msg = ''; $msgType = '';

// Handle konfirmasi bayar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bayar_id'])) {
    try {
        // data denda sebelum diubah (untuk notifikasi; hanya kirim bila sebelumnya belum lunas)
        $dInfo = $pdo->prepare("SELECT pinjam_id, jumlah_denda, status_bayar FROM denda WHERE id=?");
        $dInfo->execute([(int)$_POST['bayar_id']]);
        $dInfo = $dInfo->fetch();
        $pdo->prepare("UPDATE denda SET status_bayar='lunas', tgl_bayar=NOW() WHERE id=?")
            ->execute([(int)$_POST['bayar_id']]);
        // sinkronkan ke pengajuan pengembalian GoSend/Grab (kalau ada)
        $pdo->prepare("UPDATE gosend_return g JOIN denda d ON d.pinjam_id = g.pinjam_id
                       SET g.payment_status='lunas', g.paid_at=COALESCE(g.paid_at, NOW())
                       WHERE d.id=? AND g.denda > 0 AND g.status <> 'dibatalkan'")
            ->execute([(int)$_POST['bayar_id']]);
        if ($dInfo && $dInfo['status_bayar'] !== 'lunas') notif_loan_event($pdo, 'fine_paid', (int)$dInfo['pinjam_id'], (int)$dInfo['jumlah_denda']);
        $msg = "Fine confirmed as paid!"; $msgType = "success";
    } catch (Exception $e) {
        $msg = "Failed: " . $e->getMessage(); $msgType = "danger";
    }
}

// Update otomatis denda yang sudah ada (recalculate berdasarkan hari ini)
// Denda yang belum lunas di-update sesuai hari terlambat terkini
try {
    $pdo->exec("
        UPDATE denda d
        JOIN pinjam p ON d.pinjam_id = p.id
        SET d.jumlah_denda = GREATEST(1, DATEDIFF(CURDATE(), p.tgl_kembali)) * 10000
        WHERE d.status_bayar = 'belum'
          AND p.status = 'dipinjam'
          AND p.tgl_kembali < CURDATE()
          AND NOT EXISTS (
              SELECT 1 FROM gosend_return g
              WHERE g.pinjam_id = p.id AND g.status IN ('diajukan','dalam_pengiriman')
          )
    ");
} catch(Exception $e){}

require_once 'includes/header_admin.php';

$filter = $_GET['status'] ?? '';

// Stats
try {
    $totalDenda    = $pdo->query("SELECT COALESCE(SUM(jumlah_denda),0) FROM denda WHERE status_bayar='belum'")->fetchColumn();
    $totalLunas    = $pdo->query("SELECT COALESCE(SUM(jumlah_denda),0) FROM denda WHERE status_bayar='lunas'")->fetchColumn();
    $cntBelum      = $pdo->query("SELECT COUNT(*) FROM denda WHERE status_bayar='belum'")->fetchColumn();
    $cntLunas      = $pdo->query("SELECT COUNT(*) FROM denda WHERE status_bayar='lunas'")->fetchColumn();
} catch(Exception $e){ $totalDenda=$totalLunas=$cntBelum=$cntLunas=0; }

// Data denda
$sql = "SELECT d.*, b.judul, a.nama AS nama_anggota,
               p.tgl_pinjam, p.tgl_kembali AS tenggat, p.status AS status_pinjam,
               DATEDIFF(CURDATE(), p.tgl_kembali) AS hari_telat
        FROM denda d
        JOIN pinjam p ON d.pinjam_id = p.id
        JOIN buku b ON p.buku_id = b.id
        JOIN anggota a ON p.anggota_id = a.id
        WHERE 1=1";
if ($filter === 'belum') $sql .= " AND d.status_bayar='belum'";
if ($filter === 'lunas') $sql .= " AND d.status_bayar='lunas'";
$sql .= " ORDER BY d.status_bayar ASC, d.created_at DESC";

try {
    $fines = $pdo->query($sql)->fetchAll();
} catch(Exception $e){ $fines = []; }
?>

<style>
.fn-stats{display:flex;gap:14px;margin-bottom:22px;flex-wrap:wrap;}
.fn-stat{flex:1;min-width:130px;background:#ffffff;border-radius:14px;padding:16px 20px;box-shadow:0 2px 14px rgba(0,0,0,.07);position:relative;overflow:hidden;}
.fn-stat::before{content:'';position:absolute;right:-10px;top:-10px;width:60px;height:60px;border-radius:50%;opacity:.08;}
.fn-stat.red::before{background:#c76276;}
.fn-stat.green::before{background:#646b51;}
.fn-stat .n{font-size:1.5rem;font-weight:800;color:#493440;}
.fn-stat .l{font-size:.73rem;color:#b69ba7;text-transform:uppercase;letter-spacing:.5px;margin-top:2px;}
.fn-stat .sub{font-size:.8rem;color:#997b89;margin-top:4px;}
.ftabs{display:flex;gap:6px;margin-bottom:16px;flex-wrap:wrap;}
.ftab{padding:7px 16px;border-radius:20px;font-size:.8rem;font-weight:700;text-decoration:none;border:1.5px solid #e0d1d8;color:#785b6a;transition:.18s;}
.ftab:hover{border-color:#b498a4;color:#b498a4;}
.ftab.active{background:#b498a4;color:#ffffff;border-color:#b498a4;}
.ftab.tab-b.active{background:#c76276;border-color:#c76276;}
.ftab.tab-l.active{background:#646b51;border-color:#646b51;}
/* Cards */
.fn-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,320px),1fr));gap:16px;}
.fn-card{background:#ffffff;border-radius:16px;box-shadow:0 2px 14px rgba(0,0,0,.07);overflow:hidden;transition:.2s;}
.fn-card:hover{transform:translateY(-2px);box-shadow:0 6px 22px rgba(0,0,0,.11);}
.fn-card-top{padding:14px 18px;display:flex;align-items:center;gap:12px;border-bottom:1px solid #f5f0e2;}
.fn-avatar{width:44px;height:44px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:1.1rem;font-weight:800;color:#ffffff;flex-shrink:0;}
.fn-name{font-weight:700;color:#493440;font-size:.9rem;}
.fn-book{font-size:.77rem;color:#997b89;margin-top:1px;}
.fn-body{padding:12px 18px;}
.fn-row{display:flex;justify-content:space-between;align-items:center;font-size:.82rem;padding:4px 0;border-bottom:1px solid #f6f2e6;}
.fn-row:last-child{border:none;}
.fn-label{color:#b69ba7;}
.fn-val{font-weight:600;color:#493440;}
.fn-denda-amount{text-align:center;padding:12px 0 6px;}
.fn-denda-num{font-size:1.6rem;font-weight:900;color:#ad3651;}
.fn-denda-sub{font-size:.74rem;color:#b69ba7;margin-top:2px;}
.fn-actions{padding:12px 18px;border-top:1px solid #f5f0e2;display:flex;gap:8px;}
.btn-bayar{flex:1;padding:9px;background:linear-gradient(135deg,#646b51,#777f61);color:#ffffff;border:none;border-radius:10px;font-weight:700;font-size:.85rem;cursor:pointer;transition:.2s;}
.btn-bayar:hover{opacity:.88;}
.badge-belum{background:#faedf0;color:#ad3651;border:1px solid #f2d3da;padding:3px 10px;border-radius:10px;font-size:.72rem;font-weight:700;}
.badge-lunas{background:#eceee3;color:#646b51;border:1px solid #c4cab3;padding:3px 10px;border-radius:10px;font-size:.72rem;font-weight:700;}
.fn-update-note{font-size:.72rem;color:#a08148;background:#f3edde;border:1px solid #f2ecdb;padding:4px 8px;border-radius:6px;margin-top:4px;text-align:center;}
.empty-fn{text-align:center;padding:60px;color:#c7b0ba;}
</style>

<?php if ($msg): ?>
<div class="alert alert-<?= $msgType ?> alert-dismissible fade show">
  <?= htmlspecialchars($msg) ?>
  <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<!-- Stats -->
<div class="fn-stats">
  <div class="fn-stat red">
    <div class="n" style="color:#ad3651;"><?= $cntBelum ?></div>
    <div class="l">Unpaid</div>
    <div class="sub">Rp <?= number_format($totalDenda,0,',','.') ?></div>
  </div>
  <div class="fn-stat green">
    <div class="n" style="color:#646b51;"><?= $cntLunas ?></div>
    <div class="l">Paid</div>
    <div class="sub">Rp <?= number_format($totalLunas,0,',','.') ?></div>
  </div>
  <div class="fn-stat">
    <div class="n"><?= $cntBelum + $cntLunas ?></div>
    <div class="l">Total Fines</div>
    <div class="sub">Rp <?= number_format($totalDenda+$totalLunas,0,',','.') ?></div>
  </div>
</div>

<div class="ftabs">
  <a href="fines.php" class="ftab <?= !$filter?'active':'' ?>">All (<?= $cntBelum+$cntLunas ?>)</a>
  <a href="?status=belum" class="ftab tab-b <?= $filter==='belum'?'active':'' ?>">Unpaid (<?= $cntBelum ?>)</a>
  <a href="?status=lunas" class="ftab tab-l <?= $filter==='lunas'?'active':'' ?>">Paid (<?= $cntLunas ?>)</a>
</div>

<?php if (empty($fines)): ?>
<div class="empty-fn"><p>No fines.</p></div>
<?php else: ?>
<div class="fn-grid">
  <?php
  $bgColors = ['#b498a4','#c76276','#646b51','#9f8047','#997a88','#656c51','#a08148','#997a88'];
  foreach ($fines as $idx => $f):
    $bg = $bgColors[$idx % count($bgColors)];
    $inisial = strtoupper(substr($f['nama_anggota'],0,1));
    $isAktif = $f['status_pinjam']==='dipinjam' && $f['tenggat'] < $today;
    $hariTelat = max(0,(int)$f['hari_telat']);
  ?>
  <div class="fn-card">
    <div class="fn-card-top">
      <div class="fn-avatar" style="background:<?= $bg ?>"><?= $inisial ?></div>
      <div style="flex:1;min-width:0;">
        <div class="fn-name"><?= htmlspecialchars($f['nama_anggota']) ?></div>
        <div class="fn-book"><?= htmlspecialchars(mb_strimwidth($f['judul'],0,35,'...')) ?></div>
      </div>
      <span class="badge-<?= $f['status_bayar']==='lunas'?'lunas':'belum' ?>">
        <?= $f['status_bayar']==='lunas' ? 'Paid' : 'Unpaid' ?>
      </span>
    </div>
    <div class="fn-body">
      <div class="fn-denda-amount">
        <div class="fn-denda-num">Rp <?= number_format($f['jumlah_denda'],0,',','.') ?></div>
        <div class="fn-denda-sub">
          <?= $hariTelat ?> days × Rp 10.000
          <?php if ($isAktif && $f['status_bayar']==='belum'): ?>
          <div class="fn-update-note">Auto-updated daily</div>
          <?php endif; ?>
        </div>
      </div>
      <div class="fn-row"><span class="fn-label">Due Date</span><span class="fn-val" style="<?= $isAktif?'color:#ad3651;':'' ?>"><?= $f['tenggat'] ? date('d M Y',strtotime($f['tenggat'])) : '-' ?></span></div>
      <div class="fn-row"><span class="fn-label">Fine Created</span><span class="fn-val"><?= date('d M Y',strtotime($f['created_at'])) ?></span></div>
      <?php if ($f['tgl_bayar']): ?>
      <div class="fn-row"><span class="fn-label">Paid On</span><span class="fn-val" style="color:#646b51;"><?= date('d M Y H:i',strtotime($f['tgl_bayar'])) ?></span></div>
      <?php endif; ?>
    </div>
    <?php if ($f['status_bayar']==='belum'): ?>
    <div class="fn-actions">
      <form method="POST" style="flex:1;">
        <input type="hidden" name="bayar_id" value="<?= $f['id'] ?>">
        <button type="submit" class="btn-bayar"
                onclick="return confirm('Confirm that the fine of Rp <?= number_format($f['jumlah_denda'],0,',','.') ?> has been paid?')">
          Confirm Paid
        </button>
      </form>
    </div>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>
