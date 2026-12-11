<?php
require_once '../includes/auth_user.php';
require_once '../db.php';
require_once '../includes/gosend.php';
gosend_ensure_schema($pdo);

$judul_halaman = 'Return via GoSend / Grab';
$menu = 'loans';
$ROOT = '../';

$anggota_id = gosend_anggota_id($pdo);
$pinjam_id  = (int)($_GET['pinjam_id'] ?? $_POST['pinjam_id'] ?? 0);

// Data peminjaman (harus milik anggota ini & masih dipinjam)
$st = $pdo->prepare("
    SELECT p.*, b.judul, b.pengarang, b.cover_image
    FROM pinjam p JOIN buku b ON b.id = p.buku_id
    WHERE p.id = ? AND p.anggota_id = ? AND p.status = 'dipinjam'
");
$st->execute([$pinjam_id, $anggota_id]);
$loan = $st->fetch();

if (!$loan) {
    header('Location: loans.php');
    exit;
}

// Sudah ada pengajuan aktif? langsung ke detailnya
$st = $pdo->prepare("SELECT id FROM gosend_return WHERE pinjam_id = ? AND status IN ('diajukan','dalam_pengiriman') LIMIT 1");
$st->execute([$pinjam_id]);
if ($ex = $st->fetchColumn()) {
    header('Location: gosend_detail.php?id=' . (int)$ex);
    exit;
}

// Prefill kontak dari data anggota
$st = $pdo->prepare("SELECT nama, no_hp FROM anggota WHERE id = ?");
$st->execute([$anggota_id]);
$ang = $st->fetch() ?: ['nama' => '', 'no_hp' => ''];

$today   = date('Y-m-d');
$maxDate = date('Y-m-d', strtotime('+3 days'));
$couriers = gosend_courier_options();
$errors  = [];
$val = [
    'courier_service' => 'gosend',
    'pickup_name'     => $ang['nama'],
    'pickup_phone'    => $ang['no_hp'],
    'pickup_notes'    => '',
    'pickup_date'     => $today,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($val as $k => $_) $val[$k] = trim($_POST[$k] ?? '');

    if (!isset($couriers[$val['courier_service']])) $errors[] = 'Choose a courier service (GoSend or GrabExpress).';
    if ($val['pickup_name'] === '')    $errors[] = 'Sender name is required.';
    if (!preg_match('/^[0-9+\-\s]{8,20}$/', $val['pickup_phone'])) $errors[] = 'Invalid phone number.';
    $d = DateTime::createFromFormat('Y-m-d', $val['pickup_date']);
    if (!$d || $d->format('Y-m-d') !== $val['pickup_date'] || $val['pickup_date'] < $today || $val['pickup_date'] > $maxDate) {
        $errors[] = 'The shipping date must be between today and 3 days from now.';
    }

    if (!$errors) {
        $hariTelat = hitung_hari_telat($loan['tgl_kembali'], $val['pickup_date']);
        $denda     = hitung_denda_gosend($hariTelat);

        try {
            $pdo->beginTransaction();

            $payStatus = 'tidak_perlu';
            if ($denda > 0) {
                $payStatus = 'belum_dipilih';
                $cek = $pdo->prepare("SELECT id, jumlah_denda, status_bayar FROM denda WHERE pinjam_id = ?");
                $cek->execute([$pinjam_id]);
                $dn = $cek->fetch();
                if ($dn && $dn['status_bayar'] === 'lunas' && (int)$dn['jumlah_denda'] >= $denda) {
                    $payStatus = 'lunas'; // sudah dilunasi sebelumnya
                } elseif ($dn) {
                    $pdo->prepare("UPDATE denda SET jumlah_denda=?, status_bayar='belum', tgl_bayar=NULL WHERE pinjam_id=?")
                        ->execute([$denda, $pinjam_id]);
                } else {
                    $pdo->prepare("INSERT INTO denda (pinjam_id, jumlah_denda, status_bayar) VALUES (?,?,'belum')")
                        ->execute([$pinjam_id, $denda]);
                }
            }

            $ins = $pdo->prepare("
                INSERT INTO gosend_return
                  (pinjam_id, anggota_id, courier_service, pickup_name, pickup_phone, pickup_address, pickup_notes, pickup_date,
                   hari_telat, denda, payment_status)
                VALUES (?,?,?,?,?,?,?,?,?,?,?)
            ");
            $ins->execute([
                $pinjam_id, $anggota_id, $val['courier_service'], $val['pickup_name'], $val['pickup_phone'],
                '-', // alamat asal tidak diperlukan: user memesan kurir sendiri lewat aplikasi
                $val['pickup_notes'] !== '' ? mb_substr($val['pickup_notes'], 0, 250) : null, $val['pickup_date'],
                $hariTelat, $denda, $payStatus,
            ]);
            $newId = (int)$pdo->lastInsertId();
            $pdo->commit();

            header('Location: gosend_detail.php?id=' . $newId);
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = 'Failed to create the request: ' . $e->getMessage();
        }
    }
}

$coverUrl = !empty($loan['cover_image']) ? '../uploads/covers/' . $loan['cover_image'] : '';
require_once '../includes/header_user.php';
?>
<style>
.gs-wrap{max-width:860px}
.gs-card{background:#ffffff;border-radius:16px;box-shadow:0 2px 16px rgba(0,0,0,.08);padding:22px 24px;margin-bottom:18px}
.gs-card h5{font-family:'Playfair Display',serif;color:var(--coklat-dark);margin-bottom:14px}
.gs-book{display:flex;gap:14px;align-items:center}
.gs-book img,.gs-book .ph{width:54px;height:76px;border-radius:5px;object-fit:cover;box-shadow:2px 2px 8px rgba(0,0,0,.18);flex-shrink:0}
.gs-book .ph{background:#d2bfc8;display:flex;align-items:center;justify-content:center;font-size:1.5rem}
.gs-late{border-radius:12px;padding:12px 16px;margin-top:14px;font-size:.88rem}
.gs-late.ok{background:#eceee3;border:1px solid #c4cab3;color:#515743}
.gs-late.bad{background:#faedf0;border:1px solid #f2d3da;color:#ad3651}
.gs-late strong{font-size:1.05rem}
.gs-dest{background:#efe6c4;border-radius:12px;padding:12px 16px;font-size:.86rem;color:var(--coklat-dark)}
.gs-total{display:flex;justify-content:space-between;padding:6px 0;font-size:.9rem}
.gs-total.big{border-top:1px dashed #e0d1d8;margin-top:6px;padding-top:10px;font-weight:800;font-size:1rem}
.cr-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px}
.cr-opt input{display:none}
.cr-opt label{display:flex;gap:10px;align-items:center;border:2px solid #f1ebda;border-radius:12px;padding:14px;cursor:pointer;transition:.15s;font-weight:700;color:#493440}
.cr-opt label:hover{border-color:var(--coklat-light)}
.cr-opt input:checked + label{border-color:var(--coklat-main);background:#efe6c4}
.cr-opt .ic{font-size:1.6rem}
.gs-steps{margin:0;padding-left:18px;font-size:.86rem;color:#634957;line-height:1.7}
</style>

<div class="gs-wrap">
  <a href="loans.php" class="text-decoration-none" style="font-size:.85rem">← Back to My Loans</a>
  <h4 class="mt-2 mb-3" style="font-family:'Playfair Display',serif">Return Book via GoSend / Grab</h4>

  <?php if ($errors): ?>
    <div class="alert alert-danger"><?= implode('<br>', array_map('htmlspecialchars', $errors)) ?></div>
  <?php endif; ?>

  <div class="gs-card">
    <h5>Book being returned</h5>
    <div class="gs-book">
      <?php if ($coverUrl): ?><img src="<?= htmlspecialchars($coverUrl) ?>" alt="">
      <?php else: ?><div class="ph"></div><?php endif; ?>
      <div>
        <div style="font-weight:700;color:#493440"><?= htmlspecialchars($loan['judul']) ?></div>
        <div style="font-size:.8rem;color:#a78895"><?= htmlspecialchars($loan['pengarang'] ?? '') ?></div>
        <div style="font-size:.82rem;color:#785b6a;margin-top:4px">
          Tenggat: <strong><?= $loan['tgl_kembali'] ? date('d M Y', strtotime($loan['tgl_kembali'])) : '-' ?></strong>
        </div>
      </div>
    </div>
    <div id="lateBox" class="gs-late ok"></div>
  </div>

  <div class="gs-card">
    <h5>Cara kerjanya</h5>
    <ol class="gs-steps">
      <li>Fill in the form below, then click <strong>Submit Return Request</strong>.</li>
      <li><strong>You</strong> book GoSend / GrabExpress yourself through the Gojek / Grab app, with the library address (below) as the destination.</li>
      <li>Go back to the status page, enter the order no. / tracking link (+ screenshot), then mark <strong>"Book shipped"</strong>.</li>
      <li>If the book is late, pay the fine via QRIS / bank transfer / e-wallet and upload the proof.</li>
      <li>The admin only confirms that the <strong>fine payment has arrived</strong> and that the <strong>book has reached</strong> the library.</li>
    </ol>
  </div>

  <form method="POST" novalidate>
    <input type="hidden" name="pinjam_id" value="<?= (int)$pinjam_id ?>">

    <div class="gs-card">
      <h5>Courier you will use</h5>
      <div class="cr-grid">
        <?php foreach ($couriers as $k => $c): ?>
          <div class="cr-opt">
            <input type="radio" name="courier_service" id="cr_<?= $k ?>" value="<?= $k ?>" <?= $val['courier_service'] === $k ? 'checked' : '' ?>>
            <label for="cr_<?= $k ?>"><span><?= htmlspecialchars($c['label']) ?><div style="font-size:.72rem;font-weight:400;color:#997b89">Book through the <?= htmlspecialchars($c['app']) ?></div></span></label>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="gs-card">
      <h5>Data pengirim</h5>
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label">Sender name *</label>
          <input type="text" name="pickup_name" class="form-control" value="<?= htmlspecialchars($val['pickup_name']) ?>" required>
        </div>
        <div class="col-md-6">
          <label class="form-label">No. HP *</label>
          <input type="text" name="pickup_phone" class="form-control" value="<?= htmlspecialchars($val['pickup_phone']) ?>" required>
        </div>
        <div class="col-md-6">
          <label class="form-label">Planned shipping date *</label>
          <input type="date" id="pickupDate" name="pickup_date" class="form-control" min="<?= $today ?>" max="<?= $maxDate ?>" value="<?= htmlspecialchars($val['pickup_date']) ?>" required>
          <div class="form-text">The fine is calculated up to this date.</div>
        </div>
        <div class="col-md-6">
          <label class="form-label">Notes <span class="text-muted">(optional)</span></label>
          <input type="text" name="pickup_notes" maxlength="250" class="form-control" placeholder="Example: wrapped in plastic" value="<?= htmlspecialchars($val['pickup_notes']) ?>">
        </div>
      </div>
    </div>

    <div class="gs-card">
      <h5>Destination address (enter in the courier app)</h5>
      <div class="gs-dest">
        <strong><?= htmlspecialchars(LIB_NAME) ?></strong><br>
        <span id="libAddr"><?= nl2br(htmlspecialchars(LIB_ADDRESS)) ?></span><br>
        <?= htmlspecialchars(LIB_PHONE) ?>
      </div>
      <div class="mt-2 d-flex gap-2 flex-wrap">
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="navigator.clipboard.writeText(<?= htmlspecialchars(json_encode(LIB_NAME . ' - ' . LIB_ADDRESS . ' - ' . LIB_PHONE), ENT_QUOTES) ?>);this.textContent='Copied ✓'">Copy address</button>
        <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=<?= urlencode(LIB_NAME . ' ' . LIB_ADDRESS) ?>">Open in Google Maps ↗</a>
      </div>
    </div>

    <div class="gs-card">
      <h5>Summary</h5>
      <div class="gs-total"><span>Late fine</span><span id="sumDenda">-</span></div>
      <div class="gs-total big"><span>Paid through this site (fine)</span><span id="sumPay">-</span></div>
      <div class="form-text mt-2" id="payHint"></div>
    </div>

    <button type="submit" class="btn btn-lg w-100" style="background:var(--coklat-main);color:#ffffff;font-weight:700">
      Submit Return Request
    </button>
  </form>
</div>

<script>
(function(){
  const due   = <?= json_encode($loan['tgl_kembali']) ?>;
  const perHr = <?= (int)DENDA_PER_HARI ?>;
  const rp = n => 'Rp ' + Number(n).toLocaleString('id-ID');
  const dateEl = document.getElementById('pickupDate');

  function daysLate(){
    if(!due || !dateEl.value) return 0;
    const a = new Date(due + 'T00:00:00'), b = new Date(dateEl.value + 'T00:00:00');
    const d = Math.round((b - a) / 86400000);
    return d > 0 ? d : 0;
  }
  function refresh(){
    const late = daysLate(), denda = late * perHr;
    const box = document.getElementById('lateBox');
    if(late > 0){
      box.className = 'gs-late bad';
      box.innerHTML = '<strong>' + late + ' day(s) late</strong> on this shipping date. Fine <strong>' + rp(denda) + '</strong> (' + rp(perHr) + '/day). The fine is paid after the request is submitted.';
    } else {
      box.className = 'gs-late ok';
      box.innerHTML = 'Still within the loan period on this date — no fine.';
    }
    document.getElementById('sumDenda').textContent = late > 0 ? rp(denda) + ' (' + late + ' days)' : 'Rp 0';
    document.getElementById('sumPay').textContent = rp(denda);
    document.getElementById('payHint').textContent = late > 0
      ? 'Fine payment methods: QRIS, bank transfer, or e-wallet (no cash).'
      : 'No fine payment is needed for an on-time return.';
  }
  dateEl.addEventListener('change', refresh);
  refresh();
})();
</script>
<?php require_once '../includes/footer.php'; ?>
