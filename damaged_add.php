<?php
require_once 'includes/auth_admin.php';
require_once 'db.php';

$page_title  = 'Add Damaged Book Report';
$menu = 'damaged_books';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $book_id    = $_POST['book_id'] ?? null;
    $report_date = date('Y-m-d');
    $description = trim($_POST['description'] ?? '');

    if (!$book_id) $errors[] = 'Book must be selected.';
    if (!$description) $errors[] = 'Description is required.';

    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO damaged_books (buku_id, keterangan, tgl_lapor, status)
                VALUES (?, ?, ?, 'pending')
            ");
            $stmt->execute([(int)$book_id, $description, $report_date]);
            header("Location: damaged_books.php?message=" . urlencode('Report added successfully'));
            exit;
        } catch (Throwable $e) {
            $errors[] = 'Failed to save report: ' . ((defined('APP_DEBUG') && APP_DEBUG) ? $e->getMessage() : 'database error');
        }
    }
}

$books = $pdo->query("SELECT id, judul AS title FROM buku ORDER BY judul")->fetchAll();

require_once 'includes/header_admin.php';
?>

<div class="row justify-content-center">
<div class="col-md-6">
    <div class="card">
        <div class="card-header"><strong>Add Damaged Book Report</strong></div>
        <div class="card-body">
            <?php foreach ($errors as $e): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($e) ?></div>
            <?php endforeach; ?>

            <form method="POST">
                <div class="mb-3">
                    <label class="form-label">Book *</label>
                    <select name="book_id" class="form-control" required>
                        <option value="">-- Select Book --</option>
                        <?php foreach ($books as $b): ?>
                        <option value="<?= $b['id'] ?>"><?= htmlspecialchars($b['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Description *</label>
                    <textarea name="description" class="form-control" required></textarea>
                </div>
                <button type="submit" class="btn btn-success">Save</button>
                <a href="damaged_books.php" class="btn btn-secondary">Cancel</a>
            </form>
        </div>
    </div>
</div>
</div>

<?php require_once 'includes/footer.php'; ?>