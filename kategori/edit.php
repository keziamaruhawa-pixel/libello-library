<?php
require_once '../includes/auth_admin.php';
require_once '../db.php';

$page_title = 'Edit Category';
$menu = 'kategori';

$id = $_GET['id'] ?? null;
if (!$id) { header("Location: index.php"); exit; }

// Fetch category data
$stmt = $pdo->prepare("SELECT * FROM kategori WHERE id = ?");
$stmt->execute([$id]);
$data = $stmt->fetch();
if (!$data) { header("Location: index.php"); exit; }

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    if (!$name) {
        $error = 'Category name is required.';
    } else {
        $pdo->prepare("UPDATE kategori SET nama = ? WHERE id = ?")->execute([$name, $id]);
        header("Location: index.php?message=Category successfully updated");
        exit;
    }
}

require_once '../includes/header_admin.php';
?>

<div class="row justify-content-center">
    <div class="col-md-5">
        <div class="card">
            <div class="card-header"><strong>Edit Category</strong></div>
            <div class="card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Category Name</label>
                        <input type="text" name="name" class="form-control"
                               value="<?= htmlspecialchars($_POST['name'] ?? $data['nama']) ?>" required>
                    </div>
                    <button type="submit" class="btn btn-warning">Update</button>
                    <a href="index.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
