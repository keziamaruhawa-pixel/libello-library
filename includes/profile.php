<?php
/**
 * includes/profile.php — Helper functions, schema management, statistics,
 * badges, levels, and permanent image handling for My Profile.
 */

if (!function_exists('pf_h')) {
    function pf_h($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('safe_substr')) {
    function safe_substr(string $str, int $maxLength): string
    {
        if (function_exists('mb_substr')) {
            return mb_substr($str, 0, $maxLength, 'UTF-8');
        }
        return substr($str, 0, $maxLength);
    }
}

if (!function_exists('post_overflow_message')) {
    function post_overflow_message(): ?string
    {
        if (
            $_SERVER['REQUEST_METHOD'] === 'POST' &&
            empty($_POST) &&
            empty($_FILES) &&
            isset($_SERVER['CONTENT_LENGTH']) &&
            (int)$_SERVER['CONTENT_LENGTH'] > 0
        ) {
            return 'The uploaded file exceeds the maximum server limit (8 MB). Please choose a smaller image.';
        }
        return null;
    }
}

if (!function_exists('fetch_all_safe')) {
    function fetch_all_safe(PDO $pdo, string $sql, array $params = []): array
    {
        try {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('db_error_text')) {
    function db_error_text(Throwable $e): string
    {
        return (defined('APP_DEBUG') && APP_DEBUG)
            ? $e->getMessage()
            : 'A database error occurred while processing your request.';
    }
}

if (!function_exists('current_user_id')) {
    function current_user_id(PDO $pdo): int
    {
        if (!empty($_SESSION['user_id'])) {
            return (int)$_SESSION['user_id'];
        }
        if (!empty($_SESSION['username'])) {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
            $stmt->execute([$_SESSION['username']]);
            $id = (int)$stmt->fetchColumn();
            if ($id > 0) {
                $_SESSION['user_id'] = $id;
                return $id;
            }
        }
        return 0;
    }
}

function profile_csrf(): string
{
    if (empty($_SESSION['pf_csrf'])) {
        $_SESSION['pf_csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['pf_csrf'];
}

function profile_csrf_ok(): bool
{
    $token = (string)($_POST['csrf'] ?? '');
    return $token !== '' && !empty($_SESSION['pf_csrf']) && hash_equals($_SESSION['pf_csrf'], $token);
}

/**
 * Ensures required profile columns and supporting tables exist in the database.
 */
function profile_ensure_schema(PDO $pdo): void
{
    $columns = [
        'bio'           => "TEXT NULL",
        'avatar'        => "MEDIUMTEXT NULL",
        'banner'        => "MEDIUMTEXT NULL",
        'banner_pos'    => "INT NOT NULL DEFAULT 50",
        'banner_preset' => "VARCHAR(32) NOT NULL DEFAULT 'library'",
        'avatar_frame'  => "VARCHAR(32) NOT NULL DEFAULT 'classic'",
        'status_emoji'  => "VARCHAR(16) NOT NULL DEFAULT ''",
        'status_text'   => "VARCHAR(100) NOT NULL DEFAULT ''",
        'fav_quote'     => "VARCHAR(255) NOT NULL DEFAULT ''",
        'quote_by'      => "VARCHAR(80) NOT NULL DEFAULT ''",
        'reading_goal'  => "INT NOT NULL DEFAULT 12",
        'pinned_badges' => "VARCHAR(120) NOT NULL DEFAULT ''",
    ];

    foreach ($columns as $col => $definition) {
        try {
            $check = $pdo->query("SHOW COLUMNS FROM `users` LIKE " . $pdo->quote($col))->fetch();
            if (!$check) {
                $pdo->exec("ALTER TABLE `users` ADD COLUMN `{$col}` {$definition}");
            }
        } catch (Throwable $e) {
            // Ignore if column already exists
        }
    }

    // Widen legacy VARCHAR avatar/banner columns to MEDIUMTEXT for permanent Data URI storage
    try {
        $pdo->exec("ALTER TABLE `users` MODIFY COLUMN `avatar` MEDIUMTEXT NULL, MODIFY COLUMN `banner` MEDIUMTEXT NULL");
    } catch (Throwable $e) {
        // Ignore if already MEDIUMTEXT
    }

    try {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `favorit_buku` (
                `id` INT NOT NULL AUTO_INCREMENT,
                `user_id` INT NOT NULL,
                `buku_id` INT NOT NULL,
                `urutan` INT NOT NULL DEFAULT 1,
                PRIMARY KEY (`id`),
                KEY `idx_user_fav` (`user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    } catch (Throwable $e) {
        // Ignore if table already exists
    }
}

function profile_get_user(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    return array_merge([
        'id'            => $userId,
        'nama'          => '',
        'username'      => 'reader',
        'email'         => '',
        'no_hp'         => '',
        'bio'           => '',
        'avatar'        => '',
        'banner'        => '',
        'banner_pos'    => 50,
        'banner_preset' => 'library',
        'avatar_frame'  => 'classic',
        'status_emoji'  => '',
        'status_text'   => '',
        'fav_quote'     => '',
        'quote_by'      => '',
        'reading_goal'  => 12,
        'pinned_badges' => '',
        'created_at'    => date('Y-m-d H:i:s'),
    ], $row);
}

function profile_initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    if (!$parts || $parts[0] === '') {
        return 'R';
    }
    $first = mb_substr($parts[0], 0, 1, 'UTF-8');
    $second = isset($parts[1]) ? mb_substr($parts[1], 0, 1, 'UTF-8') : '';
    return mb_strtoupper($first . $second, 'UTF-8');
}

/**
 * Resolves an avatar or banner value to a usable URL or Base64 Data URI.
 * Returns an empty string if a legacy local file was wiped during container redeployment.
 */
function profile_url(?string $value, string $root = '../'): string
{
    $value = trim((string)$value);
    if ($value === '') {
        return '';
    }

    if (strpos($value, 'data:image/') === 0 || preg_match('#^https?://#i', $value)) {
        return $value;
    }

    $relativePath = ltrim($value, '/');
    if (strpos($relativePath, 'uploads/') !== 0) {
        $relativePath = 'uploads/profiles/' . $relativePath;
    }

    $absolutePath = __DIR__ . '/../' . $relativePath;
    if (!file_exists($absolutePath)) {
        return '';
    }

    return $root . $relativePath;
}

/**
 * Removes legacy local image files safely without touching Base64 Data URIs.
 */
function profile_delete_file(?string $value): void
{
    $value = trim((string)$value);
    if ($value === '' || strpos($value, 'data:') === 0 || preg_match('#^https?://#i', $value)) {
        return;
    }

    $relativePath = ltrim($value, '/');
    if (strpos($relativePath, 'uploads/') !== 0) {
        $relativePath = 'uploads/profiles/' . $relativePath;
    }

    $absolutePath = __DIR__ . '/../' . $relativePath;
    if (is_file($absolutePath)) {
        @unlink($absolutePath);
    }
}

/**
 * Encodes an uploaded image into a compressed Base64 Data URI for permanent DB storage.
 */
function profile_save_image(array $file, string $type, int $userId, ?string $oldValue = null): array
{
    if (empty($file) || !isset($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return [null, 'No image file received or upload failed.'];
    }
    if (($file['size'] ?? 0) > 6 * 1024 * 1024) {
        return [null, 'Image is too large (maximum 6 MB).'];
    }

    $raw = @file_get_contents($file['tmp_name']);
    if ($raw === false) {
        return [null, 'Failed to read the uploaded image.'];
    }

    $info = @getimagesizefromstring($raw);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
        return [null, 'Invalid image format. Please upload a JPG, PNG, or WEBP image.'];
    }

    if (function_exists('imagecreatefromstring')) {
        $src = @imagecreatefromstring($raw);
        if ($src) {
            $width  = imagesx($src);
            $height = imagesy($src);
            $maxW   = ($type === 'avatar') ? 360 : 1280;
            $maxH   = ($type === 'avatar') ? 360 : 540;

            $scale     = min(1.0, $maxW / max(1, $width), $maxH / max(1, $height));
            $newWidth  = max(1, (int)round($width * $scale));
            $newHeight = max(1, (int)round($height * $scale));

            $dst   = imagecreatetruecolor($newWidth, $newHeight);
            $white = imagecolorallocate($dst, 255, 255, 255);
            imagefill($dst, 0, 0, $white);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

            ob_start();
            imagejpeg($dst, null, ($type === 'avatar') ? 85 : 82);
            $jpegData = ob_get_clean();

            imagedestroy($src);
            imagedestroy($dst);

            if ($jpegData !== false && $jpegData !== '') {
                profile_delete_file($oldValue);
                return ['data:image/jpeg;base64,' . base64_encode($jpegData), null];
            }
        }
    }

    profile_delete_file($oldValue);
    $mime = $info['mime'] ?? 'image/jpeg';
    return ['data:' . $mime . ';base64,' . base64_encode($raw), null];
}

function profile_presets(): array
{
    return [
        'library'   => ['Quiet Library', 'linear-gradient(135deg, #3F1628 0%, #5E233C 55%, #886945 100%)', 'spines'],
        'velvet'    => ['Burgundy Velvet', 'linear-gradient(135deg, #2d0f1d 0%, #6d2644 60%, #a34b6d 100%)', 'stars'],
        'parchment' => ['Warm Parchment', 'linear-gradient(135deg, #6e5233 0%, #9b7a52 55%, #c9b38c 100%)', 'lines'],
        'sage'      => ['Botanical Sage', 'linear-gradient(135deg, #2f3828 0%, #525844 58%, #858d70 100%)', 'dots'],
        'midnight'  => ['Midnight Study', 'linear-gradient(135deg, #1b1d36 0%, #372d54 55%, #69486b 100%)', 'stars'],
        'autumn'    => ['Autumn Tea', 'linear-gradient(135deg, #59261b 0%, #8c462b 55%, #c48449 100%)', 'grid'],
        'rosewood'  => ['Rosewood', 'linear-gradient(135deg, #4a1c2e 0%, #7d364d 55%, #b57484 100%)', 'dots'],
        'brass'     => ['Antique Brass', 'linear-gradient(135deg, #3b2b1a 0%, #6b5030 55%, #a38252 100%)', 'spines'],
    ];
}

function profile_frames(): array
{
    return [
        'classic' => ['Classic Ivory', 1],
        'gold'    => ['Gilded Brass', 2],
        'rose'    => ['Velvet Rose', 3],
        'laurel'  => ['Sage Laurel', 5],
        'aurora'  => ['Prism Aurora', 8],
        'legend'  => ['Grand Archivist', 12],
    ];
}

function profile_goal_info(int $done, int $goal): array
{
    $goal       = max(1, $goal);
    $year       = (int)date('Y');
    $pct        = min(100, (int)round(($done / $goal) * 100));
    $remaining  = max(0, $goal - $done);
    $monthsLeft = max(1, 13 - (int)date('n'));
    $perMonth   = $remaining > 0 ? round($remaining / $monthsLeft, 1) : 0;

    return [
        'year'      => $year,
        'done'      => $done,
        'goal'      => $goal,
        'pct'       => $pct,
        'remaining' => $remaining,
        'per_month' => $perMonth,
        'reached'   => $done >= $goal,
    ];
}

function profile_archetype(array $genres): array
{
    if (empty($genres)) {
        return ['explorer', 'Curious Wanderer', 'Still sampling shelves and discovering what draws you in.'];
    }
    $top = strtolower((string)($genres[0]['nama'] ?? ''));
    if (strpos($top, 'fiksi') !== false || strpos($top, 'fiction') !== false || strpos($top, 'fantasy') !== false) {
        return ['dreamer', 'Story Weaver', 'Drawn to rich worlds, vivid characters, and late-night chapters.'];
    }
    if (strpos($top, 'sains') !== false || strpos($top, 'tech') !== false || strpos($top, 'komputer') !== false) {
        return ['scholar', 'Systems Thinker', 'Always connecting ideas, patterns, and practical knowledge.'];
    }
    if (strpos($top, 'sejarah') !== false || strpos($top, 'history') !== false || strpos($top, 'filsafat') !== false) {
        return ['archivist', 'Lore Keeper', 'Fascinated by timelines, human thought, and enduring classics.'];
    }
    return ['curator', 'Eclectic Curator', 'Balances thoughtful non-fiction with captivating stories across shelves.'];
}

function profile_heat_grid(array $activityCounts): array
{
    $today     = new DateTimeImmutable('today');
    $dow       = (int)$today->format('N');
    $endOfWeek = $today->modify('+' . (7 - $dow) . ' days');
    $start     = $endOfWeek->modify('-25 weeks')->modify('-6 days');

    $grid = [];
    $max  = 1;

    for ($w = 0; $w < 26; $w++) {
        $col = [];
        for ($d = 0; $d < 7; $d++) {
            $day    = $start->modify('+' . ($w * 7 + $d) . ' days');
            $key    = $day->format('Y-m-d');
            $future = $day > $today;
            $count  = $future ? 0 : (int)($activityCounts[$key] ?? 0);
            if ($count > $max) {
                $max = $count;
            }
            $col[] = [
                'date'   => $key,
                'label'  => $day->format('M j, Y'),
                'c'      => $count,
                'future' => $future,
            ];
        }
        $grid[] = $col;
    }

    return ['grid' => $grid, 'max' => $max];
}

function profile_overview(PDO $pdo, array $user): array
{
    $uid      = (int)$user['id'];
    $username = (string)($user['username'] ?? '');

    $aid = 0;
    try {
        $stmtA = $pdo->prepare("SELECT id FROM anggota WHERE LOWER(username) = LOWER(?) LIMIT 1");
        $stmtA->execute([$username]);
        $aid = (int)$stmtA->fetchColumn();
    } catch (Throwable $e) {
        $aid = 0;
    }
    // JANGAN fallback ke users.id: id users dan id anggota berbeda, nanti mengambil pinjaman orang lain.

    $totalLoans    = 0;
    $returnedCount = 0;
    $yearDone      = 0;
    $reviewsCount  = 0;
    $genres        = [];
    $heat          = [];

    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM pinjam WHERE anggota_id = ?");
        $stmt->execute([$aid]);
        $totalLoans = (int)$stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM pinjam WHERE anggota_id = ? AND status = 'dikembalikan'");
        $stmt->execute([$aid]);
        $returnedCount = (int)$stmt->fetchColumn();

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM pinjam WHERE anggota_id = ? AND status = 'dikembalikan' AND YEAR(COALESCE(tgl_kembali, tgl_pinjam)) = YEAR(CURDATE())");
        $stmt->execute([$aid]);
        $yearDone = (int)$stmt->fetchColumn();

        $genres = fetch_all_safe($pdo, "
            SELECT k.nama, COUNT(*) AS c
            FROM pinjam p
            JOIN buku b ON b.id = p.buku_id
            JOIN kategori k ON k.id = b.kategori_id
            WHERE p.anggota_id = ?
            GROUP BY k.id, k.nama
            ORDER BY c DESC
        ", [$aid]);

        $loanDates = fetch_all_safe($pdo, "
            SELECT DATE(tgl_pinjam) AS d, COUNT(*) AS c
            FROM pinjam
            WHERE anggota_id = ? AND tgl_pinjam >= DATE_SUB(CURDATE(), INTERVAL 190 DAY)
            GROUP BY DATE(tgl_pinjam)
        ", [$aid]);
        foreach ($loanDates as $r) {
            if (!empty($r['d'])) {
                $heat[$r['d']] = ($heat[$r['d']] ?? 0) + (int)$r['c'];
            }
        }
    } catch (Throwable $e) {
        // Fallback safely
    }

    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM sudah_dibaca WHERE user_id = ?");
        $stmt->execute([$uid]);
        $markedRead = (int)$stmt->fetchColumn();
        $readTotal  = max($returnedCount, $markedRead);
        if ($yearDone === 0 && $markedRead > 0) {
            $yearDone = $markedRead;
        }
    } catch (Throwable $e) {
        $readTotal = $returnedCount;
    }

    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM reviews WHERE user_id = ?");
        $stmt->execute([$uid]);
        $reviewsCount = (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        $reviewsCount = 0;
    }

    try {
        $loginDates = fetch_all_safe($pdo, "
            SELECT DATE(login_time) AS d, COUNT(*) AS c
            FROM login_history
            WHERE LOWER(username) = LOWER(?) AND login_time >= DATE_SUB(CURDATE(), INTERVAL 190 DAY)
            GROUP BY DATE(login_time)
        ", [$username]);
        foreach ($loginDates as $r) {
            if (!empty($r['d'])) {
                $heat[$r['d']] = ($heat[$r['d']] ?? 0) + (int)$r['c'];
            }
        }
    } catch (Throwable $e) {
        // Ignore
    }

    $activeDays    = count($heat);
    $currentStreak = 0;
    $cursor        = new DateTimeImmutable('today');
    if (empty($heat[$cursor->format('Y-m-d')])) {
        $cursor = $cursor->modify('-1 day');
    }
    while (!empty($heat[$cursor->format('Y-m-d')])) {
        $currentStreak++;
        $cursor = $cursor->modify('-1 day');
    }

    $longestStreak = $currentStreak;
    $sortedDays    = array_keys($heat);
    sort($sortedDays);
    $run    = 0;
    $prevTs = null;
    foreach ($sortedDays as $dayStr) {
        $ts = strtotime($dayStr);
        if ($prevTs !== null && ($ts - $prevTs) === 86400) {
            $run++;
        } else {
            $run = 1;
        }
        if ($run > $longestStreak) {
            $longestStreak = $run;
        }
        $prevTs = $ts;
    }

    $xp     = ($readTotal * 25) + ($totalLoans * 10) + ($reviewsCount * 15) + ($activeDays * 4);
    $levels = [
        [1, 0, 'Newcomer'],
        [2, 30, 'Page Turner'],
        [3, 80, 'Bookworm'],
        [4, 160, 'Chapter Seeker'],
        [5, 280, 'Shelf Explorer'],
        [6, 430, 'Literary Regular'],
        [7, 620, 'Lore Collector'],
        [8, 860, 'Master Reader'],
        [9, 1150, 'Library Sage'],
        [10, 1500, 'Grand Archivist'],
    ];

    $curLv  = $levels[0];
    $nextLv = $levels[1];
    foreach ($levels as $idx => $lvl) {
        if ($xp >= $lvl[1]) {
            $curLv  = $lvl;
            $nextLv = $levels[$idx + 1] ?? null;
        }
    }

    $isMax = ($nextLv === null);
    if ($isMax) {
        $pct       = 100;
        $toNext    = 0;
        $nextTitle = $curLv[2];
    } else {
        $span      = max(1, $nextLv[1] - $curLv[1]);
        $pct       = min(100, max(4, (int)round((($xp - $curLv[1]) / $span) * 100)));
        $toNext    = max(0, $nextLv[1] - $xp);
        $nextTitle = $nextLv[2];
    }

    $memberSince = !empty($user['created_at'])
        ? date('M Y', strtotime((string)$user['created_at']))
        : date('M Y');

    $badges = [
        ['key' => 'first_borrow', 'name' => 'First Borrow', 'desc' => 'Borrow your first book', 'cur' => min(1, $totalLoans), 'goal' => 1, 'got' => $totalLoans >= 1],
        ['key' => 'bookworm_5', 'name' => 'Bookworm', 'desc' => 'Finish reading 5 books', 'cur' => min(5, $readTotal), 'goal' => 5, 'got' => $readTotal >= 5],
        ['key' => 'scholar_15', 'name' => 'Avid Scholar', 'desc' => 'Finish reading 15 books', 'cur' => min(15, $readTotal), 'goal' => 15, 'got' => $readTotal >= 15],
        ['key' => 'critic_1', 'name' => 'First Review', 'desc' => 'Write your first book review', 'cur' => min(1, $reviewsCount), 'goal' => 1, 'got' => $reviewsCount >= 1],
        ['key' => 'critic_5', 'name' => 'Thoughtful Critic', 'desc' => 'Write 5 book reviews', 'cur' => min(5, $reviewsCount), 'goal' => 5, 'got' => $reviewsCount >= 5],
        ['key' => 'streak_3', 'name' => '3-Day Streak', 'desc' => 'Stay active 3 days in a row', 'cur' => min(3, $longestStreak), 'goal' => 3, 'got' => $longestStreak >= 3],
        ['key' => 'streak_7', 'name' => 'Weekly Habit', 'desc' => 'Stay active 7 days in a row', 'cur' => min(7, $longestStreak), 'goal' => 7, 'got' => $longestStreak >= 7],
        ['key' => 'explorer_3', 'name' => 'Genre Explorer', 'desc' => 'Read across 3 categories', 'cur' => min(3, count($genres)), 'goal' => 3, 'got' => count($genres) >= 3],
    ];

    return [
        'aid' => $aid,
        's'   => [
            'member_since' => $memberSince,
            'read'         => $readTotal,
            'year_done'    => $yearDone,
            'reviews'      => $reviewsCount,
            'genres'       => $genres,
            'heat'         => $heat,
            'streak'       => [
                'current'     => $currentStreak,
                'longest'     => $longestStreak,
                'active_days' => $activeDays,
            ],
        ],
        'lv' => [
            'level'      => $curLv[0],
            'title'      => $curLv[2],
            'xp'         => $xp,
            'pct'        => $pct,
            'to_next'    => $toNext,
            'next_title' => $nextTitle,
            'max'        => $isMax,
        ],
        'badges' => $badges,
    ];
}

/* ════════════════════════ SISI ADMIN ════════════════════════ */

if (!function_exists('profile_admin_card')) {

/** Ringkasan profil member untuk halaman admin (kartu member & detail member). */
function profile_admin_card(PDO $pdo, array $u, string $root = '../'): array
{
    $u   = profile_get_user($pdo, (int)$u['id']) ?: $u;
    $o   = profile_overview($pdo, $u);
    $s   = $o['s'];
    $lv  = $o['lv'];
    $frames  = profile_frames();
    $presets = profile_presets();

    $frame  = (isset($frames[$u['avatar_frame']]) && $lv['level'] >= $frames[$u['avatar_frame']][1]) ? $u['avatar_frame'] : 'classic';
    $preset = isset($presets[$u['banner_preset']]) ? $u['banner_preset'] : 'library';
    $name   = trim((string)($u['nama'] ?? '')) !== '' ? (string)$u['nama'] : (string)$u['username'];

    $last = fetch_all_safe($pdo, "SELECT MAX(login_time) AS t FROM login_history WHERE user_id = ? AND (role IS NULL OR role = 'user')", [(int)$u['id']]);

    return [
        'user'       => $u,
        'aid'        => $o['aid'],
        's'          => $s,
        'xp'         => $lv['xp'],
        'lv'         => $lv,
        'name'       => $name,
        'initials'   => profile_initials($name),
        'frame'      => $frame,
        'gradient'   => $presets[$preset][1],
        'avatar_url' => profile_url($u['avatar'] ?? '', $root),
        'banner_url' => profile_url($u['banner'] ?? '', $root),
        'banner_pos' => max(0, min(100, (int)($u['banner_pos'] ?? 50))),
        'badges'     => $o['badges'],
        'goal'       => profile_goal_info((int)$s['year_done'], (int)($u['reading_goal'] ?? 12)),
        'arche'      => profile_archetype($s['genres']),
        'last_login' => $last[0]['t'] ?? null,
    ];
}

/** CSS frame avatar + banner untuk halaman admin (sama dengan halaman profil member). */
function profile_admin_css(): string
{
    return '<style>
.av-ring{position:relative;flex:none;border-radius:50%;padding:4px;background:#fff;box-shadow:0 4px 12px rgba(63,22,40,.28)}
.av-inner{width:100%;height:100%;border-radius:50%;overflow:hidden;background:linear-gradient(135deg,#61263f,#886945);color:#fff;display:flex;align-items:center;justify-content:center;font:700 1.2rem "Playfair Display",serif}
.av-inner img{width:100%;height:100%;object-fit:cover;display:block}
.frame-classic{background:#fff}
.frame-gold{background:conic-gradient(from 200deg,#8a6a2b,#f3d98b,#b8892f,#fff1b8,#8a6a2b)}
.frame-rose{background:linear-gradient(135deg,#f7c6d0,#ab8c99 50%,#5E233C)}
.frame-laurel{background:repeating-conic-gradient(from 0deg,#525844 0 12deg,#8f9a6c 12deg 24deg)}
.frame-aurora{background:linear-gradient(120deg,#7ee8c8,#7aa2ff,#d28bff,#ff9ec4,#7ee8c8)}
.frame-legend{background:conic-gradient(from 0deg,#ffcf5a,#e0457b,#5E233C,#ffcf5a)}
.lv-pill{display:inline-block;background:#f0ebd9;color:#5E233C;border-radius:20px;padding:2px 10px;font-size:.7rem;font-weight:800}
</style>';
}

/** Hapus foto profil + banner milik member (dipakai saat member dihapus). */
function profile_delete_all_files(array $u): void
{
    profile_delete_file($u['avatar'] ?? null);
    profile_delete_file($u['banner'] ?? null);
}

}
