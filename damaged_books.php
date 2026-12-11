<?php
require_once 'includes/auth_admin.php';
require_once 'db.php';

$judul_halaman = 'Damaged Book Reports';
$menu = 'damaged_books';

// Pastikan kolom baru ada
// Kolom sudah ada di DB (dilaporkan_oleh, status)

// Handle aksi admin
if (isset($_GET['action']) && isset($_GET['id'])) {
    $id     = (int)$_GET['id'];
    $action = $_GET['action'];

    if ($action === 'confirm') {
        $pdo->prepare("UPDATE damaged_books SET status='confirmed' WHERE id=?")->execute([$id]);
        // Kurangi stok buku
        $row = $pdo->prepare("SELECT buku_id FROM damaged_books WHERE id=?");
        $row->execute([$id]);
        $row = $row->fetch();
        if ($row) {
            $pdo->prepare("UPDATE buku SET stok = GREATEST(0, stok - 1) WHERE id=?")->execute([$row['buku_id']]);
        }
    } elseif ($action === 'resolve') {
        $pdo->prepare("UPDATE damaged_books SET status='resolved' WHERE id=?")->execute([$id]);
    } elseif ($action === 'delete') {
        $pdo->prepare("DELETE FROM damaged_books WHERE id=?")->execute([$id]);
    }
    header("Location: damaged_books.php?msg=" . urlencode(
        $action === 'confirm' ? 'Report confirmed, stock reduced.' :
        ($action === 'resolve' ? 'Report resolved.' : 'Report deleted.')
    ));
    exit;
}

require_once 'includes/header_admin.php';

$filter = $_GET['status'] ?? 'pending';

