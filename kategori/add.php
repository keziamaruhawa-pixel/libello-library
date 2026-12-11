<?php
require_once '../includes/auth_admin.php';
require_once '../db.php';

$page_title = 'Add Category';
$menu = 'kategori';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name']);
    if (!$name) {
        $error = 'Category name is required.';
    } else {
        $pdo->prepare("INSERT INTO kategori (nama) VALUES (?)")->execute([$name]);
        header("Location: index.php?message=Category successfully added");
        exit;
    }
}

require_once '../includes/header_admin.php';
?>

<div class="row justify-content-center">
    <div class="col-md-5">
        <div class="card">
            <div class="card-header"><strong>Add Category</strong></div>
            <div class="card-body">
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label">Category Name</label>
                        <input type="text" name="name" class="form-control"
                               value="<?= htmlspecialchars($_POST['name'] ?? '') ?>" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Save</button>
                    <a href="index.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
