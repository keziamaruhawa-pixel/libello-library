<?php
require_once '../includes/auth_user.php';
require_once '../db.php';
require_once '../includes/notifications.php';

$judul_halaman = 'Announcements';
$page_title = 'Announcements';
$menu = 'announcements';
$ROOT = '../';

// Ambil anggota_id
$stmtA = $pdo->prepare("SELECT id FROM anggota WHERE username = ?");
$stmtA->execute([$_SESSION['username'] ?? '']);
$anggota = $stmtA->fetch();
$anggota_id = $anggota ? $anggota['id'] : 0;

$today = date('Y-m-d');

// Pastikan kolom ada
try {
    require_once __DIR__ . '/../includes/functions.php';
    announcements_ensure_schema($pdo);
    // Tabel notif_read untuk tracking sudah dibaca
    $pdo->exec("CREATE TABLE IF NOT EXISTS ann_read_log (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        announcement_id INT NOT NULL,
        read_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_user_ann (user_id, announcement_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Throwable $e) {}

// Notifikasi dari admin: tandai dibaca (hanya milik user ini)
if (isset($_GET['notice_read']) || isset($_GET['notice_read_all'])) {
    $nUid = (int)($_SESSION['user_id'] ?? 0);
    if (isset($_GET['notice_read_all'])) notif_mark_read($pdo, $nUid, null);
    else notif_mark_read($pdo, $nUid, (int)$_GET['notice_read']);
    header("Location: announcements.php");
    exit;
}

// Mark as read jika ada parameter
if (isset($_GET['mark_read'])) {
    $ann_id = (int)$_GET['mark_read'];
    try {
        $pdo->prepare("INSERT IGNORE INTO ann_read_log (user_id, announcement_id) VALUES (?, ?)")
            ->execute([$_SESSION['user_id'] ?? 0, $ann_id]);
    } catch(Exception $e){}
    header("Location: announcements.php");
    exit;
}

// Mark all read
if (isset($_GET['mark_all_read'])) {
    try {
        $allAnns = $pdo->query("SELECT id FROM announcements WHERE anggota_id IS NULL ORDER BY created_at DESC")->fetchAll();
        $uid = $_SESSION['user_id'] ?? 0;
        foreach ($allAnns as $a) {
            $pdo->prepare("INSERT IGNORE INTO ann_read_log (user_id, announcement_id) VALUES (?, ?)")
                ->execute([$uid, $a['id']]);
        }
    } catch(Exception $e){}
    header("Location: announcements.php");
    exit;
}

$announces = [];
$ann_error = '';
try {
    $stmt = $pdo->prepare("
        SELECT * FROM announcements
        WHERE anggota_id IS NULL
           OR anggota_id = ?
        ORDER BY created_at DESC
    ");
    $stmt->execute([$anggota_id]);
    $announces = $stmt->fetchAll();
} catch (Throwable $e) {
    $ann_error = $e->getMessage();
}

// Pisahkan reminder vs umum, dan tandai sudah/belum baca
$uid = $_SESSION['user_id'] ?? 0;
$reminders = [];
$umum = [];
foreach ($announces as $a) {
    // Check read status
    try {
        $readCheck = $pdo->prepare("SELECT id FROM ann_read_log WHERE user_id=? AND announcement_id=?");
        $readCheck->execute([$uid, $a['id']]);
        $a['_is_read'] = (bool)$readCheck->fetch();
    } catch(Exception $e){ $a['_is_read'] = true; }

    if (!empty($a['reminder_date']) && $a['anggota_id'] == $anggota_id) {
        $selisih = (strtotime($a['reminder_date']) - strtotime($today)) / 86400;
        $a['_selisih'] = $selisih;
        $reminders[] = $a;
    } else {
        $umum[] = $a;
    }
}

$notices = notif_list($pdo, (int)($_SESSION['user_id'] ?? 0), 50);
$noticeUnread = 0;
foreach ($notices as $n) { if (empty($n['is_read'])) $noticeUnread++; }

require_once '../includes/header_user.php';
?>

<style>
.ann-wrapper{max-width:720px}
/* REMINDER CARDS */
.reminder-section{margin-bottom:28px}
.reminder-title{font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:#ad3651;margin-bottom:10px;display:flex;align-items:center;gap:6px}
.reminder-card{background:#ffffff;border-radius:16px;padding:18px 20px;margin-bottom:12px;box-shadow:0 3px 18px rgba(173,54,81,.12);border-left:4px solid #c76276;position:relative;overflow:hidden;animation:slideIn .4s ease}
.reminder-card.today{border-left-color:#c76276;background:linear-gradient(135deg,#fcf2f4,#ffffff)}
.reminder-card.tomorrow{border-left-color:#9f8047;background:linear-gradient(135deg,#f7f3e7,#ffffff);box-shadow:0 3px 18px rgba(159,128,71,.12)}
@keyframes slideIn{from{opacity:0;transform:translateX(-18px)}to{opacity:1;transform:translateX(0)}}
.reminder-card::before{content:'';position:absolute;right:-20px;top:-20px;width:80px;height:80px;border-radius:50%;opacity:.06}
.reminder-card.today::before{background:#c76276}
.reminder-card.tomorrow::before{background:#9f8047}
.rem-top{display:flex;align-items:center;gap:10px;margin-bottom:8px}
.rem-icon{font-size:1.6rem;line-height:1;animation:pulse 1.5s ease-in-out infinite}
@keyframes pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.15)}}
.rem-label{font-size:.7rem;font-weight:800;text-transform:uppercase;letter-spacing:.6px;padding:2px 10px;border-radius:20px}
.rem-label.today{background:#faedf0;color:#ad3651}
.rem-label.tomorrow{background:#f4efe0;color:#a08148}
.rem-body{font-size:.9rem;color:#503946;line-height:1.6}
.rem-book{font-weight:700;color:#493440}
.rem-date{font-size:.78rem;color:#997b89;margin-top:6px;display:flex;align-items:center;gap:4px}
/* COUNTDOWN BAR */
.countdown-bar{margin-top:10px}
.countdown-track{background:#f2eddc;border-radius:20px;height:6px;overflow:hidden;margin-top:4px}
.countdown-fill{height:100%;border-radius:20px;transition:width 1s ease}
.countdown-fill.urgent{background:linear-gradient(90deg,#c76276,#dfa1af)}
.countdown-fill.warn{background:linear-gradient(90deg,#9f8047,#9c7d46)}
/* GENERAL ANNOUNCEMENTS */
.ann-card{background:#ffffff;border-radius:14px;padding:16px 20px;margin-bottom:10px;box-shadow:0 2px 10px rgba(0,0,0,.06);border-left:4px solid #997a88;animation:slideIn .35s ease;position:relative}
.ann-card.unread{border-left-color:#c76276;background:linear-gradient(135deg,#fcf4f5,#ffffff)}
.ann-card.unread::after{content:'BARU';position:absolute;top:12px;right:12px;font-size:.65rem;font-weight:800;background:#c76276;color:#ffffff;padding:2px 8px;border-radius:10px;letter-spacing:.5px}
.ann-card-title{font-weight:700;color:#493440;font-size:.95rem;margin-bottom:4px}
.ann-card-body{font-size:.87rem;color:#634957;line-height:1.6}
.ann-card-date{font-size:.73rem;color:#b69ba7;margin-top:6px}
.ann-foto{width:100%;max-height:220px;object-fit:cover;border-radius:10px;margin-bottom:10px;cursor:pointer;transition:transform .2s}
.ann-foto:hover{transform:scale(1.01)}
.empty-ann{text-align:center;padding:40px;color:#c7b0ba}
.empty-ann .ei{font-size:3rem;margin-bottom:10px}
.section-title{font-size:.78rem;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:#997b89;margin-bottom:10px;display:flex;align-items:center;gap:6px}
/* ADMIN NOTICES */
.notice-card{background:#fff;border-radius:14px;padding:16px 20px;margin-bottom:12px;box-shadow:0 2px 12px rgba(173,54,81,.10);border-left:4px solid #997a88;position:relative}
.notice-card.unread{border-left-color:#ad3651;background:linear-gradient(135deg,#fcf2f4,#ffffff)}
.notice-card.unread::after{content:'NEW';position:absolute;top:12px;right:12px;font-size:.65rem;font-weight:800;background:#ad3651;color:#fff;padding:2px 8px;border-radius:10px;letter-spacing:.5px}
.notice-title{font-weight:700;color:#493440;font-size:.95rem;margin-bottom:4px;padding-right:48px}
.notice-body{font-size:.86rem;color:#634957;line-height:1.6}
.notice-reason{margin-top:10px;background:#f7f1f4;border-radius:10px;padding:10px 14px;font-size:.85rem;color:#503946;line-height:1.55}
.notice-reason b{display:block;font-size:.7rem;text-transform:uppercase;letter-spacing:.6px;color:#ad3651;margin-bottom:2px}
.notice-date{font-size:.73rem;color:#b69ba7;margin-top:8px;display:flex;justify-content:space-between;align-items:center}
/* Top bar */
.ann-topbar{display:flex;justify-content:space-between;align-items:center;margin-bottom:16px}
.ann-topbar h5{margin:0;font-weight:700;color:#493440}
/* Image lightbox */
.lightbox-overlay{position:fixed;inset:0;background:rgba(0,0,0,.88);display:flex;align-items:center;justify-content:center;z-index:9999;opacity:0;pointer-events:none;transition:opacity .2s}
.lightbox-overlay.show{opacity:1;pointer-events:all}
.lightbox-overlay img{max-width:90vw;max-height:85vh;border-radius:10px;box-shadow:0 10px 50px rgba(0,0,0,.5)}
.lightbox-close{position:absolute;top:18px;right:22px;color:#ffffff;font-size:2rem;cursor:pointer;font-weight:700;line-height:1}
</style>

<div class="ann-wrapper">

<!-- TOP BAR -->
<div class="ann-topbar">
  <h5>Announcements</h5>
  <?php
  $unreadCount = 0;
  foreach ($umum as $u) { if (!$u['_is_read']) $unreadCount++; }
  if ($unreadCount > 0): ?>
  <div class="d-flex align-items-center gap-2">
    <span class="badge bg-danger"><?= $unreadCount ?> unread</span>
    <a href="announcements.php?mark_all_read=1" class="btn btn-sm btn-outline-secondary">Mark All as Read</a>
  </div>
  <?php endif; ?>
</div>

<?php if (!empty($notices)): ?>
<div class="reminder-section">
  <div class="reminder-title" style="justify-content:space-between;">
    <span>Notices from Admin<?= $noticeUnread > 0 ? ' (' . $noticeUnread . ' new)' : '' ?></span>
    <?php if ($noticeUnread > 0): ?>
      <a href="announcements.php?notice_read_all=1" class="btn btn-sm btn-outline-secondary" style="font-size:.7rem;padding:2px 8px;text-transform:none;letter-spacing:0;">Mark all as read</a>
    <?php endif; ?>
  </div>
  <?php foreach ($notices as $n): ?>
  <div class="notice-card <?= empty($n['is_read']) ? 'unread' : '' ?>">
    <div class="notice-title"><?= notif_icon((string)$n['type']) ?> <?= htmlspecialchars($n['title']) ?></div>
    <?php if (!empty($n['message'])): ?><div class="notice-body"><?= nl2br(htmlspecialchars($n['message'])) ?></div><?php endif; ?>
    <?php if (!empty($n['reason'])): ?>
    <div class="notice-reason"><b>Reason from admin</b><?= nl2br(htmlspecialchars($n['reason'])) ?></div>
    <?php endif; ?>
    <div class="notice-date">
      <span><?= date('d M Y, H:i', strtotime($n['created_at'])) ?></span>
      <?php if (empty($n['is_read'])): ?>
      <a href="announcements.php?notice_read=<?= (int)$n['id'] ?>" class="btn btn-sm btn-outline-secondary" style="font-size:.7rem;padding:2px 8px;">Mark as Read</a>
      <?php endif; ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!empty($reminders)): ?>
<div class="reminder-section">
  <div class="reminder-title">Return Reminders</div>
  <?php foreach ($reminders as $r):
    $selisih = $r['_selisih'];
    $isToday    = $selisih <= 0;
    $isTomorrow = $selisih > 0 && $selisih <= 1;
    $cardClass  = $isToday ? 'today' : 'tomorrow';
    $labelClass = $isToday ? 'today' : 'tomorrow';
    $labelText  = $isToday ? 'TODAY!' : 'TOMORROW';
  ?>
  <div class="reminder-card <?= $cardClass ?>">
    <div class="rem-top">
      <span class="rem-label <?= $labelClass ?>"><?= $labelText ?></span>
    </div>
    <div class="rem-body"><?= htmlspecialchars($r['isi']) ?></div>
    <div class="rem-date">
      Deadline: <strong><?= date('d M Y', strtotime($r['reminder_date'] . ' +1 day')) ?></strong>
    </div>
    <?php if ($isTomorrow): ?>
    <div class="countdown-bar">
      <div class="countdown-label" style="font-size:.72rem;color:#997b89;margin-top:3px">Time remaining</div>
      <div class="countdown-track"><div class="countdown-fill warn" style="width:50%"></div></div>
    </div>
    <?php elseif ($isToday): ?>
    <div class="countdown-bar">
      <div class="countdown-label" style="font-size:.72rem;color:#997b89;margin-top:3px">Must be returned today!</div>
      <div class="countdown-track"><div class="countdown-fill urgent" style="width:95%" id="urgentBar"></div></div>
    </div>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!empty($umum)): ?>
<div class="section-title">Library Announcements</div>
<?php foreach ($umum as $a): ?>
<div class="ann-card <?= $a['_is_read'] ? '' : 'unread' ?>">
  <?php if (!empty($a['foto'])): ?>
  <img src="<?= htmlspecialchars('../' . $a['foto']) ?>" alt="announcement photo"
       class="ann-foto"
       onclick="openLightbox(this.src)"
       onerror="this.style.display='none'">
  <?php endif; ?>
  <div class="ann-card-title"><?= htmlspecialchars($a['judul'] ?? $a['title'] ?? 'Announcement') ?></div>
  <div class="ann-card-body"><?= nl2br(htmlspecialchars($a['isi'] ?? $a['content'] ?? '')) ?></div>
  <div class="ann-card-date d-flex justify-content-between align-items-center">
    <span><?= date('d M Y', strtotime($a['created_at'])) ?></span>
    <?php if (!$a['_is_read']): ?>
    <a href="announcements.php?mark_read=<?= $a['id'] ?>" class="btn btn-sm btn-outline-secondary" style="font-size:.7rem;padding:2px 8px;">Mark as Read</a>
    <?php endif; ?>
  </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php if ($ann_error !== '' && defined('APP_DEBUG') && APP_DEBUG): ?>
<div class="alert alert-warning">Failed to load announcements: <?= htmlspecialchars($ann_error) ?></div>
<?php endif; ?>

<?php if (empty($reminders) && empty($umum) && empty($notices)): ?>
<div class="empty-ann">
 
  <p>No announcements yet.</p>
</div>
<?php endif; ?>

</div>

<!-- Lightbox untuk foto -->
<div class="lightbox-overlay" id="lightboxOverlay" onclick="closeLightbox()">
  <span class="lightbox-close" onclick="closeLightbox()">✕</span>
  <img id="lightboxImg" src="" alt="">
</div>

<script>
const bar = document.getElementById('urgentBar');
if (bar) {
  let w = 95;
  setInterval(() => { w = w === 95 ? 88 : 95; bar.style.width = w + '%'; }, 800);
}

function openLightbox(src) {
  document.getElementById('lightboxImg').src = src;
  document.getElementById('lightboxOverlay').classList.add('show');
  document.body.style.overflow = 'hidden';
}
function closeLightbox() {
  document.getElementById('lightboxOverlay').classList.remove('show');
  document.body.style.overflow = '';
}
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLightbox(); });
</script>

<?php require_once '../includes/footer.php'; ?>
