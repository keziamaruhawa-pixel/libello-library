<?php
require_once '../includes/auth_admin.php';
require_once '../db.php';
require_once '../includes/functions.php';

$page_title    = 'Book Management';
$judul_halaman = 'Book Management';
$menu          = 'books';

$has_sinopsis = false;
try { $has_sinopsis = buku_ensure_schema($pdo); } catch (Throwable $e) {}

// --- Handle POST actions ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Tambah / ubah sinopsis langsung dari daftar buku
    if ($action === 'save_synopsis') {
        $id  = (int)($_POST['book_id'] ?? 0);
        $syn = safe_substr(trim($_POST['synopsis'] ?? ''), 3000);
        $back = trim($_POST['back'] ?? '');
        $back = ($back !== '' && strpos($back, '//') === false && $back[0] === '?') ? $back : '';
        if (!$has_sinopsis) {
            header('Location: index.php' . $back . ($back ? '&' : '?') . 'err=' . urlencode('The synopsis column does not exist & the server has no ALTER permission. Run libello_full.sql / migration_v24.sql.'));
            exit;
        }
        try {
            $pdo->prepare("UPDATE buku SET sinopsis = ? WHERE id = ?")->execute([$syn !== '' ? $syn : null, $id]);
            header('Location: index.php' . $back . ($back ? '&' : '?') . 'msg=' . urlencode($syn !== '' ? 'Synopsis saved successfully' : 'Synopsis cleared'));
        } catch (Throwable $e) {
            header('Location: index.php' . $back . ($back ? '&' : '?') . 'err=' . urlencode('Failed to save synopsis: ' . db_error_text($e)));
        }
        exit;
    }

    if ($action === 'delete_book') {
        $id = (int)$_POST['book_id'];
        $pdo->prepare("DELETE FROM buku WHERE id = ?")->execute([$id]);
        header('Location: index.php?msg=Book+deleted+successfully');
        exit;
    }

    if ($action === 'add_category') {
        $name = trim($_POST['category_name'] ?? '');
        if ($name) {
            $pdo->prepare("INSERT INTO kategori (nama) VALUES (?)")->execute([$name]);
        }
        header('Location: index.php?msg=Category+added+successfully');
        exit;
    }

    if ($action === 'delete_category') {
        $id = (int)$_POST['category_id'];
        $pdo->prepare("DELETE FROM kategori WHERE id = ?")->execute([$id]);
        header('Location: index.php?msg=Category+deleted');
        exit;
    }

    header('Location: index.php');
    exit;
}

// --- Fetch data ---
$search     = trim($_GET['search'] ?? '');
$filter_cat = (int)($_GET['cat'] ?? 0);
$page       = max(1, (int)($_GET['page'] ?? 1));
$per_page   = 12;

$where  = "WHERE 1=1";
$params = [];

