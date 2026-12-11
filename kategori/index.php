<?php
require_once '../includes/auth_admin.php';
require_once '../db.php';

$page_title = 'Book Categories';
$menu = 'kategori';

// Fetch categories + book count
$list = $pdo->query("
    SELECT c.*, COUNT(b.id) AS total_books
    FROM kategori c
    LEFT JOIN buku b ON b.kategori_id = c.id
    GROUP BY c.id
")->fetchAll();

require_once '../includes/header_admin.php';
?>

<?php if (isset($_GET['message'])): ?>
<div class="alert alert-success"><?= htmlspecialchars($_GET['message']) ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Category List</strong>
        <a href="add.php" class="btn btn-primary btn-sm">+ Add</a>
    </div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Category Name</th>
                    <th>Total Books</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($list)): ?>
                <tr><td colspan="4" class="text-center py-3 text-muted">No data available</td></tr>
                <?php else: ?>
                <?php foreach ($list as $i => $c): ?>
                <tr>
                    <td><?= $i+1 ?></td>
                    <td><?= htmlspecialchars($c['nama']) ?></td>
                    <td><span class="badge bg-secondary"><?= $c['total_books'] ?></span></td>
                    <td>
                        <a href="edit.php?id=<?= $c['id'] ?>" class="btn btn-sm btn-warning">Edit</a>
                        <a href="delete.php?id=<?= $c['id'] ?>" class="btn btn-sm btn-danger"
                           onclick="return confirm('Are you sure you want to delete this category?')">Delete</a>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
