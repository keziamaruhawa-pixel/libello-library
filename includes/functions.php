<?php
// Cegah dimuat dua kali (di macOS path beda huruf besar/kecil dianggap file berbeda oleh require_once)
if (!defined('LIBELLO_INC_FUNCTIONS')) {
define('LIBELLO_INC_FUNCTIONS', true);
function fetch_column_safe(PDO $pdo, string $sql, array $params = [], int $default = 0): int {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $value = $stmt->fetchColumn();
        return $value === false ? $default : (int)$value;
    } catch (Throwable $e) {
        return $default;
    }
}

function fetch_all_safe(PDO $pdo, string $sql, array $params = []): array {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        return is_array($rows) ? $rows : [];
    } catch (Throwable $e) {
        return [];
    }
}

/* ════════════════════════════════════════════════════════════════════════════
 *  RATING / ULASAN + PENANDA "SUDAH DIBACA"  (v20)
 * ════════════════════════════════════════════════════════════════════════════ */

/**
 * Pastikan tabel reviews / sudah_dibaca / mau_dibaca ada DAN kolom `id` reviews
 * benar-benar AUTO_INCREMENT + PRIMARY KEY (penyebab umum ulasan gagal disimpan
 * kalau tabel di-import tanpa AUTO_INCREMENT).
 */
