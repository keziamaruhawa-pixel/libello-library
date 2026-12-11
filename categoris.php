<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'includes/auth_admin.php';
require_once 'db.php';

$judul_halaman = 'Manage Categories';
$menu = 'categories';
$msg = ''; $msgType = '';

// --- LOGIKA PROSES ---

// 1. Tambah Kategori
if (isset($_POST['add_category'])) {
    $nama = trim($_POST['nama']); // Sesuai kolom 'nama'
    if (!empty($nama)) {
        $stmt = $pdo->prepare("INSERT INTO kategori (nama) VALUES (?)");
        $stmt->execute([$nama]);
        $msg = "Category '$nama' added successfully!";
        $msgType = "success";
    }
}

// 2. Edit Kategori
if (isset($_POST['edit_category'])) {
    $id = (int)$_POST['id'];
    $nama = trim($_POST['nama']);
    $stmt = $pdo->prepare("UPDATE kategori SET nama = ? WHERE id = ?");
    $stmt->execute([$nama, $id]);
    $msg = "Category updated successfully!";
    $msgType = "info";
}

// 3. Hapus Kategori
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $pdo->prepare("DELETE FROM kategori WHERE id = ?")->execute([$id]);
    $msg = "Category deleted successfully!";
    $msgType = "warning";
}

require_once 'includes/header_admin.php';

// Ambil data (Nama kolom 'nama')
$categories = $pdo->query("SELECT * FROM kategori ORDER BY nama ASC")->fetchAll();
?>

<div class="container-fluid mt-4">
    <h2 style="color: #3e1627; font-weight: bold;" class="mb-4">Book Category Management</h2>

    <?php if ($msg): ?>
        <div class="alert alert-<?= $msgType ?> alert-dismissible fade show" role="alert">
            <?= $msg ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="row">
        <div class="col-md-4 mb-4">
            <div class="card shadow-sm border-0" style="border-radius: 12px;">
                <div class="card-body">
                    <h5 class="fw-bold mb-3">Add New Category</h5>
                    <form method="POST">
                        <div class="mb-3">
                            <input type="text" name="nama" class="form-control" placeholder="e.g. Manga, Novel..." required>
                        </div>
                        <button type="submit" name="add_category" class="btn w-100" style="background:#61263f; color:#ffffff;">Save Category</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-8">
            <div class="card shadow-sm border-0" style="border-radius: 12px; overflow:hidden;">
                <table class="table table-hover mb-0">
                    <thead style="background: #3e1627; color: #ffffff;">
                        <tr>
                            <th class="px-4">No</th>
                            <th>Category Name</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($categories)): ?>
                            <tr><td colspan="3" class="text-center py-4 text-muted">No categories yet.</td></tr>
                        <?php else: $no=1; foreach ($categories as $c): ?>
                            <tr>
                                <td class="px-4"><?= $no++ ?></td>
                                <td><strong><?= htmlspecialchars($c['nama']) ?></strong></td>
                                <td class="text-center">
                                    <button onclick="editKat(<?= $c['id'] ?>, '<?= htmlspecialchars($c['nama']) ?>')" class="btn btn-sm btn-outline-primary">Edit</button>
                                    <a href="?delete=<?= $c['id'] ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Delete this category?')">Delete</a>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div id="editBox" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.5); z-index:9999; align-items:center; justify-content:center;">
    <div class="card p-4" style="width:350px; border-radius:15px;">
        <h5 class="fw-bold">Edit Category Name</h5>
        <form method="POST">
            <input type="hidden" name="id" id="editId">
            <input type="text" name="nama" id="editNama" class="form-control mb-3" required>
            <div class="d-flex gap-2">
                <button type="submit" name="edit_category" class="btn btn-primary flex-grow-1">Update</button>
                <button type="button" onclick="document.getElementById('editBox').style.display='none'" class="btn btn-light flex-grow-1">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
function editKat(id, nama) {
    document.getElementById('editId').value = id;
    document.getElementById('editNama').value = nama;
    document.getElementById('editBox').style.display = 'flex';
}
</script>

<?php 
if (file_exists('includes/footer.php')) { require_once 'includes/footer.php'; } 
?>