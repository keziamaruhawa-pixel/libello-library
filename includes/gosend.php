<?php
// Cegah dimuat dua kali (di macOS path beda huruf besar/kecil dianggap file berbeda oleh require_once)
if (!defined('LIBELLO_INC_GOSEND')) {
define('LIBELLO_INC_GOSEND', true);
/**
 * includes/gosend.php
 * Fitur "Kembalikan Buku via Kurir (GoSend / GrabExpress)" + pembayaran denda.
 *
 * ALUR (v20):
 *  1. USER mengajukan pengembalian di web, lalu memesan GoSend / GrabExpress SENDIRI
 *     lewat aplikasi Gojek / Grab dengan tujuan alamat perpustakaan.
 *  2. USER mengisi info pengiriman (no. pesanan / link lacak, screenshot) dan
 *     membayar denda keterlambatan (QRIS / transfer bank / e-wallet) + unggah bukti.
 *  3. ADMIN hanya: (a) konfirmasi uang denda sudah masuk, (b) konfirmasi buku sudah sampai
 *     di perpustakaan.  Pembayaran tunai di perpustakaan SUDAH DIHAPUS.
 *
 * Semua konfigurasi punya nilai default di sini. Untuk menimpa, cukup
 * define() konstanta yang sama di .env.php (sebelum file ini di-load).
 */

require_once __DIR__ . '/functions.php';

// ── KONFIGURASI ─────────────────────────────────────────────────────────────
// Alamat tujuan pengembalian (perpustakaan) — GANTI sesuai data asli
if (!defined('LIB_NAME'))    define('LIB_NAME', 'Libello Library');
if (!defined('LIB_ADDRESS')) define('LIB_ADDRESS', 'CHANGE: full library address');
if (!defined('LIB_PHONE'))   define('LIB_PHONE', '08xxxxxxxxxx');
if (!defined('QRIS_MERCHANT')) define('QRIS_MERCHANT', 'Pusat Penampungan Duit');
if (!defined('QRIS_NMID'))     define('QRIS_NMID', 'ID1026626870624');

// Tarif denda per hari terlambat (sama dengan fines.php & pinjam/index.php)
if (!defined('DENDA_PER_HARI')) define('DENDA_PER_HARI', 10000);

/** Layanan kurir yang boleh dipakai user (dipesan sendiri lewat aplikasinya). */
function gosend_courier_options(): array {
    return [
        'gosend' => ['label' => 'GoSend (Gojek)',    'icon' => '', 'app' => 'Gojek'],
        'grab'   => ['label' => 'GrabExpress (Grab)', 'icon' => '', 'app' => 'Grab'],
    ];
}

function gosend_courier_label(?string $k): string {
    $o = gosend_courier_options();
    return $k && isset($o[$k]) ? $o[$k]['label'] : '-';
}

/**
 * Metode pembayaran denda. Ganti nomor/rekening dengan data asli perpustakaan.
 * type: qris | bank | ewallet     (TIDAK ADA lagi "tunai di perpustakaan")
 */
function gosend_payment_methods(): array {
    return [
        'qris'    => ['type' => 'qris',    'label' => 'QRIS',                  'icon' => '', 'desc' => 'Scan with GoPay, OVO, DANA, ShopeePay, mobile banking, etc.'],
        'bca'     => ['type' => 'bank',    'label' => 'BCA Bank Transfer',     'icon' => '', 'desc' => 'Manual transfer', 'no' => '0000000000', 'an' => LIB_NAME],
        'bri'     => ['type' => 'bank',    'label' => 'BRI Bank Transfer',     'icon' => '', 'desc' => 'Manual transfer', 'no' => '0000000000', 'an' => LIB_NAME],
        'mandiri' => ['type' => 'bank',    'label' => 'Mandiri Bank Transfer', 'icon' => '', 'desc' => 'Manual transfer', 'no' => '0000000000', 'an' => LIB_NAME],
        'gopay'   => ['type' => 'ewallet', 'label' => 'GoPay',                 'icon' => '', 'desc' => 'Send to the library GoPay number', 'no' => LIB_PHONE, 'an' => LIB_NAME],
        'dana'    => ['type' => 'ewallet', 'label' => 'DANA',                  'icon' => '', 'desc' => 'Send to the library DANA number',  'no' => LIB_PHONE, 'an' => LIB_NAME],
    ];
}

/** Lokasi file gambar QRIS statis perpustakaan (taruh file di sini). */
function gosend_qris_file(): ?string {
    foreach (['png', 'jpg', 'jpeg', 'webp'] as $ext) {
        $p = __DIR__ . '/../uploads/payment/qris.' . $ext;
        if (is_file($p)) return 'uploads/payment/qris.' . $ext;
    }
    return null;
}

// ── SKEMA ───────────────────────────────────────────────────────────────────
function gs_column_exists(PDO $pdo, string $table, string $col): bool {
    $st = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $st->execute([$table, $col]);
    return (int)$st->fetchColumn() > 0;
}

function gosend_ensure_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;

    $pdo->exec("CREATE TABLE IF NOT EXISTS `gosend_return` (
      `id` INT NOT NULL AUTO_INCREMENT,
      `pinjam_id` INT NOT NULL,
      `anggota_id` INT NOT NULL,
      `pickup_name` VARCHAR(100) NOT NULL,
      `pickup_phone` VARCHAR(25) NOT NULL,
      `pickup_address` TEXT NOT NULL,
      `pickup_notes` VARCHAR(255) DEFAULT NULL,
      `pickup_date` DATE NOT NULL,
      `jarak` VARCHAR(20) DEFAULT NULL,
      `ongkir_est` INT NOT NULL DEFAULT 0,
      `booking_no` VARCHAR(50) DEFAULT NULL,
      `tracking_url` VARCHAR(255) DEFAULT NULL,
      `kurir_status` ENUM('mencari_driver','driver_menuju','buku_diambil','dalam_perjalanan','sampai','dibatalkan') NOT NULL DEFAULT 'mencari_driver',
      `status` ENUM('diajukan','dalam_pengiriman','diterima','dibatalkan') NOT NULL DEFAULT 'diajukan',
      `hari_telat` INT NOT NULL DEFAULT 0,
      `denda` INT NOT NULL DEFAULT 0,
      `payment_method` VARCHAR(20) DEFAULT NULL,
      `payment_status` ENUM('tidak_perlu','belum_dipilih','menunggu_bayar','menunggu_verifikasi','lunas') NOT NULL DEFAULT 'tidak_perlu',
      `payment_proof` VARCHAR(255) DEFAULT NULL,
      `paid_at` DATETIME DEFAULT NULL,
      `admin_note` VARCHAR(255) DEFAULT NULL,
      `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `received_at` DATETIME DEFAULT NULL,
      PRIMARY KEY (`id`),
      KEY `idx_pinjam` (`pinjam_id`),
      KEY `idx_anggota` (`anggota_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // v20: kolom baru — user memesan kurir sendiri
    $newCols = [
        'courier_service' => "VARCHAR(20) DEFAULT NULL",   // gosend | grab
        'courier_ref'     => "VARCHAR(255) DEFAULT NULL",  // no. pesanan / link lacak dari aplikasi
        'ship_proof'      => "VARCHAR(255) DEFAULT NULL",  // screenshot pesanan kurir
        'shipped_at'      => "DATETIME DEFAULT NULL",      // saat user menandai buku sudah dikirim
    ];
    foreach ($newCols as $c => $def) {
        try {
            if (!gs_column_exists($pdo, 'gosend_return', $c)) {
                $pdo->exec("ALTER TABLE `gosend_return` ADD COLUMN `$c` $def");
            }
        } catch (Throwable $e) {}
    }

    // Data lama: pembayaran "tunai" sudah dihapus → minta user pilih metode lain
    try {
        $pdo->exec("UPDATE gosend_return SET payment_method = NULL, payment_status = 'belum_dipilih'
                    WHERE payment_method = 'tunai' AND payment_status = 'menunggu_bayar'");
        $pdo->exec("UPDATE gosend_return SET courier_service = 'gosend' WHERE courier_service IS NULL");
    } catch (Throwable $e) {}

    // Tabel denda & reviews & sudah_dibaca sudah ada di perpus-6_full.sql; ini hanya jaga-jaga.
    $pdo->exec("CREATE TABLE IF NOT EXISTS `denda` (
      `id` int NOT NULL AUTO_INCREMENT,
      `pinjam_id` int NOT NULL,
      `jumlah_denda` decimal(10,2) NOT NULL,
      `status_bayar` enum('belum','lunas') DEFAULT 'belum',
      `tgl_bayar` datetime DEFAULT NULL,
      `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      UNIQUE KEY `unique_pinjam` (`pinjam_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    reviews_ensure_schema($pdo);
    $done = true;
}

// ── DENDA ───────────────────────────────────────────────────────────────────
/** Hari terlambat sampai $tglAcuan (Y-m-d). 0 jika belum lewat tenggat. */
function hitung_hari_telat(?string $tenggat, string $tglAcuan): int {
    if (empty($tenggat)) return 0;
    $a = new DateTime($tenggat);
    $b = new DateTime($tglAcuan);
    if ($b <= $a) return 0;
    return (int)$a->diff($b)->days;
}

function hitung_denda_gosend(int $hariTelat): int {
    return max(0, $hariTelat) * (int)DENDA_PER_HARI;
}

if (!function_exists('rupiah')) {
    function rupiah($n): string {
        return 'Rp ' . number_format((float)$n, 0, ',', '.');
    }
}

// ── LABEL STATUS ────────────────────────────────────────────────────────────
/**
 * Status pengiriman sekarang diisi USER (bukan kurir/admin).
 * Nilai enum lama dipertahankan supaya database lama tetap kompatibel:
 *   mencari_driver   → "Menunggu kamu kirim buku"
 *   dalam_perjalanan → "Buku dikirim, dalam perjalanan"
 *   sampai           → "Diterima perpustakaan" (dikonfirmasi admin)
 */
function gosend_kurir_label(string $s): array {
    $map = [
        'mencari_driver'   => ['Waiting for you to book a courier & ship the book', ''],
        'driver_menuju'    => ['Waiting for you to book a courier & ship the book', ''],
        'buku_diambil'     => ['Book picked up by courier',                    ''],
        'dalam_perjalanan' => ['Book shipped, on its way',        ''],
        'sampai'           => ['Received by the library',                 ''],
        'dibatalkan'       => ['Cancelled',                            ''],
    ];
    return $map[$s] ?? [$s, '•'];
}

/** Tahapan yang ditampilkan di timeline. */
function gosend_kurir_steps(): array {
    return ['mencari_driver', 'dalam_perjalanan', 'sampai'];
}

// ── UTIL ────────────────────────────────────────────────────────────────────
/** Ambil anggota_id dari username session (cara yang dipakai seluruh aplikasi). */
function gosend_anggota_id(PDO $pdo): int {
    $st = $pdo->prepare("SELECT id FROM anggota WHERE username = ?");
    $st->execute([$_SESSION['username'] ?? '']);
    return (int)($st->fetchColumn() ?: 0);
}

/** Batas ukuran bukti: 5 MB (browser juga mengecilkan foto otomatis sebelum dikirim). */
if (!defined('PROOF_MAX_BYTES')) define('PROOF_MAX_BYTES', 5 * 1024 * 1024);

/** Ubah "8M" / "512K" dari php.ini menjadi byte. */
function gs_ini_bytes(string $v): int {
    $v = trim($v);
    if ($v === '') return 0;
    $n = (float)$v;
    switch (strtolower(substr($v, -1))) {
        case 'g': $n *= 1024;   // no break
        case 'm': $n *= 1024;   // no break
        case 'k': $n *= 1024;
    }
    return (int)$n;
}

/**
 * Deteksi request yang DIBUANG PHP karena melebihi post_max_size.
 * Gejalanya: $_POST dan $_FILES kosong total -> dulu form diam saja ("tidak terkirim").
 * Return pesan error, atau null kalau aman.
 */
function gs_post_overflow_error(): ?string {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return null;
    $len = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    $max = gs_ini_bytes((string)ini_get('post_max_size'));
    if ($len > 0 && $max > 0 && $len > $max && empty($_POST) && empty($_FILES)) {
        return 'Photo is too large for the server (' . round($len / 1048576, 1) . ' MB, server limit ' . round($max / 1048576, 1) . ' MB). Choose a smaller photo or retake the screenshot.';
    }
    return null;
}

/** Pesan jelas untuk kode error upload bawaan PHP. */
function gs_upload_error_message(int $code): string {
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:  return 'File size exceeds the server limit (upload_max_filesize ' . ini_get('upload_max_filesize') . '). Choose a smaller photo.';
        case UPLOAD_ERR_PARTIAL:    return 'The file was only partially uploaded (connection lost). Please try again.';
        case UPLOAD_ERR_NO_FILE:    return 'Please choose an image file first.';
        case UPLOAD_ERR_NO_TMP_DIR: return 'The server temporary folder is missing (upload_tmp_dir). Contact the server admin.';
        case UPLOAD_ERR_CANT_WRITE: return 'The server failed to write the file to disk. Contact the server admin.';
        case UPLOAD_ERR_EXTENSION:  return 'Upload was stopped by a PHP extension on the server.';
        default:                    return 'Upload failed (code ' . $code . ').';
    }
}

/**
 * Simpan gambar bukti (JPG/PNG/WebP, maks 5 MB) ke uploads/payment_proof. Return nama file.
 * Format dicek dari ISI file (bukan dari nama/ekstensi), jadi aman.
 */
function gosend_save_image(array $f, string $prefix): string {
    if (empty($f)) throw new Exception('Please choose an image file first.');
    $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) throw new Exception(gs_upload_error_message($err));
    if (($f['size'] ?? 0) > PROOF_MAX_BYTES) throw new Exception('Maximum file size is ' . (PROOF_MAX_BYTES / 1048576) . ' MB.');
    if (!is_uploaded_file($f['tmp_name'])) throw new Exception('Invalid file. Please choose the photo again.');

    $info   = @getimagesize($f['tmp_name']);
    $extMap = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($extMap[$info[2]])) {
        throw new Exception('Format must be JPG, PNG, or WebP. (HEIC photos from iPhone: take a screenshot instead, or convert to JPG.)');
    }

    $dir = __DIR__ . '/../uploads/payment_proof/';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new Exception('The uploads/payment_proof folder could not be created. Create it manually and grant write permission (chmod 775).');
    }
    if (!is_writable($dir)) {
        @chmod($dir, 0775);
        if (!is_writable($dir)) throw new Exception('The uploads/payment_proof folder is not writable by the server. Grant write permission (chmod 775).');
    }

    $name = $prefix . '_' . time() . '_' . random_int(100, 999) . '.' . $extMap[$info[2]];
    if (!move_uploaded_file($f['tmp_name'], $dir . $name)) throw new Exception('Failed to save the file to uploads/payment_proof.');
    @chmod($dir . $name, 0644);
    return $name;
}

