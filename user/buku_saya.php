<?php
require_once '../includes/auth_user.php';
require_once '../db.php';
require_once '../includes/functions.php';

$page_title = 'My Books';
$menu = 'buku_saya';
$ROOT = '../';

// Ambil anggota & user id
$stmtA = $pdo->prepare("SELECT id FROM anggota WHERE username = ?");
$stmtA->execute([$_SESSION['username']]);
$anggota = $stmtA->fetch();
$anggota_id = $anggota ? $anggota['id'] : 0;

// Pastikan tabel sudah ada
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS sudah_dibaca (
        id INT AUTO_INCREMENT PRIMARY KEY,
        anggota_id INT NOT NULL,
        buku_id INT NOT NULL,
        tgl_selesai DATE DEFAULT NULL,
        rating TINYINT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_anggota_buku (anggota_id, buku_id)
    )");
    $pdo->exec("CREATE TABLE IF NOT EXISTS mau_dibaca (
        id INT AUTO_INCREMENT PRIMARY KEY,
        anggota_id INT NOT NULL,
        buku_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_anggota_buku (anggota_id, buku_id)
    )");
} catch(Exception $e){}

$pesan = '';
$pesanTipe = '';

// Handle POST: tandai sudah dibaca / hapus / tambah mau dibaca
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $anggota_id) {
    $aksi    = $_POST['aksi'] ?? '';
    $buku_id = (int)($_POST['buku_id'] ?? 0);

    if ($aksi === 'sudah_dibaca' && $buku_id) {
        $rating = !empty($_POST['rating']) ? (int)$_POST['rating'] : null;
        try {
            $pdo->prepare("INSERT INTO sudah_dibaca (anggota_id, buku_id, tgl_selesai, rating) VALUES (?,?,CURDATE(),?)
                           ON DUPLICATE KEY UPDATE tgl_selesai=CURDATE(), rating=VALUES(rating)")
                ->execute([$anggota_id, $buku_id, $rating]);
            // Delete dari mau_dibaca jika ada
            $pdo->prepare("DELETE FROM mau_dibaca WHERE anggota_id=? AND buku_id=?")->execute([$anggota_id, $buku_id]);
            // Sinkronkan rating ke tabel ulasan (reviews) supaya ikut tampil di detail buku
            if ($rating >= 1 && $rating <= 5) {
                try {
                    reviews_ensure_schema($pdo);
                    $uid = current_user_id($pdo);
                    if ($uid) {
                        $ex = $pdo->prepare("SELECT id FROM reviews WHERE buku_id=? AND user_id=? ORDER BY id DESC LIMIT 1");
                        $ex->execute([$buku_id, $uid]);
                        if ($rid = $ex->fetchColumn()) {
                            $pdo->prepare("UPDATE reviews SET rating=? WHERE id=?")->execute([$rating, $rid]);
                        } else {
                            $pdo->prepare("INSERT INTO reviews (user_id, buku_id, rating) VALUES (?,?,?)")->execute([$uid, $buku_id, $rating]);
                        }
                    }
                } catch (Throwable $e) {}
            }
            $pesan = 'Marked as read!';
            $pesanTipe = 'success';
        } catch(Exception $e){ $pesan = 'Failed: '.$e->getMessage(); $pesanTipe = 'error'; }

    } elseif ($aksi === 'mau_dibaca' && $buku_id) {
        try {
            $pdo->prepare("INSERT IGNORE INTO mau_dibaca (anggota_id, buku_id) VALUES (?,?)")->execute([$anggota_id, $buku_id]);
            $pesan = 'Added to your Want-to-Read list!';
            $pesanTipe = 'success';
        } catch(Exception $e){ $pesan = 'Failed: '.$e->getMessage(); $pesanTipe = 'error'; }

    } elseif ($aksi === 'hapus_sudah' && $buku_id) {
        $pdo->prepare("DELETE FROM sudah_dibaca WHERE anggota_id=? AND buku_id=?")->execute([$anggota_id, $buku_id]);
        $pesan = 'Removed from the Read list.';
        $pesanTipe = 'info';

    } elseif ($aksi === 'hapus_mau' && $buku_id) {
        $pdo->prepare("DELETE FROM mau_dibaca WHERE anggota_id=? AND buku_id=?")->execute([$anggota_id, $buku_id]);
        $pesan = 'Removed from the Want-to-Read list.';
        $pesanTipe = 'info';
    }
}

// Ambil data
$sudah_dibaca = [];
$mau_dibaca   = [];
if ($anggota_id) {
    $stmt = $pdo->prepare("
        SELECT sd.id, sd.buku_id, sd.tgl_selesai, sd.rating, b.judul, b.pengarang, b.tahun, b.cover_image
        FROM sudah_dibaca sd JOIN buku b ON sd.buku_id = b.id
        WHERE sd.anggota_id = ? ORDER BY sd.created_at DESC
    ");
    $stmt->execute([$anggota_id]);
    $sudah_dibaca = $stmt->fetchAll();

    $stmt2 = $pdo->prepare("
        SELECT md.id, md.buku_id, b.judul, b.pengarang, b.tahun, b.cover_image, b.stok
        FROM mau_dibaca md JOIN buku b ON md.buku_id = b.id
        WHERE md.anggota_id = ? ORDER BY md.created_at DESC
    ");
    $stmt2->execute([$anggota_id]);
    $mau_dibaca = $stmt2->fetchAll();
}

// Ambil semua buku untuk search/tambah
$all_books = $pdo->query("SELECT id, judul, pengarang, tahun FROM buku ORDER BY judul ASC")->fetchAll();
$sudah_ids = array_column($sudah_dibaca, 'buku_id');
$mau_ids   = array_column($mau_dibaca, 'buku_id');

require_once '../includes/header_user.php';
?>

<style>
.bs-tabs{display:flex;gap:8px;margin-bottom:24px;border-bottom:2px solid #efe6c4;padding-bottom:0;}
.bs-tab{padding:10px 22px;border:none;background:none;font-weight:700;font-size:.9rem;color:#997b89;cursor:pointer;border-bottom:3px solid transparent;margin-bottom:-2px;transition:.18s;border-radius:8px 8px 0 0;}
.bs-tab.active{color:#61263f;border-bottom-color:#61263f;background:#efe6c4;}
.bs-tab:hover:not(.active){color:#61263f;background:#efe6c4;}
.book-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:16px;margin-top:16px;}
.book-card{background:#ffffff;border-radius:14px;box-shadow:0 2px 12px rgba(0,0,0,.07);overflow:hidden;transition:.2s;position:relative;}
.book-card:hover{transform:translateY(-3px);box-shadow:0 6px 24px rgba(0,0,0,.12);}
.book-card-cover{width:100%;height:190px;object-fit:cover;display:block;background:#efe6c4;}
.book-card-cover-ph{width:100%;height:190px;display:flex;align-items:center;justify-content:center;font-size:3rem;background:linear-gradient(145deg,#efe6c4,#e6d9df);}
.book-card-body{padding:10px 12px 14px;}
.book-card-title{font-weight:700;font-size:.82rem;color:#493440;margin-bottom:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.book-card-author{font-size:.72rem;color:#997b89;margin-bottom:8px;}
.stars{color:#9f8047;font-size:.85rem;margin-bottom:6px;}
.book-card-date{font-size:.7rem;color:#c7b0ba;margin-bottom:8px;}
.btn-bs{width:100%;padding:6px;border:none;border-radius:8px;font-size:.75rem;font-weight:700;cursor:pointer;transition:.18s;}
.btn-hapus{background:#faedf0;color:#ad3651;}.btn-hapus:hover{background:#f2d3da;}
.btn-baca{background:#eceee3;color:#646b51;}.btn-baca:hover{background:#c4cab3;}
.btn-mau{background:#efe6c4;color:#61263f;}.btn-mau:hover{background:#ddd3b4;}
.empty-state{text-align:center;padding:50px 20px;color:#c7b0ba;}
.empty-state .ei{font-size:3rem;margin-bottom:10px;}
.add-panel{background:#ffffff;border-radius:14px;padding:18px;box-shadow:0 2px 12px rgba(0,0,0,.07);margin-bottom:20px;}
.add-panel h6{font-weight:700;color:#61263f;margin-bottom:12px;font-size:.88rem;text-transform:uppercase;letter-spacing:.5px;}
.search-buku{width:100%;padding:8px 14px;border:2px solid #e6d9df;border-radius:10px;font-size:.88rem;outline:none;transition:.18s;}
.search-buku:focus{border-color:#61263f;}
.buku-dropdown{max-height:220px;overflow-y:auto;border:1px solid #e6d9df;border-radius:10px;background:#ffffff;box-shadow:0 4px 18px rgba(0,0,0,.1);display:none;position:absolute;z-index:100;width:100%;}
.buku-opt{padding:10px 14px;font-size:.85rem;cursor:pointer;transition:.15s;border-bottom:1px solid #efe6c4;}
.buku-opt:hover{background:#efe6c4;color:#61263f;}
.buku-opt.disabled{color:#b69ba7;cursor:default;font-style:italic;}
.buku-opt.disabled:hover{background:none;}
.rating-stars{display:flex;gap:4px;margin-bottom:10px;}
.rating-stars input{display:none;}
.rating-stars label{font-size:1.4rem;cursor:pointer;color:#e0d1d8;transition:.15s;}
.rating-stars input:checked ~ label,.rating-stars label:hover,.rating-stars label:hover ~ label{color:#9f8047;}
.rating-stars{flex-direction:row-reverse;justify-content:flex-end;}
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:500;align-items:center;justify-content:center;backdrop-filter:blur(4px);}
.modal-overlay.active{display:flex;}
.modal-box{background:#ffffff;border-radius:20px;padding:28px;width:min(400px,94vw);box-shadow:0 20px 60px rgba(0,0,0,.25);animation:modalIn .3s cubic-bezier(.34,1.56,.64,1)}
@keyframes modalIn{from{transform:scale(.8);opacity:0}to{transform:scale(1);opacity:1}}
.toast-msg{position:fixed;bottom:24px;right:24px;padding:12px 20px;border-radius:12px;font-size:.85rem;font-weight:600;z-index:999;opacity:0;transform:translateY(12px);transition:.3s;pointer-events:none;max-width:320px}
.toast-msg.show{opacity:1;transform:translateY(0)}
.toast-msg.ok{background:#646b51;color:#ffffff}
.toast-msg.err{background:#ad3651;color:#ffffff}
.toast-msg.inf{background:#997a88;color:#ffffff}
</style>

<div class="toast-msg" id="toastMsg"></div>

<?php if ($pesan): ?>
<script>
window.addEventListener('DOMContentLoaded',()=>{
  const t=document.getElementById('toastMsg');
  t.textContent=<?= json_encode($pesan) ?>;
  t.className='toast-msg show <?= $pesanTipe === 'success' ? 'ok' : ($pesanTipe === 'error' ? 'err' : 'inf') ?>';
  setTimeout(()=>t.className='toast-msg',3500);
});
</script>
<?php endif; ?>

<div class="bs-tabs">
  <button class="bs-tab active" id="tab-sudah" onclick="switchTab('sudah')">
    Read <span style="background:#eceee3;color:#646b51;padding:2px 8px;border-radius:10px;font-size:.72rem;margin-left:4px;"><?= count($sudah_dibaca) ?></span>
  </button>
  <button class="bs-tab" id="tab-mau" onclick="switchTab('mau')">
    Want to Read <span style="background:#efe6c4;color:#61263f;padding:2px 8px;border-radius:10px;font-size:.72rem;margin-left:4px;"><?= count($mau_dibaca) ?></span>
  </button>
</div>

<!-- ─── TAB SUDAH DIBACA ─── -->
<div id="panel-sudah">
  <div class="add-panel">
    <h6>+ Add a Book You Have Read</h6>
    <div style="position:relative;">
      <input type="text" class="search-buku" id="searchSudah" placeholder="Search book title..." autocomplete="off">
      <div class="buku-dropdown" id="dropSudah"></div>
    </div>
  </div>

  <?php if (empty($sudah_dibaca)): ?>
  <div class="empty-state"><p>No books read yet.<br>Add your first book!</p></div>
  <?php else: ?>
  <div class="book-grid">
    <?php foreach ($sudah_dibaca as $b): ?>
    <div class="book-card">
      <?php if ($b['cover_image']): ?>
        <img class="book-card-cover" src="../uploads/covers/<?= htmlspecialchars($b['cover_image']) ?>" alt="">
      <?php else: ?>
        <div class="book-card-cover-ph"></div>
      <?php endif; ?>
      <div class="book-card-body">
        <div class="book-card-title" title="<?= htmlspecialchars($b['judul']) ?>"><?= htmlspecialchars($b['judul']) ?></div>
        <div class="book-card-author"><?= htmlspecialchars($b['pengarang']) ?></div>
        <?php if ($b['rating']): ?>
        <div class="stars"><?= str_repeat('★',$b['rating']) . str_repeat('☆', 5-$b['rating']) ?></div>
        <?php endif; ?>
        <?php if ($b['tgl_selesai']): ?>
        <div class="book-card-date">✓ <?= date('d M Y', strtotime($b['tgl_selesai'])) ?></div>
        <?php endif; ?>
        <form method="POST" style="display:flex;gap:6px;">
          <input type="hidden" name="aksi" value="hapus_sudah">
          <input type="hidden" name="buku_id" value="<?= $b['buku_id'] ?>">
          <button type="submit" class="btn-bs btn-hapus">Delete</button>
        </form>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<!-- ─── TAB MAU DIBACA ─── -->
<div id="panel-mau" style="display:none;">
  <div class="add-panel">
    <h6>+ Add to Reading List</h6>
    <div style="position:relative;">
      <input type="text" class="search-buku" id="searchMau" placeholder="Search book title..." autocomplete="off">
      <div class="buku-dropdown" id="dropMau"></div>
    </div>
  </div>

  <?php if (empty($mau_dibaca)): ?>
  <div class="empty-state"><p>Your Want-to-Read list is empty.<br>Search for books you want to read!</p></div>
  <?php else: ?>
  <div class="book-grid">
    <?php foreach ($mau_dibaca as $b): ?>
    <div class="book-card">
      <?php if ($b['cover_image']): ?>
        <img class="book-card-cover" src="../uploads/covers/<?= htmlspecialchars($b['cover_image']) ?>" alt="">
      <?php else: ?>
        <div class="book-card-cover-ph"></div>
      <?php endif; ?>
      <div class="book-card-body">
        <div class="book-card-title" title="<?= htmlspecialchars($b['judul']) ?>"><?= htmlspecialchars($b['judul']) ?></div>
        <div class="book-card-author"><?= htmlspecialchars($b['pengarang']) ?></div>
        <div style="display:flex;gap:6px;flex-direction:column;">
          <form method="POST">
            <input type="hidden" name="aksi" value="hapus_mau">
            <input type="hidden" name="buku_id" value="<?= $b['buku_id'] ?>">
            <button type="submit" class="btn-bs btn-hapus">Delete</button>
          </form>
          <?php if (!in_array($b['buku_id'], $sudah_ids)): ?>
          <button class="btn-bs btn-baca" onclick="openModalBaca(<?= $b['buku_id'] ?>, '<?= htmlspecialchars($b['judul'], ENT_QUOTES) ?>')">Mark as Read</button>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<!-- Modal Rating -->
<div class="modal-overlay" id="modalBaca">
  <div class="modal-box">
    <h5 style="font-weight:800;color:#493440;margin-bottom:4px;">Mark as Read</h5>
    <p id="modalBacaTitle" style="font-size:.85rem;color:#997b89;margin-bottom:20px;"></p>
    <p style="font-size:.83rem;font-weight:700;color:#634957;margin-bottom:8px;">Give a Rating (optional)</p>
    <div class="rating-stars" id="ratingStars">
      <input type="radio" name="r" id="r5" value="5"><label for="r5">★</label>
      <input type="radio" name="r" id="r4" value="4"><label for="r4">★</label>
      <input type="radio" name="r" id="r3" value="3"><label for="r3">★</label>
      <input type="radio" name="r" id="r2" value="2"><label for="r2">★</label>
      <input type="radio" name="r" id="r1" value="1"><label for="r1">★</label>
    </div>
    <form method="POST" id="formBaca">
      <input type="hidden" name="aksi" value="sudah_dibaca">
      <input type="hidden" name="buku_id" id="modalBacaBukuId">
      <input type="hidden" name="rating" id="modalRatingVal">
      <div style="display:flex;gap:8px;margin-top:16px;">
        <button type="submit" class="btn-bs btn-baca" style="flex:2;padding:10px;">Save</button>
        <button type="button" onclick="closeModalBaca()" class="btn-bs" style="flex:1;padding:10px;background:#f5f0e2;color:#785b6a;">Cancel</button>
      </div>
    </form>
  </div>
</div>

<script>
const allBooks = <?= json_encode(array_map(fn($b)=>['id'=>$b['id'],'judul'=>$b['judul'],'pengarang'=>$b['pengarang']], $all_books)) ?>;
const sudahIds = <?= json_encode($sudah_ids) ?>;
const mauIds   = <?= json_encode($mau_ids) ?>;

function switchTab(tab) {
  document.getElementById('panel-sudah').style.display = tab==='sudah' ? '' : 'none';
  document.getElementById('panel-mau').style.display   = tab==='mau'   ? '' : 'none';
  document.getElementById('tab-sudah').classList.toggle('active', tab==='sudah');
  document.getElementById('tab-mau').classList.toggle('active',   tab==='mau');
}

function setupSearch(inputId, dropId, mode) {
  const inp  = document.getElementById(inputId);
  const drop = document.getElementById(dropId);

  inp.addEventListener('input', () => {
    const q = inp.value.trim().toLowerCase();
    if (!q) { drop.style.display='none'; return; }
    const hits = allBooks.filter(b => b.judul.toLowerCase().includes(q) || b.pengarang.toLowerCase().includes(q)).slice(0,8);
    if (!hits.length) { drop.style.display='none'; return; }
    drop.innerHTML = hits.map(b => {
      const alreadySudah = sudahIds.includes(b.id);
      const alreadyMau   = mauIds.includes(b.id);
      let note = '';
      if (mode==='sudah' && alreadySudah) note = ' (already added)';
      if (mode==='mau' && alreadyMau)     note = ' (already on the list)';
      if (mode==='mau' && alreadySudah)   note = ' (already read)';
      const dis = (mode==='sudah'&&alreadySudah)||(mode==='mau'&&(alreadyMau||alreadySudah));
      return `<div class="buku-opt ${dis?'disabled':''}" data-id="${b.id}" data-judul="${b.judul.replace(/"/g,'&quot;')}" data-mode="${mode}">
        <strong>${b.judul}</strong><br><span style="font-size:.73rem;color:#a78895">${b.pengarang}</span>${note}
      </div>`;
    }).join('');
    drop.style.display = 'block';
  });

  drop.addEventListener('click', e => {
    const opt = e.target.closest('.buku-opt');
    if (!opt || opt.classList.contains('disabled')) return;
    const id    = opt.dataset.id;
    const judul = opt.dataset.judul;
    const mode  = opt.dataset.mode;
    drop.style.display = 'none';
    inp.value = '';
    if (mode === 'sudah') {
      openModalBaca(id, judul);
    } else {
      submitForm({aksi:'mau_dibaca', buku_id:id});
    }
  });

  document.addEventListener('click', e => {
    if (!inp.contains(e.target) && !drop.contains(e.target)) drop.style.display='none';
  });
}

function submitForm(data) {
  const f = document.createElement('form');
  f.method = 'POST';
  for (const [k,v] of Object.entries(data)) {
    const i = document.createElement('input');
    i.type='hidden'; i.name=k; i.value=v;
    f.appendChild(i);
  }
  document.body.appendChild(f);
  f.submit();
}

function openModalBaca(bukuId, judul) {
  document.getElementById('modalBacaBukuId').value = bukuId;
  document.getElementById('modalBacaTitle').textContent = '"' + judul + '"';
  document.querySelectorAll('#ratingStars input').forEach(r=>r.checked=false);
  document.getElementById('modalRatingVal').value = '';
  document.getElementById('modalBaca').classList.add('active');
}
function closeModalBaca() {
  document.getElementById('modalBaca').classList.remove('active');
}
document.getElementById('modalBaca').addEventListener('click', e=>{
  if(e.target===e.currentTarget) closeModalBaca();
});
document.querySelectorAll('#ratingStars input').forEach(inp=>{
  inp.addEventListener('change', ()=>{
    document.getElementById('modalRatingVal').value = inp.value;
  });
});

setupSearch('searchSudah','dropSudah','sudah');
setupSearch('searchMau','dropMau','mau');
</script>

<?php require_once '../includes/footer.php'; ?>
