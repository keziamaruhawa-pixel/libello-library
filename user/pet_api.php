<?php
/**
 * user/pet_api.php — API hewan peliharaan (JSON).
 * GET            : daftar hewan milik user + progres pertumbuhan (dari buku yang dibaca/dipinjam)
 * POST action=   : adopt | feed | play | sleep | pet | rename | release
 * Semua POST wajib membawa token CSRF (header X-CSRF-Token atau field csrf).
 *
 * v23: level hewan = progres membaca (lihat includes/pets.php). Interaksi makan/main/elus
 *      hanya mengubah kenyang & senang, tidak lagi mengubah level.
 */
require_once '../includes/auth_user.php';
require_once '../db.php';
require_once '../includes/pets.php';
header('Content-Type: application/json; charset=utf-8');

function out(array $a, int $code = 200): void { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }

$uid = (int)($_SESSION['user_id'] ?? 0);
if ($uid <= 0) out(['ok' => false, 'msg' => 'Please log in again.'], 401);

try {
    pets_ensure_schema($pdo);
    $prog = pets_progress($pdo, current_anggota_id($pdo));

    if ($_SERVER['REQUEST_METHOD'] === 'GET') out(['ok' => true, 'pets' => pets_list($pdo, $uid, $prog), 'progress' => $prog]);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(['ok' => false], 405);

    $tok = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? '');
    if (!is_string($tok) || !hash_equals(pets_csrf(), $tok)) out(['ok' => false, 'msg' => 'Session expired, please reload the page.'], 403);

    $action = (string)($_POST['action'] ?? '');
    $id     = (int)($_POST['id'] ?? 0);

    /* ── ADOPSI ── */
    if ($action === 'adopt') {
        $jenis = (string)($_POST['jenis'] ?? '');
        if (!in_array($jenis, pets_types(), true)) out(['ok' => false, 'msg' => 'Invalid pet type.'], 422);
        $warna = max(0, min(2, (int)($_POST['warna'] ?? 0)));
        $nama  = trim(preg_replace('/\s+/u', ' ', strip_tags((string)($_POST['nama'] ?? ''))));
        $nama  = mb_substr($nama, 0, 20);
        if ($nama === '') $nama = ucfirst($jenis);

        $cnt = $pdo->prepare("SELECT COUNT(*) FROM pets WHERE user_id = ?");
        $cnt->execute([$uid]);
        if ((int)$cnt->fetchColumn() >= PET_MAX) out(['ok' => false, 'msg' => 'Maximum of ' . PET_MAX . ' pets.'], 422);

        $pdo->prepare("INSERT INTO pets (user_id, nama, jenis, warna) VALUES (?, ?, ?, ?)")->execute([$uid, $nama, $jenis, $warna]);
        $row = pets_get($pdo, $uid, (int)$pdo->lastInsertId());
        out(['ok' => true, 'pet' => pets_out($row, $prog), 'progress' => $prog]);
    }

    $row = $id > 0 ? pets_get($pdo, $uid, $id) : null;
    if (!$row) out(['ok' => false, 'msg' => 'Pet not found.'], 404);
    $cur = pets_out($row, $prog);
    $k = $cur['kenyang']; $s = $cur['senang'];

    /* ── GANTI NAMA / LEPAS ── */
    if ($action === 'rename') {
        $nama = mb_substr(trim(preg_replace('/\s+/u', ' ', strip_tags((string)($_POST['nama'] ?? '')))), 0, 20);
        if ($nama === '') out(['ok' => false, 'msg' => 'Name cannot be empty.'], 422);
        $pdo->prepare("UPDATE pets SET nama = ? WHERE id = ? AND user_id = ?")->execute([$nama, $id, $uid]);
        $cur['nama'] = $nama;
        out(['ok' => true, 'pet' => $cur, 'progress' => $prog]);
    }
    if ($action === 'release') {
        $pdo->prepare("DELETE FROM pets WHERE id = ? AND user_id = ?")->execute([$id, $uid]);
        out(['ok' => true]);
    }

    /* ── INTERAKSI (mengubah kenyang & senang saja) ── */
    $col = null;
    if ($action === 'feed') {
        $since = $row['since_fed'];
        if ($since !== null && (int)$since < PET_COOLDOWN_FEED) out(['ok' => false, 'msg' => $cur['nama'] . ' is still chewing… wait a moment.', 'short' => 'chewing'], 429);
        if ($k >= 95) out(['ok' => false, 'msg' => $cur['nama'] . ' is already totally full.', 'short' => 'full!'], 422);
        $k = min(100, $k + 30); $s = min(100, $s + 3); $col = 'last_fed';
    } elseif ($action === 'play') {
        $since = $row['since_play'];
        if ($since !== null && (int)$since < PET_COOLDOWN_PLAY) out(['ok' => false, 'msg' => $cur['nama'] . ' is still tired, let them rest a bit.', 'short' => 'tired'], 429);
        if ($k < 15) out(['ok' => false, 'msg' => $cur['nama'] . ' is too hungry to play. Feed them first!', 'short' => 'hungry...'], 422);
        $s = min(100, $s + 20); $k = max(0, $k - 6); $col = 'last_played';
    } elseif ($action === 'sleep') {
        // v27: tidur — menambah senang, sedikit mengurangi kenyang. Cooldown disimpan di sesi (tanpa migrasi DB).
        $sk = 'pet_sleep_' . $id; $last = (int)($_SESSION[$sk] ?? 0);
        if ($last > 0 && (time() - $last) < PET_COOLDOWN_SLEEP) out(['ok' => false, 'msg' => $cur['nama'] . ' is still sleeping soundly… let them sleep.', 'short' => 'zzz'], 429);
        if ($k < 10) out(['ok' => false, 'msg' => $cur['nama'] . ' is too hungry to sleep well. Feed them first!', 'short' => 'hungry...'], 422);
        $s = min(100, $s + 12); $k = max(0, $k - 3); $_SESSION[$sk] = time(); $col = null;
    } elseif ($action === 'pet') {
        $since = $row['since_pet'];
        if ($since !== null && (int)$since < PET_COOLDOWN_PET) out(['ok' => false, 'msg' => '', 'short' => 'purr'], 429);
        $s = min(100, $s + 6); $col = 'last_pet';
    } else {
        out(['ok' => false, 'msg' => 'Unknown action.'], 400);
    }

    // $col berasal dari daftar tetap di atas (bukan input user)
    $setCol = $col ? ", $col = NOW()" : "";
    $pdo->prepare("UPDATE pets SET kenyang = ?, senang = ?, stat_at = NOW()$setCol WHERE id = ? AND user_id = ?")
        ->execute([$k, $s, $id, $uid]);

    out(['ok' => true, 'pet' => pets_out(pets_get($pdo, $uid, $id), $prog), 'progress' => $prog]);

} catch (Throwable $e) {
    out(['ok' => false, 'msg' => 'A server error occurred.'], 500);
}