function reviews_ensure_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;

    $pdo->exec("CREATE TABLE IF NOT EXISTS `reviews` (
      `id` int NOT NULL AUTO_INCREMENT,
      `user_id` int DEFAULT NULL,
      `buku_id` int DEFAULT NULL,
      `rating` int DEFAULT NULL,
      `komentar` text,
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `buku_id` (`buku_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `sudah_dibaca` (
      `id` int NOT NULL AUTO_INCREMENT,
      `anggota_id` int NOT NULL,
      `buku_id` int NOT NULL,
      `tgl_selesai` date DEFAULT NULL,
      `rating` tinyint DEFAULT NULL,
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uniq_anggota_buku` (`anggota_id`,`buku_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `mau_dibaca` (
      `id` int NOT NULL AUTO_INCREMENT,
      `anggota_id` int NOT NULL,
      `buku_id` int NOT NULL,
      `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `uniq_anggota_buku` (`anggota_id`,`buku_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Perbaiki tabel lama yang `id`-nya bukan AUTO_INCREMENT / tanpa PRIMARY KEY
    foreach (['reviews', 'sudah_dibaca', 'mau_dibaca'] as $tbl) {
        try {
            $st = $pdo->prepare("SELECT EXTRA, COLUMN_KEY FROM information_schema.COLUMNS
                                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'id'");
            $st->execute([$tbl]);
            $c = $st->fetch();
            if ($c && stripos((string)$c['EXTRA'], 'auto_increment') === false) {
                if ($c['COLUMN_KEY'] !== 'PRI') {
                    $pdo->exec("ALTER TABLE `$tbl` ADD PRIMARY KEY (`id`)");
                }
                $pdo->exec("ALTER TABLE `$tbl` MODIFY `id` INT NOT NULL AUTO_INCREMENT");
            }
        } catch (Throwable $e) {}
    }

    // Pastikan kolom penting reviews ada (kalau skema lama berbeda)
    foreach (['user_id' => 'INT DEFAULT NULL', 'buku_id' => 'INT DEFAULT NULL', 'rating' => 'INT DEFAULT NULL',
              'komentar' => 'TEXT', 'created_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP'] as $col => $def) {
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reviews' AND COLUMN_NAME = ?");
            $st->execute([$col]);
            if (!(int)$st->fetchColumn()) $pdo->exec("ALTER TABLE `reviews` ADD COLUMN `$col` $def");
        } catch (Throwable $e) {}
    }
    $done = true;
}

/**
 * Tandai buku "sudah dibaca" untuk anggota (idempotent, tidak menimpa rating yang sudah ada).
 * Dipanggil otomatis saat buku dikembalikan, atau manual oleh user.
 */
function mark_sudah_dibaca(PDO $pdo, int $anggota_id, int $buku_id): void {
    if ($anggota_id <= 0 || $buku_id <= 0) return;
    try {
        reviews_ensure_schema($pdo);
        $pdo->prepare("INSERT INTO sudah_dibaca (anggota_id, buku_id, tgl_selesai) VALUES (?,?,CURDATE())
                       ON DUPLICATE KEY UPDATE tgl_selesai = COALESCE(tgl_selesai, CURDATE())")
            ->execute([$anggota_id, $buku_id]);
        $pdo->prepare("DELETE FROM mau_dibaca WHERE anggota_id = ? AND buku_id = ?")->execute([$anggota_id, $buku_id]);
    } catch (Throwable $e) {}
}

/** Anggota.id berdasarkan session username; fallback lewat users.id → users.username. */
function current_anggota_id(PDO $pdo): int {
    $uname = $_SESSION['username'] ?? '';
    if ($uname === '' && !empty($_SESSION['user_id'])) {
        $st = $pdo->prepare("SELECT username FROM users WHERE id = ?");
        $st->execute([(int)$_SESSION['user_id']]);
        $uname = (string)($st->fetchColumn() ?: '');
    }
    if ($uname === '') return 0;
    $st = $pdo->prepare("SELECT id FROM anggota WHERE username = ? LIMIT 1");
    $st->execute([$uname]);
    return (int)($st->fetchColumn() ?: 0);
}

/** users.id untuk session (kolom reviews.user_id mengacu ke users.id). */
function current_user_id(PDO $pdo): int {
    if (!empty($_SESSION['user_id'])) return (int)$_SESSION['user_id'];
    $uname = $_SESSION['username'] ?? '';
    if ($uname === '') return 0;
    $st = $pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
    $st->execute([$uname]);
    return (int)($st->fetchColumn() ?: 0);
}

/**
 * Cek apakah sebuah kolom ada di tabel (kompatibel MySQL 8 & MariaDB —
 * "ADD COLUMN IF NOT EXISTS" hanya jalan di MariaDB, jadi jangan dipakai).
 */
function db_column_exists(PDO $pdo, string $table, string $column): bool {
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
        $st->execute([$table, $column]);
        return (int)$st->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

/** Tambah kolom kalau belum ada. Return true kalau kolom ada setelah proses. */
function db_add_column(PDO $pdo, string $table, string $column, string $definition): bool {
    if (db_column_exists($pdo, $table, $column)) return true;
    try {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    } catch (Throwable $e) { /* mungkin tidak punya hak ALTER */ }
    return db_column_exists($pdo, $table, $column);
}

/**
 * Pastikan kolom `id` sebuah tabel PRIMARY KEY + AUTO_INCREMENT.
 * Penyebab klasik "tidak bisa add data / data tidak masuk" adalah tabel yang
 * di-import tanpa AUTO_INCREMENT, sehingga INSERT gagal / id selalu 0.
 */
function db_ensure_auto_increment(PDO $pdo, string $table): void {
    try {
        $st = $pdo->prepare("SELECT EXTRA, COLUMN_KEY FROM information_schema.COLUMNS
                             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'id'");
        $st->execute([$table]);
        $c = $st->fetch();
        if ($c && stripos((string)$c['EXTRA'], 'auto_increment') === false) {
            if ($c['COLUMN_KEY'] !== 'PRI') {
                $pdo->exec("ALTER TABLE `$table` ADD PRIMARY KEY (`id`)");
            }
            $pdo->exec("ALTER TABLE `$table` MODIFY `id` INT NOT NULL AUTO_INCREMENT");
        }
    } catch (Throwable $e) {}
}

/** Pastikan kolom `sinopsis` ada di tabel `buku` (aman dipanggil berulang). Return true kalau ada. */
function buku_ensure_sinopsis(PDO $pdo): bool {
    static $ok = null;
    if ($ok !== null) return $ok;
    return $ok = db_add_column($pdo, 'buku', 'sinopsis', 'TEXT NULL');
}

/** Pastikan tabel buku siap dipakai untuk INSERT/UPDATE dari admin. */
function buku_ensure_schema(PDO $pdo): bool {
    db_ensure_auto_increment($pdo, 'buku');
    db_ensure_auto_increment($pdo, 'kategori');
    return buku_ensure_sinopsis($pdo);
}

/** Pastikan tabel announcements siap dipakai (kolom lengkap + AUTO_INCREMENT). */
function announcements_ensure_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $done = true;
    db_ensure_auto_increment($pdo, 'announcements');
    db_add_column($pdo, 'announcements', 'judul', 'VARCHAR(200) NULL');
    db_add_column($pdo, 'announcements', 'isi', 'TEXT NULL');
    db_add_column($pdo, 'announcements', 'foto', 'VARCHAR(255) NULL');
    db_add_column($pdo, 'announcements', 'reminder_date', 'DATE NULL');
    db_add_column($pdo, 'announcements', 'anggota_id', 'INT NULL');
}

/** Potong teks tanpa bergantung pada ekstensi mbstring. */
function safe_substr(string $text, int $max): string {
    return function_exists('mb_substr') ? mb_substr($text, 0, $max) : substr($text, 0, $max);
}

/**
 * Deteksi POST yang "hilang" karena file terlalu besar (melebihi post_max_size).
 * Kalau itu terjadi $_POST dan $_FILES kosong sama sekali, sehingga form
 * tampak "tidak bisa disimpan". Return pesan error atau null.
 */
function post_overflow_message(): ?string {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES)
        && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        return 'Data/photo size is too large (server limit: ' . ini_get('post_max_size')
             . '). Reduce the photo size and try again.';
    }
    return null;
}

/** Terjemahkan kode error upload PHP ke pesan yang bisa dibaca. */
function upload_error_message(int $code): string {
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE: return 'Photo size exceeds the server limit (' . ini_get('upload_max_filesize') . ').';
        case UPLOAD_ERR_PARTIAL:   return 'The photo was only partially uploaded, please try again.';
        case UPLOAD_ERR_NO_TMP_DIR:return 'The temporary upload folder is missing on the server.';
        case UPLOAD_ERR_CANT_WRITE:return 'The server failed to write the photo file.';
        default:                   return 'Photo upload failed (code ' . $code . ').';
    }
}

/**
 * Simpan satu file gambar ke folder tujuan.
 * Return [nama_file|null, pesan_error|null].
 */
function save_uploaded_image(array $file, string $dir, string $prefix, int $maxBytes = 5242880): array {
    if (empty($file['name'])) return [null, null];
    if ($file['error'] !== UPLOAD_ERR_OK) return [null, upload_error_message((int)$file['error'])];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
        return [null, 'Invalid photo format. Use JPG, PNG, GIF, or WEBP.'];
    }
    if ($file['size'] > $maxBytes) return [null, 'Maximum photo size is ' . round($maxBytes / 1048576) . 'MB.'];
    if (@getimagesize($file['tmp_name']) === false) return [null, 'The uploaded file is not a valid image.'];
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) return [null, 'The upload folder could not be created on the server.'];
    $name = $prefix . time() . '_' . mt_rand(100, 999) . '.' . $ext;
    if (!@move_uploaded_file($file['tmp_name'], rtrim($dir, '/') . '/' . $name)) {
        return [null, 'Failed to save the photo to the server (check write permission on the uploads folder).'];
    }
    return [$name, null];
}

/** Pesan error DB: detail hanya saat APP_DEBUG aktif. */
function db_error_text(Throwable $e): string {
    return (defined('APP_DEBUG') && APP_DEBUG) ? $e->getMessage() : 'A database error occurred.';
}

} // end guard LIBELLO_INC_FUNCTIONS
