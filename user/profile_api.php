<?php
/**
 * user/profile_api.php — AJAX endpoint for My Profile (JSON).
 * Persists uploaded avatars and banners as compressed Base64 Data URIs in MySQL
 * so images never disappear across ephemeral container deployments.
 */
require_once '../includes/auth_user.php';
require_once '../db.php';
require_once '../includes/profile.php';

@ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

function pf_out(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Validates, resizes, compresses, and encodes an uploaded image as a Base64 Data URI.
 */
function pf_encode_permanent_image(array $file, string $type): array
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
                return ['data:image/jpeg;base64,' . base64_encode($jpegData), null];
            }
        }
    }

    $mime = $info['mime'] ?? 'image/jpeg';
    return ['data:' . $mime . ';base64,' . base64_encode($raw), null];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    pf_out(['ok' => false, 'error' => 'POST method required.'], 405);
}
if ($overflowMessage = post_overflow_message()) {
    pf_out(['ok' => false, 'error' => $overflowMessage], 413);
}
if (!profile_csrf_ok()) {
    pf_out(['ok' => false, 'error' => 'Your session expired. Reload the page and try again.'], 403);
}

try {
    $uid = current_user_id($pdo);
    if ($uid <= 0) {
        pf_out(['ok' => false, 'error' => 'Not signed in.'], 401);
    }

    profile_ensure_schema($pdo);

    try {
        $pdo->exec("ALTER TABLE users MODIFY COLUMN avatar MEDIUMTEXT NULL, MODIFY COLUMN banner MEDIUMTEXT NULL");
    } catch (Throwable $e) {
        // Ignore if columns are already MEDIUMTEXT
    }

    $user   = profile_get_user($pdo, $uid);
    $action = (string)($_POST['action'] ?? '');

    switch ($action) {

        case 'upload_avatar':
            [$dataUri, $err] = pf_encode_permanent_image($_FILES['avatar'] ?? [], 'avatar');
            if ($err) {
                pf_out(['ok' => false, 'error' => $err], 422);
            }
            if (!empty($user['avatar']) && strpos((string)$user['avatar'], 'data:') !== 0) {
                profile_delete_file($user['avatar']);
            }
            $pdo->prepare("UPDATE users SET avatar = ? WHERE id = ?")->execute([$dataUri, $uid]);
            pf_out(['ok' => true, 'url' => $dataUri]);

        case 'remove_avatar':
            if (!empty($user['avatar']) && strpos((string)$user['avatar'], 'data:') !== 0) {
                profile_delete_file($user['avatar']);
            }
            $pdo->prepare("UPDATE users SET avatar = NULL WHERE id = ?")->execute([$uid]);
            pf_out(['ok' => true]);

        case 'upload_banner':
            [$dataUri, $err] = pf_encode_permanent_image($_FILES['banner'] ?? [], 'banner');
            if ($err) {
                pf_out(['ok' => false, 'error' => $err], 422);
            }
            if (!empty($user['banner']) && strpos((string)$user['banner'], 'data:') !== 0) {
                profile_delete_file($user['banner']);
            }
            $pdo->prepare("UPDATE users SET banner = ?, banner_pos = 50 WHERE id = ?")->execute([$dataUri, $uid]);
            pf_out(['ok' => true, 'url' => $dataUri]);

        case 'remove_banner':
            if (!empty($user['banner']) && strpos((string)$user['banner'], 'data:') !== 0) {
                profile_delete_file($user['banner']);
            }
            $pdo->prepare("UPDATE users SET banner = NULL, banner_pos = 50 WHERE id = ?")->execute([$uid]);
            pf_out(['ok' => true]);

        case 'set_banner_pos':
            $pos = max(0, min(100, (int)($_POST['pos'] ?? 50)));
            $pdo->prepare("UPDATE users SET banner_pos = ? WHERE id = ?")->execute([$pos, $uid]);
            pf_out(['ok' => true, 'pos' => $pos]);

        case 'set_preset':
            $key     = (string)($_POST['preset'] ?? '');
            $presets = profile_presets();
            if (!isset($presets[$key])) {
                pf_out(['ok' => false, 'error' => 'Unknown banner style.'], 422);
            }
            if (!empty($user['banner']) && strpos((string)$user['banner'], 'data:') !== 0) {
                profile_delete_file($user['banner']);
            }
            $pdo->prepare("UPDATE users SET banner_preset = ?, banner = NULL, banner_pos = 50 WHERE id = ?")->execute([$key, $uid]);
            pf_out(['ok' => true, 'preset' => $key]);

        case 'set_frame':
            $key    = (string)($_POST['frame'] ?? '');
            $frames = profile_frames();
            if (!isset($frames[$key])) {
                pf_out(['ok' => false, 'error' => 'Unknown frame.'], 422);
            }
            $overview = profile_overview($pdo, $user);
            if ($overview['lv']['level'] < $frames[$key][1]) {
                pf_out(['ok' => false, 'error' => 'Reach level ' . $frames[$key][1] . ' to unlock the ' . $frames[$key][0] . ' frame.'], 403);
            }
            $pdo->prepare("UPDATE users SET avatar_frame = ? WHERE id = ?")->execute([$key, $uid]);
            pf_out(['ok' => true, 'frame' => $key]);

        case 'save_pins':
            $desired  = array_values(array_unique(array_filter(array_map('strval', (array)($_POST['pins'] ?? [])))));
            $overview = profile_overview($pdo, $user);
            $unlocked = [];
            foreach ($overview['badges'] as $badge) {
                if ($badge['got']) {
                    $unlocked[] = $badge['key'];
                }
            }
            $pinned = array_slice(array_values(array_intersect($desired, $unlocked)), 0, 3);
            $pdo->prepare("UPDATE users SET pinned_badges = ? WHERE id = ?")->execute([implode(',', $pinned), $uid]);
            pf_out(['ok' => true, 'pins' => $pinned]);

        default:
            pf_out(['ok' => false, 'error' => 'Unknown action.'], 400);
    }
} catch (Throwable $e) {
    pf_out(['ok' => false, 'error' => db_error_text($e)], 500);
}