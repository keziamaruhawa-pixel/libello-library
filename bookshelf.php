<?php
require_once 'includes/auth_admin.php';
require_once 'db.php';

$judul_halaman = 'Bookshelf';
$menu = 'bookshelf';

$pastelColors = ['#d2bfc8','#f6e1e5','#d9c7cf','#dbe0ce','#eae0b9','#dfd0d7','#ebe1bc','#f4d9df','#e4dcc2'];
$kategoriList = $pdo->query("SELECT * FROM kategori ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);

$shelves = [];
foreach ($kategoriList as $kat) {
    $stmt = $pdo->prepare("SELECT * FROM buku WHERE kategori_id = ? ORDER BY id DESC");
    $stmt->execute([$kat['id']]);
    $books = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $b) {
        $books[] = [
            'id'        => (int)$b['id'],
            'title'     => $b['judul'],
            'pengarang' => $b['pengarang'] ?? '—',
            'tahun'     => $b['tahun'] ?? '—',
            'stok'      => (int)$b['stok'],
            'color'     => $pastelColors[$b['id'] % count($pastelColors)],
            'cover_url' => !empty($b['cover_image']) ? 'uploads/covers/' . $b['cover_image'] : '',
        ];
    }
    $shelves[] = [
        'id'    => (int)$kat['id'],
        'genre' => $kat['nama'],
        'books' => $books
    ];
}

require_once 'includes/header_admin.php';
?>

