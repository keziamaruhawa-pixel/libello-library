<?php
/**
 * Hitung prefix relatif ke root proyek ('' , '../', '../../', ...).
 *
 * Cara lama membandingkan string path (SCRIPT_FILENAME vs realpath) dan GAGAL di macOS/XAMPP
 * bila huruf besar-kecil folder berbeda (mis. URL "libello_13" vs folder "Libello_13") atau
 * ada symlink -> kedalaman terhitung salah -> link jadi "localhost/logout.php" (404, halaman putih).
 *
 * Cara baru: naik folder demi folder dari skrip yang sedang jalan sampai ketemu db.php (penanda root).
 */
if (!function_exists('libello_root_prefix')) {
    function libello_root_prefix(): string {
        $file = $_SERVER['SCRIPT_FILENAME'] ?? '';
        $real = $file !== '' ? realpath($file) : false;
        $dir  = dirname($real !== false ? $real : ($file !== '' ? $file : __FILE__));
        $depth = 0;
        while (!is_file($dir . DIRECTORY_SEPARATOR . 'db.php')) {
            $parent = dirname($dir);
            if ($parent === $dir || $depth > 10) { // tidak ketemu -> fallback aman
                return '';
            }
            $dir = $parent;
            $depth++;
        }
        return str_repeat('../', $depth);
    }
}
