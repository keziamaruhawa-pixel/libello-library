<?php
/** POST: simpan layout ruang tamu (JSON). POST reset=1: kembali ke susunan awal. */
require_once '../includes/auth_user.php';
require_once '../db.php';
require_once '../includes/room.php';
header('Content-Type: application/json; charset=utf-8');

$uid = (int)($_SESSION['user_id'] ?? 0);
if ($uid <= 0 || $_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(400); echo json_encode(['ok' => false]); exit; }

const ROOM_EXTRA_TYPES = ['pot', 'cushion', 'books', 'vase', 'frame', 'yarn', 'bowl', 'bed',
    'ball', 'bone', 'mouse', 'duck', 'carrot', 'wheel', 'bell',                                   // v27: mainan
    'vg_sun', 'vg_starry', 'vg_cafe', 'vg_wheat', 'vg_bedroom'];      // v27: lukisan Van Gogh ("frame" = Bunga Almond)

try {
    room_ensure_schema($pdo);
    if (!empty($_POST['reset'])) {
        $pdo->prepare("DELETE FROM room_layout WHERE user_id = ?")->execute([$uid]);
        echo json_encode(['ok' => true]); exit;
    }
    $raw = (string)($_POST['layout'] ?? '');
    $d = json_decode($raw, true);
    if (!is_array($d) || strlen($raw) > 20000) { http_response_code(422); echo json_encode(['ok' => false, 'msg' => 'invalid layout']); exit; }

    $clean = [
        'items'  => [], 'extras' => [],
        'night'  => !empty($d['night']),
        'lamp'   => !isset($d['lamp']) || !empty($d['lamp']),
        'rain'   => !empty($d['rain']),
        'shut'   => !empty($d['shut']),      // v33: tirai jendela tertutup
    ];

    // Perabot: kunci [a-z0-9_], posisi dalam persen, skala 0.5–2.2, balik ±1
    $n = 0;
    foreach (($d['items'] ?? []) as $k => $p) {
        if (++$n > 60) break;
        if (!preg_match('/^[a-z0-9_]{1,24}$/', (string)$k) || !is_array($p)) continue;
        $it = ['x' => round(max(-10, min(110, (float)($p['x'] ?? 0))), 2),
               'y' => round(max(-10, min(110, (float)($p['y'] ?? 0))), 2)];
        if (isset($p['s'])) $it['s'] = round(max(0.5, min(2.2, (float)$p['s'])), 2);
        if (isset($p['f'])) $it['f'] = ((float)$p['f'] < 0) ? -1 : 1;
        $clean['items'][$k] = $it;
    }
    // Dekorasi tambahan (maks 30)
    foreach (array_slice((array)($d['extras'] ?? []), 0, 30) as $e) {
        if (!is_array($e)) continue;
        $k = (string)($e['k'] ?? ''); $t = (string)($e['t'] ?? '');
        if (!preg_match('/^ex_[0-9]{1,6}$/', $k) || !in_array($t, ROOM_EXTRA_TYPES, true)) continue;
        $clean['extras'][] = ['k' => $k, 't' => $t];
    }

    $pdo->prepare("INSERT INTO room_layout (user_id, layout) VALUES (?, ?) ON DUPLICATE KEY UPDATE layout = VALUES(layout)")
        ->execute([$uid, json_encode($clean)]);
    echo json_encode(['ok' => true]);
} catch (Throwable $e) {
    http_response_code(500); echo json_encode(['ok' => false, 'msg' => 'failed to save']);
}
