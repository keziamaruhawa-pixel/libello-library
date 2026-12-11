<?php
require_once '../includes/auth_admin.php';
require_once '../db.php';
require_once '../includes/functions.php';

$page_title = 'Add Book';
$menu = 'books';
$errors = [];

$has_sinopsis = false;
try { $has_sinopsis = buku_ensure_schema($pdo); } catch (Throwable $e) {}

$categories = [];
try { $categories = $pdo->query("SELECT id, nama AS name FROM kategori ORDER BY nama")->fetchAll(); }
catch (Throwable $e) { $errors[] = 'Failed to load categories: ' . db_error_text($e); }

if ($msg = post_overflow_message()) $errors[] = $msg;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($errors)) {
    $judul       = trim($_POST['title'] ?? '');
    $pengarang   = trim($_POST['author'] ?? '');
    $tahun       = ($_POST['year'] ?? '') !== '' ? (int)$_POST['year'] : null;
    $stok        = max(0, (int)($_POST['stock'] ?? 1));
    $kategori_id = ($_POST['category_id'] ?? '') !== '' ? (int)$_POST['category_id'] : null;
    $sinopsis    = safe_substr(trim($_POST['synopsis'] ?? ''), 3000);

    if ($judul === '')     $errors[] = 'Book title is required.';
    if ($pengarang === '') $errors[] = 'Author is required.';

    // Upload cover (opsional) — error upload sekarang ditampilkan, tidak lagi diam-diam
    $cover_image = null;
    if (empty($errors)) {
        [$cover_image, $upErr] = save_uploaded_image($_FILES['cover_image'] ?? [], __DIR__ . '/../uploads/covers', 'cover_');
        if ($upErr) $errors[] = 'Cover: ' . $upErr;
    }

    if (empty($errors)) {
        try {
            $existing = $pdo->prepare("SELECT id FROM buku WHERE judul = ? AND pengarang = ? LIMIT 1");
            $existing->execute([$judul, $pengarang]);
            $book = $existing->fetch();

            if ($book) {
                $upd = "UPDATE buku SET stok = stok + ?";
                $par = [$stok];
                if ($has_sinopsis && $sinopsis !== '') { $upd .= ", sinopsis = ?"; $par[] = $sinopsis; }
                $upd .= " WHERE id = ?"; $par[] = $book['id'];
                $pdo->prepare($upd)->execute($par);
                header("Location: index.php?msg=" . urlencode("Book already exists — stock increased by {$stok}."));
                exit;
            }

            $cols = ['judul', 'pengarang', 'tahun', 'stok', 'kategori_id', 'cover_image'];
            $vals = [$judul, $pengarang, $tahun, $stok, $kategori_id, $cover_image];
            if ($has_sinopsis) { $cols[] = 'sinopsis'; $vals[] = $sinopsis !== '' ? $sinopsis : null; }
            $sql = "INSERT INTO buku (" . implode(',', $cols) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")";
            $pdo->prepare($sql)->execute($vals);
            header("Location: index.php?msg=" . urlencode('Book added successfully'));
            exit;
        } catch (Throwable $e) {
            $errors[] = 'Failed to save book: ' . db_error_text($e);
        }
    }
}

require_once '../includes/header_admin.php';
?>

<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header"><strong>Add Book</strong></div>
            <div class="card-body">
                <?php foreach ($errors as $e): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($e) ?></div>
                <?php endforeach; ?>

                <form method="POST" enctype="multipart/form-data">
                    <div class="mb-3">
                        <label class="form-label">Book Title *</label>
                        <input type="text" name="title" class="form-control"
                               value="<?= htmlspecialchars($_POST['title'] ?? '') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Author *</label>
                        <input type="text" name="author" class="form-control"
                               value="<?= htmlspecialchars($_POST['author'] ?? '') ?>" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Publication Year</label>
                            <input type="number" name="year" class="form-control" min="1000" max="<?= date('Y') ?>"
                                   value="<?= htmlspecialchars($_POST['year'] ?? '') ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Stock</label>
                            <input type="number" name="stock" class="form-control" min="0"
                                   value="<?= htmlspecialchars($_POST['stock'] ?? '1') ?>">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Category</label>
                        <select name="category_id" class="form-select">
                            <option value="">-- Select Category --</option>
                            <?php foreach ($categories as $c): ?>
                            <option value="<?= $c['id'] ?>"
                                <?= (($_POST['category_id'] ?? '') == $c['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Synopsis <span class="text-muted fw-normal">(optional, max. 3000 characters)</span></label>
                        <textarea name="synopsis" class="form-control" rows="5" maxlength="3000"
                                  placeholder="Story summary / book description (shown when the book is opened on the shelf)"><?= htmlspecialchars($_POST['synopsis'] ?? '') ?></textarea>
                    </div>
                    <div class="mb-4">
                        <label class="form-label">Cover Image</label>
                        <input type="file" name="cover_image" class="form-control" accept="image/*">
                    </div>
                    <button type="submit" class="btn btn-primary">Save</button>
                    <a href="index.php" class="btn btn-secondary">Cancel</a>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
