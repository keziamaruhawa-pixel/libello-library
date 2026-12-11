<?php
// Cegah dimuat dua kali (di macOS path beda huruf besar/kecil dianggap file berbeda oleh require_once)
if (!defined('LIBELLO_INC_PETS')) {
define('LIBELLO_INC_PETS', true);
/**
 * includes/pets.php — hewan peliharaan di "Ruang Tamu" dashboard user.
 * Tabel `pets` dibuat otomatis kalau belum ada (migration_v22.sql melakukan hal yang sama).
 *
 * v23 — PERTUMBUHAN DARI MEMBACA
 *   Level hewan (1–10) tidak lagi dari XP interaksi, tapi dari PROGRES MEMBACA user:
 *     buku unik yang pernah DIPINJAM atau ditandai SUDAH DIBACA  ÷  total buku di rak perpustakaan.
 *   Level 10 (maks.) HANYA tercapai kalau semua buku di rak sudah dibaca/dipinjam.
 *   Ukuran hewan ikut membesar mulus mengikuti progres, jadi tiap 1 buku terasa bedanya.
 *
 * Kondisi hewan (kenyang & senang) tidak di-update terus-menerus oleh cron:
 * nilai disimpan saat terakhir berinteraksi, lalu dikurangi sesuai lama waktu berlalu
 * setiap kali dibaca. Hewan tidak pernah mati — kalau lama ditinggal, ia hanya sedih & lapar.
 */
require_once __DIR__ . '/functions.php';

define('PET_MAX', 3);      // maksimal hewan per user
define('PET_MAX_LEVEL', 10);     // level tertinggi (butuh SEMUA buku di rak)
define('PET_KENYANG_DECAY', 3.0);    // poin per jam
define('PET_SENANG_DECAY', 2.5);    // poin per jam
define('PET_COOLDOWN_FEED', 20);     // detik
define('PET_COOLDOWN_PLAY', 12);
define('PET_COOLDOWN_PET', 4);
define('PET_COOLDOWN_SLEEP', 30);   // v27: detik antar tidur (disimpan di sesi, tanpa kolom DB baru)
define('PET_SIZE_MIN', 0.65);   // skala tubuh saat belum membaca apa-apa
define('PET_SIZE_MAX', 1.25);   // skala tubuh saat semua buku selesai

function pets_types(): array { return ['kucing', 'anjing', 'kelinci', 'hamster', 'burung']; }

function pets_ensure_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS `pets` (
      `id` INT NOT NULL AUTO_INCREMENT,
      `user_id` INT NOT NULL,
      `nama` VARCHAR(30) NOT NULL,
      `jenis` ENUM('kucing','anjing','kelinci','hamster','burung') NOT NULL DEFAULT 'kucing',
      `warna` TINYINT UNSIGNED NOT NULL DEFAULT 0,
      `kenyang` TINYINT UNSIGNED NOT NULL DEFAULT 80,
      `senang` TINYINT UNSIGNED NOT NULL DEFAULT 80,
      `xp` INT UNSIGNED NOT NULL DEFAULT 0,
      `stat_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      `last_fed` TIMESTAMP NULL DEFAULT NULL,
      `last_played` TIMESTAMP NULL DEFAULT NULL,
      `last_pet` TIMESTAMP NULL DEFAULT NULL,
      `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
      PRIMARY KEY (`id`),
      KEY `idx_pets_user` (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    $done = true;
}

function pets_csrf(): string {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['pet_csrf'])) $_SESSION['pet_csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['pet_csrf'];
}

/* ════════════════════════ PERTUMBUHAN (level dari membaca) ════════════════════════ */

/** Level 1..10 dari jumlah buku selesai ($done) terhadap total buku ($total). Level 10 hanya jika $done >= $total. */
function pets_level_of(int $done, int $total): int {
    if ($total <= 0 || $done <= 0) return 1;
    if ($done >= $total) return PET_MAX_LEVEL;
    return 1 + (int)floor((PET_MAX_LEVEL - 1) * $done / $total);      // paling tinggi 9 selama belum tamat
}

/** Nama tahap pertumbuhan. */
function pets_stage_of(int $level): string {
    if ($level >= PET_MAX_LEVEL) return 'Legend';
    if ($level >= 8) return 'Adult';
    if ($level >= 5) return 'Teen';
    if ($level >= 3) return 'Young';
    return 'Baby';
}

/** Rincian progres (level, ukuran, sisa buku ke level berikutnya) dari $done & $total. */
function pets_progress_info(int $done, int $total): array {
    $total = max(0, $total);
    $done  = max(0, min($done, $total));
    $level = pets_level_of($done, $total);
    $max   = PET_MAX_LEVEL;

    $nextAt = null; $toNext = 0; $levelPct = 100;
    if ($level < $max && $total > 0) {
        // Jumlah buku minimum agar level naik: ceil(L * total / 9), dibatasi sampai total (= level maks).
        $nextAt = min($total, (int)ceil($level * $total / ($max - 1)));
        $lo     = ($level <= 1) ? 0 : (int)ceil(($level - 1) * $total / ($max - 1));
        $span   = max(1, $nextAt - $lo);
        $levelPct = (int)max(0, min(100, round(($done - $lo) / $span * 100)));
        $toNext = max(1, $nextAt - $done);
    }
    $ratio = $total > 0 ? $done / $total : 0.0;
    return [
        'done'      => $done,
        'total'     => $total,
        'level'     => $level,
        'max_level' => $max,
        'stage'     => pets_stage_of($level),
        'complete'  => ($total > 0 && $done >= $total),
        'next_at'   => $nextAt,
        'next_level'=> $nextAt !== null ? pets_level_of($nextAt, $total) : null,
        'to_next'   => $toNext,
        'level_pct' => $levelPct,
        'ratio'     => round($ratio, 4),
        'growth'    => round(PET_SIZE_MIN + (PET_SIZE_MAX - PET_SIZE_MIN) * $ratio, 3),
    ];
}

/**
 * Progres membaca satu anggota: buku unik yang pernah DIPINJAM (tabel pinjam, status apa pun)
 * ATAU ditandai SUDAH DIBACA (tabel sudah_dibaca), dihitung hanya untuk buku yang masih ada di rak.
 */
function pets_progress(PDO $pdo, int $anggotaId): array {
    try { $total = (int)$pdo->query("SELECT COUNT(*) FROM buku")->fetchColumn(); }
    catch (Throwable $e) { $total = 0; }

    $done = 0;
    if ($anggotaId > 0 && $total > 0) {
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM buku b
                WHERE b.id IN (SELECT buku_id FROM pinjam WHERE anggota_id = ?)
                   OR b.id IN (SELECT buku_id FROM sudah_dibaca WHERE anggota_id = ?)");
            $st->execute([$anggotaId, $anggotaId]);
            $done = (int)$st->fetchColumn();
        } catch (Throwable $e) {
            // tabel sudah_dibaca belum dibuat (user belum pernah buka My Books) → hitung dari pinjaman saja
            try {
                $st = $pdo->prepare("SELECT COUNT(*) FROM buku b WHERE b.id IN (SELECT buku_id FROM pinjam WHERE anggota_id = ?)");
                $st->execute([$anggotaId]);
                $done = (int)$st->fetchColumn();
            } catch (Throwable $e2) { $done = 0; }
        }
    }
    return pets_progress_info($done, $total);
}