// Count per status
try {
    $counts = $pdo->query("SELECT status, COUNT(*) AS n FROM damaged_books GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (Exception $e) { $counts = []; }

// Fetch laporan
$reports = [];
try {
    $reports = $pdo->prepare("
        SELECT d.*,
               b.judul AS book_title, b.cover_image,
               a.nama AS pelapor_nama
        FROM damaged_books d
        JOIN buku b ON d.buku_id = b.id
        LEFT JOIN anggota a ON d.dilaporkan_oleh = a.id
        WHERE d.status = ?
        ORDER BY d.tgl_lapor DESC
    ");
    $reports->execute([$filter]);
    $reports = $reports->fetchAll();
} catch (Exception $e) {
    echo '<div class="alert alert-danger">Error: '.htmlspecialchars($e->getMessage()).'</div>';
}
?>

<style>
.filter-tabs{display:flex;gap:8px;margin-bottom:20px;flex-wrap:wrap;}
.ftab{padding:8px 18px;border-radius:20px;font-size:.82rem;font-weight:700;text-decoration:none;border:1.5px solid #e0d1d8;color:#785b6a;transition:.18s;}
.ftab:hover{border-color:#c76276;color:#c76276;}
.ftab.active{background:#c76276;color:#ffffff;border-color:#c76276;}
.ftab.tab-c.active{background:#ad3651;border-color:#ad3651;}
.ftab.tab-r.active{background:#646b51;border-color:#646b51;}
.cnt{display:inline-block;background:rgba(255,255,255,.3);border-radius:10px;padding:1px 7px;font-size:.72rem;margin-left:4px;}

.rep-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,320px),1fr));gap:16px;}
.rep-card{background:#ffffff;border-radius:16px;box-shadow:0 2px 14px rgba(0,0,0,.07);overflow:hidden;transition:.2s;}
.rep-card:hover{box-shadow:0 6px 24px rgba(0,0,0,.12);transform:translateY(-2px);}
.rep-card-top{display:flex;gap:14px;padding:16px 18px;border-bottom:1px solid #f5f0e2;}
.rep-cover-wrap{width:54px;height:74px;border-radius:8px;overflow:hidden;flex-shrink:0;background:#f6e1e5;display:flex;align-items:center;justify-content:center;font-size:1.5rem;}
.rep-cover-wrap img{width:100%;height:100%;object-fit:cover;}
.rep-book-info .ttl{font-size:.9rem;font-weight:700;color:#493440;line-height:1.3;}
.rep-book-info .auth{font-size:.76rem;color:#b69ba7;margin-top:3px;}
.sumber-badge{display:inline-block;font-size:.68rem;font-weight:700;padding:2px 8px;border-radius:8px;margin-top:5px;}
.sumber-user{background:#f1e9ec;color:#866877;}
.sumber-admin{background:#eceee3;color:#515743;}
.rep-body{padding:12px 18px;}
.rep-ket{font-size:.84rem;color:#634957;line-height:1.5;background:#f7f3e8;border-radius:8px;padding:10px 12px;border-left:3px solid #c76276;}
.rep-meta{display:flex;align-items:center;justify-content:space-between;margin-top:10px;font-size:.75rem;color:#b69ba7;}
.rep-actions{display:flex;gap:6px;padding:12px 18px;border-top:1px solid #f5f0e2;}
.ra-btn{flex:1;padding:7px;border:none;border-radius:8px;font-size:.78rem;font-weight:700;cursor:pointer;text-decoration:none;text-align:center;transition:.18s;}
.ra-confirm{background:#faedf0;color:#ad3651;}.ra-confirm:hover{background:#c76276;color:#ffffff;}
.ra-resolve{background:#dee2d2;color:#313727;}.ra-resolve:hover{background:#646b51;color:#ffffff;}
.ra-delete{background:#f5f0e2;color:#997b89;}.ra-delete:hover{background:#e0d1d8;}
.empty-state{text-align:center;padding:60px 20px;color:#c7b0ba;}
.empty-state .ei{font-size:3.5rem;margin-bottom:14px;}
.top-bar{display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;flex-wrap:wrap;gap:10px;}
.add-btn{padding:8px 18px;background:linear-gradient(135deg,#c76276,#ad3651);color:#ffffff;border:none;border-radius:10px;font-weight:700;font-size:.85rem;cursor:pointer;text-decoration:none;}
</style>

<?php if (isset($_GET['msg'])): ?>
<div class="alert alert-success"><?= htmlspecialchars($_GET['msg']) ?></div>
<?php endif; ?>

<div class="top-bar">
  <div class="filter-tabs">
    <a href="?status=pending" class="ftab <?= $filter==='pending'?'active':'' ?>">
      Pending<span class="cnt"><?= $counts['pending']??0 ?></span>
    </a>
    <a href="?status=confirmed" class="ftab tab-c <?= $filter==='confirmed'?'active':'' ?>">
      Confirmed<span class="cnt"><?= $counts['confirmed']??0 ?></span>
    </a>
    <a href="?status=resolved" class="ftab tab-r <?= $filter==='resolved'?'active':'' ?>">
      Resolved<span class="cnt"><?= $counts['resolved']??0 ?></span>
    </a>
  </div>
  <a href="damaged_add.php" class="add-btn">+ Add Manual</a>
</div>

<?php if (empty($reports)): ?>
<div class="empty-state">
 
  <p>No reports with this status.</p>
</div>
<?php else: ?>
<div class="rep-grid">
  <?php foreach ($reports as $r): 
    $coverSrc = !empty($r['cover_image']) ? 'uploads/covers/'.$r['cover_image'] : '';
  ?>
  <div class="rep-card">
    <div class="rep-card-top">
      <div class="rep-cover-wrap">
        <?php if ($coverSrc): ?>
          <img src="<?= htmlspecialchars($coverSrc) ?>" alt="">
        <?php else: ?>
         
        <?php endif; ?>
      </div>
      <div class="rep-book-info">
        <div class="ttl"><?= htmlspecialchars($r['book_title']) ?></div>
        <div class="auth">
          <?php if ($r['pelapor_nama']): ?>
            Reported by: <strong><?= htmlspecialchars($r['pelapor_nama']) ?></strong>
          <?php else: ?>
            Reported by admin
          <?php endif; ?>
        </div>
        <span class="sumber-badge <?= !empty($r['pelapor_nama']) ? 'sumber-user' : 'sumber-admin' ?>">
          <?= !empty($r['pelapor_nama']) ? 'From Member' : 'From Admin' ?>
        </span>
      </div>
    </div>
    <div class="rep-body">
      <div class="rep-ket">"<?= htmlspecialchars($r['keterangan']) ?>"</div>
      <div class="rep-meta">
        <span><?= $r['tgl_lapor'] ? date('d M Y', strtotime($r['tgl_lapor'])) : '-' ?></span>
      </div>
    </div>
    <div class="rep-actions">
      <?php if ($r['status'] === 'pending'): ?>
        <a href="?action=confirm&id=<?= $r['id'] ?>" class="ra-btn ra-confirm"
           onclick="return confirm('Confirm this damaged book? Stock will be reduced by 1.')">Confirm</a>
        <a href="?action=resolve&id=<?= $r['id'] ?>" class="ra-btn ra-resolve">Resolve</a>
      <?php elseif ($r['status'] === 'confirmed'): ?>
        <a href="?action=resolve&id=<?= $r['id'] ?>" class="ra-btn ra-resolve">Mark as Resolved</a>
      <?php else: ?>
        <span class="ra-btn" style="background:#eceee3;color:#646b51;cursor:default;">Resolved</span>
      <?php endif; ?>
      <a href="?action=delete&id=<?= $r['id'] ?>" class="ra-btn ra-delete"
         onclick="return confirm('Delete this report?')">Delete</a>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>
