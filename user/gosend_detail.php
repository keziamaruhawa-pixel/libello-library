<?php
require_once '../includes/auth_user.php';
require_once '../db.php';
require_once '../includes/gosend.php';
gosend_ensure_schema($pdo);

$judul_halaman = 'Return Status';
$menu = 'loans';
$ROOT = '../';

$anggota_id = gosend_anggota_id($pdo);
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

function load_gs(PDO $pdo, int $id, int $anggota_id) {
    $st = $pdo->prepare("
        SELECT g.*, b.judul, b.pengarang, b.cover_image, p.tgl_kembali AS tenggat_asli
        FROM gosend_return g
        JOIN pinjam p ON p.id = g.pinjam_id
        JOIN buku b ON b.id = p.buku_id
        WHERE g.id = ? AND g.anggota_id = ?
    ");
    $st->execute([$id, $anggota_id]);
    return $st->fetch();
}

$gs = load_gs($pdo, $id, $anggota_id);
if (!$gs) { header('Location: loans.php'); exit; }

$methods  = gosend_payment_methods();
$couriers = gosend_courier_options();
$flash = ''; $flashType = 'success';
$aktif = in_array($gs['status'], ['diajukan', 'dalam_pengiriman'], true);

// Pesan hasil aksi sebelumnya (Post/Redirect/Get -> refresh tidak mengirim ulang form)
if (!empty($_SESSION['gs_flash'])) {
    $flash = $_SESSION['gs_flash']['msg']; $flashType = $_SESSION['gs_flash']['type'];
    unset($_SESSION['gs_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $aksi = $_POST['aksi'] ?? '';
    try {
        // Request dibuang PHP (melebihi post_max_size) -> beri tahu, jangan diam saja
        if ($ovf = gs_post_overflow_error()) throw new Exception($ovf);
        if ($aksi === '') throw new Exception('The form was not submitted correctly. Reload the page and try again.');

        // ── Pembayaran denda ─────────────────────────────────────────────────
        if ($aksi === 'pilih_bayar' && in_array($gs['payment_status'], ['belum_dipilih', 'menunggu_bayar'], true)) {
            $m = $_POST['metode'] ?? '';
            if (!isset($methods[$m])) throw new Exception('Choose a payment method.');
            $pdo->prepare("UPDATE gosend_return SET payment_method=?, payment_status='menunggu_bayar' WHERE id=?")->execute([$m, $id]);
            $flash = 'Payment method selected: ' . $methods[$m]['label'] . '.';

        } elseif ($aksi === 'ganti_metode' && $gs['payment_status'] === 'menunggu_bayar') {
            $pdo->prepare("UPDATE gosend_return SET payment_method=NULL, payment_status='belum_dipilih' WHERE id=?")->execute([$id]);

        } elseif ($aksi === 'upload_bukti') {
            if ($gs['payment_status'] !== 'menunggu_bayar') {
                throw new Exception($gs['payment_status'] === 'menunggu_verifikasi'
                    ? 'Your payment proof has been sent and is being checked by the admin.'
                    : 'Choose a payment method before uploading the proof.');
            }
            $name = gosend_save_image($_FILES['bukti'] ?? [], 'bukti_' . $id);
            $pdo->prepare("UPDATE gosend_return SET payment_proof=?, payment_status='menunggu_verifikasi', admin_note=NULL WHERE id=?")->execute([$name, $id]);
            $flash = 'Proof sent. The admin will verify that your fine payment has arrived.';

        // ── User menandai buku sudah dikirim lewat GoSend/Grab ───────────────
        } elseif ($aksi === 'kirim_info' && $gs['status'] === 'diajukan') {
            $ref  = trim($_POST['courier_ref'] ?? '');
            $svc  = $_POST['courier_service'] ?? $gs['courier_service'];
            if (!isset($couriers[$svc])) $svc = $gs['courier_service'] ?: 'gosend';
            $proof = $gs['ship_proof'];
            $hasFile = !empty($_FILES['ship_proof']) && ($_FILES['ship_proof']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
            if ($hasFile) $proof = gosend_save_image($_FILES['ship_proof'], 'kirim_' . $id);
            if ($ref === '' && !$proof) throw new Exception('Enter the order no. / tracking link, or upload a screenshot of the courier order.');
            if (mb_strlen($ref) > 250) throw new Exception('No. pesanan / link terlalu panjang (maks 250 karakter).');
            $track = preg_match('#^https?://#i', $ref) ? $ref : null;

            if ($gs['status'] === 'diajukan') {
                $pdo->prepare("UPDATE gosend_return SET courier_service=?, courier_ref=?, booking_no=?, tracking_url=?, ship_proof=?,
                               status='dalam_pengiriman', kurir_status='dalam_perjalanan', shipped_at=NOW() WHERE id=?")
                    ->execute([$svc, $ref !== '' ? $ref : null, ($ref !== '' && !$track) ? mb_substr($ref, 0, 50) : null, $track, $proof, $id]);
                $flash = 'Book marked as shipped. Wait for the admin to confirm it reached the library.';
            } else {
                $pdo->prepare("UPDATE gosend_return SET courier_service=?, courier_ref=?, booking_no=?, tracking_url=?, ship_proof=? WHERE id=?")
                    ->execute([$svc, $ref !== '' ? $ref : null, ($ref !== '' && !$track) ? mb_substr($ref, 0, 50) : null, $track, $proof, $id]);
                $flash = 'Shipping info updated.';
            }

        } elseif ($aksi === 'batal' && $gs['status'] === 'diajukan') {
            $pdo->prepare("UPDATE gosend_return SET status='dibatalkan', kurir_status='dibatalkan' WHERE id=?")->execute([$id]);
            $flash = 'Return request cancelled. The book is still marked as borrowed.';
        }
    } catch (Throwable $e) {
        $flash = $e->getMessage(); $flashType = 'danger';
    }
    if ($flash !== '') {
        $_SESSION['gs_flash'] = ['msg' => $flash, 'type' => $flashType];
        header('Location: gosend_detail.php?id=' . $id);
        exit;
    }
    $gs = load_gs($pdo, $id, $anggota_id);
    $aktif = in_array($gs['status'], ['diajukan', 'dalam_pengiriman'], true);
}

$coverUrl = !empty($gs['cover_image']) ? '../uploads/covers/' . $gs['cover_image'] : '';
$steps  = gosend_kurir_steps();
$curIdx = $gs['status'] === 'dalam_pengiriman' ? 1 : 0;
$pm     = $gs['payment_method'] ? ($methods[$gs['payment_method']] ?? null) : null;
$qris   = gosend_qris_file();
$svcLbl = gosend_courier_label($gs['courier_service']);
$bukuIdUlas = 0;
if ($gs['status'] === 'diterima') {
    $q = $pdo->prepare('SELECT buku_id FROM pinjam WHERE id = ?');
    $q->execute([$gs['pinjam_id']]);
    $bukuIdUlas = (int)$q->fetchColumn();
}

if ($flash !== '') $sfx_on_load = ($flashType === 'success') ? 'success' : 'alert'; // efek suara hasil aksi
require_once '../includes/header_user.php';
?>
<style>
.gs-wrap{max-width:860px}
.gs-card{background:#ffffff;border-radius:16px;box-shadow:0 2px 16px rgba(0,0,0,.08);padding:22px 24px;margin-bottom:18px}
.gs-card h5{font-family:'Playfair Display',serif;color:var(--coklat-dark);margin-bottom:14px}
.gs-book{display:flex;gap:14px;align-items:center}
.gs-book img,.gs-book .ph{width:54px;height:76px;border-radius:5px;object-fit:cover;box-shadow:2px 2px 8px rgba(0,0,0,.18);flex-shrink:0}
.gs-book .ph{background:#d2bfc8;display:flex;align-items:center;justify-content:center;font-size:1.5rem}
.tl{list-style:none;margin:0 0 12px;padding:0}
.tl li{display:flex;gap:12px;align-items:flex-start;padding-bottom:16px;position:relative;color:#b69ba7;font-size:.9rem}
.tl li::before{content:'';position:absolute;left:13px;top:28px;bottom:0;width:2px;background:#e0d1d8}
.tl li:last-child::before{display:none}
.tl .dot{width:28px;height:28px;border-radius:50%;background:#f1ebda;display:flex;align-items:center;justify-content:center;font-size:.85rem;flex-shrink:0;z-index:1}
.tl li.done{color:#515743}.tl li.done .dot{background:#dbdfcd}
.tl li.now{color:var(--coklat-dark);font-weight:700}.tl li.now .dot{background:var(--coklat-light);box-shadow:0 0 0 4px rgba(190,172,129,.35)}
.pill{display:inline-block;padding:3px 12px;border-radius:20px;font-size:.75rem;font-weight:700}
.pill.warn{background:#f3edde;color:#a08148;border:1px solid #d7c48d}
.pill.ok{background:#eceee3;color:#646b51;border:1px solid #c4cab3}
.pill.bad{background:#faedf0;color:#ad3651;border:1px solid #f2d3da}
.pill.info{background:#f3edf0;color:#614755;border:1px solid #e6d9df}
.pm-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:10px}
.pm-opt input{display:none}
.pm-opt label{display:flex;gap:10px;align-items:center;border:2px solid #f1ebda;border-radius:12px;padding:12px 14px;cursor:pointer;transition:.15s;height:100%}
.pm-opt label:hover{border-color:var(--coklat-light)}
.pm-opt input:checked + label{border-color:var(--coklat-main);background:#efe6c4}
.pm-opt .ic{font-size:1.6rem}
.pm-opt .tt{font-weight:700;font-size:.88rem;color:#493440}
.pm-opt .ds{font-size:.72rem;color:#997b89}
.amount{font-size:1.5rem;font-weight:800;color:#ad3651}
.pay-box{background:#efe6c4;border-radius:12px;padding:16px 18px}
.copy-no{font-family:monospace;font-size:1.2rem;font-weight:700;letter-spacing:1px}
.gs-dest{background:#efe6c4;border-radius:12px;padding:12px 16px;font-size:.86rem;color:var(--coklat-dark)}
</style>

<div class="gs-wrap">
  <a href="loans.php" class="text-decoration-none" style="font-size:.85rem">← Back to My Loans</a>
  <h4 class="mt-2 mb-3" style="font-family:'Playfair Display',serif">Return via <?= htmlspecialchars($svcLbl) ?></h4>

  <?php if ($flash): ?><div class="alert alert-<?= $flashType ?>"><?= htmlspecialchars($flash) ?></div><?php endif; ?>

  <div class="gs-card">
    <div class="d-flex justify-content-between flex-wrap gap-2 align-items-start">
      <div class="gs-book">
        <?php if ($coverUrl): ?><img src="<?= htmlspecialchars($coverUrl) ?>" alt=""><?php else: ?><div class="ph"></div><?php endif; ?>
        <div>
          <div style="font-weight:700;color:#493440"><?= htmlspecialchars($gs['judul']) ?></div>
          <div style="font-size:.8rem;color:#a78895"><?= htmlspecialchars($gs['pengarang'] ?? '') ?></div>
          <div style="font-size:.78rem;color:#785b6a;margin-top:4px">Courier: <strong><?= htmlspecialchars($svcLbl) ?></strong>
            <?php if ($gs['courier_ref']): ?> · Pesanan: <strong><?= htmlspecialchars(mb_substr($gs['courier_ref'], 0, 40)) ?></strong><?php endif; ?></div>
        </div>
      </div>
      <div>
        <?php if ($gs['status'] === 'diterima'): ?><span class="pill ok">Received by the library</span>
        <?php elseif ($gs['status'] === 'dibatalkan'): ?><span class="pill bad">Cancelled</span>
        <?php elseif ($gs['status'] === 'dalam_pengiriman'): ?><span class="pill info">On its way</span>
        <?php else: ?><span class="pill warn">Waiting for you to ship the book</span><?php endif; ?>
      </div>
    </div>
    <hr>
    <div class="row g-3" style="font-size:.86rem">
      <div class="col-md-6"><div class="text-muted">Sender</div><?= htmlspecialchars($gs['pickup_name']) ?> · <?= htmlspecialchars($gs['pickup_phone']) ?></div>
      <div class="col-md-6"><div class="text-muted">Planned shipping date</div><strong><?= date('d M Y', strtotime($gs['pickup_date'])) ?></strong></div>
    </div>
  </div>

  <?php if ($gs['status'] !== 'dibatalkan'): ?>
  <div class="gs-card">
    <h5>Return Status</h5>
    <ul class="tl">
      <?php foreach ($steps as $i => $s):
        [$lbl, $ic] = gosend_kurir_label($s);
        if ($s === 'sampai') $lbl = 'Received by the library (confirmed by admin)';
        $cls = $gs['status'] === 'diterima' ? 'done' : ($i < $curIdx ? 'done' : ($i === $curIdx ? 'now' : ''));
      ?>
        <li class="<?= $cls ?>"><span class="dot"><?= $cls === 'done' ? '✓' : ($i + 1) ?></span><span style="padding-top:3px"><?= $lbl ?></span></li>
      <?php endforeach; ?>
    </ul>
    <?php if ($gs['tracking_url']): ?>
      <a href="<?= htmlspecialchars($gs['tracking_url']) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">Track order ↗</a>
    <?php endif; ?>
    <?php if ($gs['status'] === 'diajukan'): ?>
      <form method="POST" class="d-inline" onsubmit="return confirm('Cancel this return request?')">
        <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="batal">
        <button class="btn btn-sm btn-outline-danger">Batalkan</button>
      </form>
    <?php endif; ?>
    <a href="gosend_detail.php?id=<?= $id ?>" class="btn btn-sm btn-outline-secondary">↻ Refresh</a>
  </div>
  <?php endif; ?>

  <?php if ($gs['status'] === 'dalam_pengiriman'): ?>
  <div class="gs-card text-center">
   
    <h5 class="mb-2">Thank you!</h5>
    <p class="mb-1" style="font-size:.92rem">We have received your shipping proof and forwarded it to the admin.</p>
    <p class="mb-0 text-muted" style="font-size:.85rem">Wait for the admin to confirm the book reached the library.</p>
    <?php if ($gs['ship_proof']): ?>
      <a href="../uploads/payment_proof/<?= htmlspecialchars($gs['ship_proof']) ?>" target="_blank" class="btn btn-sm btn-outline-secondary mt-3">View submitted proof ↗</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($gs['status'] === 'diajukan'): ?>
  <div class="gs-card">
    <h5><?= $gs['status'] === 'diajukan' ? 'Your step: book a courier & ship the book' : 'Shipping info' ?></h5>
    <?php if ($gs['status'] === 'diajukan'): ?>
    <p style="font-size:.88rem;color:#634957">Open the <strong><?= htmlspecialchars($couriers[$gs['courier_service']]['app'] ?? 'Gojek / Grab') ?></strong> app → choose <strong><?= htmlspecialchars($svcLbl) ?></strong> → set the library address below as the destination. Once the courier picks up the book, fill in this form.</p>
    <div class="gs-dest mb-3">
      <strong><?= htmlspecialchars(LIB_NAME) ?></strong><br>
      <?= nl2br(htmlspecialchars(LIB_ADDRESS)) ?><br>
      <?= htmlspecialchars(LIB_PHONE) ?>
      <div class="mt-2 d-flex gap-2 flex-wrap">
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="navigator.clipboard.writeText(<?= htmlspecialchars(json_encode(LIB_NAME . ' - ' . LIB_ADDRESS . ' - ' . LIB_PHONE), ENT_QUOTES) ?>);this.textContent='Copied ✓'">Copy address</button>
        <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=<?= urlencode(LIB_NAME . ' ' . LIB_ADDRESS) ?>">Google Maps ↗</a>
      </div>
    </div>
    <?php endif; ?>
    <form method="POST" enctype="multipart/form-data" class="js-upload-form">
      <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="kirim_info">
      <div class="row g-3">
        <div class="col-md-4">
          <label class="form-label">Courier used</label>
          <select name="courier_service" class="form-select">
            <?php foreach ($couriers as $k => $c): ?><option value="<?= $k ?>" <?= $gs['courier_service'] === $k ? 'selected' : '' ?>><?= htmlspecialchars($c['label']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-8">
          <label class="form-label">Order no. / tracking link</label>
          <input type="text" name="courier_ref" maxlength="250" class="form-control" placeholder="Example: GK-123456789 or a tracking link from the app" value="<?= htmlspecialchars($gs['courier_ref'] ?? '') ?>">
        </div>
        <div class="col-12">
          <label class="form-label">Courier order screenshot <span class="text-muted">(JPG/PNG/WebP, automatically resized)</span></label>
          <input type="file" name="ship_proof" accept="image/jpeg,image/png,image/webp,image/*" class="form-control js-img">
          <?php if ($gs['ship_proof']): ?><div class="form-text">Already uploaded: <a href="../uploads/payment_proof/<?= htmlspecialchars($gs['ship_proof']) ?>" target="_blank">view screenshot ↗</a></div><?php endif; ?>
        </div>
      </div>
      <button class="btn mt-3 js-submit" style="background:var(--coklat-main);color:#ffffff;font-weight:700"><?= $gs['status'] === 'diajukan' ? 'Book shipped' : 'Save changes' ?></button>
      <div class="form-text">Enter at least the order no. / link <em>or</em> a screenshot.</div>
    </form>
  </div>
  <?php endif; ?>

  <?php if ((int)$gs['denda'] > 0 && $gs['status'] !== 'dibatalkan'): ?>
  <div class="gs-card">
    <h5>Late Fine</h5>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <div>
        <div class="amount"><?= rupiah($gs['denda']) ?></div>
        <div class="text-muted" style="font-size:.8rem"><?= (int)$gs['hari_telat'] ?> day(s) late × <?= rupiah(DENDA_PER_HARI) ?> (until <?= date('d M Y', strtotime($gs['pickup_date'])) ?>)</div>
      </div>
      <div>
        <?php if ($gs['payment_status'] === 'lunas'): ?><span class="pill ok">Paid (received by admin)</span>
        <?php elseif ($gs['payment_status'] === 'menunggu_verifikasi'): ?><span class="pill info">Waiting for the admin to verify the payment</span>
        <?php elseif ($gs['payment_status'] === 'menunggu_bayar' && $pm): ?><span class="pill warn">Awaiting payment</span>
        <?php else: ?><span class="pill warn">Choose a payment method</span><?php endif; ?>
      </div>
    </div>

    <?php if ($gs['admin_note'] && in_array($gs['payment_status'], ['menunggu_bayar', 'belum_dipilih'], true)): ?>
      <div class="alert alert-warning">Admin note: <?= htmlspecialchars($gs['admin_note']) ?></div>
    <?php endif; ?>

    <?php if ($gs['payment_status'] === 'belum_dipilih' || ($gs['payment_status'] === 'menunggu_bayar' && !$pm)): ?>
      <form method="POST">
        <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="pilih_bayar">
        <p class="mb-2" style="font-size:.9rem"><strong>How would you like to pay?</strong></p>
        <div class="pm-grid mb-3">
          <?php foreach ($methods as $k => $m): ?>
            <div class="pm-opt">
              <input type="radio" name="metode" id="pm_<?= $k ?>" value="<?= $k ?>" required>
              <label for="pm_<?= $k ?>"><span><div class="tt"><?= htmlspecialchars($m['label']) ?></div><div class="ds"><?= htmlspecialchars($m['desc']) ?></div></span></label>
            </div>
          <?php endforeach; ?>
        </div>
        <button class="btn" style="background:var(--coklat-main);color:#ffffff;font-weight:700">Continue to Pay</button>
      </form>

    <?php elseif ($gs['payment_status'] === 'menunggu_bayar' && $pm): ?>
      <div class="pay-box mb-3">
        <div class="mb-2"><strong><?= htmlspecialchars($pm['label']) ?></strong> — pay exactly <strong><?= rupiah($gs['denda']) ?></strong></div>
        <?php if ($pm['type'] === 'qris'): ?>
          <?php if ($qris): ?>
            <div class="text-center">
              <div style="font-weight:700;color:#493440"><?= htmlspecialchars(QRIS_MERCHANT) ?></div>
              <div class="text-muted" style="font-size:.78rem">NMID: <?= htmlspecialchars(QRIS_NMID) ?></div>
              <img src="../<?= htmlspecialchars($qris) ?>" alt="QRIS <?= htmlspecialchars(QRIS_MERCHANT) ?>" style="max-width:300px;width:100%;border-radius:12px;background:#ffffff;padding:6px;margin-top:8px">
              <div class="mt-1"><a href="../<?= htmlspecialchars($qris) ?>" download="QRIS-Libello.png" class="btn btn-sm btn-outline-secondary">Save QRIS image</a></div>
              <div class="form-text">Scan with GoPay, OVO, DANA, ShopeePay, mobile banking, etc. then enter the amount <strong><?= rupiah($gs['denda']) ?></strong>.<br>On a phone? Save the QRIS image, then pick it from the gallery in your payment app.</div>
            </div>
          <?php else: ?>
            <div class="alert alert-warning mb-0">The QRIS image has not been uploaded by the admin yet. Choose another method or contact staff.</div>
          <?php endif; ?>
        <?php else: ?>
          <div class="text-muted" style="font-size:.8rem"><?= $pm['type'] === 'bank' ? 'Account number' : 'Account no.' ?> account name: <?= htmlspecialchars($pm['an']) ?></div>
          <div class="copy-no" id="payNo"><?= htmlspecialchars($pm['no']) ?></div>
          <button type="button" class="btn btn-sm btn-outline-secondary mt-1" onclick="navigator.clipboard.writeText(document.getElementById('payNo').textContent.trim());this.textContent='Copied ✓'">Copy number</button>
        <?php endif; ?>
      </div>

      <form method="POST" enctype="multipart/form-data" class="mb-2 js-upload-form">
        <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="upload_bukti">
        <label class="form-label" style="font-size:.88rem">Already paid? Upload your payment proof (JPG/PNG/WebP — large photos are resized automatically)</label>
        <div class="d-flex gap-2 flex-wrap">
          <input type="file" name="bukti" accept="image/jpeg,image/png,image/webp,image/*" class="form-control js-img" style="max-width:320px" required>
          <button class="btn btn-success js-submit">Send Proof</button>
        </div>
      </form>

      <form method="POST" class="d-inline">
        <input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="aksi" value="ganti_metode">
        <button class="btn btn-sm btn-link px-0">← Change payment method</button>
      </form>

    <?php elseif ($gs['payment_status'] === 'menunggu_verifikasi'): ?>
      <div class="alert alert-info mb-0">Payment proof (<?= htmlspecialchars($pm['label'] ?? '') ?>) received. The admin will verify that the fine payment has arrived.</div>
    <?php elseif ($gs['payment_status'] === 'lunas'): ?>
      <div class="alert alert-success mb-0">The fine has been paid. Thank you!</div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($gs['status'] === 'diterima'): ?>
  <div class="gs-card text-center">
   
    <p class="mb-2">The library has received the book and it has been automatically marked as <strong>read</strong>.</p>
    <a href="rak_buku.php?open=<?= (int)$bukuIdUlas ?>" class="btn" style="background:#f3edde;color:#a08148;border:1px solid #d7c48d;font-weight:700">Rate & review</a>
  </div>
  <?php endif; ?>
</div>
<script>
/* Upload bukti: foto dikecilkan di browser (maks 1600px, JPEG 82%) supaya tidak mentok batas
   upload server & cepat terkirim di sinyal lemah. Ada preview + status "Mengirim…". */
(function(){
  var MAX_SIDE = 1600, QUALITY = 0.82, SKIP_BELOW = 700 * 1024;

  function fmt(b){ return b > 1048576 ? (b/1048576).toFixed(1)+' MB' : Math.round(b/1024)+' KB'; }

  function shrink(file){
    return new Promise(function(resolve){
      if (!file || !/^image\//.test(file.type) || file.size < SKIP_BELOW) return resolve(file);
      var url = URL.createObjectURL(file), img = new Image();
      img.onload = function(){
        URL.revokeObjectURL(url);
        var w = img.naturalWidth, h = img.naturalHeight, k = Math.min(1, MAX_SIDE / Math.max(w, h));
        var c = document.createElement('canvas'); c.width = Math.round(w*k); c.height = Math.round(h*k);
        var g = c.getContext('2d'); g.fillStyle = '#ffffff'; g.fillRect(0,0,c.width,c.height); g.drawImage(img,0,0,c.width,c.height);
        c.toBlob(function(b){
          if (!b || b.size >= file.size) return resolve(file);
          resolve(new File([b], file.name.replace(/\.\w+$/,'') + '.jpg', {type:'image/jpeg'}));
        }, 'image/jpeg', QUALITY);
      };
      img.onerror = function(){ URL.revokeObjectURL(url); resolve(file); };
      img.src = url;
    });
  }

  function setFile(input, file){
    try { var dt = new DataTransfer(); dt.items.add(file); input.files = dt.files; return true; }
    catch(e){ return false; }
  }

  document.querySelectorAll('input.js-img').forEach(function(input){
    var note = document.createElement('div'); note.className = 'form-text'; input.parentNode.appendChild(note);
    var prev = document.createElement('img'); prev.style.cssText = 'display:none;max-width:160px;max-height:160px;margin-top:8px;border-radius:10px;border:2px solid #e0d7ba';
    input.parentNode.appendChild(prev);

    input.addEventListener('change', function(){
      var f = input.files && input.files[0]; prev.style.display = 'none'; note.textContent = '';
      if (!f) return;
      if (!/^image\//.test(f.type) && !/\.(jpe?g|png|webp)$/i.test(f.name)) {
        note.innerHTML = '<span class="text-danger">Format must be JPG, PNG, or WebP.</span>'; return;
      }
      note.textContent = 'Processing photo…';
      shrink(f).then(function(out){
        if (out !== f) setFile(input, out);
        var final = (input.files && input.files[0]) || out;
        note.textContent = 'Ready to send: ' + fmt(final.size) + (out !== f ? ' (resized from ' + fmt(f.size) + ')' : '');
        prev.src = URL.createObjectURL(final); prev.style.display = 'block';
      });
    });
  });

  document.querySelectorAll('form.js-upload-form').forEach(function(form){
    form.addEventListener('submit', function(e){
      var btn = form.querySelector('.js-submit');
      if (form.dataset.sending === '1') { e.preventDefault(); return; }   // cegah klik ganda
      var big = false;
      form.querySelectorAll('input[type=file]').forEach(function(i){ if (i.files[0] && i.files[0].size > 5*1048576) big = true; });
      if (big) { e.preventDefault(); alert('The photo is still larger than 5 MB. Choose a smaller photo/screenshot.'); return; }
      form.dataset.sending = '1';
      if (btn) { btn.dataset.t = btn.textContent; btn.disabled = true; btn.textContent = 'Sending…'; }
    });
  });
  window.addEventListener('pageshow', function(){   // tombol Back: aktifkan lagi
    document.querySelectorAll('form.js-upload-form').forEach(function(f){
      f.dataset.sending = '0'; var b = f.querySelector('.js-submit'); if (b){ b.disabled = false; if (b.dataset.t) b.textContent = b.dataset.t; }
    });
  });
})();
</script>
<?php require_once '../includes/footer.php'; ?>