/* ════════════════════════ DATA HEWAN ════════════════════════ */

/** Ubah baris DB menjadi array siap-kirim: kenyang/senang dihitung ulang + level/ukuran dari progres membaca. */
function pets_out(array $r, array $prog): array {
    $hrs = max(0, (int)($r['el'] ?? 0)) / 3600;
    $k = (int)max(0, min(100, round((int)$r['kenyang'] - PET_KENYANG_DECAY * $hrs)));
    $s = (int)max(0, min(100, round((int)$r['senang']  - PET_SENANG_DECAY  * $hrs)));
    return [
        'id' => (int)$r['id'], 'nama' => (string)$r['nama'], 'jenis' => (string)$r['jenis'],
        'warna' => (int)$r['warna'], 'kenyang' => $k, 'senang' => $s,
        'level' => $prog['level'], 'max_level' => $prog['max_level'], 'stage' => $prog['stage'],
        'growth' => $prog['growth'], 'complete' => $prog['complete'],
    ];
}

define('PETS_SELECT', "SELECT p.*, TIMESTAMPDIFF(SECOND, p.stat_at, NOW()) AS el,
        TIMESTAMPDIFF(SECOND, p.last_fed, NOW())   AS since_fed,
        TIMESTAMPDIFF(SECOND, p.last_played, NOW()) AS since_play,
        TIMESTAMPDIFF(SECOND, p.last_pet, NOW())    AS since_pet
    FROM pets p");

function pets_list(PDO $pdo, int $userId, ?array $prog = null): array {
    if ($userId <= 0) return [];
    pets_ensure_schema($pdo);
    if ($prog === null) $prog = pets_progress($pdo, current_anggota_id($pdo));
    $st = $pdo->prepare(PETS_SELECT . " WHERE p.user_id = ? ORDER BY p.id ASC LIMIT " . PET_MAX);
    $st->execute([$userId]);
    return array_map(fn($r) => pets_out($r, $prog), $st->fetchAll());
}

function pets_get(PDO $pdo, int $userId, int $id): ?array {
    $st = $pdo->prepare(PETS_SELECT . " WHERE p.id = ? AND p.user_id = ?");
    $st->execute([$id, $userId]);
    $r = $st->fetch();
    return $r ?: null;
}

} // end guard LIBELLO_INC_PETS
