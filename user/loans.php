<?php
require_once '../includes/auth_user.php';
require_once '../db.php';
require_once '../includes/gosend.php';
try { gosend_ensure_schema($pdo); } catch (Throwable $e) {}

$judul_halaman = 'My Loans';
$menu = 'loans';
$ROOT = '../';

$filter = $_GET['status'] ?? '';

// Ambil anggota_id
$stmtA = $pdo->prepare("SELECT id FROM anggota WHERE username = ?");
$stmtA->execute([$_SESSION['username']]);
$anggota = $stmtA->fetch();
$anggota_id = $anggota ? $anggota['id'] : 0;

require_once '../includes/header_user.php';
?>

<style>
/* ── STATS ── */
.ls-stats{display:flex;gap:14px;margin-bottom:24px;flex-wrap:wrap}
.ls-card{flex:1;min-width:120px;background:#ffffff;border-radius:16px;padding:16px 18px;box-shadow:0 2px 14px rgba(0,0,0,.07);display:flex;align-items:center;gap:12px;position:relative;overflow:hidden;transition:.2s}
.ls-card:hover{transform:translateY(-2px);box-shadow:0 6px 20px rgba(0,0,0,.1)}
.ls-icon{font-size:1.7rem;background:#f2eddc;border-radius:10px;padding:8px;line-height:1}
.ls-num{font-size:1.55rem;font-weight:800;line-height:1;color:#493440}
.ls-lbl{font-size:.73rem;color:#997b89;margin-top:2px;text-transform:uppercase;letter-spacing:.5px}
/* ── FILTER TABS ── */
.ftabs{display:flex;gap:6px;flex-wrap:wrap}
.ftab{padding:5px 14px;border-radius:20px;font-size:.8rem;font-weight:600;text-decoration:none;border:1.5px solid #e0d1d8;color:#785b6a;transition:.18s}
.ftab:hover{border-color:#553d4b;color:#553d4b}
.ftab.active{background:#553d4b;color:#ffffff;border-color:#553d4b}
.ftab.tab-d.active{background:#9f8047;border-color:#9f8047;color:#ffffff}
.ftab.tab-k.active{background:#646b51;border-color:#646b51;color:#ffffff}
/* ── LOAN CARDS (bukan table, pakai card layout) ── */
.loan-list{display:flex;flex-direction:column;gap:14px;padding:18px}
.loan-item{background:#ffffff;border-radius:16px;box-shadow:0 2px 12px rgba(0,0,0,.07);overflow:hidden;position:relative;transition:transform .2s,box-shadow .2s}
.loan-item:hover{transform:translateY(-2px);box-shadow:0 6px 20px rgba(0,0,0,.1)}
/* Status bar di kiri */
.loan-item::before{content:'';position:absolute;left:0;top:0;bottom:0;width:5px;border-radius:5px 0 0 5px}
.loan-item.dipinjam::before{background:linear-gradient(180deg,#9f8047,#a08148)}
.loan-item.dikembalikan::before{background:linear-gradient(180deg,#646b51,#777f61)}
.loan-item.overdue::before{background:linear-gradient(180deg,#c76276,#ad3651);animation:overdueFlash 1s ease-in-out infinite}
@keyframes overdueFlash{0%,100%{opacity:1}50%{opacity:.4}}
.loan-inner{display:flex;align-items:center;gap:14px;padding:14px 16px 14px 20px;flex-wrap:wrap}
/* Book cover mini */
.loan-cover{width:48px;height:68px;border-radius:4px;object-fit:cover;flex-shrink:0;box-shadow:2px 2px 8px rgba(0,0,0,.18)}
.loan-cover-placeholder{width:48px;height:68px;border-radius:4px;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:1.4rem;box-shadow:2px 2px 8px rgba(0,0,0,.1)}
.loan-info{flex:1;min-width:140px}
.loan-book-title{font-weight:700;color:#493440;font-size:.95rem;margin-bottom:2px}
.loan-book-author{font-size:.78rem;color:#a78895}
.loan-dates{display:flex;flex-direction:column;gap:4px;min-width:120px}
.loan-date-row{font-size:.78rem;color:#785b6a;display:flex;align-items:center;gap:5px}
.loan-date-row strong{color:#493440}
/* Status badge */
.lbadge{display:inline-flex;align-items:center;gap:5px;padding:4px 12px;border-radius:20px;font-size:.75rem;font-weight:700;white-space:nowrap}
.lbadge-d{background:#f3edde;color:#a08148;border:1px solid #d7c48d}
.lbadge-k{background:#eceee3;color:#646b51;border:1px solid #c4cab3}
.lbadge-ov{background:#faedf0;color:#ad3651;border:1px solid #f2d3da;animation:badgePulse .8s ease-in-out infinite}
@keyframes badgePulse{0%,100%{transform:scale(1)}50%{transform:scale(1.05)}}
.ldot{width:7px;height:7px;border-radius:50%}
.lbadge-d .ldot{background:#a08148}
.lbadge-k .ldot{background:#646b51}
.lbadge-ov .ldot{background:#ad3651}
/* ── COUNTDOWN TIMER ── */
.loan-countdown{margin-top:6px}
.ctrack{background:#f2eddc;border-radius:10px;height:5px;overflow:hidden;margin-top:3px}
.cfill{height:100%;border-radius:10px;transition:width .5s ease}
.cfill-ok{background:linear-gradient(90deg,#646b51,#777f61)}
.cfill-warn{background:linear-gradient(90deg,#9f8047,#9c7d46)}
.cfill-urg{background:linear-gradient(90deg,#c76276,#dfa1af)}
.clabel{font-size:.7rem;color:#a78895;margin-top:2px}
/* ── FLOATING BOOK ANIMATION ── */
.float-book{position:fixed;pointer-events:none;z-index:9999;font-size:2rem;animation:floatUp 1.5s ease-out forwards}
@keyframes floatUp{0%{opacity:1;transform:translateY(0) rotate(0deg) scale(1)}50%{opacity:.9;transform:translateY(-80px) rotate(-12deg) scale(1.2)}100%{opacity:0;transform:translateY(-160px) rotate(8deg) scale(.8)}}
/* ── SPARKLE ── */
.sparkle{position:fixed;pointer-events:none;z-index:9999;width:8px;height:8px;border-radius:50%;animation:sparkleAnim .8s ease-out forwards}
@keyframes sparkleAnim{0%{opacity:1;transform:scale(1) translate(0,0)}100%{opacity:0;transform:scale(0) translate(var(--sx),var(--sy))}}
/* ── EMPTY STATE ── */
.empty-loans{text-align:center;padding:56px 20px;color:#c7b0ba}
.denda-box{margin-top:8px;background:linear-gradient(135deg,#faedf0,#fcf2f4);border:1.5px solid #f2d3da;border-radius:10px;padding:10px 14px;display:flex;align-items:center;gap:10px;}
.denda-box .denda-icon{font-size:1.4rem;flex-shrink:0;}
.denda-box .denda-info{}
.denda-box .denda-amt{font-size:.95rem;font-weight:800;color:#ad3651;}
.denda-box .denda-sub{font-size:.72rem;color:#c76276;margin-top:1px;}
.denda-lunas-box{margin-top:8px;background:#eceee3;border:1.5px solid #c4cab3;border-radius:10px;padding:8px 12px;display:flex;align-items:center;gap:8px;font-size:.78rem;color:#646b51;font-weight:700;}
.empty-loans .ei{font-size:3.5rem;margin-bottom:14px}
.loan-actions{display:flex;flex-direction:column;gap:6px}
.gs-btn{display:inline-block;padding:6px 14px;border-radius:20px;font-size:.76rem;font-weight:700;text-decoration:none;background:#61263f;color:#ffffff;white-space:nowrap;transition:.18s}
.gs-btn:hover{background:#3e1627;color:#ffffff;transform:translateY(-1px)}
.gs-btn-track{background:#f3edf0;color:#614755}.gs-btn-track:hover{background:#e7dbe0;color:#614755}
.read-mark{display:inline-block;margin-top:4px;padding:2px 10px;border-radius:20px;background:#eceee3;color:#646b51;border:1px solid #c4cab3;font-size:.7rem;font-weight:700}
.gs-btn-rate{background:#f3edde;color:#a08148;border:1px solid #d7c48d}.gs-btn-rate:hover{background:#e7dbb1;color:#a08148}

/* ── CARD WRAP ── */
.loans-wrap{background:#ffffff;border-radius:16px;box-shadow:0 2px 16px rgba(0,0,0,.08);overflow:hidden}
.loans-wrap-header{padding:16px 22px;border-bottom:1px solid #f2eddc;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px}
</style>

<?php
$loans = [];
$stats = ['total'=>0,'active'=>0,'returned'=>0,'overdue'=>0];
$today = date('Y-m-d');

try {
    $stmtStats = $pdo->prepare("
        SELECT COUNT(*) AS total,
               SUM(status='dipinjam') AS active,
               SUM(status='dikembalikan') AS returned,
               SUM(status='dipinjam' AND tgl_kembali IS NOT NULL AND tgl_kembali < ?) AS overdue
        FROM pinjam WHERE anggota_id = ?
    ");
    $stmtStats->execute([$today, $anggota_id]);
    $stats = $stmtStats->fetch();

    $whereExtra = '';
    $params = [$anggota_id];
    if ($filter === 'dipinjam')      { $whereExtra = "AND p.status='dipinjam'"; }
    elseif ($filter === 'dikembalikan') { $whereExtra = "AND p.status='dikembalikan'"; }

    $stmt = $pdo->prepare("
        SELECT p.*, bk.judul AS title, bk.pengarang AS author,
               bk.cover_image,
               DATEDIFF(p.tgl_kembali, ?) AS sisa_hari,
               DATEDIFF(p.tgl_kembali, p.tgl_pinjam) AS total_hari,
               d.jumlah_denda, d.status_bayar AS status_denda,
               (SELECT g.id FROM gosend_return g WHERE g.pinjam_id = p.id AND g.status IN ('diajukan','dalam_pengiriman') ORDER BY g.id DESC LIMIT 1) AS gs_id,
               (SELECT g2.status FROM gosend_return g2 WHERE g2.pinjam_id = p.id AND g2.status IN ('diajukan','dalam_pengiriman') ORDER BY g2.id DESC LIMIT 1) AS gs_status,
               (SELECT COUNT(*) FROM sudah_dibaca sd WHERE sd.anggota_id = p.anggota_id AND sd.buku_id = p.buku_id) AS sudah_baca
        FROM pinjam p
        JOIN buku bk ON p.buku_id = bk.id
        LEFT JOIN denda d ON d.pinjam_id = p.id
        WHERE p.anggota_id = ? $whereExtra
        ORDER BY p.id DESC
    ");
    $stmt->execute([$today, $anggota_id]);
    $loans = $stmt->fetchAll();

} catch (Exception $e) {
    echo '<div class="alert alert-danger">Error: '.htmlspecialchars($e->getMessage()).'</div>';
}

$pastelColors = ['#d2bfc8','#f6e1e5','#d9c7cf','#dbe0ce','#eae0b9','#dfd0d7','#dfd0d7'];
?>

<!-- STATS -->
<div class="ls-stats">
  <div class="ls-card">
   
    <div><div class="ls-num"><?= (int)($stats['total']??0) ?></div><div class="ls-lbl">Total</div></div>
  </div>
  <div class="ls-card">
   
    <div><div class="ls-num" style="color:#a08148"><?= (int)($stats['active']??0) ?></div><div class="ls-lbl">Borrowed</div></div>
  </div>
  <div class="ls-card">
   
    <div><div class="ls-num" style="color:#646b51"><?= (int)($stats['returned']??0) ?></div><div class="ls-lbl">Returned</div></div>
  </div>
  <?php if (($stats['overdue']??0) > 0): ?>
  <div class="ls-card" style="border:2px solid #faedf0">
   
    <div><div class="ls-num" style="color:#ad3651"><?= (int)$stats['overdue'] ?></div><div class="ls-lbl">Overdue</div></div>
  </div>
  <?php endif; ?>
</div>

<!-- LOAN LIST -->
<div class="loans-wrap">
  <div class="loans-wrap-header">
    <strong>My Loan List</strong>
    <div class="ftabs">
      <a href="loans.php" class="ftab <?= !$filter?'active':'' ?>">All</a>
      <a href="loans.php?status=dipinjam" class="ftab tab-d <?= $filter==='dipinjam'?'active':'' ?>">Borrowed</a>
      <a href="loans.php?status=dikembalikan" class="ftab tab-k <?= $filter==='dikembalikan'?'active':'' ?>">Returned</a>
    </div>
  </div>

  <?php if (empty($loans)): ?>
  <div class="empty-loans">
   
    <p><?php
      if ($filter==='dipinjam') echo 'No books currently borrowed.';
      elseif ($filter==='dikembalikan') echo 'No returned books yet.';
      else echo 'You have not borrowed any books yet.';
    ?></p>
  </div>

  <?php else: ?>
  <div class="loan-list">
  <?php foreach ($loans as $i => $l):
    $isOverdue = $l['status']==='dipinjam' && !empty($l['tgl_kembali']) && $l['tgl_kembali'] < $today;
    $sisaHari  = (int)($l['sisa_hari'] ?? 0);
    $totalHari = max(1,(int)($l['total_hari'] ?? 1));
    $persen    = $l['status']==='dipinjam' && !empty($l['tgl_kembali'])
                   ? max(0, min(100, round(($sisaHari / $totalHari) * 100)))
                   : 100;
    $fillClass = $isOverdue ? 'cfill-urg' : ($persen <= 30 ? 'cfill-warn' : 'cfill-ok');
    $itemClass = $isOverdue ? 'overdue' : $l['status'];
    $coverUrl  = !empty($l['cover_image']) ? '../uploads/covers/'.$l['cover_image'] : '';
    $color     = $pastelColors[$l['buku_id'] % count($pastelColors)];
    $idx = $i;
  ?>
  <div class="loan-item <?= $itemClass ?>"
       style="animation-delay:<?= $idx * 0.06 ?>s"
       data-id="<?= $l['id'] ?>">
    <div class="loan-inner">

      <!-- Cover mini -->
      <?php if ($coverUrl): ?>
        <img class="loan-cover" src="<?= htmlspecialchars($coverUrl) ?>" alt=""
             onclick="bookPopAnim(this)" style="cursor:pointer" title="Click for animation">
      <?php else: ?>
        <div class="loan-cover-placeholder" style="background:<?= $color ?>"
             onclick="bookPopAnim(this)" style="cursor:pointer" title="Click for animation"></div>
      <?php endif; ?>

      <!-- Info buku -->
      <div class="loan-info">
        <div class="loan-book-title"><?= htmlspecialchars($l['title']) ?></div>
        <div class="loan-book-author"><?= htmlspecialchars($l['author'] ?? '') ?></div>
        <?php if (!empty($l['sudah_baca'])): ?>
          <div class="read-mark" title="You have read this book">Already read</div>
        <?php endif; ?>

        <!-- Countdown bar kalau masih dipinjam -->
        <?php if ($l['status']==='dipinjam' && !empty($l['tgl_kembali'])): ?>
        <div class="loan-countdown">
          <div class="ctrack"><div class="cfill <?= $fillClass ?>" style="width:<?= $persen ?>%"></div></div>
          <div class="clabel">
            <?php if ($isOverdue): ?>
              Overdue <?= abs($sisaHari) ?> day(s)!
            <?php elseif ($sisaHari == 0): ?>
              Must be returned today!
            <?php else: ?>
              <?= $sisaHari ?> day(s) left
            <?php endif; ?>
          </div>
        </div>
        <?php endif; ?>

        <!-- DENDA INFO -->
        <?php if ($isOverdue): ?>
          <?php
            $hariTelat = abs($sisaHari);
            $dendaAmt  = $hariTelat * 10000;
            $hasDenda  = !empty($l['jumlah_denda']);
            $isLunas   = $l['status_denda'] === 'lunas';
          ?>
          <?php if ($hasDenda && $isLunas): ?>
          <div class="denda-lunas-box">Fine Rp <?= number_format($l['jumlah_denda'],0,',','.') ?> — Paid</div>
          <?php elseif ($hasDenda): ?>
          <div class="denda-box">
           
            <div class="denda-info">
              <div class="denda-amt">Fine: Rp <?= number_format($l['jumlah_denda'],0,',','.') ?></div>
              <div class="denda-sub">Unpaid · <?= $hariTelat ?> days × Rp 10.000 · Increases daily</div>
            </div>
          </div>
          <?php else: ?>
          <div class="denda-box" style="background:#f3edde;border-color:#9f8047;">
           
            <div class="denda-info">
              <div class="denda-amt" style="color:#a08148;">Estimated Fine: Rp <?= number_format($dendaAmt,0,',','.') ?></div>
              <div class="denda-sub" style="color:#a08148;">Awaiting admin confirmation · <?= $hariTelat ?> days × Rp 10.000</div>
            </div>
          </div>
          <?php endif; ?>
        <?php endif; ?>
      </div>

      <!-- Dates -->
      <div class="loan-dates">
        <div class="loan-date-row">Borrowed: <strong><?= !empty($l['tgl_pinjam']) ? date('d M Y', strtotime($l['tgl_pinjam'])) : '-' ?></strong></div>
        <?php if (!empty($l['tgl_kembali'])): ?>
        <div class="loan-date-row <?= $isOverdue ? 'text-danger' : '' ?>">
          Tenggat: <strong><?= date('d M Y', strtotime($l['tgl_kembali'])) ?></strong>
        </div>
        <?php endif; ?>
        <?php if ($l['status']==='dikembalikan' && !empty($l['tgl_kembali'])): ?>
        <div class="loan-date-row" style="color:#646b51">Returned: <strong><?= date('d M Y', strtotime($l['tgl_kembali'])) ?></strong></div>
        <?php endif; ?>
      </div>

      <!-- Badge status -->
      <div>
        <?php if ($isOverdue): ?>
          <div class="lbadge lbadge-ov"><span class="ldot"></span>Overdue</div>
        <?php elseif ($l['status']==='dipinjam'): ?>
          <div class="lbadge lbadge-d"><span class="ldot"></span>Borrowed</div>
        <?php else: ?>
          <div class="lbadge lbadge-k"><span class="ldot"></span>Returned</div>
        <?php endif; ?>
      </div>

      <!-- Aksi: kembalikan via GoSend / Grab (user pesan sendiri) / ulas buku -->
      <div class="loan-actions">
        <?php if ($l['status']==='dipinjam'): ?>
          <?php if (!empty($l['gs_id'])): ?>
            <a href="gosend_detail.php?id=<?= (int)$l['gs_id'] ?>" class="gs-btn gs-btn-track"><?= ($l['gs_status'] ?? '') === 'dalam_pengiriman' ? 'Track return' : 'Continue return' ?></a>
          <?php else: ?>
            <a href="kembali_gosend.php?pinjam_id=<?= (int)$l['id'] ?>" class="gs-btn">Return via GoSend / Grab</a>
          <?php endif; ?>
        <?php else: ?>
          <a href="rak_buku.php?open=<?= (int)$l['buku_id'] ?>" class="gs-btn gs-btn-rate">Write a review</a>
        <?php endif; ?>
      </div>

    </div>
  </div>
  <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<script>
// ── ANIMASI BUKU TERBANG ──
function bookPopAnim(el) {
  const rect = el.getBoundingClientRect();
  const cx = rect.left + rect.width/2;
  const cy = rect.top + rect.height/2;

  // Spawn floating book
  const emojis = ['','','','','',''];
  for (let i = 0; i < 5; i++) {
    setTimeout(() => {
      const fb = document.createElement('div');
      fb.className = 'float-book';
      fb.textContent = emojis[Math.floor(Math.random() * emojis.length)];
      fb.style.left = (cx + (Math.random()-0.5)*60 + window.scrollX) + 'px';
      fb.style.top  = (cy + window.scrollY) + 'px';
      fb.style.fontSize = (1.2 + Math.random()) + 'rem';
      fb.style.animationDuration = (1 + Math.random()*0.8) + 's';
      document.body.appendChild(fb);
      setTimeout(() => fb.remove(), 1800);
    }, i * 80);
  }

  // Spawn sparkles
  const colors = ['#9f8047','#646b51','#997a88','#c76276','#997a88','#9c7d46'];
  for (let i = 0; i < 12; i++) {
    const sp = document.createElement('div');
    sp.className = 'sparkle';
    const angle = (i / 12) * 360;
    const dist  = 40 + Math.random() * 40;
    const rad   = angle * Math.PI / 180;
    sp.style.left  = (cx + window.scrollX - 4) + 'px';
    sp.style.top   = (cy + window.scrollY - 4) + 'px';
    sp.style.background = colors[i % colors.length];
    sp.style.setProperty('--sx', Math.cos(rad)*dist + 'px');
    sp.style.setProperty('--sy', Math.sin(rad)*dist + 'px');
    sp.style.animationDelay = (Math.random()*0.2) + 's';
    document.body.appendChild(sp);
    setTimeout(() => sp.remove(), 1000);
  }

  // Bounce efek pada cover
  el.style.transition = 'transform .15s';
  el.style.transform = 'scale(1.3) rotate(-8deg)';
  setTimeout(() => {
    el.style.transform = 'scale(1.1) rotate(5deg)';
    setTimeout(() => { el.style.transform = ''; }, 150);
  }, 150);
}

// ── ENTRANCE ANIMATION untuk loan items ──
const items = document.querySelectorAll('.loan-item');
items.forEach((item, i) => {
  item.style.opacity = '0';
  item.style.transform = 'translateY(20px)';
  setTimeout(() => {
    item.style.transition = 'opacity .4s ease, transform .4s ease';
    item.style.opacity = '1';
    item.style.transform = 'translateY(0)';
  }, 80 + i * 60);
});
</script>

<?php require_once '../includes/footer.php'; ?>
