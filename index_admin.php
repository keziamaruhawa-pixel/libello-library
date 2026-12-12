<?php
require_once 'includes/auth_admin.php';
require_once 'db.php';

$judul_halaman = 'Admin Dashboard';
$menu = 'home';

// Statistik
$total_books = $pdo->query("SELECT COUNT(*) FROM buku")->fetchColumn();
$total_members = $pdo->query("SELECT COUNT(*) FROM anggota")->fetchColumn();
$total_loans = $pdo->query("SELECT COUNT(*) FROM pinjam WHERE status='dipinjam'")->fetchColumn();
$total_returned = $pdo->query("SELECT COUNT(*) FROM pinjam WHERE status='dikembalikan'")->fetchColumn();

// Buku dari database untuk rak (pakai cover dan warna)
$pastelColors = ['#d2bfc8','#f6e1e5','#d9c7cf','#dbe0ce','#eae0b9','#dfd0d7','#dfd0d7','#dfd0d7','#ebe1bc','#dbe0ce','#dfd0d7','#f4d9df','#e4dcc2'];
$booksForRak = $pdo->query("SELECT id, judul, pengarang, stok, cover_image FROM buku ORDER BY id DESC LIMIT 40")->fetchAll();

// Top 10 Best Seller dari database
$topBooks = $pdo->query("
    SELECT b.id, b.judul AS title, b.pengarang AS author, b.cover_image,
           COUNT(p.id) AS total_borrowed, b.stok
    FROM buku b
    LEFT JOIN pinjam p ON p.buku_id = b.id
    GROUP BY b.id
    ORDER BY total_borrowed DESC, b.id ASC
    LIMIT 10
")->fetchAll();

// Recent Loans
$recent_loans = $pdo->query("
    SELECT b.judul AS title, p.tgl_pinjam AS borrow_date, p.status, a.nama AS member_name
    FROM pinjam p
    JOIN buku b ON p.buku_id = b.id
    JOIN anggota a ON p.anggota_id = a.id
    ORDER BY p.tgl_pinjam DESC
    LIMIT 5
")->fetchAll();

// Visitor Logs
$visitor_logs = $pdo->query("
    SELECT username, role, login_time
    FROM login_history
    ORDER BY login_time DESC
    LIMIT 5
")->fetchAll();

require_once 'includes/header_admin.php';
?>

<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;600;700&family=Lato:wght@300;400;700&display=swap" rel="stylesheet">

<style>
  /* ══════════════════════════════════
   CSS VARIABLES — COKELAT ESTETIK
══════════════════════════════════ */
:root {
    --br-dark:   #3F1628;
    --br-main:   #5E233C;
    --br-mid:    #886945;
    --br-light:  #AB8C99;
    --br-pale:   #E4DCC4;
    --br-cream:  #F4EFE0;
    --br-bg:     #F1ECDD;
    --br-gold:   #CDBF98;
    --br-shadow: rgba(63,22,40,.13);
}

/* ── STAT CARDS ── */
.stat-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-bottom:28px}
@media(max-width:768px){.stat-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
.stat-card{background:#ffffff;border-radius:16px;padding:18px 20px;box-shadow:0 2px 14px rgba(0,0,0,.07);display:flex;align-items:center;gap:14px;transition:.2s}
.stat-card:hover{transform:translateY(-2px);box-shadow:0 6px 20px rgba(0,0,0,.1)}
.stat-icon{font-size:2rem;background:#f2eddc;border-radius:12px;padding:10px;line-height:1}
.stat-num{font-size:1.6rem;font-weight:800;line-height:1;color:#493440}
.stat-lbl{font-size:.73rem;color:#997b89;text-transform:uppercase;letter-spacing:.5px;margin-top:2px}

/* ── SECTION TITLE ── */
.sec-title{font-family:'Playfair Display',serif;font-size:1.1rem;font-weight:700;color:#493440;margin-bottom:14px;display:flex;align-items:center;gap:8px}
.sec-title a{font-size:.75rem;font-weight:600;color:#b498a4;margin-left:auto;text-decoration:none}
.sec-title a:hover{text-decoration:underline}

/* ══════════════════════════════════════
   RAK BUKU PERPUSTAKAAN
══════════════════════════════════════ */
.shelf-wrap{background:#e6dec6;border:3px solid #ccbd96;border-radius:12px;padding:14px;margin-bottom:28px}
.shelf-row-grid{display:grid;gap:12px;margin-bottom:12px}
.shelf-row-grid.two-col{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}
.shelf-surface{background:#d5c8a5;border-bottom:6px solid #a0835a;border-radius:4px 4px 0 0;display:flex;align-items:flex-end;padding:8px 10px 0;gap:3px;position:relative;min-height:110px;overflow-x:auto;scrollbar-width:thin}
.shelf-plank-bottom{height:14px;background:linear-gradient(180deg,#a0835a,#795c3d);border-radius:0 0 4px 4px;margin-bottom:4px;box-shadow:0 3px 8px rgba(0,0,0,.25)}

/*
- FIX BUKU KEBALIK:
- - .db-book TIDAK lagi pakai rotate(180deg) di level container
- - Container normal (berdiri tegak, flex-end = buku berdiri di rak)
- - Hanya .db-book-title yang pakai writing-mode + rotate agar teks
-   terbaca vertikal dari bawah ke atas
- - Cover image jadi tidak ikut terbalik
 */
.db-book{
  display:flex;
  align-items:center;
  justify-content:center;
  border-radius:2px 2px 0 0;
  cursor:pointer;
  position:relative;
  transition:transform .18s cubic-bezier(.34,1.56,.64,1), box-shadow .18s;
  font-size:7px;
  font-weight:700;
  color:rgba(255,255,255,.92);
  padding:5px 3px;
  letter-spacing:.3px;
  text-align:center;
  user-select:none;
  flex-shrink:0;
  line-height:1.2;
  overflow:hidden;
}
.db-book:hover{transform:translateY(-12px);box-shadow:0 -8px 18px rgba(0,0,0,.28);z-index:5}
.db-book.clicked{transform:translateY(12px)!important;box-shadow:0 12px 28px rgba(0,0,0,.35)!important;z-index:10}

/* Cover image normal (tidak kebalik) */
.db-book-cover{
  position:absolute;
  inset:0;
  width:100%;
  height:100%;
  object-fit:cover;
  border-radius:2px 2px 0 0;
  opacity:.85;
}

/* Teks judul: pakai rotate(-90deg) di tengah container
   supaya teks terbaca dari bawah ke atas,
   tanpa writing-mode yang ikut memutar cover image */
.db-book-title{
  position:absolute;
  inset:0;
  z-index:2;
  display:flex;
  align-items:center;
  justify-content:center;
  text-shadow:0 1px 3px rgba(0,0,0,.7);
  white-space:nowrap;
  overflow:hidden;
  text-overflow:ellipsis;
  transform:rotate(-90deg);
  max-width:100%;
  padding:0 3px;
}

/* Plant dekorasi */
.plant-deco{display:flex;align-items:flex-end;flex-shrink:0;padding-bottom:2px}
.cup-deco{width:24px;height:18px;border:2px solid #b29c71;border-radius:0 0 5px 5px;background:#efe9d7;flex-shrink:0;align-self:center;position:relative}
.cup-deco::before{content:'';position:absolute;right:-6px;top:2px;width:5px;height:9px;border:2px solid #b29c71;border-radius:0 6px 6px 0}

/* Modal buku */
.book-modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.5);display:flex;align-items:center;justify-content:center;z-index:999;opacity:0;pointer-events:none;transition:opacity .2s}
.book-modal-overlay.show{opacity:1;pointer-events:all}
.book-modal-box{background:#f7f3e7;border-radius:18px;padding:28px 30px;max-width:340px;width:90%;text-align:center;transform:scale(.82) translateY(22px);transition:transform .25s cubic-bezier(.34,1.56,.64,1);box-shadow:0 20px 60px rgba(0,0,0,.3)}
.book-modal-overlay.show .book-modal-box{transform:scale(1) translateY(0)}
.book-modal-cover{width:80px;height:114px;border-radius:6px;margin:0 auto 14px;display:flex;align-items:center;justify-content:center;color:#ffffff;font-size:9px;font-weight:700;text-align:center;padding:8px;line-height:1.3;overflow:hidden;position:relative;box-shadow:4px 4px 16px rgba(0,0,0,.25)}
.book-modal-cover img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:6px}
.book-modal-title{font-family:'Playfair Display',serif;font-size:1.1rem;font-weight:700;color:#361323;margin-bottom:6px}
.book-modal-author{font-size:.82rem;color:#997b89;margin-bottom:10px}
.book-modal-desc{font-size:.82rem;color:#6f374e;line-height:1.55;margin-bottom:16px}
.book-modal-link{display:inline-block;background:#86233b;color:#ffffff;border:none;border-radius:8px;padding:8px 20px;font-size:.85rem;font-weight:700;text-decoration:none;transition:.2s;margin-right:6px}
.book-modal-link:hover{background:#a7324d;color:#ffffff}
.book-modal-close{background:#ece1e6;color:#634957;border:none;border-radius:8px;padding:8px 18px;font-size:.85rem;font-weight:700;cursor:pointer}

/* ══════════════════════════════════════
   TOP 10 BEST SELLER — RAK GRAMEDIA
══════════════════════════════════════ */
.gramedia-section{margin-bottom:28px}
.gramedia-shelf{background:linear-gradient(180deg,#efe9d7,#e8e0c9);border:2px solid #bfad83;border-radius:12px;padding:18px 16px 0;position:relative;overflow:hidden}
.gramedia-shelf::before{content:'';position:absolute;inset:0;border-radius:12px;background:repeating-linear-gradient(90deg,transparent,transparent 40px,rgba(159,130,88,.06) 40px,rgba(159,130,88,.06) 42px);pointer-events:none}
.gramedia-books-row{display:flex;align-items:flex-end;gap:10px;overflow-x:auto;padding-bottom:0;scrollbar-width:thin;scrollbar-color:#bfad83 transparent}
.gramedia-books-row::-webkit-scrollbar{height:5px}
.gramedia-books-row::-webkit-scrollbar-thumb{background:#bfad83;border-radius:10px}
.gramedia-plank{height:16px;background:linear-gradient(180deg,#a0835a,#795c3d);border-radius:0 0 8px 8px;box-shadow:0 4px 12px rgba(0,0,0,.2);margin-top:0}
.gramedia-book-item{display:flex;flex-direction:column;align-items:center;flex-shrink:0;width:90px;cursor:pointer;transition:transform .2s}
.gramedia-book-item:hover{transform:translateY(-8px)}
.gramedia-book-cover{width:72px;height:100px;border-radius:4px 6px 6px 4px;overflow:hidden;position:relative;box-shadow:3px 3px 12px rgba(0,0,0,.22),inset -2px 0 6px rgba(0,0,0,.1);flex-shrink:0;margin-bottom:4px}
.gramedia-book-cover img{width:100%;height:100%;object-fit:cover}
.gramedia-book-cover-ph{width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:.6rem;font-weight:700;color:rgba(255,255,255,.9);padding:6px;text-align:center;line-height:1.3}
.gramedia-book-cover::before{content:'';position:absolute;top:0;left:0;bottom:0;width:8px;background:rgba(0,0,0,.18);z-index:1}
.gramedia-book-cover::after{content:'';position:absolute;inset:0;background:linear-gradient(135deg,rgba(255,255,255,.15) 0%,transparent 50%);z-index:2}
.gramedia-rank{position:absolute;top:4px;right:4px;width:22px;height:22px;border-radius:50%;font-size:.65rem;font-weight:800;display:flex;align-items:center;justify-content:center;z-index:3;box-shadow:0 2px 6px rgba(0,0,0,.3)}
.rank-1{background:#9f8047;color:#ffffff}
.rank-2{background:#cdb8c2;color:#634957}
.rank-3{background:#a08148;color:#ffffff}
.rank-other{background:rgba(0,0,0,.45);color:#ffffff}
.gramedia-book-title{font-size:.65rem;font-weight:700;color:#361323;text-align:center;line-height:1.3;max-width:80px;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;margin-bottom:2px}
.gramedia-book-borrowed{font-size:.6rem;color:#997b89;text-align:center}
.gramedia-label{font-size:.68rem;color:#997b89;text-align:center;padding:8px 0 4px;font-style:italic}

/* ── RECENT LOANS TABLE ── */
.dl-card{background:#ffffff;border-radius:16px;box-shadow:0 2px 14px rgba(0,0,0,.07);overflow:hidden;margin-bottom:24px}
.dl-card-hdr{padding:14px 20px;border-bottom:1px solid #f2eddc;display:flex;align-items:center;justify-content:space-between}
.dl-table{width:100%;border-collapse:collapse}
.dl-table th{background:#f7f1f4;padding:10px 16px;font-size:.75rem;text-transform:uppercase;letter-spacing:.5px;color:#997b89;font-weight:700;border-bottom:1px solid #f2eddc}
.dl-table td{padding:11px 16px;font-size:.87rem;color:#503946;border-bottom:1px solid #f6f2e6;vertical-align:middle}
.dl-table tbody tr:last-child td{border-bottom:none}
.dl-table tbody tr:hover td{background:#f7f3e8}
</style>

<?php
$rakRows = [[], [], [], []];
$chunk = ceil(count($booksForRak) / 4);
$chunks = array_chunk($booksForRak, max(1, $chunk));
for ($i = 0; $i < 4; $i++) {
    $rakRows[$i] = $chunks[$i] ?? [];
}
?>

<!-- STAT CARDS -->
<div class="stat-grid">
  <div class="stat-card">
   
    <div><div class="stat-num"><?= $total_books ?></div><div class="stat-lbl">Total Book</div></div>
  </div>
  <div class="stat-card">
   
    <div><div class="stat-num"><?= $total_members ?></div><div class="stat-lbl">Member</div></div>
  </div>
  <div class="stat-card">
   
    <div><div class="stat-num" style="color:#a08148"><?= $total_loans ?></div><div class="stat-lbl">Borrowed</div></div>
  </div>
  <div class="stat-card">
   
    <div><div class="stat-num" style="color:#646b51"><?= $total_returned ?></div><div class="stat-lbl">Returned</div></div>
  </div>
</div>

<!-- ════ [DIPINDAH KE ATAS] TOP 10 BEST SELLER — GRAMEDIA STYLE ════ -->
<div class="sec-title gramedia-section" style="margin-bottom:10px">
  Top 10 Best Seller
  <a href="buku/index.php">View All →</a>
</div>
<div class="gramedia-section">
  <div class="gramedia-shelf">
    <div class="gramedia-books-row" id="gramediaRow">
      <?php if (empty($topBooks)): ?>
        <div style="padding:20px;color:#b69ba7;font-size:.85rem">No Loan Data Yet</div>
      <?php else: foreach ($topBooks as $i => $b):
        $cover = !empty($b['cover_image']) ? 'uploads/covers/'.$b['cover_image'] : '';
        $rankClass = $i === 0 ? 'rank-1' : ($i === 1 ? 'rank-2' : ($i === 2 ? 'rank-3' : 'rank-other'));
        $bgColor = $pastelColors[$b['id'] % count($pastelColors)];
      ?>
      <div class="gramedia-book-item" onclick="openGramediaModal(<?= (int)$b['id'] ?>, <?= htmlspecialchars(json_encode($b['title']), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode($b['author'] ?? ''), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode($cover), ENT_QUOTES, 'UTF-8') ?>, <?= (int)$b['total_borrowed'] ?>)">
        <div class="gramedia-book-cover">
          <div class="gramedia-rank <?= $rankClass ?>"><?= $i+1 ?></div>
          <?php if ($cover): ?>
            <img src="<?= htmlspecialchars($cover) ?>" alt="">
          <?php else: ?>
            <div class="gramedia-book-cover-ph" style="background:<?= $bgColor ?>"><?= htmlspecialchars($b['title']) ?></div>
          <?php endif; ?>
        </div>
        <div class="gramedia-book-title"><?= htmlspecialchars($b['title']) ?></div>
        <div class="gramedia-book-borrowed"><?= $b['total_borrowed'] ?>× borrowed</div>
      </div>
      <?php endforeach; endif; ?>
    </div>
    <div class="gramedia-plank"></div>
    <div class="gramedia-label">Scroll to see all books · Click for details</div>
  </div>
</div>

<!-- ════ RAK BUKU PERPUSTAKAAN ════ -->
<div class="sec-title">
  Library bookshelf
  <a href="rak_buku.php">Manage shelves →</a>
</div>

<div class="shelf-wrap" id="shelfWrap">
  <?php
  $colors = ['#d2bfc8','#f6e1e5','#d9c7cf','#dbe0ce','#eae0b9','#dfd0d7','#dfd0d7','#dfd0d7','#ebe1bc','#dbe0ce','#dfd0d7','#f4d9df','#e4dcc2'];
  $heights = [96, 88, 92, 84, 90, 86, 94, 82, 88, 92];

  $half = ceil(count($booksForRak)/2);
  $row1 = array_slice($booksForRak, 0, $half);
  $row2 = array_slice($booksForRak, $half);
  $mid1 = ceil(count($row1)/2);
  $mid2 = ceil(count($row2)/2);
  $r1a = array_slice($row1,0,$mid1); $r1b = array_slice($row1,$mid1);
  $r2a = array_slice($row2,0,$mid2); $r2b = array_slice($row2,$mid2);

  /**
- FIX BUKU KEBALIK:
- - Hapus writing-mode & rotate dari div utama .db-book
- - Pindahkan writing-mode:vertical-rl + rotate(180deg) ke dalam <span> judul saja
- - Sehingga cover image tetap normal, hanya teks yang vertikal
   */
  function renderDbBook($b, $colors, $heights) {
      $color = $colors[$b['id'] % count($colors)];
      $h = $heights[$b['id'] % count($heights)];
      $cover = !empty($b['cover_image']) ? 'uploads/covers/'.$b['cover_image'] : '';
      $title = htmlspecialchars($b['judul'], ENT_QUOTES);
      $author = htmlspecialchars($b['pengarang'] ?? '', ENT_QUOTES);
      $stok = (int)$b['stok'];
      $opacity = $stok > 0 ? '1' : '0.35';
      echo "<div class='db-book' style='background:{$color};width:28px;height:{$h}px;opacity:{$opacity}'
        data-id='{$b['id']}' data-title='{$title}' data-author='{$author}' data-color='{$color}'
        data-cover='" . ($cover ? htmlspecialchars($cover, ENT_QUOTES) : '') . "'
        data-stok='{$stok}' onclick='openBookModal(this)'>";
      if ($cover) echo "<img class='db-book-cover' src='" . htmlspecialchars($cover, ENT_QUOTES) . "' alt=''>";
      // Teks judul pakai span khusus dengan writing-mode vertikal
      echo "<span class='db-book-title'>{$title}</span>";
      echo "</div>";
  }
  ?>

  <!-- Baris 1: 2 kolom -->
  <div class="shelf-row-grid two-col">
    <div>
      <div class="shelf-surface">
        <?php foreach($r1a as $b) renderDbBook($b, $colors, $heights); ?>
        <?php if(empty($r1a)): ?><span style="color:#b69ba7;font-size:.75rem;align-self:center;padding:8px">There Are No Books Yet</span><?php endif; ?>
      </div>
      <div class="shelf-plank-bottom"></div>
    </div>
    <div>
      <div class="shelf-surface">
        <?php foreach($r1b as $b) renderDbBook($b, $colors, $heights); ?>
      </div>
      <div class="shelf-plank-bottom"></div>
    </div>
  </div>

  <!-- Baris 2: 2 kolom -->
  <div class="shelf-row-grid two-col">
    <div>
      <div class="shelf-surface">
        <?php foreach($r2a as $b) renderDbBook($b, $colors, $heights); ?>
      </div>
      <div class="shelf-plank-bottom"></div>
    </div>
    <div>
      <div class="shelf-surface">
        <?php foreach($r2b as $b) renderDbBook($b, $colors, $heights); ?>
      </div>
      <div class="shelf-plank-bottom"></div>
    </div>
  </div>
</div>

<!-- Recent Loans -->
<div class="sec-title">Newest Borrower <a href="pinjam/index.php">View All →</a></div>
<div class="dl-card mb-4">
  <table class="dl-table">
    <thead><tr><th>Books</th><th>Borrower</th><th>Date</th><th>Status</th></tr></thead>
    <tbody>
      <?php if (empty($recent_loans)): ?>
        <tr><td colspan="4" class="text-center py-3 text-muted">No Borrowing Yet</td></tr>
      <?php else: foreach ($recent_loans as $l): ?>
        <tr>
          <td><?= htmlspecialchars($l['title']) ?></td>
          <td><?= htmlspecialchars($l['member_name']) ?></td>
          <td><?= date('d M Y', strtotime($l['borrow_date'])) ?></td>
          <td>
            <?php if ($l['status']==='dipinjam'): ?>
              <span class="badge bg-warning text-dark">Borrowed</span>
            <?php else: ?>
              <span class="badge bg-success">Returned</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<!-- Visitor Logs -->
<div class="sec-title">Visitor Logs <a href="visitor_logs.php">View All →</a></div>
<div class="dl-card">
  <table class="dl-table">
    <thead><tr><th>Username</th><th>Role</th><th>Login Time</th></tr></thead>
    <tbody>
      <?php if (empty($visitor_logs)): ?>
        <tr><td colspan="3" class="text-center py-3 text-muted">There Are No Logs Yet</td></tr>
      <?php else: foreach ($visitor_logs as $log): ?>
        <tr>
          <td><?= htmlspecialchars($log['username']) ?></td>
          <td><?= htmlspecialchars($log['role']) ?></td>
          <td><?= date('d/m/Y H:i', strtotime($log['login_time'])) ?></td>
        </tr>
      <?php endforeach; endif; ?>
    </tbody>
  </table>
</div>

<!-- MODAL BUKU -->
<div class="book-modal-overlay" id="bookModal">
  <div class="book-modal-box">
    <div class="book-modal-cover" id="bmCover"></div>
    <div class="book-modal-title" id="bmTitle"></div>
    <div class="book-modal-author" id="bmAuthor"></div>
    <div class="book-modal-desc" id="bmDesc"></div>
    <a href="rak_buku.php" class="book-modal-link">Open The Self</a>
    <button class="book-modal-close" onclick="closeBookModal()">✕ Close</button>
  </div>
</div>

<script>
function openBookModal(el) {
  const title  = el.dataset.title;
  const author = el.dataset.author;
  const color  = el.dataset.color;
  const cover  = el.dataset.cover;
  const stok   = el.dataset.stok;

  document.getElementById('bmTitle').textContent  = title;
  document.getElementById('bmAuthor').textContent = author ? '' + author : '';
  document.getElementById('bmDesc').textContent   = stok > 0 ? 'In stock: ' + stok : 'Out of stock';

  const cov = document.getElementById('bmCover');
  cov.style.background = color;
  cov.textContent = '';
  if (cover) {
    cov.innerHTML = `<img src="${cover}" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:6px">`;
  } else {
    cov.textContent = title;
  }

  el.classList.toggle('clicked');
  document.getElementById('bookModal').classList.add('show');
}

function closeBookModal() {
  document.getElementById('bookModal').classList.remove('show');
  document.querySelectorAll('.db-book.clicked').forEach(b => b.classList.remove('clicked'));
}

function openGramediaModal(id, title, author, cover, borrowed) {
  document.getElementById('bmTitle').textContent  = title;
  document.getElementById('bmAuthor').textContent = author ? '' + author : '';
  document.getElementById('bmDesc').textContent   = 'Borrowed ' + borrowed + ' times';

  const cov = document.getElementById('bmCover');
  const colors = ['#d2bfc8','#f6e1e5','#d9c7cf','#dbe0ce','#eae0b9'];
  cov.style.background = colors[id % colors.length];
  cov.textContent = '';
  if (cover) {
    cov.innerHTML = `<img src="${cover}" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:6px">`;
  } else {
    cov.textContent = title;
  }
  document.getElementById('bookModal').classList.add('show');
}

document.getElementById('bookModal').addEventListener('click', e => {
  if (e.target === e.currentTarget) closeBookModal();
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeBookModal(); });

// Entrance animasi buku di rak
document.querySelectorAll('.db-book').forEach((b, i) => {
  b.style.opacity = '0';
  b.style.transform = 'translateY(-20px)';
  setTimeout(() => {
    b.style.transition = 'opacity .3s ease, transform .3s ease';
    b.style.opacity = b.dataset.stok > 0 ? '1' : '0.35';
    b.style.transform = 'translateY(0)';
  }, 40 + i * 30);
});
</script>

<?php require_once 'includes/footer.php'; ?>