<?php
require_once '../includes/auth_admin.php';
require_once '../db.php';
require_once '../includes/functions.php';

$page_title = 'Edit Book';
$menu = 'books';
$errors = [];

$has_sinopsis = false;
try { $has_sinopsis = buku_ensure_schema($pdo); } catch (Throwable $e) {}

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: index.php'); exit; }

$book = $pdo->prepare("SELECT * FROM buku WHERE id = ?");
$book->execute([$id]);
$book = $book->fetch();
if (!$book) { header('Location: index.php?msg=Book+not+found'); exit; }

$categories = $pdo->query("SELECT id, nama AS name FROM kategori ORDER BY nama")->fetchAll();

if ($msg = post_overflow_message()) $errors[] = $msg;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($errors)) {
    $judul       = trim($_POST['title'] ?? '');
    $pengarang   = trim($_POST['author'] ?? '');
    $tahun       = ($_POST['year'] ?? '') !== '' ? (int)$_POST['year'] : null;
    $stok        = max(0, (int)($_POST['stock'] ?? 0));
    $kategori_id = ($_POST['category_id'] ?? '') !== '' ? (int)$_POST['category_id'] : null;
    $sinopsis    = safe_substr(trim($_POST['synopsis'] ?? ''), 3000);

    if ($judul === '')     $errors[] = 'Book title is required.';
    if ($pengarang === '') $errors[] = 'Author is required.';

    $cover_image = $book['cover_image'];
    if (empty($errors)) {
        [$newCover, $upErr] = save_uploaded_image($_FILES['cover_image'] ?? [], __DIR__ . '/../uploads/covers', 'cover_');
        if ($upErr) {
            $errors[] = 'Cover: ' . $upErr;
        } elseif ($newCover) {
            if ($cover_image && file_exists(__DIR__ . '/../uploads/covers/' . $cover_image)) {
                @unlink(__DIR__ . '/../uploads/covers/' . $cover_image);
            }
            $cover_image = $newCover;
        }
    }

    if (empty($errors)) {
        try {
            $sql = "UPDATE buku SET judul=?, pengarang=?, tahun=?, stok=?, kategori_id=?, cover_image=?";
            $par = [$judul, $pengarang, $tahun, $stok, $kategori_id, $cover_image];
            if ($has_sinopsis) { $sql .= ", sinopsis=?"; $par[] = $sinopsis !== '' ? $sinopsis : null; }
            $sql .= " WHERE id=?"; $par[] = $id;
            $pdo->prepare($sql)->execute($par);
            header("Location: index.php?msg=" . urlencode('Book updated successfully'));
            exit;
        } catch (Throwable $e) {
            $errors[] = 'Failed to update book: ' . db_error_text($e);
        }
    }
}

require_once '../includes/header_admin.php';
?>

<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header"><strong>Edit Book</strong></div>
            <div class="card-body">
                <?php foreach ($errors as $e): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($e) ?></div>
                <?php endforeach; ?>

                <form method="POST" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label class="form-label">Book Title *</label>
                        <input type="text" name="title" class="form-control"
                               value="<?= htmlspecialchars($_POST['title'] ?? $book['judul']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Author *</label>
                        <input type="text" name="author" class="form-control"
                               value="<?= htmlspecialchars($_POST['author'] ?? $book['pengarang']) ?>" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Publication Year</label>
                            <input type="number" name="year" class="form-control" min="1000" max="<?= date('Y') ?>"
                                   value="<?= htmlspecialchars((string)($_POST['year'] ?? $book['tahun'] ?? '')) ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Stock</label>
                            <input type="number" name="stock" class="form-control" min="0"
                                   value="<?= htmlspecialchars((string)($_POST['stock'] ?? $book['stok'])) ?>">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Category</label>
                        <select name="category_id" class="form-select">
                            <option value="">-- Select Category --</option>
                            <?php foreach ($categories as $c): ?>
                            <option value="<?= $c['id'] ?>"
                                <?= (($_POST['category_id'] ?? $book['kategori_id']) == $c['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Synopsis <span class="text-muted fw-normal">(optional, max. 3000 characters)</span></label>
                        <textarea name="synopsis" class="form-control" rows="5" maxlength="3000"
                                  placeholder="Story summary / book description (shown when the book is opened on the shelf)"><?= htmlspecialchars($_POST['synopsis'] ?? ($book['sinopsis'] ?? '')) ?></textarea>
                    </div>
                    <div class="mb-4">
                        <label class="form-label">Cover Image</label>
                        <?php if ($book['cover_image']): ?>
                            <div class="mb-2">
                                <img src="../uploads/covers/<?= htmlspecialchars($book['cover_image']) ?>"
                                     style="height:80px;border-radius:6px;object-fit:cover" alt="Current cover">
                                <small class="text-muted d-block mt-1">Current cover — upload new to replace</small>
                            </div>
                        <?php endif; ?>
                        <input type="file" name="cover_image" class="form-control" accept="image/*">
                    </div>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                    <a href="index.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