<style>
:root{--wd:#3e1627;--wm:#61263f;--ws:#876844;--sbg:#efe6c4;--td:#311120;--tm:#61263f;}
.shelf-search-box{background:#ffffff;border:1.5px solid #e6dcc2;border-radius:14px;padding:14px 16px;margin-bottom:18px;box-shadow:0 4px 14px rgba(62,22,39,.05);}
.shelf-search-row{display:flex;gap:10px;align-items:center;flex-wrap:wrap;}
.shelf-search-input{flex:1;min-width:220px;padding:10px 14px;border:1.5px solid #dfd3b8;border-radius:10px;font-size:.9rem;background:#fcfaf4;}
.shelf-search-input:focus{outline:none;border-color:var(--wm);background:#ffffff;}
.shelf-search-clear{padding:9px 14px;border:none;border-radius:10px;background:#f3ece0;color:var(--tm);font-weight:700;font-size:.82rem;cursor:pointer;display:none;}
.shelf-search-clear.show{display:inline-block;}
.search-results-panel{margin-top:12px;display:none;flex-direction:column;gap:8px;max-height:260px;overflow-y:auto;}
.search-results-panel.show{display:flex;}
.sr-item{display:flex;justify-content:space-between;align-items:center;gap:12px;background:#faf6eb;border:1px solid #e7dec5;border-radius:10px;padding:10px 14px;flex-wrap:wrap;}
.sr-title{font-weight:700;color:var(--wd);font-size:.9rem;}
.sr-loc{display:inline-flex;align-items:center;gap:6px;margin-top:4px;background:#efe6c4;color:#5b3d22;border:1px solid #d5c18d;padding:3px 10px;border-radius:20px;font-size:.75rem;font-weight:700;}
.sr-go{padding:7px 13px;border:none;border-radius:8px;background:var(--wm);color:#ffffff;font-size:.78rem;font-weight:700;cursor:pointer;}
.bookcase{background:var(--wd);border-radius:12px;padding:20px 18px 24px;box-shadow:0 8px 28px rgba(62,22,39,.25);}
.shelf-row{margin-bottom:18px;}
.shelf-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;padding:0 4px;}
.genre-label{background:rgba(255,255,255,.18);color:#f0e7eb;font-size:.82rem;font-weight:700;padding:3px 14px;border-radius:20px;border:1px solid rgba(255,255,255,.25);}
.plank{background:var(--sbg);border-radius:6px 6px 0 0;padding:10px 12px 0;min-height:118px;display:flex;align-items:flex-end;gap:4px;overflow-x:auto;}
.rail{height:16px;background:linear-gradient(180deg,var(--wm) 0%,var(--wd) 100%);border-radius:0 0 6px 6px;}
.book{width:40px;min-width:34px;height:108px;border-radius:3px 3px 0 0;display:flex;align-items:center;justify-content:center;cursor:pointer;position:relative;flex-shrink:0;box-shadow:2px 0 6px rgba(0,0,0,.18);transition:transform .18s ease,box-shadow .18s ease;overflow:hidden;}
.book:hover{transform:translateY(-8px);z-index:5;}
.book.habis{opacity:.38;filter:grayscale(.85);}
.book.search-highlight{outline:3px solid #f7d060;box-shadow:0 0 0 4px rgba(247,208,96,.55),0 -10px 22px rgba(0,0,0,.35)!important;transform:translateY(-14px) scale(1.06)!important;z-index:20!important;}
.book-cover-img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;}
.book-title{writing-mode:vertical-lr;font-size:.68rem;font-weight:700;color:rgba(80,18,33,.85);padding:6px 3px;text-align:center;max-height:100%;overflow:hidden;position:relative;z-index:1;}
.book-cover-img+.book-title{color:#ffffff;text-shadow:0 1px 3px rgba(0,0,0,.75);}
.empty-msg{color:rgba(134,35,59,.45);font-size:.82rem;font-style:italic;padding:20px 10px;}
</style>

<div class="shelf-search-box">
  <div class="shelf-search-row">
    <input type="text" id="adminShelfSearch" class="shelf-search-input"
           placeholder="Search book title, author, or shelf category..."
           oninput="searchAdminShelf()">
    <button type="button" id="adminSearchClear" class="shelf-search-clear" onclick="clearAdminSearch()">Reset</button>
    <a href="buku/index.php" class="btn btn-sm btn-primary">Manage Books</a>
  </div>
  <div class="search-results-panel" id="adminSearchResults"></div>
</div>

<div class="bookcase">
  <?php foreach ($shelves as $shelfIdx => $shelf): ?>
  <div class="shelf-row">
    <div class="shelf-header">
      <span class="genre-label">Rak <?= $shelfIdx + 1 ?> · <?= htmlspecialchars($shelf['genre']) ?> (<?= count($shelf['books']) ?> books)</span>
    </div>
    <div class="plank">
      <?php if (empty($shelf['books'])): ?>
        <div class="empty-msg">No books on this shelf yet.</div>
      <?php endif; ?>
      <?php foreach ($shelf['books'] as $bookIdx => $book): ?>
        <div class="book <?= $book['stok'] <= 0 ? 'habis' : '' ?>"
             style="background-color:<?= htmlspecialchars($book['color']) ?>;"
             title="<?= htmlspecialchars($book['title']) ?> (Stock: <?= $book['stok'] ?>)"
             data-id="<?= $book['id'] ?>"
             data-title="<?= htmlspecialchars($book['title'], ENT_QUOTES) ?>"
             data-pengarang="<?= htmlspecialchars($book['pengarang'], ENT_QUOTES) ?>"
             data-genre="<?= htmlspecialchars($shelf['genre'], ENT_QUOTES) ?>"
             data-stok="<?= $book['stok'] ?>"
             data-shelf-no="<?= $shelfIdx + 1 ?>"
             data-shelf-pos="<?= $bookIdx + 1 ?>"
             onclick="window.location.href='buku/edit.php?id=<?= $book['id'] ?>'">
          <?php if ($book['cover_url']): ?>
            <img class="book-cover-img" src="<?= htmlspecialchars($book['cover_url']) ?>" alt="">
          <?php endif; ?>
          <span class="book-title"><?= htmlspecialchars($book['title']) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="rail"></div>
  </div>
  <?php endforeach; ?>
</div>

<script>
const escHtml = (str) => String(str ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

function searchAdminShelf() {
  const input = document.getElementById('adminShelfSearch');
  const clearBtn = document.getElementById('adminSearchClear');
  const panel = document.getElementById('adminSearchResults');
  const q = input.value.trim().toLowerCase();

  document.querySelectorAll('.book.search-highlight').forEach(b => b.classList.remove('search-highlight'));

  if (!q) {
    clearBtn.classList.remove('show');
    panel.classList.remove('show');
    panel.innerHTML = '';
    return;
  }

  clearBtn.classList.add('show');
  const matches = Array.from(document.querySelectorAll('.bookcase .book')).filter(el => {
    return (el.dataset.title || '').toLowerCase().includes(q) ||
           (el.dataset.pengarang || '').toLowerCase().includes(q) ||
           (el.dataset.genre || '').toLowerCase().includes(q);
  });

  if (matches.length === 0) {
    panel.innerHTML = '<div style="font-size:.84rem;color:#997b89;padding:6px 4px;">Book not found on any shelf.</div>';
    panel.classList.add('show');
    return;
  }

  panel.innerHTML = matches.map(el => `
    <div class="sr-item">
      <div>
        <div class="sr-title">${escHtml(el.dataset.title)} <small style="font-weight:400;color:#7a5b69;">— ${escHtml(el.dataset.pengarang)}</small></div>
        <div class="sr-loc">📍 Rak ${el.dataset.shelfNo} (${escHtml(el.dataset.genre)}) • Posisi ke-${el.dataset.shelfPos} dari kiri • Stock: ${el.dataset.stok}</div>
      </div>
      <button type="button" class="sr-go" onclick="highlightAdminBook('${el.dataset.id}')">Tunjukkan di Rak</button>
    </div>
  `).join('');
  panel.classList.add('show');
}

function highlightAdminBook(id) {
  document.querySelectorAll('.book.search-highlight').forEach(b => b.classList.remove('search-highlight'));
  const target = document.querySelector('.bookcase .book[data-id="' + String(id).replace(/[^0-9]/g, '') + '"]');
  if (!target) return;
  target.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' });
  target.classList.add('search-highlight');
  setTimeout(() => target.classList.remove('search-highlight'), 4500);
}

function clearAdminSearch() {
  document.getElementById('adminShelfSearch').value = '';
  searchAdminShelf();
}
</script>

<?php require_once 'includes/footer.php'; ?>