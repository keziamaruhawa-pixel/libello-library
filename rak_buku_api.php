<?php
// Buffer output supaya notice/warning PHP tidak merusak respons JSON
ob_start();
require_once 'includes/auth_admin.php';
require_once 'db.php';
require_once 'includes/functions.php';

function out(array $data): void {
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$action = $_POST['action'] ?? '';
$pastelColors = ['#d2bfc8','#f6e1e5','#d9c7cf','#dbe0ce','#eae0b9','#dfd0d7','#dfd0d7','#dfd0d7','#ebe1bc','#dbe0ce','#dfd0d7','#f4d9df','#e4dcc2'];

// Pastikan skema buku siap: kolom cover_image/pengarang/tahun/sinopsis + AUTO_INCREMENT
try {
    db_add_column($pdo, 'buku', 'cover_image', 'VARCHAR(255) DEFAULT NULL');
    db_add_column($pdo, 'buku', 'pengarang', 'VARCHAR(100) DEFAULT NULL');
    db_add_column($pdo, 'buku', 'tahun', 'INT DEFAULT NULL');
    buku_ensure_schema($pdo);
} catch (Throwable $e) { /* dilanjutkan; error asli muncul saat query */ }
$has_sinopsis = db_column_exists($pdo, 'buku', 'sinopsis');

// Terlalu besar -> PHP membuang seluruh $_POST/$_FILES
if ($msg = post_overflow_message()) out(['ok' => false, 'msg' => $msg]);

/** Folder cover harus ada & bisa ditulis oleh user Apache (di XAMPP Mac = "daemon"). */
function coverDirError(string $dir): ?string {
    if (!is_dir($dir) && !@mkdir($dir, 0777, true)) {
        return 'The uploads/covers folder could not be created. Run in Terminal: chmod -R 777 "' . dirname($dir) . '"';
    }
    if (!is_writable($dir)) @chmod($dir, 0777);
    if (!is_writable($dir)) {
        return 'The cover folder is not writable (Apache cannot save files). '
             . 'Run in Terminal: chmod -R 777 "' . realpath(dirname($dir)) . '" then try again.';
    }
    return null;
}

/** Return [namaFile|null, pesanError|null] */
function uploadCover(array $file): array {
    if (empty($file['name'])) return [null, null];
    $dir = __DIR__ . '/uploads/covers';
    if ($e = coverDirError($dir)) return [null, $e];
    return save_uploaded_image($file, $dir, 'cover_', 3 * 1024 * 1024);
}

try {
    switch ($action) {

        case 'add_shelf':
            $nama = trim($_POST['nama'] ?? '');
            if (!$nama) out(['ok'=>false,'msg'=>'Shelf name is required.']);
            $pdo->prepare("INSERT INTO kategori (nama) VALUES (?)")->execute([$nama]);
            out(['ok'=>true,'id'=>$pdo->lastInsertId(),'nama'=>$nama]);

        case 'delete_shelf':
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) out(['ok'=>false,'msg'=>'Invalid ID.']);
            $buku = $pdo->prepare("SELECT cover_image FROM buku WHERE kategori_id = ?");
            $buku->execute([$id]);
            foreach ($buku->fetchAll() as $b) {
                if (!empty($b['cover_image'])) @unlink(__DIR__ . '/uploads/covers/' . $b['cover_image']);
            }
            $pdo->prepare("DELETE FROM buku WHERE kategori_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM kategori WHERE id = ?")->execute([$id]);
            out(['ok'=>true]);

        case 'add_book':
            $judul       = trim($_POST['judul'] ?? '');
            $pengarang   = trim($_POST['pengarang'] ?? '');
            $tahun       = ($_POST['tahun'] ?? '') !== '' ? (int)$_POST['tahun'] : null;
            $kategori_id = (int)($_POST['kategori_id'] ?? 0);
            $sinopsis    = safe_substr(trim($_POST['sinopsis'] ?? ''), 3000);
            if (!$judul)       out(['ok'=>false,'msg'=>'Book title is required.']);
            if (!$pengarang)   out(['ok'=>false,'msg'=>'Author name is required.']);
            if (!$kategori_id) out(['ok'=>false,'msg'=>'Invalid shelf.']);

            [$cover_image, $upErr] = uploadCover($_FILES['cover_image'] ?? []);
            if ($upErr) out(['ok'=>false,'msg'=>'Cover: ' . $upErr]);

            $cols = ['judul','pengarang','tahun','stok','kategori_id','cover_image'];
            $vals = [$judul, $pengarang, $tahun, 1, $kategori_id, $cover_image];
            if ($has_sinopsis) { $cols[] = 'sinopsis'; $vals[] = $sinopsis !== '' ? $sinopsis : null; }
            $sql = "INSERT INTO buku (" . implode(',', $cols) . ") VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")";
            try {
                $pdo->prepare($sql)->execute($vals);
            } catch (Throwable $e) {
                if ($cover_image) @unlink(__DIR__ . '/uploads/covers/' . $cover_image);
                throw $e;
            }
            $id = (int)$pdo->lastInsertId();
            out(['ok'=>true,'id'=>$id,'judul'=>$judul,'pengarang'=>$pengarang,'tahun'=>$tahun,
                 'sinopsis'=>$sinopsis,'color'=>$pastelColors[$id % count($pastelColors)],
                 'cover_url'=>$cover_image ? 'uploads/covers/' . $cover_image : null]);

        case 'edit_book':
            $id        = (int)($_POST['id'] ?? 0);
            $judul     = trim($_POST['judul'] ?? '');
            $pengarang = trim($_POST['pengarang'] ?? '');
            $tahun     = ($_POST['tahun'] ?? '') !== '' ? (int)$_POST['tahun'] : null;
            $sinopsis  = safe_substr(trim($_POST['sinopsis'] ?? ''), 3000);
            if (!$id || !$judul || !$pengarang) out(['ok'=>false,'msg'=>'Incomplete data.']);

            $old = $pdo->prepare("SELECT cover_image" . ($has_sinopsis ? ", sinopsis" : "") . " FROM buku WHERE id = ?");
            $old->execute([$id]);
            $oldData = $old->fetch();
            if (!$oldData) out(['ok'=>false,'msg'=>'Book not found.']);
            $cover_image = $oldData['cover_image'] ?? null;
            $oldCover = $cover_image;

            [$newCover, $upErr] = uploadCover($_FILES['cover_image'] ?? []);
            if ($upErr) out(['ok'=>false,'msg'=>'Cover: ' . $upErr]);
            if ($newCover) $cover_image = $newCover;

            $sql = "UPDATE buku SET judul=?, pengarang=?, tahun=?, cover_image=?";
            $par = [$judul, $pengarang, $tahun, $cover_image];
            if ($has_sinopsis) { $sql .= ", sinopsis=?"; $par[] = $sinopsis !== '' ? $sinopsis : null; }
            $sql .= " WHERE id=?"; $par[] = $id;
            $pdo->prepare($sql)->execute($par);
            if ($newCover && $oldCover) @unlink(__DIR__ . '/uploads/covers/' . $oldCover);
            out(['ok'=>true,'id'=>$id,'judul'=>$judul,'pengarang'=>$pengarang,'tahun'=>$tahun,
                 'sinopsis'=>$sinopsis,'cover_url'=>$cover_image ? 'uploads/covers/' . $cover_image : null]);

        case 'delete_book':
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) out(['ok'=>false,'msg'=>'Invalid ID.']);
            $old = $pdo->prepare("SELECT cover_image FROM buku WHERE id = ?");
            $old->execute([$id]);
            $oldData = $old->fetch();
            if ($oldData && !empty($oldData['cover_image'])) @unlink(__DIR__ . '/uploads/covers/' . $oldData['cover_image']);
            $pdo->prepare("DELETE FROM buku WHERE id = ?")->execute([$id]);
            out(['ok'=>true]);

        case 'rename_shelf':
            $id   = (int)($_POST['id'] ?? 0);
            $nama = trim($_POST['nama'] ?? '');
            if (!$id || !$nama) out(['ok'=>false,'msg'=>'Invalid data.']);
            $pdo->prepare("UPDATE kategori SET nama = ? WHERE id = ?")->execute([$nama, $id]);
            out(['ok'=>true]);

        case 'get_book':
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT b.*, k.nama AS genre FROM buku b LEFT JOIN kategori k ON b.kategori_id=k.id WHERE b.id=?");
            $stmt->execute([$id]);
            $book = $stmt->fetch();
            if (!$book) out(['ok'=>false,'msg'=>'Book not found.']);
            $book['cover_url'] = !empty($book['cover_image']) ? 'uploads/covers/' . $book['cover_image'] : null;
            out(['ok'=>true,'book'=>$book]);

        default:
            out(['ok'=>false,'msg'=>'Unknown action.']);
    }
} catch (Throwable $e) {
    out(['ok'=>false,'msg'=>'Server error: ' . db_error_text($e)]);
}