/**
 * Selesaikan pengembalian: dipanggil admin saat buku DITERIMA di perpustakaan.
 * Meniru pinjam/return.php (status, tgl_kembali, stok, hapus reminder)
 * + otomatis menandai buku "sudah dibaca" untuk anggota tsb.
 */
function gosend_finalize_return(PDO $pdo, array $gs): void {
    $st = $pdo->prepare("SELECT p.*, b.judul FROM pinjam p JOIN buku b ON b.id=p.buku_id WHERE p.id=?");
    $st->execute([$gs['pinjam_id']]);
    $p = $st->fetch();
    if (!$p) throw new RuntimeException('Loan record not found.');

    if ($p['status'] === 'dipinjam') {
        $pdo->prepare("UPDATE pinjam SET status='dikembalikan', tgl_kembali=? WHERE id=?")
            ->execute([$gs['pickup_date'], $gs['pinjam_id']]);
        $pdo->prepare("UPDATE buku SET stok = stok + 1 WHERE id=?")->execute([$p['buku_id']]);
        try {
            $pdo->prepare("DELETE FROM announcements WHERE anggota_id=? AND reminder_date IS NOT NULL AND isi LIKE ?")
                ->execute([$p['anggota_id'], '%' . $p['judul'] . '%']);
        } catch (Throwable $e) {}
    }
    mark_sudah_dibaca($pdo, (int)$p['anggota_id'], (int)$p['buku_id']);
}

} // end guard LIBELLO_INC_GOSEND