if ($search) {
    $where   .= " AND (b.judul LIKE ? OR b.pengarang LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
if ($filter_cat) {
    $where   .= " AND b.kategori_id = ?";
    $params[] = $filter_cat;
}

$total_stmt = $pdo->prepare("SELECT COUNT(*) FROM buku b $where");
$total_stmt->execute($params);
$total_books = (int)$total_stmt->fetchColumn();
$total_pages = max(1, ceil($total_books / $per_page));
$offset      = ($page - 1) * $per_page;

$books_stmt = $pdo->prepare("
    SELECT b.id, b.judul AS title, b.pengarang AS author,
           b.tahun AS year, b.stok AS stock, b.cover_image,
           " . ($has_sinopsis ? "b.sinopsis" : "NULL") . " AS synopsis,
           k.nama AS category_name
    FROM buku b
    LEFT JOIN kategori k ON b.kategori_id = k.id
    $where
    ORDER BY b.id DESC
    LIMIT $per_page OFFSET $offset
");
$books_stmt->execute($params);
$books = $books_stmt->fetchAll();

$categories = $pdo->query("SELECT id, nama AS name FROM kategori ORDER BY nama")->fetchAll();

$pastel = ['#d2bfc8','#f6e1e5','#d9c7cf','#dbe0ce','#eae0b9',
           '#dfd0d7','#dfd0d7','#dfd0d7','#ebe1bc','#dbe0ce',
           '#dfd0d7','#f4d9df','#e4dcc2'];

require_once '../includes/header_admin.php';
?>
<style>
:root{--br-dark:#3e1627;--br-main:#61263f;--br-mid:#775a3b;--br-light:#beac81;--br-cream:#efe6c4;--br-hover:#6f374e}
.page-actions{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:20px;align-items:center}
.btn-br{background:linear-gradient(135deg,var(--br-main),var(--br-mid));color:#ffffff;border:none;border-radius:8px;padding:8px 18px;font-weight:700;cursor:pointer;text-decoration:none;font-size:.88rem;transition:.2s;display:inline-block}
.btn-br:hover{background:linear-gradient(135deg,var(--br-hover),var(--br-main));color:#ffffff;transform:translateY(-1px)}
.search-bar{display:flex;gap:8px;flex:1;min-width:220px}
.search-bar input,.search-bar select{border:1.5px solid var(--br-light);border-radius:8px;padding:7px 12px;font-size:.88rem;outline:none;transition:border-color .2s}
.search-bar input:focus,.search-bar select:focus{border-color:var(--br-main)}
.search-bar button{background:var(--br-main);color:#ffffff;border:none;border-radius:8px;padding:7px 16px;cursor:pointer;font-weight:700}
.book-stats{display:flex;gap:16px;flex-wrap:wrap;margin-bottom:20px}
.bstat{background:#ffffff;border-radius:12px;padding:12px 20px;box-shadow:0 2px 10px rgba(0,0,0,.07);font-size:.85rem;color:#785b6a}
.bstat strong{color:var(--br-main);font-size:1.1rem}
.books-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:16px;margin-bottom:24px}
.book-card{background:#ffffff;border-radius:14px;overflow:hidden;box-shadow:0 2px 12px rgba(0,0,0,.08);transition:.2s;display:flex;flex-direction:column}
.book-card:hover{transform:translateY(-3px);box-shadow:0 8px 24px rgba(0,0,0,.12)}
.book-cover{height:160px;display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden}
.book-cover img{width:100%;height:100%;object-fit:cover}
.book-cover-ph{width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:.65rem;font-weight:700;color:rgba(255,255,255,.9);padding:10px;text-align:center;line-height:1.4}
.book-cover::after{content:'';position:absolute;top:0;left:0;bottom:0;width:6px;background:rgba(0,0,0,.15);z-index:1}
.book-info{padding:12px 14px;flex:1;display:flex;flex-direction:column;gap:3px}
.book-title{font-weight:700;font-size:.88rem;color:#493440;line-height:1.35;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
.book-author{font-size:.77rem;color:#997b89}
.book-meta{display:flex;gap:6px;flex-wrap:wrap;margin-top:4px}
.badge-cat{background:var(--br-cream);color:var(--br-dark);font-size:.67rem;padding:2px 8px;border-radius:10px;font-weight:600}
.badge-stock{font-size:.67rem;padding:2px 8px;border-radius:10px;font-weight:700}
.badge-stock.in{background:#e1e5d6;color:#353c2b}
.badge-stock.out{background:#f6e1e5;color:#751d32}
.book-actions{display:flex;gap:6px;padding:0 14px 12px}
.btn-edit{flex:1;background:var(--br-cream);color:var(--br-dark);border:1.5px solid var(--br-light);border-radius:7px;padding:6px;font-size:.78rem;font-weight:700;cursor:pointer;text-align:center;text-decoration:none;transition:.15s;display:flex;align-items:center;justify-content:center}
.btn-edit:hover{background:var(--br-light);color:#ffffff}
.btn-del{background:#fbf0f2;color:#ad3651;border:1.5px solid #f3d6dc;border-radius:7px;padding:6px 10px;font-size:.78rem;font-weight:700;cursor:pointer;transition:.15s}
.btn-del:hover{background:#ad3651;color:#ffffff}
.empty-state{text-align:center;padding:48px 24px;color:#b69ba7}
.empty-state .empty-icon{font-size:3rem;margin-bottom:12px}
.pagination-wrap{display:flex;justify-content:center;gap:6px;flex-wrap:wrap;margin-top:8px}
.pg-btn{min-width:36px;height:36px;border-radius:8px;border:1.5px solid var(--br-light);background:#ffffff;color:var(--br-main);font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;font-size:.85rem;text-decoration:none;transition:.15s}
.pg-btn:hover,.pg-btn.active{background:var(--br-main);color:#ffffff;border-color:var(--br-main)}
.pg-btn.disabled{opacity:.4;pointer-events:none}
.cat-panel{background:#ffffff;border-radius:14px;padding:18px;box-shadow:0 2px 12px rgba(0,0,0,.07);margin-bottom:20px}
.cat-panel h6{font-weight:700;color:var(--br-dark);margin-bottom:12px;font-size:.9rem}
.cat-chips{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px}
.cat-chip{display:flex;align-items:center;gap:5px;background:var(--br-cream);color:var(--br-dark);border-radius:20px;padding:4px 12px;font-size:.8rem;font-weight:600}
.cat-del-btn{background:none;border:none;padding:0;cursor:pointer;color:#ad3651;font-weight:700;font-size:.8rem;line-height:1}
.cat-del-btn:hover{color:#c76276}
.cat-add-row{display:flex;gap:8px}
.cat-add-row input{flex:1;border:1.5px solid var(--br-light);border-radius:8px;padding:7px 12px;font-size:.85rem;outline:none}
.cat-add-row input:focus{border-color:var(--br-main)}
.cat-add-row button{background:var(--br-main);color:#ffffff;border:none;border-radius:8px;padding:7px 16px;font-weight:700;cursor:pointer;transition:.2s}
.cat-add-row button:hover{background:var(--br-hover)}
.btn-syn{background:#ffffff;color:var(--br-main);border:1.5px solid var(--br-light);border-radius:7px;padding:6px 8px;font-size:.78rem;font-weight:700;cursor:pointer;transition:.15s}
.btn-syn:hover{background:var(--br-main);color:#ffffff}
.btn-syn.has{background:#ebeee2;border-color:#c0c7af;color:#414834}
.syn-modal{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;align-items:center;justify-content:center}
.syn-modal.show{display:flex}
.syn-box{background:#ffffff;border-radius:16px;padding:24px 28px;max-width:520px;width:92%;box-shadow:0 16px 48px rgba(0,0,0,.2)}
.syn-box h5{color:var(--br-dark);margin-bottom:4px}
.syn-box textarea{width:100%;border:1.5px solid var(--br-light);border-radius:10px;padding:10px 12px;font-size:.9rem;outline:none;resize:vertical}
.syn-box textarea:focus{border-color:var(--br-main)}
.syn-count{font-size:.75rem;color:#a78895;text-align:right}
.msg-banner{background:#e1e5d6;color:#353c2b;border-radius:10px;padding:10px 18px;margin-bottom:16px;font-size:.88rem}
.del-modal{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;align-items:center;justify-content:center}
.del-modal.show{display:flex}
.del-modal-box{background:#ffffff;border-radius:16px;padding:28px 32px;max-width:380px;width:90%;text-align:center;box-shadow:0 16px 48px rgba(0,0,0,.2)}
.del-modal-box h5{color:#493440;margin-bottom:8px}
.del-modal-box p{color:#997b89;font-size:.88rem;margin-bottom:20px}
.del-modal-actions{display:flex;gap:10px;justify-content:center}
.del-modal-actions .btn-cancel-del{background:#f2eddc;color:#634957;border:none;border-radius:8px;padding:9px 22px;font-weight:700;cursor:pointer}
.del-modal-actions .btn-confirm-del{background:#ad3651;color:#ffffff;border:none;border-radius:8px;padding:9px 22px;font-weight:700;cursor:pointer}
</style>

<?php if (!empty($_GET['msg'])): ?>
<div class="msg-banner"><?= htmlspecialchars($_GET['msg']) ?></div>
<?php endif; ?>
<?php if (!empty($_GET['err'])): ?>
<div class="msg-banner" style="background:#f6e1e5;color:#84223a"><?= htmlspecialchars($_GET['err']) ?></div>
<?php endif; ?>

<!-- Category Panel -->
<div class="cat-panel">
  <h6>Book Categories</h6>
  <div class="cat-chips">
    <?php foreach ($categories as $c): ?>
    <span class="cat-chip">
      <?= htmlspecialchars($c['name']) ?>
      <form method="POST" style="display:inline" onsubmit="return confirm('Delete category: <?= htmlspecialchars(addslashes($c['name'])) ?>?')">
        <input type="hidden" name="action" value="delete_category">
        <input type="hidden" name="category_id" value="<?= $c['id'] ?>">
        <button type="submit" class="cat-del-btn">✕</button>
      </form>
    </span>
    <?php endforeach; ?>
    <?php if (empty($categories)): ?><span style="color:#b69ba7;font-size:.8rem">No categories yet</span><?php endif; ?>
  </div>
  <form method="POST" class="cat-add-row">
    <input type="hidden" name="action" value="add_category">
    <input type="text" name="category_name" placeholder="New category name…" required>
    <button type="submit">+ Add Category</button>
  </form>
</div>

<!-- Page Actions -->
<div class="page-actions">
  <form method="GET" class="search-bar">
    <input type="text" name="search" placeholder="Search title or author…" value="<?= htmlspecialchars($search) ?>">
    <select name="cat">
      <option value="">All Categories</option>
      <?php foreach ($categories as $c): ?>
      <option value="<?= $c['id'] ?>" <?= $filter_cat===(int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit">Search</button>
  </form>
  <a href="add.php" class="btn-br">+ Add Book</a>
</div>

<!-- Stats -->
<div class="book-stats">
  <div class="bstat">Total Books: <strong><?= $total_books ?></strong></div>
  <div class="bstat">Page <strong><?= $page ?></strong> of <?= $total_pages ?></div>
  <div class="bstat">Categories: <strong><?= count($categories) ?></strong></div>
</div>

<!-- Books Grid -->
<?php if (empty($books)): ?>
<div class="empty-state">
 
  <p>No books found<?= $search ? ' for "'.htmlspecialchars($search).'"' : '' ?>.</p>
  <a href="add.php" class="btn-br" style="margin-top:10px">+ Add First Book</a>
</div>
<?php else: ?>
<div class="books-grid">
  <?php foreach ($books as $b):
    $color = $pastel[$b['id'] % count($pastel)];
    $cover = !empty($b['cover_image']) ? '../uploads/covers/' . $b['cover_image'] : '';
  ?>
  <div class="book-card">
    <div class="book-cover" style="background:<?= $color ?>">
      <?php if ($cover): ?>
        <img src="<?= htmlspecialchars($cover) ?>" alt="">
      <?php else: ?>
        <div class="book-cover-ph"><?= htmlspecialchars($b['title']) ?></div>
      <?php endif; ?>
    </div>
    <div class="book-info">
      <div class="book-title"><?= htmlspecialchars($b['title']) ?></div>
      <div class="book-author"><?= htmlspecialchars($b['author']) ?></div>
      <div class="book-meta">
        <?php if ($b['category_name']): ?>
          <span class="badge-cat"><?= htmlspecialchars($b['category_name']) ?></span>
        <?php endif; ?>
        <span class="badge-stock <?= $b['stock'] > 0 ? 'in' : 'out' ?>">
          <?= $b['stock'] > 0 ? "Stock: {$b['stock']}" : 'Out of Stock' ?>
        </span>
      </div>
    </div>
    <div class="book-actions">
      <a href="edit.php?id=<?= $b['id'] ?>" class="btn-edit">Edit</a>
      <button type="button" class="btn-syn <?= !empty($b['synopsis']) ? 'has' : '' ?>"
              title="<?= !empty($b['synopsis']) ? 'Edit synopsis' : 'Add synopsis' ?>"
              data-id="<?= $b['id'] ?>"
              data-title="<?= htmlspecialchars($b['title'], ENT_QUOTES) ?>"
              data-syn="<?= htmlspecialchars((string)($b['synopsis'] ?? ''), ENT_QUOTES) ?>"
              onclick="openSyn(this)"></button>
      <button class="btn-del" onclick="confirmDelete(<?= $b['id'] ?>, '<?= htmlspecialchars(addslashes($b['title'])) ?>')"></button>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<?php if ($total_pages > 1):
  $qs = http_build_query(['search' => $search, 'cat' => $filter_cat]);
?>
<div class="pagination-wrap">
  <a href="?<?= $qs ?>&page=<?= max(1,$page-1) ?>" class="pg-btn <?= $page<=1?'disabled':'' ?>">‹</a>
  <?php for($i=max(1,$page-2);$i<=min($total_pages,$page+2);$i++): ?>
    <a href="?<?= $qs ?>&page=<?= $i ?>" class="pg-btn <?= $i===$page?'active':'' ?>"><?= $i ?></a>
  <?php endfor; ?>
  <a href="?<?= $qs ?>&page=<?= min($total_pages,$page+1) ?>" class="pg-btn <?= $page>=$total_pages?'disabled':'' ?>">›</a>
</div>
<?php endif; ?>
<?php endif; ?>

<!-- Synopsis Modal -->
<div class="syn-modal" id="synModal">
  <div class="syn-box">
    <h5>Book Synopsis</h5>
    <p style="color:#997b89;font-size:.85rem;margin-bottom:12px"><strong id="synBookTitle"></strong> — shown when the book is opened on the member bookshelf.</p>
    <form method="POST">
      <input type="hidden" name="action" value="save_synopsis">
      <input type="hidden" name="book_id" id="synBookId">
      <input type="hidden" name="back" value="<?= htmlspecialchars('?' . http_build_query(['search' => $search, 'cat' => $filter_cat, 'page' => $page])) ?>">
      <textarea name="synopsis" id="synText" rows="8" maxlength="3000" placeholder="Write the story summary / book description here…"></textarea>
      <div class="syn-count"><span id="synCount">0</span>/3000</div>
      <div class="del-modal-actions" style="margin-top:12px">
        <button type="button" class="btn-cancel-del" onclick="closeSyn()">Cancel</button>
        <button type="submit" class="btn-br" style="border-radius:8px;padding:9px 22px">Save Synopsis</button>
      </div>
    </form>
  </div>
</div>

<!-- Delete Modal -->
<div class="del-modal" id="delModal">
  <div class="del-modal-box">
    <h5>Delete Book</h5>
    <p>Are you sure you want to delete <strong id="delBookTitle"></strong>?<br>This action cannot be undone.</p>
    <form method="POST" id="delForm">
      <input type="hidden" name="action" value="delete_book">
      <input type="hidden" name="book_id" id="delBookId">
      <div class="del-modal-actions">
        <button type="button" class="btn-cancel-del" onclick="closeDelModal()">Cancel</button>
        <button type="submit" class="btn-confirm-del">Delete</button>
      </div>
    </form>
  </div>
</div>

<script>
function confirmDelete(id, title) {
  document.getElementById('delBookId').value = id;
  document.getElementById('delBookTitle').textContent = title;
  document.getElementById('delModal').classList.add('show');
}
function closeDelModal() {
  document.getElementById('delModal').classList.remove('show');
}
function openSyn(btn) {
  document.getElementById('synBookId').value = btn.dataset.id;
  document.getElementById('synBookTitle').textContent = btn.dataset.title;
  var t = document.getElementById('synText');
  t.value = btn.dataset.syn || '';
  document.getElementById('synCount').textContent = t.value.length;
  document.getElementById('synModal').classList.add('show');
  t.focus();
}
function closeSyn() { document.getElementById('synModal').classList.remove('show'); }
document.getElementById('synText').addEventListener('input', function() {
  document.getElementById('synCount').textContent = this.value.length;
});
document.getElementById('synModal').addEventListener('click', function(e) { if (e.target === this) closeSyn(); });
document.addEventListener('keydown', function(e) { if (e.key === 'Escape') closeSyn(); });
document.getElementById('delModal').addEventListener('click', function(e) {
  if (e.target === this) closeDelModal();
});
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') closeDelModal();
});
</script>

<?php require_once '../includes/footer.php'; ?>
