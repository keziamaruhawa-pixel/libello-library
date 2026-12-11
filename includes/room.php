<?php
// Cegah dimuat dua kali (di macOS path beda huruf besar/kecil dianggap file berbeda oleh require_once)
if (!defined('LIBELLO_INC_ROOM')) {
define('LIBELLO_INC_ROOM', true);
/**
 * includes/room.php — penyimpanan posisi perabot "Ruang Tamu" di dashboard user.
 * Tabel dibuat otomatis kalau belum ada (migration_v21.sql melakukan hal yang sama).
 */
function room_ensure_schema(PDO $pdo): void {
    static $done = false;
    if ($done) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS `room_layout` (
      `user_id` INT NOT NULL,
      `layout` TEXT NOT NULL,
      `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

function room_load(PDO $pdo, int $userId): ?string {
    if ($userId <= 0) return null;
    room_ensure_schema($pdo);
    $st = $pdo->prepare("SELECT layout FROM room_layout WHERE user_id = ?");
    $st->execute([$userId]);
    $v = $st->fetchColumn();
    return $v === false ? null : (string)$v;
}

} // end guard LIBELLO_INC_ROOM
