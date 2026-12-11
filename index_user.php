<?php
session_start();
require_once 'db.php';
require_once 'includes/auth_user.php';

$judul_halaman = 'User Dashboard';
$page_title    = ' User Dashboard';
$menu = 'dashboard';
$name = $_SESSION['name'] ?? $_SESSION['username'] ?? 'User';
$user_id = $_SESSION['user_id'] ?? null;

// --- LOGIC: LOGIN NOTIFICATION ---
$show_login_notif = false;
if (isset($_SESSION['login_success'])) {
    $show_login_notif = true;
    unset($_SESSION['login_success']); 
}

// Get Member ID
$anggota_id = 0;
if ($user_id) {
    $stmtA = $pdo->prepare("SELECT id FROM anggota WHERE username = ?");
    $stmtA->execute([$_SESSION['username'] ?? '']);
    $anggota = $stmtA->fetch();
    $anggota_id = $anggota ? $anggota['id'] : 0;
}

// Statistics
$total_books = $pdo->query("SELECT COUNT(*) FROM buku")->fetchColumn();
try {
    $stmtL = $pdo->prepare("SELECT COUNT(*) FROM pinjam WHERE anggota_id=? AND status='dipinjam'");
    $stmtL->execute([$anggota_id]);
    $current_loans = $stmtL->fetchColumn();
    $stmtR = $pdo->prepare("SELECT COUNT(*) FROM pinjam WHERE anggota_id=? AND status='dikembalikan'");
    $stmtR->execute([$anggota_id]);
    $returned_loans = $stmtR->fetchColumn();
} catch (Exception $e) { $current_loans = 0; $returned_loans = 0; }

// Warna pastel untuk sampul rak Top 10 di dalam ruangan
$pastelColors = ['#d2bfc8','#f6e1e5','#d9c7cf','#dbe0ce','#eae0b9','#dfd0d7','#dfd0d7','#dfd0d7','#ebe1bc','#dbe0ce','#dfd0d7','#f4d9df','#e4dcc2'];

// Top 10 Best Seller → hanya dipakai sebagai isi rak buku di dalam ruang tamu
require_once 'includes/best_seller.php';
try { $topBooks = get_best_sellers($pdo, 10); } catch (Throwable $e) { $topBooks = []; }

// Posisi perabot & dekorasi ruang tamu yang tersimpan (per user)
require_once 'includes/room.php';
try { $roomJson = room_load($pdo, (int)$user_id); } catch (Throwable $e) { $roomJson = null; }

// Hewan peliharaan milik user
require_once 'includes/pets.php';
// v23: level hewan = progres membaca (buku unik yang dipinjam / ditandai sudah dibaca ÷ total buku di rak)
try { $petProg = pets_progress($pdo, (int)$anggota_id); } catch (Throwable $e) { $petProg = pets_progress_info(0, 0); }
try { $petsList = pets_list($pdo, (int)$user_id, $petProg); } catch (Throwable $e) { $petsList = []; }
$petCsrf = pets_csrf();
$readDone  = (int)($petProg['done'] ?? 0);
$readTotal = (int)($petProg['total'] ?? 0);
$readPct   = $readTotal > 0 ? (int)round($readDone / $readTotal * 100) : 0;

// User's recent loans
try {
    $stmtRL = $pdo->prepare("
        SELECT b.judul AS title, p.tgl_pinjam, p.tgl_kembali, p.status
        FROM pinjam p JOIN buku b ON p.buku_id = b.id
        WHERE p.anggota_id = ? ORDER BY p.id DESC LIMIT 3
    ");
    $stmtRL->execute([$anggota_id]);
    $my_loans = $stmtRL->fetchAll();
} catch (Exception $e) { $my_loans = []; }

// Announcements (footer cards)
try {
    $announcements = $pdo->query("SELECT id, judul, isi, created_at FROM announcements WHERE anggota_id IS NULL ORDER BY created_at DESC LIMIT 3")->fetchAll();
} catch (Exception $e) { $announcements = []; }

// ── UNREAD Announcements → for popup modal ──
$popup_announcements = [];
if ($anggota_id > 0) {
    try {
        $stmtPopup = $pdo->prepare("
            SELECT a.id, a.judul, a.isi, a.created_at
            FROM announcements a
            WHERE (a.anggota_id IS NULL OR a.anggota_id = ?)
              AND a.id NOT IN (
                  SELECT announcement_id FROM announcement_reads WHERE anggota_id = ?
              )
            ORDER BY a.created_at DESC
            LIMIT 5
        ");
        $stmtPopup->execute([$anggota_id, $anggota_id]);
        $popup_announcements = $stmtPopup->fetchAll();
    } catch (Exception $e) { $popup_announcements = []; }
}

// ── Notifikasi dari admin yang belum dibaca (mis. foto profil/banner dihapus + alasan) → popup ──
require_once __DIR__ . '/includes/notifications.php';
$popup_notices = notif_list($pdo, (int)($user_id ?? 0), 5, true);

require_once 'includes/header_user.php';
?>

<style>
/* ══ VARIABEL (peta ke palet cozy) ══ */
:root{
  --br-dark:#3F1628; --br-main:#5E233C; --br-mid:#886945; --br-light:#AB8C99;
  --br-pale:#E4DCC4; --br-cream:#F4EFE0; --br-bg:#F1ECDD; --br-gold:#CDBF98;
  --br-shadow:rgba(63,22,40,.16);
}

/* ── TOAST LOGIN ── */
.login-notif{position:fixed;top:20px;right:20px;background:var(--paper-3);border-left:5px solid var(--br-gold);padding:15px 25px;border-radius:12px;box-shadow:0 10px 30px rgba(53,19,34,.2);display:flex;align-items:center;gap:15px;z-index:9999;transform:translateX(120%);transition:transform .5s cubic-bezier(.68,-.55,.265,1.55)}
.login-notif.show{transform:translateX(0)}
.notif-icon-lg{font-size:1.5rem;background:var(--br-cream);padding:10px;border-radius:50%}

/* ── WELCOME (sampul buku kulit) ── */
.welcome-banner{
  background:
    radial-gradient(600px 160px at 90% 0%, rgba(217,200,147,.22), transparent 70%),
    repeating-linear-gradient(45deg, transparent 0 18px, rgba(255,255,255,.025) 18px 36px),
    linear-gradient(135deg,#562037,#351322);
  border-radius:18px;padding:20px 26px;color:#ffffff;margin-bottom:20px;
  display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:12px;
  box-shadow:0 6px 22px var(--br-shadow), inset 0 0 0 2px rgba(171,146,104,.55), inset 0 0 0 6px rgba(53,19,34,.5);
}
.welcome-name{font-family:'Playfair Display',serif;font-size:1.35rem;font-weight:700;color:#f0e7c6}
.welcome-sub{font-family:'Caveat',cursive;font-size:1.25rem;color:#d9c893;margin-top:1px}
.welcome-badges{display:flex;gap:8px;flex-wrap:wrap}
.wbadge{background:rgba(255,255,255,.12);border:1px solid rgba(171,146,104,.6);padding:5px 14px;border-radius:20px;font-size:.78rem;font-weight:700;color:#f0e7c6}

/* ── STAT (kartu kertas) ── */
.stat-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:24px}
@media(max-width:768px){.stat-grid{grid-template-columns:minmax(0,1fr) minmax(0,1fr) minmax(0,1fr);gap:8px}.stat-card{padding:10px!important;flex-direction:column;text-align:center}}
.stat-card{background:var(--paper-3);border-radius:16px;padding:14px 18px;box-shadow:0 2px 14px var(--br-shadow);display:flex;align-items:center;gap:12px;transition:.2s;border:1px solid var(--line);border-left:5px solid var(--br-gold)}
.stat-card:hover{transform:translateY(-2px);box-shadow:0 8px 22px var(--br-shadow)}
.stat-icon{font-size:1.6rem;background:var(--br-cream);border-radius:12px;padding:8px;line-height:1}
.stat-num{font-size:1.5rem;font-weight:800;line-height:1;color:var(--br-dark)}
.stat-lbl{font-size:.7rem;color:var(--br-light);text-transform:uppercase;letter-spacing:.6px;margin-top:2px}

.sec-title{font-family:'Playfair Display',serif;font-size:1.1rem;font-weight:700;color:var(--br-dark);margin-bottom:10px;display:flex;align-items:center;gap:8px}
.sec-title a{font-family:'Lato',sans-serif;font-size:.75rem;font-weight:700;color:var(--br-mid);margin-left:auto;text-decoration:none}
.sec-title a:hover{color:var(--br-dark)}

/* ══════════════ RUANG TAMU ══════════════ */
.room-bar{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:10px}
.room-bar .hint{font-family:'Caveat',cursive;font-size:1.25rem;color:var(--br-mid);margin-right:auto}
.room-btn{background:var(--paper-3);border:1.5px solid var(--br-pale);color:var(--br-main);border-radius:999px;padding:5px 14px;font-size:.78rem;font-weight:700;cursor:pointer;transition:.15s}
.room-btn:hover{border-color:var(--br-gold);background:#ffffff;transform:translateY(-1px)}
.room-btn.on{background:var(--br-main);border-color:var(--br-main);color:#ffffff}
.room-saved{font-size:.72rem;color:var(--br-light);min-width:70px;text-align:right}

.room-wrap{position:relative;width:100%;max-width:1240px;border-radius:20px;overflow:hidden;border:7px solid #562037;box-shadow:0 0 0 2px #91724c,0 16px 36px rgba(53,19,34,.35);margin-bottom:26px;background:#290f1c}
.room-stage{position:absolute;left:0;top:0;width:1000px;height:620px;transform-origin:0 0;user-select:none;-webkit-user-select:none}
.room-stage img,.room-stage a{-webkit-user-drag:none;user-drag:none}

/* dinding & lantai */
.r-wall{position:absolute;left:0;top:0;width:1000px;height:404px;transition:filter .6s;
  background:
    repeating-linear-gradient(90deg, rgba(118,126,97,.14) 0 16px, transparent 16px 32px),
    radial-gradient(500px 260px at 50% 40%, rgba(238,228,193,.45), transparent 70%),
    linear-gradient(180deg,#e3dac0,#dbd1b1)}
.r-wainscot{position:absolute;left:0;top:312px;width:1000px;height:92px;transition:filter .6s;
  background:
    repeating-linear-gradient(90deg, transparent 0 118px, rgba(0,0,0,.22) 118px 121px),
    linear-gradient(180deg,#6f4344,#652b45);
  border-top:8px solid #8a6c47;box-shadow:0 -2px 6px rgba(0,0,0,.18)}
.r-floor{position:absolute;left:0;top:404px;width:1000px;height:216px;transition:filter .6s;
  background:
    repeating-linear-gradient(90deg, transparent 0 138px, rgba(0,0,0,.2) 138px 141px),
    repeating-linear-gradient(0deg, transparent 0 54px, rgba(0,0,0,.12) 54px 56px),
    linear-gradient(180deg,#a2865c,#896a46)}
.r-floor::before{content:'';position:absolute;left:0;right:0;top:0;height:10px;background:linear-gradient(180deg,rgba(0,0,0,.28),transparent)}
.room-stage.night .r-wall,.room-stage.night .r-wainscot,.room-stage.night .r-floor{filter:brightness(.42) saturate(.8)}
.room-stage.night .piece:not(.p-lamp){filter:brightness(.62) saturate(.85)}
.room-stage .piece{transition:filter .6s}

/* lampu string */
.r-lights{position:absolute;left:0;top:0;width:1000px;height:60px;pointer-events:none;z-index:3}
.r-lights .bulb{fill:#ece2be;transition:.5s}
.room-stage.night .r-lights .bulb{fill:#d0ba7d;filter:drop-shadow(0 0 6px #c1a667)}

/* cahaya lampu */
.lamp-glow{position:absolute;width:520px;height:520px;margin:-260px 0 0 -260px;border-radius:50%;pointer-events:none;z-index:4000;
  background:radial-gradient(circle, rgba(204,181,118,.62) 0%, rgba(204,181,118,.26) 36%, transparent 68%);
  mix-blend-mode:screen;opacity:0;transition:opacity .5s}
.room-stage.lamp-on .lamp-glow{opacity:.28}
.room-stage.night.lamp-on .lamp-glow{opacity:1}

/* perabot */
.piece{position:absolute;cursor:grab;touch-action:none;outline:none}
.piece:focus-visible{outline:3px dashed #d9c893;outline-offset:4px;border-radius:8px}
.piece svg{display:block;overflow:visible;pointer-events:none}
.piece.dragging{cursor:grabbing;filter:drop-shadow(0 14px 14px rgba(0,0,0,.4))!important;transition:none}
.piece.settle{transition:left .5s cubic-bezier(.34,1.3,.64,1),top .5s cubic-bezier(.34,1.3,.64,1)}
.piece:not(.dragging):hover{filter:brightness(1.05)}
.room-stage.night .piece:not(.p-lamp):not(.dragging):hover{filter:brightness(.72)}
.p-rug{cursor:grab}
.p-lamp{cursor:pointer}.p-cat,.p-side{cursor:pointer}

/* tanaman bergoyang pelan */
@keyframes sway{0%,100%{transform:rotate(-1.6deg)}50%{transform:rotate(1.6deg)}}
.leaves{transform-origin:50px 125px;animation:sway 6s ease-in-out infinite}
/* uap teh */
@keyframes steam{0%{opacity:0;transform:translateY(4px)}40%{opacity:.7}100%{opacity:0;transform:translateY(-14px)}}
.steam path{animation:steam 3.2s ease-in-out infinite}
.steam path:nth-child(2){animation-delay:.9s}.steam path:nth-child(3){animation-delay:1.8s}
/* langit siang/malam di jendela */
.sky-night{opacity:0;transition:opacity .6s}.sky-day{transition:opacity .6s}
.room-stage.night .sky-night{opacity:1}.room-stage.night .sky-day{opacity:0}
/* lampu berdiri */
.lamp-shade{fill:#e0d1a2;transition:fill .4s}.p-lamp.on .lamp-shade{fill:#e4d6a9}
/* kucing */
@keyframes zz{0%{opacity:0;transform:translate(0,4px)}50%{opacity:1}100%{opacity:0;transform:translate(8px,-14px)}}
.cat-z{position:absolute;left:58px;top:-4px;font-weight:800;color:#795c3d;font-size:.8rem;animation:zz 3.4s ease-in-out infinite;pointer-events:none}
.cat-z.z2{animation-delay:1.7s;left:68px}
/* meja samping */
.side-badge{position:absolute;left:50%;top:-6px;transform:translateX(-50%);background:#af3852;color:#ffffff;border-radius:999px;padding:1px 9px;font-size:.7rem;font-weight:800;white-space:nowrap;box-shadow:0 2px 6px rgba(0,0,0,.3);pointer-events:none}

/* rak TOP 10 di ruangan */
.p-shelf{width:310px;height:330px}
.bc-sign{position:absolute;left:30px;right:30px;top:0;height:34px;background:linear-gradient(180deg,#351322,#290f1c);border:2px solid #91724c;border-radius:10px 10px 4px 4px;display:flex;align-items:center;justify-content:center;font-family:'Playfair Display',serif;font-weight:700;font-size:.92rem;color:#d9c893;letter-spacing:.4px;z-index:2;box-shadow:0 3px 8px rgba(0,0,0,.35)}
.bc-frame{position:absolute;left:0;right:0;top:26px;bottom:0;border:12px solid #562037;border-top-width:16px;border-radius:10px 10px 4px 4px;
  background:repeating-linear-gradient(90deg,rgba(0,0,0,.05) 0 2px,transparent 2px 7px),linear-gradient(180deg,#2b0f1d,#351322);
  box-shadow:inset 0 0 20px rgba(0,0,0,.6),0 8px 18px rgba(0,0,0,.35);display:flex;flex-direction:column;justify-content:space-around;padding:6px 4px 0}
.bc-row{position:relative;display:flex;align-items:flex-end;justify-content:center;gap:5px;height:118px;padding-bottom:7px}
.bc-row::after{content:'';position:absolute;left:-4px;right:-4px;bottom:0;height:9px;background:linear-gradient(180deg,#92734d,#6f4344);border-radius:2px;box-shadow:0 3px 5px rgba(0,0,0,.4)}
.bc-book{position:relative;width:50px;height:76px;flex:0 0 50px;border-radius:2px 4px 4px 2px;cursor:pointer;overflow:visible;transition:transform .18s cubic-bezier(.34,1.56,.64,1);box-shadow:2px 2px 6px rgba(0,0,0,.5)}
.bc-book:hover{transform:translateY(-10px) rotate(-1.5deg);z-index:5}
.bc-book:nth-child(odd){height:80px}.bc-book:nth-child(3n){height:72px}
.bc-book img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:2px 4px 4px 2px}
.bc-book::before{content:'';position:absolute;left:0;top:0;bottom:0;width:5px;background:rgba(0,0,0,.25);z-index:1;border-radius:2px 0 0 2px}
.bc-ph{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:.5rem;font-weight:800;color:rgba(0,0,0,.65);padding:5px 3px 3px 8px;text-align:center;line-height:1.15;overflow:hidden;border-radius:2px 4px 4px 2px}
.bc-rank{position:absolute;left:-5px;top:-7px;width:20px;height:20px;border-radius:50%;font-size:.62rem;font-weight:800;display:flex;align-items:center;justify-content:center;z-index:3;color:#ffffff;background:#652b45;border:1.5px solid #d9c893;box-shadow:0 2px 4px rgba(0,0,0,.4)}
.bc-book.r1 .bc-rank{background:#ab9268;color:#351322}.bc-book.r2 .bc-rank{background:#c5adb8;color:#3d2a36}.bc-book.r3 .bc-rank{background:#997b52}
.bc-empty{color:#baa87c;font-size:.7rem;align-self:center;opacity:.8}

@media(prefers-reduced-motion:reduce){.leaves,.steam path,.cat-z{animation:none}.piece.settle{transition:none}}

/* ── MODAL BUKU ── */
.book-modal-overlay{position:fixed;inset:0;background:rgba(53,19,34,.6);display:flex;align-items:center;justify-content:center;z-index:900;opacity:0;pointer-events:none;transition:opacity .2s}
.book-modal-overlay.show{opacity:1;pointer-events:all}
.book-modal-box{background:#f7f3e7;border:2px solid #ab9268;border-radius:18px;padding:28px 30px;max-width:340px;width:90%;text-align:center;transform:scale(.82) translateY(22px);transition:transform .25s cubic-bezier(.34,1.56,.64,1);box-shadow:0 20px 60px rgba(53,19,34,.3)}
.book-modal-overlay.show .book-modal-box{transform:scale(1) translateY(0)}
.book-modal-cover{width:80px;height:114px;border-radius:6px;margin:0 auto 14px;display:flex;align-items:center;justify-content:center;color:#ffffff;font-size:9px;font-weight:700;text-align:center;padding:8px;line-height:1.3;overflow:hidden;position:relative;box-shadow:4px 4px 16px rgba(53,19,34,.3)}
.book-modal-cover img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:6px}
.book-modal-title{font-family:'Playfair Display',serif;font-size:1.1rem;font-weight:700;color:var(--br-dark);margin-bottom:6px}
.book-modal-author{font-size:.82rem;color:var(--br-light);margin-bottom:10px}
.book-modal-desc{font-size:.82rem;color:var(--br-mid);line-height:1.55;margin-bottom:16px}
.book-modal-link{display:inline-block;background:var(--br-main);color:#ffffff;border:none;border-radius:10px;padding:8px 20px;font-size:.85rem;font-weight:700;text-decoration:none;transition:.2s;margin-right:6px}
.book-modal-link:hover{background:var(--br-dark);color:#ffffff}
.book-modal-close{background:var(--br-cream);color:var(--br-mid);border:1px solid var(--br-pale);border-radius:10px;padding:8px 18px;font-size:.85rem;font-weight:700;cursor:pointer}

/* ── POPUP PENGUMUMAN ── */
.ann-popup-overlay{position:fixed;inset:0;background:rgba(53,19,34,.62);display:flex;align-items:center;justify-content:center;z-index:1000;opacity:0;pointer-events:none;transition:opacity .25s}
.ann-popup-overlay.show{opacity:1;pointer-events:all}
.ann-popup-box{background:#f7f3e7;border-radius:20px;max-width:460px;width:92%;box-shadow:0 24px 64px rgba(53,19,34,.3);transform:scale(.88) translateY(24px);transition:transform .3s cubic-bezier(.34,1.56,.64,1);overflow:hidden;border:2px solid #ab9268}
.ann-popup-overlay.show .ann-popup-box{transform:scale(1) translateY(0)}
.ann-popup-hdr{background:linear-gradient(135deg,var(--br-main),var(--br-dark));padding:18px 22px;display:flex;align-items:center;justify-content:space-between}
.ann-popup-hdr-title{font-family:'Playfair Display',serif;font-size:1rem;font-weight:700;color:#d9c893;display:flex;align-items:center;gap:8px}
.ann-popup-hdr-sub{font-size:.75rem;color:rgba(255,255,255,.7);margin-top:2px}
.ann-popup-close-btn{background:rgba(255,255,255,.15);border:none;border-radius:8px;color:#ffffff;font-size:1rem;cursor:pointer;padding:4px 10px;transition:.15s}
.ann-popup-close-btn:hover{background:rgba(255,255,255,.28)}
.ann-popup-body{padding:0;max-height:320px;overflow-y:auto}
.ann-popup-item{padding:14px 22px;border-bottom:1px solid var(--br-cream);cursor:pointer;transition:background .15s}
.ann-popup-item:last-child{border-bottom:none}
.ann-popup-item:hover{background:var(--br-cream)}
.ann-popup-item-title{font-weight:700;font-size:.9rem;color:var(--br-dark);margin-bottom:4px}
.ann-popup-item-body{font-size:.8rem;color:var(--br-mid);line-height:1.5}
.ann-popup-item-time{font-size:.7rem;color:#bdab80;margin-top:4px}
.ann-popup-ftr{padding:12px 22px;background:var(--br-cream);display:flex;align-items:center;justify-content:space-between}
.ann-popup-ftr a{font-size:.8rem;color:var(--br-mid);font-weight:700;text-decoration:none}
.ann-mark-all-btn{background:var(--br-main);color:#ffffff;border:none;border-radius:10px;padding:6px 14px;font-size:.78rem;font-weight:700;cursor:pointer;transition:.15s}
.ann-mark-all-btn:hover{background:var(--br-dark)}
.notice-popup-reason{margin-top:8px;background:#f7f1f4;border-radius:10px;padding:8px 12px;font-size:.8rem;color:#503946;line-height:1.5}
.notice-popup-reason b{display:block;font-size:.66rem;text-transform:uppercase;letter-spacing:.6px;color:#ad3651;margin-bottom:2px}

/* ── KARTU BAWAH ── */
.dl-card{background:var(--paper-3);border:1px solid var(--line);border-radius:16px;box-shadow:0 2px 14px var(--br-shadow);overflow:hidden;margin-bottom:20px}
.dl-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:20px;margin-bottom:24px}
@media(max-width:768px){.dl-grid{grid-template-columns:minmax(0,1fr)}}
.loan-mini{display:flex;align-items:center;gap:10px;padding:11px 18px;border-bottom:1px dashed var(--br-pale)}
.loan-mini:last-child{border-bottom:none}
.loan-mini-title{font-size:.85rem;font-weight:700;color:var(--br-dark)}
.loan-mini-date{font-size:.74rem;color:var(--br-light)}
.ann-item{padding:12px 18px;border-bottom:1px dashed var(--br-pale)}
.ann-item:last-child{border-bottom:none}
.ann-ttl{font-size:.87rem;font-weight:700;color:var(--br-dark)}
.ann-body{font-size:.78rem;color:var(--br-mid);margin-top:2px}

/* ══════════════ v22: RUANG TAMU INTERAKTIF + HEWAN PELIHARAAN ══════════════ */
.room-wrap{touch-action:pan-y}
.room-stage.editing .piece{cursor:move}
.room-stage.editing .piece:not(.p-pet):hover{outline:2px dashed rgba(217,200,147,.8);outline-offset:3px;border-radius:6px}
.piece{transform-origin:50% 100%}
.piece.selected{outline:3px solid #d9c893!important;outline-offset:4px;border-radius:8px}
.piece.bounce svg{animation:pcBounce .45s ease}
@keyframes pcBounce{0%{transform:scale(1,1)}30%{transform:scale(1.05,.92)}60%{transform:scale(.98,1.04)}100%{transform:scale(1,1)}}
.piece.wiggle svg{animation:pcWiggle .6s ease}
@keyframes pcWiggle{0%,100%{transform:rotate(0)}25%{transform:rotate(-4deg)}75%{transform:rotate(4deg)}}
.piece svg{transform-origin:50% 100%}

/* efek teks & balon (di dalam panggung, tidak ikut terbalik) */
.say{position:absolute;transform:translate(-50%,-100%);background:#f7f3e7;border:2px solid #91724c;color:#562037;border-radius:14px;padding:2px 10px;font-size:.78rem;font-weight:800;white-space:nowrap;pointer-events:none;z-index:5000;animation:sayIn .25s ease-out}
.say::after{content:'';position:absolute;left:50%;bottom:-7px;width:9px;height:9px;background:#f7f3e7;border-right:2px solid #91724c;border-bottom:2px solid #91724c;transform:translateX(-50%) rotate(45deg)}
@keyframes sayIn{from{opacity:0;transform:translate(-50%,-70%)}to{opacity:1;transform:translate(-50%,-100%)}}
.fx{position:absolute;pointer-events:none;z-index:5000;font-size:20px;animation:fxUp 1.1s ease-out forwards}
@keyframes fxUp{0%{opacity:0;transform:translate(-50%,0) scale(.6)}20%{opacity:1}100%{opacity:0;transform:translate(-50%,-46px) scale(1.15)}}

/* hujan di jendela */
.rain-g{opacity:0;transition:opacity .5s}
.room-stage.rain .rain-g{opacity:1}
.rain-g .sky-rain{opacity:.5}
.rain-g line{animation:rainDrop .65s linear infinite}
@keyframes rainDrop{from{transform:translateY(0)}to{transform:translateY(170px)}}

/* hewan */
.p-pet{cursor:grab;width:90px;height:70px}
.p-pet .pet-inner{transform-origin:45px 35px;transition:transform .15s}
.p-pet.faceL .pet-inner{transform:scaleX(-1)}
.p-pet .leg,.p-pet .tail,.p-pet .ear{transform-box:fill-box}
.p-pet .leg{transform-origin:50% 10%}
.p-pet .tail{transform-origin:90% 90%}
.p-pet .ec{display:none}
.p-pet.sleeping .eo{display:none}.p-pet.sleeping .ec{display:inline}
.p-pet.walking .bob{animation:petBob .38s ease-in-out infinite}
.p-pet[data-type=burung].walking .bob,.p-pet[data-type=kelinci].walking .bob{animation:petHop .45s ease-in-out infinite}
.p-pet.walking .leg.a{animation:petLeg .38s ease-in-out infinite}
.p-pet.walking .leg.b{animation:petLeg .38s ease-in-out infinite reverse}
.p-pet .tail{animation:petWag 2.4s ease-in-out infinite}
.p-pet.walking .tail,.p-pet.playing .tail{animation-duration:.5s}
.p-pet.sleeping .bob{transform:translateY(6px) scaleY(.88);transform-origin:45px 66px}
.p-pet.sleeping .tail{animation:none}
.p-pet.eating .bob{animation:petNod .3s ease-in-out 6}
.p-pet.playing .bob{animation:petHop .5s ease-in-out 4}
@keyframes petBob{50%{transform:translateY(-2.5px)}}
@keyframes petHop{50%{transform:translateY(-9px)}}
@keyframes petNod{50%{transform:translateY(3px) rotate(3deg)}}
@keyframes petLeg{50%{transform:rotate(24deg)}}
@keyframes petWag{50%{transform:rotate(12deg)}}
.pet-name{position:absolute;left:50%;top:-18px;transform:translateX(-50%);background:rgba(247,243,231,.92);border:1.5px solid #91724c;color:#562037;border-radius:999px;padding:0 8px;font-size:.62rem;font-weight:800;white-space:nowrap;pointer-events:none;line-height:1.5}
.pet-z{position:absolute;left:72%;top:6%;font-weight:800;color:#795c3d;font-size:.8rem;display:none;pointer-events:none;animation:zz 3.4s ease-in-out infinite}
.p-pet.sleeping .pet-z{display:block}
.room-stage.night .pet-name{filter:brightness(1.6)}

/* toolbar pilih benda */
.sel-tools{position:absolute;z-index:6000;display:flex;gap:4px;background:#351322;border:2px solid #ab9268;border-radius:12px;padding:4px;box-shadow:0 6px 16px rgba(0,0,0,.4);transform:translateX(-50%)}
.sel-tools[hidden]{display:none}
.sel-tools button{background:#562037;color:#d9c893;border:0;border-radius:8px;width:32px;height:30px;font-size:15px;line-height:1;cursor:pointer;font-weight:800}
.sel-tools button:hover{background:#715438}
.sel-tools button[hidden]{display:none}
.room-toast{position:absolute;left:50%;bottom:14px;transform:translate(-50%,12px);background:#351322;color:#e9ddb5;border:2px solid #ab9268;border-radius:12px;padding:6px 14px;font-size:.8rem;font-weight:700;z-index:7000;opacity:0;pointer-events:none;transition:.25s;max-width:90%;text-align:center}
.room-toast.show{opacity:1;transform:translate(-50%,0)}

/* panel dekorasi */
.deco-panel{background:var(--paper-3);border:1.5px dashed var(--br-gold);border-radius:14px;padding:10px 12px;margin-bottom:10px}
.deco-panel[hidden]{display:none}
.deco-panel .t{font-size:.76rem;color:var(--br-mid);margin-bottom:6px}
.deco-list{display:flex;flex-wrap:wrap;gap:6px}
.deco-btn{background:#ffffff;border:1.5px solid var(--br-pale);color:var(--br-main);border-radius:10px;padding:5px 10px;font-size:.78rem;font-weight:700;cursor:pointer;transition:.15s}
.deco-btn:hover{border-color:var(--br-gold);transform:translateY(-1px)}

/* panel hewan */
.pet-head{display:flex;align-items:center;gap:8px;margin:2px 0 10px}
.pet-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,250px),1fr));gap:12px;margin-bottom:26px}
.pet-card{background:var(--paper-3);border:1px solid var(--line);border-radius:16px;box-shadow:0 2px 14px var(--br-shadow);padding:12px 14px;display:flex;flex-direction:column;gap:8px;transition:.2s}
.pet-card.flash{box-shadow:0 0 0 3px var(--br-gold),0 6px 18px var(--br-shadow)}
.pet-top{display:flex;align-items:center;gap:10px}
.pet-ava{width:64px;height:50px;flex:0 0 64px;background:var(--br-cream);border-radius:12px;display:flex;align-items:center;justify-content:center;overflow:hidden}
.pet-ava svg{width:62px;height:48px}
.pet-ava .shadow{display:none}
.pet-ava .ec{display:none}
.pet-nm{font-family:'Playfair Display',serif;font-weight:700;color:var(--br-dark);font-size:1rem;cursor:pointer;line-height:1.1}
.pet-nm:hover{text-decoration:underline dotted}
.pet-sub{font-size:.72rem;color:var(--br-light)}
.pet-mood{margin-left:auto;font-size:1.4rem}
.bar-row{display:flex;align-items:center;gap:8px;font-size:.7rem;color:var(--br-mid);font-weight:700}
.bar-row span.l{width:54px}
.bar{flex:1;height:8px;background:var(--br-pale);border-radius:8px;overflow:hidden}
.bar i{display:block;height:100%;border-radius:8px;transition:width .5s}
.bar.k i{background:linear-gradient(90deg,#b19150,#93744e)}
.bar.s i{background:linear-gradient(90deg,#e1a5b3,#9b7c8a)}
.bar.x i{background:linear-gradient(90deg,#a2aa8e,#5f664d)}
.bar.low i{background:#af3852}
.pet-acts{display:flex;gap:6px;flex-wrap:wrap}
.pet-acts button{flex:1;background:#ffffff;border:1.5px solid var(--br-pale);color:var(--br-main);border-radius:10px;padding:5px 6px;font-size:.76rem;font-weight:800;cursor:pointer;transition:.15s;white-space:nowrap}
.pet-acts button:hover:not(:disabled){border-color:var(--br-gold);background:var(--br-cream);transform:translateY(-1px)}
.pet-acts button:disabled{opacity:.5;cursor:wait}
.pet-acts button.danger{flex:0 0 auto;color:#8c6d48}
.pet-empty{grid-column:1/-1;background:var(--paper-3);border:2px dashed var(--br-gold);border-radius:16px;padding:22px;text-align:center;color:var(--br-mid)}
.pet-empty b{display:block;font-family:'Playfair Display',serif;font-size:1.05rem;color:var(--br-dark);margin-bottom:4px}

/* modal adopsi */
.adopt-types{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px;margin:12px 0}
@media(max-width:520px){.adopt-types{grid-template-columns:repeat(3,minmax(0,1fr))}}
.adopt-type{background:#ffffff;border:2px solid var(--br-pale);border-radius:12px;padding:6px 2px 4px;cursor:pointer;text-align:center;font-size:.72rem;font-weight:800;color:var(--br-main);transition:.15s}
.adopt-type svg{width:100%;height:44px}
.adopt-type .shadow{display:none}.adopt-type .ec{display:none}
.adopt-type:hover{border-color:var(--br-gold)}
.adopt-type.on{border-color:var(--br-main);background:var(--br-cream)}
.adopt-cols{display:flex;justify-content:center;gap:10px;margin-bottom:12px}
.adopt-col{width:30px;height:30px;border-radius:50%;border:3px solid #ffffff;box-shadow:0 0 0 2px var(--br-pale);cursor:pointer}
.adopt-col.on{box-shadow:0 0 0 3px var(--br-main)}
.adopt-input{width:100%;border:1.5px solid var(--br-pale);border-radius:10px;padding:8px 12px;font-size:.9rem;background:#ffffff;color:var(--br-dark);margin-bottom:14px;text-align:center}
.adopt-input:focus{outline:none;border-color:var(--br-gold)}
.adopt-msg{font-size:.78rem;color:#8c6d48;min-height:1.1em;margin-bottom:6px}
@media(prefers-reduced-motion:reduce){.p-pet *{animation:none!important}.rain-g line{animation:none}}
/* ══════════════ v23: PERTUMBUHAN DARI MEMBACA + IKUTI KURSOR + BENDA LEBIH INTERAKTIF ══════════════ */
/* ukuran hewan mengikuti progres membaca (lebar/tinggi diatur JS) */
.p-pet > svg{width:100%;height:100%}
.p-pet{transition:filter .6s,width .8s ease,height .8s ease}
.pet-crown{position:absolute;left:66%;top:-2px;transform:translate(-50%,-30%) rotate(-8deg);font-size:calc(11px + 8px*var(--g,1));line-height:1;display:none;pointer-events:none;filter:drop-shadow(0 1px 2px rgba(0,0,0,.45))}
.p-pet.faceL .pet-crown{left:34%;transform:translate(-50%,-30%) rotate(8deg)}
.p-pet.crowned .pet-crown{display:block}
.p-pet.crowned .pet-name{top:-36px;border-color:#b19150;background:#f0e7c6}
.p-pet.grow-pop > svg{animation:growPop .95s ease-out}
@keyframes growPop{0%{transform:scale(.55)}45%{transform:scale(1.22)}70%{transform:scale(.94)}100%{transform:scale(1)}}

/* kotak pertumbuhan */
.grow-box{background:var(--paper-3);border:1.5px solid var(--br-gold);border-radius:16px;padding:12px 16px;margin-bottom:12px;box-shadow:0 2px 14px var(--br-shadow)}
.grow-box[hidden]{display:none}
.gb-top{display:flex;justify-content:space-between;align-items:baseline;gap:10px;flex-wrap:wrap;color:var(--br-dark)}
.gb-top b{font-family:'Playfair Display',serif;font-size:1rem}
.gb-top span{font-size:.76rem;font-weight:700;color:var(--br-mid)}
.lv-pips{display:flex;gap:4px;margin:8px 0 6px}
.lv-pips i{flex:1;height:10px;border-radius:5px;background:var(--br-pale);transition:background .4s}
.lv-pips i.on{background:linear-gradient(180deg,#b89a5a,#91724c)}
.lv-pips i:last-child.on{background:linear-gradient(180deg,#d9c893,#b19150);box-shadow:0 0 8px rgba(177,145,80,.85)}
.gb-msg{font-size:.78rem;color:var(--br-mid);margin-top:7px;line-height:1.45}
.gb-msg a{color:var(--br-main);font-weight:800;text-decoration:none;white-space:nowrap}
.gb-msg a:hover{text-decoration:underline}
.gb-msg small{display:block;color:var(--br-light);margin-top:2px}

/* sentuh benda → bereaksi */
.piece > svg{transition:transform .22s cubic-bezier(.34,1.56,.64,1)}
.piece:not(.p-pet):not(.p-shelf):not(.p-rug):not(.dragging):hover > svg{transform:translateY(-3px)}
.piece:not(.p-pet):not(.p-shelf):not(.dragging):active > svg{transform:scale(.97)}
.piece.swing > svg{animation:pcSwing 1.1s ease-out;transform-origin:50% 0}
@keyframes pcSwing{0%{transform:rotate(0)}15%{transform:rotate(14deg)}35%{transform:rotate(-10deg)}55%{transform:rotate(6deg)}75%{transform:rotate(-3deg)}100%{transform:rotate(0)}}
.curtain{transform-box:fill-box;transform-origin:50% 0}
.p-window.windy .curtain.l{animation:curtL 2.6s ease-in-out}
.p-window.windy .curtain.r{animation:curtR 2.6s ease-in-out}
@keyframes curtL{0%,100%{transform:skewX(0) scaleX(1)}20%{transform:skewX(-9deg) scaleX(1.14)}45%{transform:skewX(6deg) scaleX(.94)}70%{transform:skewX(-4deg) scaleX(1.06)}}
@keyframes curtR{0%,100%{transform:skewX(0) scaleX(1)}20%{transform:skewX(9deg) scaleX(1.14)}45%{transform:skewX(-6deg) scaleX(.94)}70%{transform:skewX(4deg) scaleX(1.06)}}
.p-table.sip .steam path{animation-duration:.7s}
.bc-book.pull{animation:bcPull .3s ease-out forwards}
@keyframes bcPull{0%{transform:translateY(0)}60%{transform:translateY(-22px) rotate(-3deg) scale(1.08)}100%{transform:translateY(-14px) rotate(-2deg) scale(1.06)}}
.r-lights .bulb{pointer-events:all;cursor:pointer}
.room-stage.party .r-lights .bulb{animation:bulbParty .5s steps(1) infinite}
.room-stage.party .r-lights .bulb:nth-child(even){animation-delay:-.25s}
@keyframes bulbParty{0%{fill:#e8b9c4}25%{fill:#d9c893}50%{fill:#c8ceb7}75%{fill:#d1bdc6}100%{fill:#e8b9c4}}
.ring{position:absolute;width:14px;height:14px;margin:-7px 0 0 -7px;border:3px solid #d9c893;border-radius:50%;pointer-events:none;z-index:4999;animation:ringOut .55s ease-out forwards}
@keyframes ringOut{from{opacity:.95;transform:scale(.4)}to{opacity:0;transform:scale(4)}}
.fly{position:absolute;z-index:5000;font-size:22px;pointer-events:none;animation:flyAcross 1.8s ease-in-out forwards}
@keyframes flyAcross{0%{opacity:0;transform:translate(0,0) scale(.7)}15%{opacity:1}100%{opacity:0;transform:translate(var(--dx),var(--dy)) scale(1.1)}}
@media(prefers-reduced-motion:reduce){.p-window.windy .curtain,.piece.swing > svg,.p-pet.grow-pop > svg,.room-stage.party .r-lights .bulb,.bc-book.pull{animation:none}.piece > svg{transition:none}}

/* ══════════════ v27: LOMPAT KE SOFA + MAINAN + TIDUR + LUKISAN VAN GOGH ══════════════ */
.p-pet.jumping .bob{transform:rotate(-16deg);transform-origin:45px 55px}
.p-pet.jumping .leg.a{transform:rotate(-42deg)}.p-pet.jumping .leg.b{transform:rotate(34deg)}
.p-pet.jumping .shadow{opacity:.25}
.p-pet.perched .bob{transform:translateY(1px) scaleY(.95);transform-origin:45px 66px}
.p-pet.perched.sleeping .bob{transform:translateY(6px) scaleY(.88);transform-origin:45px 66px}
.p-toy{cursor:pointer}
.p-frame{cursor:pointer}
.art-box{max-width:440px!important;max-height:90vh;overflow-y:auto;text-align:left!important}
.art-big{display:block;margin:0 auto 12px;width:min(230px,70%);filter:drop-shadow(0 6px 10px rgba(53,19,34,.35))}
.art-big > svg{display:block;width:100%;height:auto}
.art-title{font-family:'Playfair Display',serif;font-size:1.25rem;font-weight:700;color:var(--br-dark);text-align:center}
.art-orig{font-size:.8rem;color:var(--br-light);text-align:center;margin:2px 0 10px;font-style:italic}
.art-meta{font-size:.78rem;color:var(--br-mid);background:var(--br-cream);border-radius:10px;padding:8px 12px;line-height:1.6;margin-bottom:10px}
.art-text{font-size:.86rem;color:var(--br-main);line-height:1.6;margin:0 0 10px}
.art-fact{font-size:.8rem;color:var(--br-dark);background:#f0e7c6;border-left:4px solid var(--br-gold);border-radius:6px;padding:8px 12px;line-height:1.5;margin-bottom:10px}
.art-note{font-size:.68rem;color:#bdab80;margin-bottom:12px;text-align:center}
#artClose{display:block;margin:0 auto}
@media(prefers-reduced-motion:reduce){.p-pet.jumping .bob{transform:none}}

/* ══════════════ v28: MAINAN KHUSUS SPESIES ══════════════ */
.deco-btn small{margin-left:4px;opacity:.85}
.deco-btn.nopet{opacity:.5}
.p-toy.held > svg{filter:drop-shadow(0 2px 2px rgba(0,0,0,.3))}
.p-toy.chew > svg{animation:toyChew .22s ease-in-out infinite;transform-origin:50% 80%}
@keyframes toyChew{0%,100%{transform:rotate(-6deg) translateY(0)}50%{transform:rotate(7deg) translateY(-2px)}}
.p-toy.rolling > svg{animation:toyRoll .75s ease-out;transform-origin:50% 60%}
@keyframes toyRoll{from{transform:rotate(0)}to{transform:rotate(540deg)}}
.p-x-carrot > svg{scale:calc(1 - var(--bite,0) * .2) 1;transform-origin:0 50%;transition:scale .25s}
.p-x-wheel .wspin{transform-box:fill-box;transform-origin:center}
.p-x-wheel.spin .wspin{animation:wheelSpin .55s linear infinite}
@keyframes wheelSpin{to{transform:rotate(360deg)}}
.p-x-bell.swing > svg{animation:none}
.p-x-bell.swing .bellg{animation:bellSwing .9s ease-out}
@keyframes bellSwing{0%{transform:rotate(0)}20%{transform:rotate(22deg)}45%{transform:rotate(-16deg)}70%{transform:rotate(8deg)}100%{transform:rotate(0)}}
@media(prefers-reduced-motion:reduce){.p-toy.chew > svg,.p-toy.rolling > svg,.p-x-wheel.spin .wspin,.p-x-bell.swing .bellg{animation:none}}

/* v29: tekan lama untuk menghapus */
.piece.pressing{-webkit-touch-callout:none;user-select:none}
.piece.pressing > svg{animation:holdDel .65s ease-in forwards;transform-origin:50% 80%}
@keyframes holdDel{0%{transform:scale(1);filter:none}40%{transform:scale(.96) rotate(-2deg)}70%{transform:scale(.9) rotate(2deg);filter:drop-shadow(0 0 6px #c55e73)}100%{transform:scale(.8) rotate(0);opacity:.35;filter:drop-shadow(0 0 10px #c55e73)}}
@media(prefers-reduced-motion:reduce){.piece.pressing > svg{animation:none;opacity:.5}}

/* ══════════════ v33: DASHBOARD LEBIH ESTETIK + TIRAI JENDELA BUKA/TUTUP ══════════════ */
@keyframes rise{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:none}}
.rise{animation:rise .65s cubic-bezier(.2,.7,.2,1) both;animation-delay:var(--d,0s)}
@keyframes floaty{0%,100%{transform:translateY(0)}50%{transform:translateY(-6px)}}
@keyframes twinkle{0%,100%{opacity:.25;transform:scale(.7)}50%{opacity:1;transform:scale(1.15)}}
@keyframes shine{0%{transform:translateX(-130%)}60%,100%{transform:translateX(330%)}}
@keyframes barGrow{from{width:0}}
@keyframes mote{0%,100%{transform:translate(0,0);opacity:.15}50%{transform:translate(9px,-16px);opacity:.95}}

/* banner sambutan */
.welcome-banner{position:relative;overflow:hidden;isolation:isolate;display:block;padding:26px 30px;border-radius:22px;margin-bottom:22px;
  background:
    radial-gradient(520px 220px at 100% 0%, rgba(217,200,147,.32), transparent 70%),
    radial-gradient(380px 200px at 0% 100%, rgba(197,100,130,.24), transparent 70%),
    repeating-linear-gradient(45deg, transparent 0 18px, rgba(255,255,255,.025) 18px 36px),
    linear-gradient(135deg,#6a2746,#4a1a31 55%,#2e1120);
  box-shadow:0 14px 34px rgba(63,22,40,.30), inset 0 0 0 2px rgba(171,146,104,.55), inset 0 0 0 7px rgba(53,19,34,.45)}
.welcome-banner::after{content:'';position:absolute;top:0;bottom:0;left:0;width:34%;background:linear-gradient(100deg,transparent,rgba(255,255,255,.08),transparent);transform:translateX(-130%);animation:shine 8s ease-in-out 1.4s infinite;pointer-events:none;z-index:0}
.wb-main{position:relative;z-index:1;max-width:calc(100% - 210px);min-width:260px}
.wb-kicker{display:inline-flex;align-items:center;gap:8px;font-size:.68rem;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;color:#d9c893;background:rgba(0,0,0,.22);border:1px solid rgba(217,200,147,.35);padding:3px 13px 3px 10px;border-radius:999px;margin-bottom:10px}
.welcome-name{font-size:1.8rem;line-height:1.15;text-shadow:0 2px 10px rgba(0,0,0,.3)}
.welcome-sub{font-size:1.45rem;margin-top:3px}
.wb-row{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px}
.wb-row.wb-actions{margin-top:12px}
.wbadge{backdrop-filter:blur(2px)}
.wb-act{display:inline-flex;align-items:center;gap:6px;text-decoration:none;font-size:.8rem;font-weight:800;padding:7px 16px;border-radius:999px;color:#3a1425;background:linear-gradient(180deg,#eadba8,#cdbf98);box-shadow:0 3px 0 #8a6c47,0 8px 16px rgba(0,0,0,.25);transition:.15s}
.wb-act:hover{transform:translateY(-2px);color:#3a1425;box-shadow:0 5px 0 #8a6c47,0 12px 20px rgba(0,0,0,.28)}
.wb-act:active{transform:translateY(2px);box-shadow:0 1px 0 #8a6c47}
.wb-act.ghost{background:rgba(255,255,255,.1);color:#f0e7c6;box-shadow:inset 0 0 0 1.5px rgba(217,200,147,.55)}
.wb-act.ghost:hover{background:rgba(255,255,255,.2);color:#ffffff;box-shadow:inset 0 0 0 1.5px #d9c893,0 8px 16px rgba(0,0,0,.2)}
.wb-deco{position:absolute;right:28px;bottom:-2px;width:190px;height:150px;z-index:0;pointer-events:none}
.wb-deco .tw{animation:twinkle 3s ease-in-out infinite;transform-box:fill-box;transform-origin:center}
.wb-deco .stk{animation:floaty 5.5s ease-in-out infinite}
@media(max-width:700px){.wb-deco{display:none}.wb-main{max-width:100%}.welcome-name{font-size:1.45rem}.welcome-banner{padding:20px 20px}}

/* kartu statistik */
.stat-grid{grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:28px}
.stat-card{position:relative;overflow:hidden;border:1px solid var(--line);border-left:1px solid var(--line);padding:18px 18px 16px;border-radius:18px;gap:14px;background:linear-gradient(160deg,#fffdf6,var(--paper-3));box-shadow:0 4px 16px var(--br-shadow)}
.stat-card::before{content:'';position:absolute;left:0;right:0;top:0;height:4px;background:linear-gradient(90deg,var(--ac1,#cdbf98),var(--ac2,#ab9268))}
.stat-card::after{content:attr(data-emoji);position:absolute;right:-4px;bottom:-16px;font-size:4.8rem;opacity:.07;transform:rotate(-12deg);pointer-events:none;transition:.3s}
.stat-card:hover{transform:translateY(-4px);box-shadow:0 14px 30px var(--br-shadow)}
.stat-card:hover::after{opacity:.15;transform:rotate(-4deg) scale(1.1)}
.stat-icon{flex:0 0 50px;width:50px;height:50px;display:flex;align-items:center;justify-content:center;font-size:1.55rem;padding:0;border-radius:15px;background:linear-gradient(145deg,var(--ac-bg,#f4efe0),#ffffff);box-shadow:inset 0 0 0 1.5px var(--ac1,#cdbf98),0 4px 10px var(--br-shadow)}
.stat-num{font-family:'Playfair Display',serif;font-size:2rem;font-weight:700;line-height:1}
.stat-num small{font-size:1rem;margin-left:2px;color:var(--br-mid)}
.stat-lbl{font-weight:700;margin-top:4px}
.sc-gold{--ac1:#cdbf98;--ac2:#ab9268;--ac-bg:#f6efd8}
.sc-rose{--ac1:#d9a9b8;--ac2:#8a243d;--ac-bg:#f9e9ee}
.sc-rose .stat-num{color:#8a243d}
.sc-sage{--ac1:#a2aa8e;--ac2:#5f664d;--ac-bg:#eaeee0}
.sc-sage .stat-num{color:#5f664d}
.sc-amber{--ac1:#d9b26a;--ac2:#8c6d48;--ac-bg:#f8edd2}
.sc-amber .stat-num{color:#8c6d48}
.sc-grow{flex:1;min-width:0}
.sc-bar{height:7px;border-radius:7px;background:var(--br-pale);overflow:hidden;margin-top:8px}
.sc-bar i{display:block;height:100%;width:var(--w,0%);border-radius:7px;background:linear-gradient(90deg,#d9b26a,#8c6d48);animation:barGrow 1.3s .5s cubic-bezier(.2,.7,.2,1) both}
.sc-sub{font-size:.68rem;color:var(--br-light);margin-top:4px;font-weight:700}
@media(max-width:991px){.stat-grid{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}}
@media(max-width:768px){.stat-grid{grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:10px}.stat-card{flex-direction:row;text-align:left;padding:14px!important}.stat-num{font-size:1.6rem}.stat-icon{flex-basis:42px;width:42px;height:42px;font-size:1.3rem}}

/* judul bagian */
.sec-title{font-size:1.2rem;padding-bottom:8px;margin-bottom:12px;border-bottom:2px solid;border-image:linear-gradient(90deg,var(--br-gold),rgba(205,191,152,0)) 1}
.sec-title a{background:var(--br-cream);border:1px solid var(--br-pale);border-radius:999px;padding:3px 12px;transition:.15s}
.sec-title a:hover{background:#ffffff;border-color:var(--br-gold);transform:translateY(-1px)}

/* dock tombol ruang tamu */
.room-bar{background:linear-gradient(180deg,#fffdf6,var(--paper-3));border:1px solid var(--line);border-radius:18px;padding:10px 14px 12px;box-shadow:0 4px 16px var(--br-shadow);gap:7px}
.room-bar .hint{flex:1 1 100%;margin:0 0 2px;font-size:1.3rem;line-height:1.25}
.room-btn{padding:6px 14px;box-shadow:0 2px 0 rgba(145,114,76,.35)}
.room-btn:active{transform:translateY(1px);box-shadow:none}
.room-btn.on{box-shadow:0 2px 0 #2e1120,0 4px 10px rgba(63,22,40,.3)}
.room-saved{margin-left:auto}

/* bingkai & suasana ruangan */
.room-wrap{border:8px solid #562037;box-shadow:0 0 0 2px #91724c,0 0 0 5px #3a1425,0 22px 46px rgba(53,19,34,.42);margin:6px 5px 32px}
.room-wrap::after{content:'';position:absolute;inset:0;z-index:5;pointer-events:none;border-radius:12px;box-shadow:inset 0 0 90px rgba(41,15,28,.40),inset 0 0 0 1px rgba(255,255,255,.07)}
.r-wall{background:
  radial-gradient(circle at 16px 16px, rgba(118,126,97,.15) 2px, transparent 2.7px) 0 0/32px 32px,
  repeating-linear-gradient(90deg, rgba(118,126,97,.10) 0 16px, transparent 16px 32px),
  radial-gradient(520px 280px at 50% 35%, rgba(255,246,214,.55), transparent 70%),
  linear-gradient(180deg,#e8dfc5,#d9cfaf)}
.r-wall::before{content:'';position:absolute;left:0;right:0;top:0;height:16px;background:linear-gradient(180deg,#f5eed8,#e0d6b6 55%,#b7a97f);box-shadow:0 3px 7px rgba(0,0,0,.2)}
.r-floor::after{content:'';position:absolute;inset:0;pointer-events:none;background:linear-gradient(105deg,transparent 28%,rgba(255,244,214,.17) 44%,transparent 60%),radial-gradient(460px 90px at 50% 0,rgba(0,0,0,.12),transparent 70%)}

/* tirai jendela: buka (menumpuk di sisi) / tutup (menutup kaca) */
.cpanel{transform-box:fill-box;transform:scaleX(.36);transition:transform 1s cubic-bezier(.65,0,.35,1),filter .6s}
.cpanel path{vector-effect:non-scaling-stroke}
.curtain.l .cpanel{transform-origin:0 0}
.curtain.r .cpanel{transform-origin:100% 0}
.curtain.r .cpanel{transition-delay:.06s}
.room-stage.curtain-closed .cpanel{transform:scaleX(1)}
.room-stage.curtain-closed:not(.night) .cpanel{filter:brightness(1.1) saturate(.95)}
.tie{transition:opacity .5s .25s}
.room-stage.curtain-closed .tie{opacity:0;transition-delay:0s}
.room-stage.booting .cpanel,.room-stage.booting .tie{transition:none!important}
.p-window{cursor:pointer}
/* sinar matahari / bulan dari jendela */
.sunbeam{opacity:0;transition:opacity .9s;pointer-events:none}
.sunbeam .bn{display:none}
.sunbeam .mote{animation:mote 7s ease-in-out infinite;transform-box:fill-box}
.room-stage:not(.night):not(.rain):not(.curtain-closed) .sunbeam{opacity:1}
.room-stage.night:not(.rain):not(.curtain-closed) .sunbeam{opacity:1}
.room-stage.night .sunbeam .bd{display:none}.room-stage.night .sunbeam .bn{display:inline}

/* kartu bawah */
.dl-card{border-radius:18px;border-top:4px solid var(--br-gold);background:linear-gradient(180deg,#fffdf6,var(--paper-3));box-shadow:0 6px 22px var(--br-shadow);transition:box-shadow .2s,transform .2s}
.dl-card:hover{box-shadow:0 14px 32px var(--br-shadow);transform:translateY(-2px)}
.loan-mini{padding:12px 18px;transition:background .15s}
.loan-mini:hover,.ann-item:hover{background:rgba(205,191,152,.16)}
.lm-ico,.ann-dot{flex:0 0 40px;height:40px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:1.2rem;background:var(--br-cream);box-shadow:inset 0 0 0 1.5px var(--br-pale)}
.ann-dot{flex-basis:36px;height:36px;border-radius:50%;font-size:1rem;background:linear-gradient(145deg,#f9e9ee,#ffffff);box-shadow:inset 0 0 0 1.5px #d9a9b8}
.lm-body,.ann-txt{min-width:0;flex:1}
.loan-mini-title{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pill{display:inline-block;font-size:.62rem;font-weight:800;letter-spacing:.5px;text-transform:uppercase;border-radius:999px;padding:2px 9px;margin-left:6px;vertical-align:middle}
.pill.b{background:#f6efd8;color:#7a5c2e;box-shadow:inset 0 0 0 1px #cdbf98}
.pill.r{background:#e8eedd;color:#4f5a3e;box-shadow:inset 0 0 0 1px #a2aa8e}
.ann-item{display:flex;gap:12px;align-items:flex-start;padding:13px 18px;transition:background .15s}
.ann-date{font-size:.68rem;color:var(--br-light);margin-top:3px;font-weight:700}
.empty-st{padding:28px 20px;text-align:center;color:var(--br-light);font-size:.86rem;line-height:1.6}
.empty-st b{display:block;font-size:2rem;margin-bottom:4px}
.empty-link{color:var(--br-main);font-weight:800;text-decoration:none}
.empty-link:hover{text-decoration:underline}
.pet-card{border-radius:18px}
.pet-card:hover{transform:translateY(-3px);box-shadow:0 12px 26px var(--br-shadow)}
.grow-box{border-radius:18px}

@media(prefers-reduced-motion:reduce){
  .rise,.wb-deco .tw,.wb-deco .stk,.sc-bar i,.sunbeam .mote{animation:none!important}
  .welcome-banner::after{display:none}
  .cpanel,.tie,.sunbeam{transition:none}
}
</style>

<?php if ($show_login_notif): ?>
<div class="login-notif" id="loginNotif">
   
    <div>
        <div style="font-weight:800; color:var(--br-dark); font-size:0.95rem;">Welcome back!</div>
        <div style="font-size:0.75rem; color:#8b6c47;">Signed in as <?= htmlspecialchars($name) ?></div>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($popup_notices)): ?>
<div class="ann-popup-overlay" id="noticePopupOverlay">
  <div class="ann-popup-box">
    <div class="ann-popup-hdr">
      <div>
        <div class="ann-popup-hdr-title">Notice from Admin</div>
        <div class="ann-popup-hdr-sub">You have <?= count($popup_notices) ?> new notice(s)</div>
      </div>
      <button class="ann-popup-close-btn" onclick="closeNoticePopup()">✕</button>
    </div>
    <div class="ann-popup-body">
      <?php foreach ($popup_notices as $nt): ?>
      <div class="ann-popup-item" style="cursor:default;">
        <div class="ann-popup-item-title"><?= notif_icon((string)$nt['type']) ?> <?= htmlspecialchars($nt['title']) ?></div>
        <?php if (!empty($nt['message'])): ?><div class="ann-popup-item-body"><?= htmlspecialchars($nt['message']) ?></div><?php endif; ?>
        <?php if (!empty($nt['reason'])): ?><div class="notice-popup-reason"><b>Reason from admin</b><?= nl2br(htmlspecialchars($nt['reason'])) ?></div><?php endif; ?>
        <div class="ann-popup-item-time"><?= date('d M Y, H:i', strtotime($nt['created_at'])) ?></div>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="ann-popup-ftr">
      <a href="user/announcements.php">View all →</a>
      <button class="ann-mark-all-btn" onclick="closeNoticePopup(true)">✓ Got it</button>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if (!empty($popup_announcements)): ?>
<div class="ann-popup-overlay" id="annPopupOverlay">
  <div class="ann-popup-box">
    <div class="ann-popup-hdr">
      <div>
        <div class="ann-popup-hdr-title">New Announcements</div>
        <div class="ann-popup-hdr-sub">You have <?= count($popup_announcements) ?> unread announcement(s)</div>
      </div>
      <button class="ann-popup-close-btn" onclick="closeAnnPopup()">✕</button>
    </div>
    <div class="ann-popup-body">
      <?php foreach ($popup_announcements as $ann): ?>
      <div class="ann-popup-item" data-id="<?= (int)$ann['id'] ?>" onclick="markOneRead(<?= (int)$ann['id'] ?>, this)">
        <div class="ann-popup-item-title"><?= htmlspecialchars($ann['judul']) ?></div>
        <div class="ann-popup-item-body"><?= htmlspecialchars(mb_strimwidth($ann['isi'], 0, 120, '...')) ?></div>
        <div class="ann-popup-item-time"><?= date('d M Y, H:i', strtotime($ann['created_at'])) ?></div>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="ann-popup-ftr">
      <a href="user/announcements.php">View all →</a>
      <button class="ann-mark-all-btn" onclick="markAllRead()">✓ Mark all as read</button>
    </div>
  </div>
</div>
<?php endif; ?>

<div class="welcome-banner rise">
  <svg class="wb-deco" viewBox="0 0 190 150" aria-hidden="true">
    <path class="tw" d="M22 34l3 8 8 3-8 3-3 8-3-8-8-3 8-3z" fill="#d9c893" style="animation-delay:.2s"/>
    <path class="tw" d="M164 22l2.4 6 6 2.4-6 2.4-2.4 6-2.4-6-6-2.4 6-2.4z" fill="#f0e7c6" style="animation-delay:1.1s"/>
    <path class="tw" d="M150 78l2 5 5 2-5 2-2 5-2-5-5-2 5-2z" fill="#d9c893" style="animation-delay:1.9s"/>
    <g class="stk">
      <ellipse cx="94" cy="134" rx="70" ry="6" fill="rgba(0,0,0,.28)"/>
      <rect x="30" y="108" width="128" height="22" rx="4" fill="#8a243d"/><rect x="30" y="108" width="128" height="6" rx="3" fill="#a83a55"/><path d="M42 120h104" stroke="#d9c893" stroke-width="1.6" opacity=".8"/>
      <rect x="42" y="86" width="108" height="22" rx="4" fill="#767e61"/><rect x="42" y="86" width="108" height="6" rx="3" fill="#8f987a"/><path d="M54 98h84" stroke="#e9deb7" stroke-width="1.6" opacity=".8"/>
      <rect x="36" y="66" width="112" height="20" rx="4" fill="#a98a4c"/><rect x="36" y="66" width="112" height="5" rx="2.5" fill="#c4ab6b"/><path d="M48 77h88" stroke="#f7f3e7" stroke-width="1.4" opacity=".7"/>
      <path d="M82 44H110V58Q110 66 96 66Q82 66 82 58Z" fill="#f7f3e7"/>
      <path d="M110 48Q122 48 120 56Q118 62 110 60" fill="none" stroke="#f7f3e7" stroke-width="3.5"/>
      <ellipse cx="96" cy="44" rx="14" ry="3" fill="#75583a"/>
      <g class="steam" fill="none" stroke="#ffffff" stroke-width="2.2" stroke-linecap="round" opacity=".85"><path d="M90 38q-4-6 0-12"/><path d="M97 38q-4-6 0-12"/><path d="M104 38q-4-6 0-12"/></g>
    </g>
  </svg>
  <div class="wb-main">
    <div class="wb-kicker"><span id="wbDate">Today</span></div>
    <div class="welcome-name"><span id="greet">Hello</span>, <?= htmlspecialchars($name) ?></div>
    <div class="welcome-sub">Warm tea, dim lamps, and books waiting for you…</div>
    <div class="wb-row">
      <div class="wbadge"><?= (int)$current_loans ?> Borrowed</div>
      <div class="wbadge"><?= (int)$returned_loans ?> Returned</div>
    </div>
    <div class="wb-row wb-actions">
      <a class="wb-act" href="user/rak_buku.php">Browse Books</a>
      <a class="wb-act ghost" href="user/pinjam_request.php">Borrow Request</a>
      <a class="wb-act ghost" href="user/announcements.php">Announcements</a>
    </div>
  </div>
</div>

<div class="stat-grid">
  <div class="stat-card sc-gold rise" data-emoji="" style="--d:.08s">
   
    <div><div class="stat-num"><span data-count="<?= (int)$total_books ?>"><?= (int)$total_books ?></span></div><div class="stat-lbl">Total Books</div></div>
  </div>
  <div class="stat-card sc-rose rise" data-emoji="" style="--d:.16s">
   
    <div><div class="stat-num"><span data-count="<?= (int)$current_loans ?>"><?= (int)$current_loans ?></span></div><div class="stat-lbl">Currently Borrowed</div></div>
  </div>
  <div class="stat-card sc-sage rise" data-emoji="" style="--d:.24s">
   
    <div><div class="stat-num"><span data-count="<?= (int)$returned_loans ?>"><?= (int)$returned_loans ?></span></div><div class="stat-lbl">Returned</div></div>
  </div>
  <div class="stat-card sc-amber rise" data-emoji="" style="--d:.32s" title="Unique books you have borrowed or marked as read — it makes your pets grow!">
   
    <div class="sc-grow">
      <div class="stat-num"><span data-count="<?= (int)$readPct ?>"><?= (int)$readPct ?></span><small>%</small></div>
      <div class="stat-lbl">Reading Progress</div>
      <div class="sc-bar"><i style="--w:<?= (int)$readPct ?>%"></i></div>
      <div class="sc-sub"><?= (int)$readDone ?> of <?= (int)$readTotal ?> books</div>
    </div>
  </div>
</div>

<!-- ═══════════════ RUANG TAMU ═══════════════ -->
<div class="sec-title">Your Library Living Room <a href="#" id="petAdoptLink">Adopt a pet →</a></div>
<div class="room-bar">
  <span class="hint" id="roomHint">Touch an item and drag it anywhere — tap the window to open or close the curtains — point at the sofa and your pet will hop up</span>
  <button type="button" class="room-btn" id="btnEdit" title="Add, resize, flip, or delete decorations">Decorate</button>
  <button type="button" class="room-btn" id="btnNight">Night</button>
  <button type="button" class="room-btn" id="btnCurtain" title="Open / close the window curtains" aria-pressed="false">Close curtains</button>
  <button type="button" class="room-btn on" id="btnLamp">Lamp</button>
  <button type="button" class="room-btn" id="btnRain">Rain</button>
  <button type="button" class="room-btn on" id="btnFollow" title="Pets follow your cursor (on touch screens: tap the floor)">Follow cursor</button>
  <button type="button" class="room-btn" id="btnAdopt">Adopt</button>
  <button type="button" class="room-btn" id="btnToy" title="Add toys, bowls, and beds for your pets">Toys</button>
  <button type="button" class="room-btn" id="btnSofa" title="Make your pets hop on / off the sofa">Sofa</button>
  <button type="button" class="room-btn" id="btnSleep" title="Bedtime for all pets">Sleep</button>
  <button type="button" class="room-btn" id="btnReset">↺ Reset layout</button>
  <span class="room-saved" id="roomSaved"></span>
</div>
<div class="deco-panel" id="decoPanel" hidden>
  <div class="t">Add decorations to the room (max. 30). Your pets will use bowls, yarn balls, and beds!</div>
  <div class="deco-list" id="decoList"></div>
</div>
<div class="deco-panel" id="toyPanel" hidden>
  <div class="t">Add toys &amp; pet supplies (max. 6 toys). Each pet only plays with toys that suit it (icons show who) — yarn/mouse/ball · ball/bone/duck · carrot/ball · wheel/carrot · bell/yarn. Press &amp; hold any toy/decoration to remove it. Click a toy → a matching pet comes to play: bite, carry, bat, peck or run. Beds are used for sleeping</div>
  <div class="deco-list" id="toyList"></div>
</div>

<div class="room-wrap" id="roomWrap">
 <div class="room-stage lamp-on booting" id="roomStage">
  <div class="r-wall"></div>
  <div class="r-wainscot"></div>
  <div class="r-floor"></div>
  <svg class="r-lights" id="rLights" viewBox="0 0 1000 60" aria-hidden="true"><path id="rLightsPath" d="M-10 6 Q125 52 250 14 T500 16 T750 14 T1010 6" fill="none" stroke="#562037" stroke-width="2"/></svg>
  <div class="lamp-glow" id="lampGlow"></div>

  <!-- RUG -->
  <div class="piece p-rug" data-key="rug" data-action="rug" data-cat="rug" data-w="380" data-h="110" data-dx="270" data-dy="450" tabindex="0" aria-label="Karpet">
    <svg viewBox="0 0 380 110" width="380" height="110">
      <ellipse cx="190" cy="58" rx="186" ry="50" fill="#8a243d"/>
      <ellipse cx="190" cy="56" rx="178" ry="46" fill="#8c6d48"/>
      <ellipse cx="190" cy="56" rx="160" ry="38" fill="none" stroke="#e9deb7" stroke-width="3" stroke-dasharray="10 7"/>
      <ellipse cx="190" cy="56" rx="138" ry="30" fill="#767e61"/>
      <ellipse cx="190" cy="56" rx="116" ry="23" fill="none" stroke="#e9deb7" stroke-width="2" opacity=".8"/>
      <ellipse cx="190" cy="56" rx="90" ry="16" fill="#dfd5b7"/>
      <path d="M120 56 q35 -14 70 0 t70 0" stroke="#8c6d48" stroke-width="3" fill="none"/>
    </svg>
  </div>

  <!-- WINDOW -->
  <div class="piece p-window" data-key="window" data-action="window" data-cat="wall" data-w="190" data-h="200" data-dx="40" data-dy="60" tabindex="0" aria-label="Window — curtains open (press to close)" title="Tap the window to open / close the curtains">
    <svg viewBox="0 0 190 200" width="190" height="200">
      <defs>
        <linearGradient id="skyD" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#dfcfd7"/><stop offset="1" stop-color="#ede3c0"/></linearGradient>
        <linearGradient id="skyN" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#33222d"/><stop offset="1" stop-color="#664b59"/></linearGradient>
        <linearGradient id="curtF" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stop-color="#6a7254"/><stop offset=".5" stop-color="#848d6c"/><stop offset="1" stop-color="#6a7254"/></linearGradient>
        <linearGradient id="beamD" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#fff1bd" stop-opacity=".62"/><stop offset=".7" stop-color="#fff1bd" stop-opacity=".16"/><stop offset="1" stop-color="#fff1bd" stop-opacity="0"/></linearGradient>
        <linearGradient id="beamN" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#cdd6ff" stop-opacity=".5"/><stop offset=".7" stop-color="#cdd6ff" stop-opacity=".12"/><stop offset="1" stop-color="#cdd6ff" stop-opacity="0"/></linearGradient>
      </defs>
      <rect x="28" y="22" width="134" height="150" fill="url(#skyD)"/>
      <g class="sky-day"><circle cx="128" cy="56" r="14" fill="#d9c893"/><ellipse cx="70" cy="70" rx="22" ry="8" fill="#ffffff" opacity=".9"/><ellipse cx="84" cy="64" rx="14" ry="8" fill="#ffffff" opacity=".9"/></g>
      <path d="M28 150 Q70 120 110 142 T162 130 V172 H28Z" fill="#7d8567"/>
      <g class="sky-night"><rect x="28" y="22" width="134" height="150" fill="url(#skyN)"/>
        <circle cx="126" cy="54" r="13" fill="#f0e7c6"/><circle cx="132" cy="50" r="11" fill="#412d39"/>
        <circle cx="52" cy="46" r="1.6" fill="#ffffff"/><circle cx="84" cy="36" r="1.3" fill="#ffffff"/><circle cx="104" cy="82" r="1.5" fill="#ffffff"/><circle cx="62" cy="96" r="1.2" fill="#ffffff"/><circle cx="144" cy="102" r="1.4" fill="#ffffff"/>
        <path d="M28 150 Q70 124 110 144 T162 134 V172 H28Z" fill="#432e3b"/></g>
<defs><clipPath id="winClip"><rect x="28" y="22" width="134" height="150"/></clipPath></defs>
      <g class="rain-g" clip-path="url(#winClip)"><rect class="sky-rain" x="28" y="22" width="134" height="150" fill="#7e6170"/><line x1="36" y1="10" x2="33" y2="24" stroke="#e7dbe0" stroke-width="1.6" stroke-linecap="round" style="animation-delay:-0.05s"/><line x1="45" y1="10" x2="42" y2="24" stroke="#e7dbe0" stroke-width="1.6" stroke-linecap="round" style="animation-delay:-0.40s"/><line x1="54" y1="10" x2="51" y2="24" stroke="#e7dbe0" stroke-width="1.6" stroke-linecap="round" style="animation-delay:-0.15s"/><line x1="63" y1="10" x2="60" y2="24" stroke="#e7dbe0" stroke-width="1.6" stroke-linecap="round" style="animation-delay:-0.55s"/><line x1="72" y1="10" x2="69" y2="24" stroke="#e7dbe0" stroke-width="1.6" stroke-linecap="round" style="animation-delay:-0.30s"/><line x1="81" y1="10" x2="78" y2="24" stroke="#e7dbe0" stroke-width="1.6" stroke-linecap="round" style="animation-delay:-0.60s"/><line x1="90" y1="10" x2="87" y2="24" stroke="#e7dbe0" stroke-width="1.6" stroke-linecap="round" style="animation-delay:-0.10s"/><line x1="99" y1="10" x2="96" y2="24" stroke="#e7dbe0" stroke-width="1.6" stroke-linecap="round" style="animation-delay:-0.45s"/><line x1="108" y1="10" x2="105" y2="24" stroke="#e7dbe0" stroke-width="1.6" stroke-linecap="round" style="animation-delay:-0.25s"/><line x1="117" y1="10" x2="114" y2="24" stroke="#e7dbe0" stroke-width="1.6" stroke-linecap="round" style="animation-delay:-0.50s"/><line x1="126" y1="10" x2="123" y2="24" stroke="#e7dbe0" stroke-width="1.6" stroke-linecap="round" style="animation-delay:-0.20s"/><line x1="135" y1="10" x2="132" y2="24" stroke="#e7dbe0" stroke-width="1.6" stroke-linecap="round" style="animation-delay:-0.35s"/><line x1="144" y1="10" x2="141" y2="24" stroke="#e7dbe0" stroke-width="1.6" stroke-linecap="round" style="animation-delay:-0.58s"/><line x1="153" y1="10" x2="150" y2="24" stroke="#e7dbe0" stroke-width="1.6" stroke-linecap="round" style="animation-delay:-0.12s"/></g>
      <rect x="28" y="22" width="134" height="150" fill="none" stroke="#6f4344" stroke-width="8"/>
      <path d="M95 22V172M28 97H162" stroke="#6f4344" stroke-width="5"/>
      <rect x="18" y="170" width="154" height="12" rx="3" fill="#75583a"/>
      <g class="sunbeam" aria-hidden="true">
        <g class="bd"><polygon points="34,172 158,172 262,440 112,440" fill="url(#beamD)"/>
          <circle class="mote" cx="90" cy="230" r="1.8" fill="#fff6d6"/><circle class="mote" cx="130" cy="280" r="1.4" fill="#fff6d6" style="animation-delay:-2s"/><circle class="mote" cx="118" cy="340" r="2" fill="#fff6d6" style="animation-delay:-4s"/><circle class="mote" cx="160" cy="320" r="1.3" fill="#fff6d6" style="animation-delay:-5.5s"/><circle class="mote" cx="70" cy="200" r="1.2" fill="#fff6d6" style="animation-delay:-3s"/></g>
        <g class="bn"><polygon points="34,172 158,172 262,440 112,440" fill="url(#beamN)"/>
          <circle class="mote" cx="100" cy="250" r="1.6" fill="#e4e9ff"/><circle class="mote" cx="140" cy="300" r="1.3" fill="#e4e9ff" style="animation-delay:-3s"/></g>
      </g>
      <line x1="6" y1="12" x2="184" y2="12" stroke="#91724c" stroke-width="5" stroke-linecap="round"/>
      <circle cx="5" cy="12" r="5" fill="#a98a4c"/><circle cx="185" cy="12" r="5" fill="#a98a4c"/>
      <g class="curtain l"><g class="cpanel"><path d="M9 14 H99 V171 Q94 179 89 172 Q84 173 79 172 Q74 179 69 172 Q64 173 59 172 Q54 179 49 172 Q44 173 39 172 Q34 179 29 172 Q24 173 19 172 Q14 179 9 172 Z" fill="url(#curtF)"/><g fill="none" stroke-linecap="round"><path d="M20 14 Q23 95 19 174" stroke="#586045" stroke-width="2.2"/><path d="M42 14 Q45 95 41 174" stroke="#586045" stroke-width="2.2"/><path d="M64 14 Q67 95 63 174" stroke="#586045" stroke-width="2.2"/><path d="M86 14 Q89 95 85 174" stroke="#586045" stroke-width="2.2"/><path d="M26 14 Q29 95 25 174" stroke="#a3ac8a" stroke-width="1.5" opacity=".55"/><path d="M48 14 Q51 95 47 174" stroke="#a3ac8a" stroke-width="1.5" opacity=".55"/><path d="M70 14 Q73 95 69 174" stroke="#a3ac8a" stroke-width="1.5" opacity=".55"/><path d="M92 14 Q95 95 91 174" stroke="#a3ac8a" stroke-width="1.5" opacity=".55"/></g><rect x="9" y="14" width="90" height="7" fill="#5a6247"/><path d="M9 21H99" stroke="#aab391" stroke-width="1" opacity=".5"/></g></g><g class="curtain r"><g class="cpanel"><path d="M91 14 H181 V171 Q176 179 171 172 Q166 173 161 172 Q156 179 151 172 Q146 173 141 172 Q136 179 131 172 Q126 173 121 172 Q116 179 111 172 Q106 173 101 172 Q96 179 91 172 Z" fill="url(#curtF)"/><g fill="none" stroke-linecap="round"><path d="M98 14 Q101 95 97 174" stroke="#586045" stroke-width="2.2"/><path d="M120 14 Q123 95 119 174" stroke="#586045" stroke-width="2.2"/><path d="M142 14 Q145 95 141 174" stroke="#586045" stroke-width="2.2"/><path d="M164 14 Q167 95 163 174" stroke="#586045" stroke-width="2.2"/><path d="M104 14 Q107 95 103 174" stroke="#a3ac8a" stroke-width="1.5" opacity=".55"/><path d="M126 14 Q129 95 125 174" stroke="#a3ac8a" stroke-width="1.5" opacity=".55"/><path d="M148 14 Q151 95 147 174" stroke="#a3ac8a" stroke-width="1.5" opacity=".55"/><path d="M170 14 Q173 95 169 174" stroke="#a3ac8a" stroke-width="1.5" opacity=".55"/></g><rect x="91" y="14" width="90" height="7" fill="#5a6247"/><path d="M91 21H181" stroke="#aab391" stroke-width="1" opacity=".5"/></g></g>
      <g class="tie"><path d="M8 100 Q25 109 42 100" stroke="#a98a4c" stroke-width="5" fill="none" stroke-linecap="round"/><circle cx="25" cy="112" r="3.2" fill="#c4ab6b"/><path d="M25 114V124" stroke="#c4ab6b" stroke-width="2"/>
        <path d="M148 100 Q165 109 182 100" stroke="#a98a4c" stroke-width="5" fill="none" stroke-linecap="round"/><circle cx="165" cy="112" r="3.2" fill="#c4ab6b"/><path d="M165 114V124" stroke="#c4ab6b" stroke-width="2"/></g>
    </svg>
  </div>

  <!-- CLOCK -->
  <div class="piece p-clock" data-key="clock" data-action="clock" data-cat="wall" data-w="70" data-h="70" data-dx="265" data-dy="70" tabindex="0" aria-label="Wall clock">
    <svg viewBox="0 0 70 70" width="70" height="70">
      <circle cx="35" cy="35" r="33" fill="#91724c"/><circle cx="35" cy="35" r="29" fill="#f1ebda"/>
      <g stroke="#562037" stroke-width="2" stroke-linecap="round"><path d="M35 8V13M35 57V62M8 35H13M57 35H62"/></g>
      <g stroke="#987a52" stroke-width="1"><path d="M48.5 11.6l-2.5 4.3M58.4 21.5l-4.3 2.5M58.4 48.5l-4.3-2.5M48.5 58.4l-2.5-4.3M21.5 58.4l2.5-4.3M11.6 48.5l4.3-2.5M11.6 21.5l4.3 2.5M21.5 11.6l2.5 4.3"/></g>
      <line id="hH" x1="35" y1="35" x2="35" y2="19" stroke="#351322" stroke-width="3" stroke-linecap="round"/>
      <line id="hM" x1="35" y1="35" x2="35" y2="13" stroke="#351322" stroke-width="2" stroke-linecap="round"/>
      <line id="hS" x1="35" y1="38" x2="35" y2="11" stroke="#af3852" stroke-width="1"/>
      <circle cx="35" cy="35" r="2.4" fill="#af3852"/>
    </svg>
  </div>

  <!-- LUKISAN VAN GOGH A: Bunga Matahari (gambar diisi oleh JS dari katalog PAINT) -->
  <div class="piece p-frame" data-key="frameA" data-action="frame" data-art="sun" data-cat="wall" data-w="80" data-h="100" data-dx="350" data-dy="58" tabindex="0" aria-label="Sunflowers painting by Van Gogh (touch for details)"></div>

  <!-- LUKISAN VAN GOGH B: Malam Berbintang -->
  <div class="piece p-frame" data-key="frameB" data-action="frame" data-art="starry" data-cat="wall" data-w="104" data-h="84" data-dx="445" data-dy="66" tabindex="0" aria-label="The Starry Night painting by Van Gogh (touch for details)"></div>

  <!-- TOP 10 BOOKCASE -->
  <div class="piece p-shelf" data-key="shelf" data-cat="floor" data-w="310" data-h="330" data-dx="660" data-dy="74" tabindex="0" aria-label="Top 10 Best Seller shelf">
    <div class="bc-sign">Top 10 Best Seller</div>
    <div class="bc-frame">
      <?php foreach ([array_slice($topBooks,0,5), array_slice($topBooks,5,5)] as $ri => $rowBooks): ?>
      <div class="bc-row">
        <?php if (empty($rowBooks) && $ri === 0): ?><span class="bc-empty">No borrowing data yet</span><?php endif; ?>
        <?php foreach ($rowBooks as $j => $b):
            $rank  = $ri * 5 + $j + 1;
            $cover = !empty($b['cover_image']) ? 'uploads/covers/' . $b['cover_image'] : '';
            $bg    = $pastelColors[$b['id'] % count($pastelColors)];
        ?>
        <div class="bc-book r<?= $rank ?>" style="background:<?= $bg ?>"
             data-top="1" data-id="<?= (int)$b['id'] ?>" data-title="<?= htmlspecialchars($b['title'], ENT_QUOTES) ?>"
             data-author="<?= htmlspecialchars($b['author'] ?? '', ENT_QUOTES) ?>" data-cover="<?= htmlspecialchars($cover, ENT_QUOTES) ?>"
             data-borrowed="<?= (int)$b['total_borrowed'] ?>" data-stok="<?= (int)$b['stok'] ?>" data-rank="<?= $rank ?>"
             title="#<?= $rank ?> <?= htmlspecialchars($b['title'], ENT_QUOTES) ?>">
          <span class="bc-rank"><?= $rank ?></span>
          <?php if ($cover): ?><img src="<?= htmlspecialchars($cover) ?>" alt="" draggable="false" loading="lazy"><?php else: ?><span class="bc-ph"><?= htmlspecialchars(mb_strimwidth($b['title'], 0, 34, '…')) ?></span><?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- SOFA -->
  <div class="piece p-sofa" data-key="sofa" data-action="bounce" data-cat="floor" data-w="300" data-h="150" data-dx="300" data-dy="270" tabindex="0" aria-label="Sofa">
    <svg viewBox="0 0 300 150" width="300" height="150">
      <ellipse cx="150" cy="146" rx="142" ry="6" fill="rgba(0,0,0,.25)"/>
      <rect x="22" y="8" width="256" height="100" rx="30" fill="#464d39"/><rect x="34" y="16" width="232" height="20" rx="10" fill="#585e48" opacity=".7"/>
      <rect x="0" y="52" width="50" height="86" rx="22" fill="#535945"/><rect x="250" y="52" width="50" height="86" rx="22" fill="#535945"/>
      <rect x="34" y="78" width="232" height="56" rx="16" fill="#61684f"/><path d="M150 82V130" stroke="#464d39" stroke-width="2" opacity=".55"/>
      <rect x="30" y="134" width="12" height="14" rx="3" fill="#351322"/><rect x="258" y="134" width="12" height="14" rx="3" fill="#351322"/>
      <g transform="rotate(-8 90 62)"><rect x="62" y="34" width="56" height="54" rx="12" fill="#a98a4c"/><path d="M70 46h40M70 56h40M70 66h40" stroke="#c4ab6b" stroke-width="3"/></g>
      <g transform="rotate(9 212 62)"><rect x="184" y="36" width="54" height="52" rx="12" fill="#e9deb7"/><circle cx="211" cy="62" r="11" fill="none" stroke="#a2865c" stroke-width="3"/></g>
      <path d="M252 56 Q282 54 292 72 L297 128 Q274 136 254 126Z" fill="#a1855b"/><path d="M262 60V130M274 60V132M286 66V130" stroke="#e9deb7" stroke-width="2" opacity=".75"/>
    </svg>
  </div>

  <!-- ARMCHAIR -->
  <div class="piece p-chair" data-key="chair" data-action="bounce" data-cat="floor" data-w="150" data-h="140" data-dx="140" data-dy="290" tabindex="0" aria-label="Kursi santai">
    <svg viewBox="0 0 150 140" width="150" height="140">
      <ellipse cx="75" cy="136" rx="66" ry="5" fill="rgba(0,0,0,.25)"/>
      <rect x="18" y="4" width="114" height="104" rx="28" fill="#93744e"/><rect x="30" y="14" width="90" height="18" rx="9" fill="#ab9268" opacity=".7"/>
      <rect x="26" y="72" width="98" height="46" rx="14" fill="#a2865c"/>
      <rect x="0" y="52" width="36" height="80" rx="16" fill="#8c6d48"/><rect x="114" y="52" width="36" height="80" rx="16" fill="#8c6d48"/>
      <rect x="22" y="118" width="10" height="18" rx="3" fill="#351322"/><rect x="118" y="118" width="10" height="18" rx="3" fill="#351322"/>
      <g transform="rotate(-10 75 60)"><rect x="52" y="38" width="46" height="42" rx="10" fill="#dfd5b7"/><path d="M60 50h30M60 58h30M60 66h30" stroke="#a98a4c" stroke-width="2.5"/></g>
    </svg>
  </div>

  <!-- PLANT -->
  <div class="piece p-plant" data-key="plant" data-action="plant" data-cat="floor" data-w="100" data-h="170" data-dx="26" data-dy="262" tabindex="0" aria-label="Tanaman monstera">
    <svg viewBox="0 0 100 170" width="100" height="170">
      <ellipse cx="50" cy="168" rx="34" ry="4" fill="rgba(0,0,0,.25)"/>
      <g class="leaves">
        <path d="M50 125 C20 110 8 70 22 40 C42 52 52 90 50 125Z" fill="#5f664d"/>
        <path d="M50 125 C80 108 94 66 80 36 C58 50 48 90 50 125Z" fill="#71795b"/>
        <path d="M50 125 C34 95 36 55 50 14 C64 55 66 95 50 125Z" fill="#505642"/>
        <path d="M50 125 C18 118 2 98 6 76 C28 82 46 100 50 125Z" fill="#80886b"/>
        <path d="M50 125 C82 118 98 98 94 76 C72 82 54 100 50 125Z" fill="#5e654c"/>
        <path d="M50 125V30M50 120C36 100 26 78 22 46M50 120C64 100 74 78 80 40" stroke="#3e4432" stroke-width="1.4" fill="none" opacity=".7"/>
      </g>
      <rect x="20" y="118" width="60" height="12" rx="4" fill="#a2865c"/><path d="M24 128H76L70 166H30Z" fill="#93744e"/><path d="M30 142H70" stroke="#bda161" stroke-width="2"/>
    </svg>
  </div>

  <!-- FLOOR LAMP -->
  <div class="piece p-lamp on" data-key="lamp" data-cat="floor" data-w="60" data-h="230" data-dx="598" data-dy="200" data-glow="30,60" data-action="lamp" tabindex="0" aria-label="Floor lamp (click to turn on/off)">
    <svg viewBox="0 0 60 230" width="60" height="230">
      <ellipse cx="30" cy="226" rx="22" ry="4" fill="rgba(0,0,0,.28)"/>
      <ellipse cx="30" cy="220" rx="20" ry="6" fill="#351322"/><rect x="28" y="64" width="4" height="156" fill="#91724c"/>
      <circle cx="30" cy="62" r="5" fill="#e4d6a9"/>
      <path class="lamp-shade" d="M12 8H48L58 64H2Z" stroke="#91724c" stroke-width="2"/>
      <path d="M16 20H44M13 36H47M10 50H50" stroke="#c4b48b" stroke-width="1.2" opacity=".6"/>
    </svg>
  </div>

  <!-- COFFEE TABLE -->
  <div class="piece p-table" data-key="table" data-action="table" data-cat="floor" data-w="200" data-h="110" data-dx="360" data-dy="480" tabindex="0" aria-label="Meja kopi">
    <svg viewBox="0 0 200 110" width="200" height="110">
      <ellipse cx="100" cy="108" rx="92" ry="3" fill="rgba(0,0,0,.25)"/>
      <rect x="18" y="76" width="10" height="32" rx="2" fill="#652b45"/><rect x="172" y="76" width="10" height="32" rx="2" fill="#652b45"/>
      <rect x="4" y="62" width="192" height="16" rx="6" fill="#8a6c47"/><rect x="4" y="62" width="192" height="5" rx="3" fill="#a0835a"/>
      <rect x="28" y="52" width="56" height="10" rx="2" fill="#767e61"/><rect x="32" y="42" width="48" height="10" rx="2" fill="#93744e"/><rect x="30" y="32" width="50" height="10" rx="2" fill="#a98a4c"/>
      <path d="M40 36h20" stroke="#dece9d" stroke-width="2"/>
      <ellipse cx="132" cy="62" rx="22" ry="4" fill="#e9e1cb"/><path d="M118 40H146V54Q146 62 132 62Q118 62 118 54Z" fill="#f7f3e7" stroke="#d5caa7" stroke-width="1.5"/><path d="M146 44Q158 44 156 52Q154 58 146 56" fill="none" stroke="#f7f3e7" stroke-width="3"/>
      <ellipse cx="132" cy="42" rx="12" ry="2.5" fill="#75583a"/>
      <g class="steam" fill="none" stroke="#ffffff" stroke-width="2.2" stroke-linecap="round" opacity=".8"><path d="M126 36q-4-6 0-12"/><path d="M133 36q-4-6 0-12"/><path d="M140 36q-4-6 0-12"/></g>
      <rect x="168" y="46" width="8" height="16" rx="2" fill="#e9deb7"/><path d="M172 46q-3-5 0-8q3 3 0 8Z" fill="#c0a565"/>
    </svg>
  </div>

  <!-- SIDE TABLE (link ke My Loans) -->
  <div class="piece p-side" data-key="side" data-cat="floor" data-w="100" data-h="130" data-dx="730" data-dy="470" data-href="user/loans.php" tabindex="0" aria-label="Your book stack — open My Loans" title="Books you are currently borrowing → My Loans">
    <span class="side-badge"><?= (int)$current_loans ?> borrowed</span>
    <svg viewBox="0 0 100 130" width="100" height="130">
      <ellipse cx="50" cy="127" rx="30" ry="3.5" fill="rgba(0,0,0,.25)"/>
      <ellipse cx="50" cy="122" rx="26" ry="5" fill="#652b45"/><rect x="46" y="86" width="8" height="36" fill="#6f4344"/>
      <ellipse cx="50" cy="86" rx="44" ry="9" fill="#8a6c47"/><ellipse cx="50" cy="83" rx="44" ry="9" fill="#a0835a"/>
      <rect x="16" y="66" width="56" height="12" rx="2" fill="#93744e"/><rect x="20" y="55" width="50" height="11" rx="2" fill="#767e61"/><rect x="14" y="44" width="54" height="11" rx="2" fill="#a98a4c"/><rect x="22" y="34" width="44" height="10" rx="2" fill="#585e48"/>
      <path d="M22 72h36M26 60h30M20 50h32" stroke="#dece9d" stroke-width="1.5" opacity=".7"/>
      <path d="M76 82V66H88V82Q88 85 82 85Q76 85 76 82Z" fill="#f7f3e7" stroke="#d5caa7" stroke-width="1.2"/>
    </svg>
  </div>

 </div>
 <div class="sel-tools" id="selTools" hidden>
   <button type="button" data-a="smaller" title="Smaller">&minus;</button>
   <button type="button" data-a="bigger" title="Larger">+</button>
   <button type="button" data-a="flip" title="Flip horizontally">↔</button>
   <button type="button" data-a="norm" title="Normal size">↺</button>
   <button type="button" data-a="del" title="Delete decoration">&#10005;</button>
 </div>
 <div class="room-toast" id="roomToast" role="status" aria-live="polite"></div>
</div>

<!-- ═══════════════ HEWAN PELIHARAAN ═══════════════ -->
<div class="sec-title">Your Pets <a href="#" id="petAdoptLink2" onclick="document.getElementById('btnAdopt').click();return false;">＋ Adopt new</a></div>
<div class="grow-box" id="growBox" hidden></div>
<div class="pet-grid" id="petGrid"></div>

<div class="dl-grid rise" style="--d:.1s">
  <div>
    <div class="sec-title" style="margin-bottom:8px">My Borrowings <a href="user/loans.php">View all →</a></div>
    <div class="dl-card">
      <?php if (empty($my_loans)): ?>
        <div class="empty-st">No borrowing history yet<br><a class="empty-link" href="user/rak_buku.php">Find your first book →</a></div>
      <?php else: foreach($my_loans as $l): ?>
        <div class="loan-mini">
          <div class="lm-ico"><?= $l['status']==='dipinjam' ? '' : '' ?></div>
          <div class="lm-body">
            <div class="loan-mini-title"><?= htmlspecialchars($l['title']) ?></div>
            <div class="loan-mini-date">
              <?= date('d M Y', strtotime($l['tgl_pinjam'])) ?>
              <?php if ($l['status']==='dipinjam'): ?>
                <span class="pill b">Borrowed</span>
              <?php else: ?>
                <span class="pill r">Returned</span>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>
  <div>
    <div class="sec-title" style="margin-bottom:8px">Announcements <a href="user/announcements.php">View all →</a></div>
    <div class="dl-card">
      <?php if (empty($announcements)): ?>
        <div class="empty-st">No announcements yet</div>
      <?php else: foreach($announcements as $a): ?>
        <div class="ann-item">
         
          <div class="ann-txt">
            <div class="ann-ttl"><?= htmlspecialchars($a['judul'] ?? '') ?></div>
            <div class="ann-body"><?= htmlspecialchars(mb_strimwidth($a['isi'] ?? '', 0, 80, '...')) ?></div>
            <?php if (!empty($a['created_at'])): ?><div class="ann-date"><?= date('d M Y', strtotime($a['created_at'])) ?></div><?php endif; ?>
          </div>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>
</div>

<div class="book-modal-overlay" id="bookModal">
  <div class="book-modal-box">
    <div class="book-modal-cover" id="bmCover"></div>
    <div class="book-modal-title" id="bmTitle"></div>
    <div class="book-modal-author" id="bmAuthor"></div>
    <div class="book-modal-desc" id="bmDesc"></div>
    <a href="user/pinjam_request.php" id="bmLink" class="book-modal-link">Request to Borrow</a>
    <button class="book-modal-close" onclick="closeBookModal()">✕ Close</button>
  </div>
</div>

<div class="book-modal-overlay" id="adoptModal">
  <div class="book-modal-box" style="max-width:480px">
    <div class="book-modal-title">Adopt a Pet</div>
    <div class="book-modal-author">Choose your new friend — they will live in your library living room</div>
    <div class="adopt-types" id="adoptTypes"></div>
    <div class="adopt-cols" id="adoptCols"></div>
    <input type="text" class="adopt-input" id="adoptName" maxlength="20" placeholder="Give it a name (max. 20 characters)" autocomplete="off">
    <div class="adopt-msg" id="adoptMsg"></div>
    <button type="button" class="book-modal-link" id="adoptGo" style="border:0;cursor:pointer">Adopt</button>
    <button type="button" class="book-modal-close" id="adoptCancel">✕ Cancel</button>
  </div>
</div>

<div class="book-modal-overlay" id="artModal">
  <div class="book-modal-box art-box" role="dialog" aria-modal="true" aria-labelledby="artTitle">
    <div class="art-big" id="artBig"></div>
    <div class="art-title" id="artTitle"></div>
    <div class="art-orig" id="artOrig"></div>
    <div class="art-meta" id="artMeta"></div>
    <p class="art-text" id="artText"></p>
    <div class="art-fact" id="artFact"></div>
    <div class="art-note">A simple Van Gogh–style illustration, not a reproduction of the original painting.</div>
    <button type="button" class="book-modal-close" id="artClose">✕ Close</button>
  </div>
</div>

<script>
const annIds = <?= json_encode(array_column($popup_announcements, 'id')) ?>;
const pastelColors = <?= json_encode($pastelColors) ?>;

/* ═════════ RUANG TAMU v22: perabot bisa digeser, dekorasi, hujan, malam/siang, lampu, HEWAN PELIHARAAN ═════════ */
(function () {
  'use strict';
  const W = 1000, H = 620;
  const $ = id => document.getElementById(id);
  const wrap = $('roomWrap'), stage = $('roomStage'), glow = $('lampGlow'), tools = $('selTools'), toastEl = $('roomToast');
  const btn = { edit: $('btnEdit'), night: $('btnNight'), lamp: $('btnLamp'), rain: $('btnRain'), curtain: $('btnCurtain'), adopt: $('btnAdopt'), reset: $('btnReset'), follow: $('btnFollow'), toy: $('btnToy'), sleep: $('btnSleep'), sofa: $('btnSofa') };
  const savedLbl = $('roomSaved'), decoPanel = $('decoPanel'), hint = $('roomHint');
  const LS_KEY = 'libello_room_v2_' + <?= (int)$user_id ?>;
  const SERVER = <?= json_encode($roomJson ? json_decode($roomJson, true) : null, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const CSRF = <?= json_encode($petCsrf) ?>;
  const RATES = { k: <?= PET_KENYANG_DECAY ?>, s: <?= PET_SENANG_DECAY ?> };          // {k: kenyang/jam, s: senang/jam}
  const PETS0 = <?= json_encode($petsList, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  const MAXPET = <?= (int)PET_MAX ?>;
  const UID = <?= (int)$user_id ?>;
  const PROG0 = <?= json_encode($petProg, JSON_HEX_TAG | JSON_HEX_AMP) ?>;      // progres membaca → level & ukuran hewan
  const FOLLOW_KEY = 'libello_follow_' + UID;
  const LV_KEY = id => 'libello_petlv_' + UID + '_' + id;
  const RM = !!(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches);
  const HINT_OFF = 'Touch an item and drag it anywhere — tap the window to open or close the curtains — point at the sofa and your pet will hop up';
  const HINT_ON = 'Decorate mode: click an item to resize, flip, or delete it. Drag to move.';

  const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
  const rand = (a, b) => a + Math.random() * (b - a);
  const num = (el, k) => parseFloat(el.dataset[k]) || 0;
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const SH = '<ellipse class="shadow" cx="44" cy="66" rx="30" ry="3.5" fill="rgba(0,0,0,.25)"/>';

  /* ───────── LUKISAN VAN GOGH (ilustrasi SVG sederhana; disentuh → penjelasan) ───────── */
  const lcg = seed => () => (seed = (seed * 16807) % 2147483647) / 2147483647;
  const f1 = n => (+n).toFixed(1);
  const sunflower = (x, y, R) =>
    '<circle cx="' + x + '" cy="' + y + '" r="' + R + '" fill="none" stroke="#9e7f47" stroke-width="' + f1(R * .62) + '" stroke-dasharray="' + f1(R * .62) + ' ' + f1(R * .28) + '"/>' +
    '<circle cx="' + x + '" cy="' + y + '" r="' + f1(R * .8) + '" fill="none" stroke="#ba9d5c" stroke-width="' + f1(R * .4) + '" stroke-dasharray="' + f1(R * .45) + ' ' + f1(R * .3) + '"/>' +
    '<circle cx="' + x + '" cy="' + y + '" r="' + f1(R * .48) + '" fill="#6a5230"/><circle cx="' + x + '" cy="' + y + '" r="' + f1(R * .28) + '" fill="#544125"/>';
  const star = (x, y, k) => '<circle cx="' + x + '" cy="' + y + '" r="' + f1(k * 2.4) + '" fill="none" stroke="#cbb474" stroke-width=".6" opacity=".55"/><circle cx="' + x + '" cy="' + y + '" r="' + f1(k * 1.2) + '" fill="#e4d6a9"/>';
  const PAINT = {
    sun: { title: 'Sunflowers', orig: 'Sunflowers', year: '1888', w: 80, h: 100, vb: '0 0 80 100',
      place: 'Arles, France · oil on canvas',
      museum: 'National Gallery, London (another version is at the Van Gogh Museum, Amsterdam)',
      text: `Van Gogh painted this series of sunflowers in Arles, in the south of France, to decorate the room of his friend, the painter Paul Gauguin, in the "Yellow House". The painting plays almost entirely with yellow, from bright chrome yellow to warm ochre, proving that a single color can have many shades. The flowers are shown from fresh bloom to the first signs of wilting.`,
      fact: `He made several versions of this painting, and signed his name, "Vincent", on the vase.`,
      art: () => {
        const r = lcg(3); let s = '<rect width="80" height="100" fill="#b29352"/><rect y="84" width="80" height="16" fill="#927441"/>';
        for (let i = 0; i < 26; i++) { const x = r() * 80, y = r() * 82; s += '<path d="M' + f1(x) + ' ' + f1(y) + ' l' + f1(r() * 10 - 3) + ' ' + f1(r() * 5) + '" stroke="' + (i % 2 ? '#c9b071' : '#9e7f47') + '" stroke-width="1.4" stroke-linecap="round" opacity=".6"/>'; }
        const F = [[40, 26, 10], [24, 38, 9], [57, 36, 9.5], [33, 53, 8.5], [50, 54, 8.5], [41, 40, 8], [16, 57, 6.5], [65, 57, 6.5]];
        F.forEach(f => { s += '<path d="M41 72 Q' + f1((41 + f[0]) / 2) + ' ' + f1((72 + f[1]) / 2 + 6) + ' ' + f[0] + ' ' + f[1] + '" stroke="#4d5440" stroke-width="1.8" fill="none"/>'; });
        s += '<path d="M41 72 Q30 66 22 70 Q30 60 41 66Z" fill="#5a614a"/><path d="M41 72 Q54 66 62 71 Q54 60 41 66Z" fill="#4d5440"/>';
        F.forEach(f => { s += sunflower(f[0], f[1], f[2]); });
        s += '<path d="M31 70 H51 Q55 82 52 92 H30 Q27 82 31 70Z" fill="#a4854a" stroke="#80653a" stroke-width="1"/><path d="M29.5 80 H52.5" stroke="#80653a" stroke-width="1.2"/><text x="41" y="87.5" text-anchor="middle" font-family="serif" font-size="4.2" font-weight="700" fill="#664f2e">Vincent</text>';
        return s;
      } },
    starry: { title: 'The Starry Night', orig: 'The Starry Night', year: '1889', w: 104, h: 84, vb: '0 0 100 76',
      place: 'Saint-Rémy-de-Provence, France · oil on canvas',
      museum: 'Museum of Modern Art (MoMA), New York — since 1941',
      text: `Van Gogh painted this in June 1889 from his bedroom window at the Saint-Paul-de-Mausole asylum, where he had admitted himself. The sky swirls with blue eddies and glowing stars, while the small village below is calm. The dark cypress tree seems to connect earth and sky. The village was partly invented from memory and imagination, not a scene that actually existed.`,
      fact: `Although it is now one of the most famous paintings in the world, Van Gogh himself is said to have been unhappy with the result.`,
      art: () => {
        let s = '<rect width="100" height="76" fill="#4f3946"/>';
        [['#735765', 4.2, 'M-4 20 C14 8 24 30 40 20 S62 10 74 22 S92 30 104 16'], ['#9a7b89', 3, 'M-4 30 C12 20 26 40 42 31 S64 22 76 33 S94 40 104 28'], ['#c7b0bb', 1.8, 'M-4 12 C16 2 28 22 44 12 S66 4 78 14 S96 20 104 8'], ['#af919e', 2, 'M-4 40 C14 32 30 46 46 40 S70 32 84 42 S98 46 104 38']]
          .forEach(b => { s += '<path d="' + b[2] + '" stroke="' + b[0] + '" stroke-width="' + b[1] + '" fill="none" stroke-linecap="round"/>'; });
        s += '<path d="M46 24 c3-9 15-8 15 1 c0 8-10 10-12 3 c-2-5 3-8 6-5" fill="none" stroke="#d7c5cd" stroke-width="2.2" stroke-linecap="round"/><path d="M49 25 c2-5 9-4 9 1 c0 5-6 6-7 2" fill="none" stroke="#f4edf0" stroke-width="1.1" stroke-linecap="round"/>';
        s += '<circle cx="88" cy="11" r="5" fill="#cbb474"/><circle cx="88" cy="11" r="8" fill="none" stroke="#cbb474" stroke-width=".8" opacity=".4"/><circle cx="88" cy="11" r="11" fill="none" stroke="#cbb474" stroke-width=".6" opacity=".22"/>';
        [[14, 10, 1.1], [30, 6, .9], [58, 8, 1.1], [72, 14, 1], [24, 27, .9], [84, 30, .85]].forEach(p => { s += star(p[0], p[1], p[2]); });
        s += '<path d="M0 54 Q18 44 36 52 T70 50 T100 48 V76 H0Z" fill="#543d4a"/><path d="M0 62 Q25 56 50 62 T100 60 V76 H0Z" fill="#45313d"/>';
        [[34, 62], [44, 59], [52, 63], [74, 61], [82, 64]].forEach(h => { s += '<rect x="' + h[0] + '" y="' + h[1] + '" width="7" height="6" fill="#694e5c"/><path d="M' + (h[0] - 1) + ' ' + h[1] + ' l4.5-3 l4.5 3Z" fill="#513a47"/><rect x="' + (h[0] + 2.5) + '" y="' + (h[1] + 2) + '" width="1.6" height="2" fill="#b99b5b"/>'; });
        s += '<rect x="63" y="50" width="4" height="14" fill="#694e5c"/><path d="M62.5 50 L65 39 L67.5 50Z" fill="#513a47"/>';
        s += '<path d="M10 76 C2 62 6 40 14 12 C22 38 26 60 18 76Z" fill="#272d20"/><path d="M14 14 C12 36 12 58 14 74 M11 40 C14 50 12 62 12 70 M17 38 C16 50 18 62 17 72" stroke="#3a412f" stroke-width="1.1" fill="none"/>';
        return s;
      } },
    almond: { title: 'Almond Blossom', orig: 'Almond Blossom', year: '1890', w: 70, h: 90, vb: '0 0 80 100',
      place: 'Saint-Rémy-de-Provence, France · oil on canvas',
      museum: 'Van Gogh Museum, Amsterdam',
      text: `Painted in February 1890 to celebrate the birth of his nephew, Vincent Willem, the son of his brother Theo and Theo's wife Jo. The almond tree is the first to bloom in spring, so its blossoms symbolize new life. The closely cropped branches and flat blue sky were influenced by the Japanese woodblock prints he admired greatly.`,
      fact: `The newborn nephew was named after Van Gogh himself, which makes this painting a very personal gift.`,
      art: () => {
        const r = lcg(11); let s = '<rect width="80" height="100" fill="#b89da8"/>';
        for (let i = 0; i < 22; i++) { const x = r() * 80, y = r() * 100; s += '<path d="M' + f1(x) + ' ' + f1(y) + ' l' + f1(r() * 12 - 4) + ' ' + f1(r() * 4 - 2) + '" stroke="' + (i % 2 ? '#d2bfc8' : '#a28491') + '" stroke-width="1.6" stroke-linecap="round" opacity=".7"/>'; }
        const B = [[[-4, 80], [22, 68], [44, 46], [86, 26]], [[16, 66], [30, 58], [40, 34], [54, 10]], [[46, 46], [58, 52], [70, 62], [88, 58]], [[30, 60], [22, 48], [24, 30], [10, 12]]];
        const bez = (b, t) => { const u = 1 - t; return [0, 1].map(i => u * u * u * b[0][i] + 3 * u * u * t * b[1][i] + 3 * u * t * t * b[2][i] + t * t * t * b[3][i]); };
        B.forEach(b => { s += '<path d="M' + b[0] + ' C' + b[1] + ' ' + b[2] + ' ' + b[3] + '" stroke="#523a48" stroke-width="2.6" fill="none" stroke-linecap="round"/>'; });
        B.forEach((b, bi) => {
          for (let t = .18; t <= 1.001; t += .09) {
            const p = bez(b, t), x = p[0] + (r() - .5) * 7, y = p[1] + (r() - .5) * 7, k = 1.5 + r() * .9;
            for (let a = 0; a < 5; a++) { const an = a * 1.2566 + r(); s += '<circle cx="' + f1(x + Math.cos(an) * k * 1.1) + '" cy="' + f1(y + Math.sin(an) * k * 1.1) + '" r="' + f1(k * .9) + '" fill="' + ((a + bi) % 2 ? '#ffffff' : '#f6f0f3') + '" stroke="#deced5" stroke-width=".25"/>'; }
            s += '<circle cx="' + f1(x) + '" cy="' + f1(y) + '" r="' + f1(k * .55) + '" fill="#cbb5bf"/>';
          }
        });
        return s;
      } },
    cafe: { title: 'Café Terrace at Night', orig: 'Café Terrace at Night', year: '1888', w: 74, h: 90, vb: '0 0 80 100',
      place: 'Arles, France (Place du Forum) · oil on canvas',
      museum: 'Kröller-Müller Museum, Otterlo, Netherlands',
      text: `Painted in Arles in September 1888, showing the terrace of a café lit by gas lamps. Van Gogh painted it on the spot at night. The golden-yellow glow of the café faces the deep blue of the starry sky, a color contrast that became his trademark. It is said to be his first painting to feature a starry sky.`,
      fact: `Instead of using black for the night, he built the darkness from layers of blue, violet, and green.`,
      art: () => {
        let s = '<rect width="80" height="100" fill="#4f3845"/>';
        [[52, 6], [66, 11], [74, 4], [40, 13], [20, 9], [60, 24]].forEach(p => { s += star(p[0], p[1], 1.4); });
        s += '<path d="M48 100 L52 34 H80 V100Z" fill="#674c5a"/>';
        [[58, 40], [68, 40], [58, 54], [68, 54], [58, 68]].forEach(w => { s += '<rect x="' + w[0] + '" y="' + w[1] + '" width="5" height="7" fill="#b59756"/>'; });
        s += '<path d="M0 36 H54 L58 46 H0Z" fill="#a4854a"/><rect x="0" y="46" width="52" height="16" fill="#b59656"/><path d="M0 62 H56 L66 100 H0Z" fill="#b29352"/>';
        for (let i = 0; i < 6; i++) s += '<path d="M0 ' + (66 + i * 6.5) + ' H' + (58 + i * 2) + '" stroke="#977944" stroke-width=".8" opacity=".7"/>';
        s += '<path d="M56 62 L66 100 H80 V62Z" fill="#896b7a"/><path d="M60 70 H80 M62 80 H80 M64 90 H80" stroke="#a68794" stroke-width="1"/>';
        s += '<circle cx="30" cy="52" r="8" fill="#d4c086" opacity=".35"/><circle cx="30" cy="52" r="4" fill="#e6daaf"/>';
        [[14, 78], [36, 86], [20, 94]].forEach(t => { s += '<ellipse cx="' + t[0] + '" cy="' + t[1] + '" rx="7" ry="2.2" fill="#695130"/><path d="M' + t[0] + ' ' + t[1] + ' v6" stroke="#5a4528" stroke-width="1.2"/><circle cx="' + (t[0] + 9) + '" cy="' + (t[1] - 4) + '" r="2" fill="#381424"/><rect x="' + (t[0] + 7.2) + '" y="' + (t[1] - 2) + '" width="3.6" height="6" rx="1.4" fill="#381424"/>'; });
        return s;
      } },
    wheat: { title: 'Wheatfield with Crows', orig: 'Wheatfield with Crows', year: '1890', w: 112, h: 64, vb: '0 0 100 49',
      place: 'Auvers-sur-Oise, France · oil on canvas',
      museum: 'Van Gogh Museum, Amsterdam',
      text: `Painted in July 1890 in Auvers-sur-Oise, a few weeks before Van Gogh died. In a letter to his brother Theo, he described vast wheat fields under a troubled sky and the sadness and loneliness he wanted to express. The forking, seemingly endless path and the crows in flight are often interpreted as a reflection of his state of mind.`,
      fact: `This painting is often called his last work, but experts are doubtful because the order of his paintings in his final months is uncertain.`,
      art: () => {
        const r = lcg(5); let s = '<rect width="100" height="49" fill="#7d606f"/><path d="M-4 8 C14 0 26 14 44 6 S76 2 104 10 V18 C80 12 60 20 40 14 S10 18 -4 14Z" fill="#573f4c"/><path d="M-4 18 C16 10 30 22 50 15 S84 12 104 20" stroke="#a98a97" stroke-width="2" fill="none"/>';
        s += '<path d="M0 22 C20 17 40 21 62 17 S90 19 100 17 V49 H0Z" fill="#a5854a"/>';
        for (let i = 0; i < 70; i++) { const x = r() * 100, y = 20 + r() * 29; s += '<path d="M' + f1(x) + ' ' + f1(y) + ' l' + f1(r() * 2 - 1) + ' -3.2" stroke="' + ['#bfa363', '#8d703f', '#a28348', '#d2be83'][i % 4] + '" stroke-width="1.1" stroke-linecap="round"/>'; }
        s += '<path d="M40 49 C44 38 52 30 70 22" stroke="#555b46" stroke-width="3.2" fill="none" stroke-linecap="round"/><path d="M8 49 C20 40 34 32 56 24" stroke="#7e613f" stroke-width="3" fill="none" stroke-linecap="round"/><path d="M72 49 C78 38 86 30 100 24" stroke="#555b46" stroke-width="3" fill="none" stroke-linecap="round"/>';
        [[26, 12], [38, 6], [50, 14], [62, 8], [72, 14], [84, 7]].forEach(c => { s += '<path d="M' + c[0] + ' ' + c[1] + ' q1.8-2.2 3.6 0 q1.8-2.2 3.6 0" stroke="#302029" stroke-width=".9" fill="none" stroke-linecap="round"/>'; });
        return s;
      } },
    bedroom: { title: 'The Bedroom in Arles', orig: 'The Bedroom', year: '1888', w: 100, h: 82, vb: '0 0 100 80',
      place: 'Arles, France ("Yellow House") · oil on canvas',
      museum: 'Van Gogh Museum, Amsterdam (two other versions: Art Institute of Chicago and Musée d\'Orsay, Paris)',
      text: `Van Gogh painted his bedroom in the "Yellow House" in October 1888. He wanted the painting to feel calm and restful, using only simple colors and shapes. The perspective is deliberately a little skewed, and the colors are kept flat with bold outlines, similar to Japanese prints.`,
      fact: `There are three versions of this painting. Its original colors changed over time as some pigments faded.`,
      art: () => {
        let s = '<rect width="100" height="80" fill="#cab4be"/><path d="M0 58 H100 V80 H0Z" fill="#a4895f"/>';
        for (let i = 0; i < 6; i++) s += '<path d="M' + (i * 18 - 4) + ' 58 L' + (i * 22 - 10) + ' 80" stroke="#8a6c47" stroke-width=".8"/>';
        s += '<rect x="22" y="14" width="20" height="26" fill="#8f977a" stroke="#656c52" stroke-width="1.2"/><path d="M32 14 V40 M22 27 H42" stroke="#656c52" stroke-width="1"/>';
        s += '<rect x="58" y="6" width="9" height="11" fill="#4d1c31"/><rect x="70" y="5" width="12" height="9" fill="#dccb98" stroke="#4d1c31" stroke-width="1"/><rect x="85" y="7" width="9" height="11" fill="#957685" stroke="#4d1c31" stroke-width="1"/>';
        s += '<rect x="54" y="18" width="44" height="36" rx="2" fill="#a08148"/><rect x="50" y="40" width="48" height="20" rx="2" fill="#bf536a"/><rect x="58" y="32" width="28" height="9" rx="3" fill="#cfb87b"/><rect x="52" y="58" width="3" height="8" fill="#886b3d"/><rect x="94" y="58" width="3" height="8" fill="#886b3d"/>';
        s += '<rect x="4" y="46" width="22" height="3" fill="#75583a"/><path d="M6 49 v12 M24 49 v12" stroke="#652b45" stroke-width="1.6"/><rect x="8" y="38" width="4" height="8" fill="#b59656"/><rect x="15" y="41" width="5" height="5" fill="#e9deb7"/>';
        s += '<path d="M42 28 v8 q-2 3 0 5" stroke="#bf536a" stroke-width="3" fill="none"/>';
        [[32, 56], [8, 62]].forEach(c => { s += '<rect x="' + c[0] + '" y="' + c[1] + '" width="11" height="3" fill="#b59656"/><rect x="' + c[0] + '" y="' + (c[1] - 12) + '" width="2.2" height="13" fill="#9f8047"/><path d="M' + (c[0] + 1) + ' ' + (c[1] + 3) + ' v9 M' + (c[0] + 10) + ' ' + (c[1] + 3) + ' v9" stroke="#886c3d" stroke-width="1.4"/>'; });
        return s;
      } }
  };
  const artSVG = (k, w, h) => {
    const P = PAINT[k] || PAINT.starry;
    return '<svg viewBox="0 0 ' + w + ' ' + h + '" width="' + w + '" height="' + h + '"><rect x="1" y="1" width="' + (w - 2) + '" height="' + (h - 2) + '" rx="3" fill="#91724c"/><rect x="4" y="4" width="' + (w - 8) + '" height="' + (h - 8) + '" fill="#652b45"/><rect x="7" y="7" width="' + (w - 14) + '" height="' + (h - 14) + '" fill="#e9deb7"/>' +
      '<svg x="9" y="9" width="' + (w - 18) + '" height="' + (h - 18) + '" viewBox="' + P.vb + '" preserveAspectRatio="xMidYMid slice" style="overflow:hidden">' + P.art() + '</svg></svg>';
  };

  /* ───────── katalog dekorasi tambahan ───────── */
  const EXTRA = {
    pot: { label: 'Plant', emoji: '', w: 50, h: 70, cat: 'floor', action: 'plant', svg: '<svg viewBox="0 0 50 70" width="50" height="70"><ellipse cx="25" cy="67" rx="17" ry="3" fill="rgba(0,0,0,.25)"/><path d="M25 40C8 34 6 14 14 6C24 12 28 28 25 40Z" fill="#5f664d"/><path d="M25 40C42 34 44 16 36 8C26 14 22 28 25 40Z" fill="#71795b"/><path d="M25 40C18 28 20 12 25 2C30 12 32 28 25 40Z" fill="#505642"/><rect x="11" y="38" width="28" height="7" rx="3" fill="#a2865c"/><path d="M13 45H37L34 66H16Z" fill="#93744e"/></svg>' },
    cushion: { label: 'Cushion', emoji: '', w: 70, h: 40, cat: 'floor', action: 'bounce', svg: '<svg viewBox="0 0 70 40" width="70" height="40"><ellipse cx="35" cy="37" rx="30" ry="3" fill="rgba(0,0,0,.22)"/><rect x="4" y="8" width="62" height="28" rx="14" fill="#a98a4c"/><rect x="4" y="8" width="62" height="10" rx="5" fill="#c4ab6b" opacity=".7"/><circle cx="35" cy="22" r="3" fill="#91724c"/><path d="M12 22h14M44 22h14" stroke="#dece9d" stroke-width="2"/></svg>' },
    books: { label: 'Book stack', emoji: '', w: 60, h: 50, cat: 'floor', action: 'books', svg: '<svg viewBox="0 0 60 50" width="60" height="50"><ellipse cx="30" cy="47" rx="26" ry="3" fill="rgba(0,0,0,.25)"/><rect x="6" y="34" width="50" height="11" rx="2" fill="#93744e"/><rect x="10" y="23" width="44" height="11" rx="2" fill="#767e61"/><rect x="4" y="12" width="48" height="11" rx="2" fill="#a98a4c"/><rect x="12" y="2" width="38" height="10" rx="2" fill="#585e48"/><path d="M10 40h36M14 29h30M8 18h34M16 7h26" stroke="#dece9d" stroke-width="1.4" opacity=".7"/></svg>' },
    vase: { label: 'Flower vase', emoji: '', w: 40, h: 80, cat: 'floor', action: 'plant', svg: '<svg viewBox="0 0 40 80" width="40" height="80"><ellipse cx="20" cy="77" rx="14" ry="3" fill="rgba(0,0,0,.25)"/><path d="M20 36C16 26 14 14 10 6M20 36C20 24 22 10 26 3M20 36C26 28 30 20 34 14" stroke="#5f664d" stroke-width="2" fill="none"/><circle cx="10" cy="6" r="5" fill="#e1a5b3"/><circle cx="26" cy="3" r="5" fill="#bb9e5e"/><circle cx="34" cy="14" r="4.5" fill="#bb9e5e"/><path d="M12 36H28Q32 44 31 56Q30 74 20 76Q10 74 9 56Q8 44 12 36Z" fill="#a28491"/><path d="M13 50Q20 54 27 50" stroke="#ffffff" stroke-width="1.5" fill="none" opacity=".55"/></svg>' },
    yarn: { label: 'Yarn ball (toy)', emoji: '', w: 34, h: 34, cat: 'floor', action: 'toy', toy: true, pet: true, svg: '<svg viewBox="0 0 34 34" width="34" height="34"><ellipse cx="17" cy="32" rx="12" ry="2.5" fill="rgba(0,0,0,.25)"/><circle cx="17" cy="18" r="13" fill="#9b7c8a"/><path d="M6 14Q17 8 28 14M5 19Q17 13 29 19M7 25Q17 19 27 25M12 7Q22 18 14 30" stroke="#e1a5b3" stroke-width="1.6" fill="none"/><path d="M28 24Q34 30 24 33" stroke="#9b7c8a" stroke-width="2" fill="none"/></svg>' },
    bowl: { label: 'Food bowl', emoji: '', w: 50, h: 28, cat: 'floor', action: 'bowl', pet: true, svg: '<svg viewBox="0 0 50 28" width="50" height="28"><ellipse cx="25" cy="25" rx="21" ry="3" fill="rgba(0,0,0,.25)"/><path d="M5 10H45Q44 24 25 24Q6 24 5 10Z" fill="#8c6d48"/><ellipse cx="25" cy="10" rx="20" ry="4" fill="#a2865c"/><ellipse cx="25" cy="9" rx="16" ry="2.8" fill="#75583a"/><circle cx="17" cy="8" r="2" fill="#a98a4c"/><circle cx="25" cy="7" r="2" fill="#b19150"/><circle cx="33" cy="8" r="2" fill="#a98a4c"/><path d="M16 17h18" stroke="#e9deb7" stroke-width="2" stroke-linecap="round"/></svg>' },
    bed: { label: 'Pet bed', emoji: '', w: 100, h: 50, cat: 'floor', action: 'bed', pet: true, svg: '<svg viewBox="0 0 100 50" width="100" height="50"><ellipse cx="50" cy="46" rx="46" ry="3.5" fill="rgba(0,0,0,.25)"/><ellipse cx="50" cy="30" rx="46" ry="16" fill="#8a243d"/><ellipse cx="50" cy="28" rx="40" ry="12" fill="#dfd5b7"/><ellipse cx="50" cy="28" rx="30" ry="8" fill="#f0e7c6"/><path d="M14 22Q50 10 86 22" stroke="#8c6d48" stroke-width="3" fill="none"/></svg>' }
  };

  /* mainan baru + lukisan Van Gogh sebagai dekorasi tambahan */
  Object.assign(EXTRA, {
    ball: { label: 'Rubber ball', emoji: '', w: 34, h: 34, cat: 'floor', action: 'toy', toy: true, pet: true, svg: '<svg viewBox="0 0 34 34" width="34" height="34"><ellipse cx="17" cy="31" rx="11" ry="2.5" fill="rgba(0,0,0,.25)"/><circle cx="17" cy="17" r="13" fill="#c55e73"/><path d="M4.5 17Q17 8 29.5 17" fill="none" stroke="#ffffff" stroke-width="2.4"/><path d="M5.5 23Q17 29 28.5 23" fill="none" stroke="#f0cdd5" stroke-width="1.6"/><circle cx="12" cy="11" r="3" fill="#ffffff" opacity=".35"/></svg>' },
    bone: { label: 'Rubber bone', emoji: '', w: 46, h: 24, cat: 'floor', action: 'toy', toy: true, pet: true, svg: '<svg viewBox="0 0 46 24" width="46" height="24"><ellipse cx="23" cy="22" rx="19" ry="2" fill="rgba(0,0,0,.25)"/><g fill="#ede3c0" stroke="#d3c6a2" stroke-width="1.2"><circle cx="8" cy="8" r="5"/><circle cx="8" cy="15" r="5"/><circle cx="38" cy="8" r="5"/><circle cx="38" cy="15" r="5"/><rect x="9" y="7" width="28" height="9" rx="3" stroke="none"/></g><path d="M12 7.5H34" stroke="#ede3c0" stroke-width="2"/></svg>' },
    mouse: { label: 'Toy mouse', emoji: '', w: 44, h: 26, cat: 'floor', action: 'toy', toy: true, pet: true, svg: '<svg viewBox="0 0 44 26" width="44" height="26"><ellipse cx="22" cy="24" rx="17" ry="2" fill="rgba(0,0,0,.25)"/><path d="M8 18Q1 18 3 10" fill="none" stroke="#b89da9" stroke-width="1.6" stroke-linecap="round"/><ellipse cx="22" cy="16" rx="15" ry="8" fill="#bca1ad"/><circle cx="32" cy="9" r="4.2" fill="#bca1ad"/><circle cx="32" cy="9" r="2.4" fill="#e9bbc6"/><circle cx="37" cy="14" r="1.6" fill="#e9bbc6"/><circle cx="33" cy="14" r="1.2" fill="#290f1c"/><path d="M14 12Q22 8 30 12" fill="none" stroke="#d3c0c9" stroke-width="1.6"/></svg>' },
    duck: { label: 'Rubber duck', emoji: '', w: 36, h: 34, cat: 'floor', action: 'toy', toy: true, pet: true, svg: '<svg viewBox="0 0 36 34" width="36" height="34"><ellipse cx="18" cy="32" rx="13" ry="2.4" fill="rgba(0,0,0,.25)"/><ellipse cx="17" cy="23" rx="13" ry="8.5" fill="#b49655"/><circle cx="23" cy="11" r="7.5" fill="#b49655"/><path d="M29 11L35 13L29 15Z" fill="#ac8c4d"/><circle cx="25" cy="9.5" r="1.4" fill="#290f1c"/><path d="M8 22Q14 28 22 22" fill="none" stroke="#a5854a" stroke-width="1.6"/></svg>' }
  });

  /* v28: mainan baru khusus spesies */
  Object.assign(EXTRA, {
    carrot: { label: 'Carrot chew', emoji: '', w: 50, h: 24, cat: 'floor', action: 'toy', toy: true, pet: true, svg: '<svg viewBox="0 0 50 24" width="50" height="24"><ellipse cx="25" cy="22" rx="20" ry="2" fill="rgba(0,0,0,.25)"/><path d="M4 13L36 6Q44 12 36 18Z" fill="#c98a4b"/><path d="M10 12L14 14M18 10L22 13M26 9L29 12" stroke="#a96d36" stroke-width="1.4" stroke-linecap="round"/><path d="M38 12Q46 5 49 7M38 12Q47 12 49 13M38 12Q46 19 48 18" stroke="#71795b" stroke-width="3" fill="none" stroke-linecap="round"/></svg>' },
    wheel: { label: 'Hamster wheel', emoji: '', w: 74, h: 74, cat: 'floor', action: 'toy', toy: true, pet: true, svg: '<svg viewBox="0 0 74 74" width="74" height="74"><ellipse cx="37" cy="71" rx="26" ry="3" fill="rgba(0,0,0,.25)"/><path d="M22 70L37 38L52 70" fill="none" stroke="#75583a" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/><g class="wspin"><circle cx="37" cy="36" r="29" fill="rgba(240,231,198,.12)" stroke="#a2865c" stroke-width="4"/><path d="M37 8V64M9 36H65M17 16L57 56M57 16L17 56" stroke="#c4ab6b" stroke-width="1.6" opacity=".75"/></g><circle cx="37" cy="36" r="4" fill="#8c6d48"/></svg>' },
    bell: { label: 'Bird bell', emoji: '', w: 40, h: 62, cat: 'floor', action: 'toy', toy: true, pet: true, svg: '<svg viewBox="0 0 40 62" width="40" height="62"><ellipse cx="20" cy="59" rx="14" ry="2.6" fill="rgba(0,0,0,.25)"/><path d="M20 58V8" stroke="#8c6d48" stroke-width="3.5" stroke-linecap="round"/><path d="M20 10Q30 10 36 14" stroke="#8c6d48" stroke-width="3" fill="none" stroke-linecap="round"/><g class="bellg" style="transform-box:fill-box;transform-origin:50% 0"><path d="M36 14V18" stroke="#8c6d48" stroke-width="1.6"/><path d="M28 32Q28 20 36 20Q44 20 44 32Z" fill="#d9c893" stroke="#b19150" stroke-width="1.4" transform="translate(-4 0)"/><circle cx="36" cy="35" r="2.6" fill="#91724c"/></g></svg>' }
  });
  [['vg_sun', 'sun'], ['vg_starry', 'starry'], ['frame', 'almond'], ['vg_cafe', 'cafe'], ['vg_wheat', 'wheat'], ['vg_bedroom', 'bedroom']].forEach(a => {
    const P = PAINT[a[1]];
    EXTRA[a[0]] = { label: 'Painting: ' + P.title, emoji: '', w: P.w, h: P.h, cat: 'wall', action: 'frame', art: a[1], svg: artSVG(a[1], P.w, P.h) };
  });

  /* ───────── desain hewan (menghadap kanan) ───────── */
  const PT = {
    kucing: { label: 'Cat', emoji: '', speed: 48, voice: 'meow~', cols: [{ m: '#b0904f', d: '#91724c', l: '#e5d8ac' }, { m: '#ae909c', d: '#8b6d7c', l: '#eadfe4' }, { m: '#4b3542', d: '#372530', l: '#846675' }],
      svg: c => SH + `<g class="pet-inner"><g class="bob"><path class="tail" d="M20 50Q2 48 7 28" fill="none" stroke="${c.m}" stroke-width="7" stroke-linecap="round"/><rect class="leg b" x="24" y="52" width="8" height="14" rx="4" fill="${c.d}"/><rect class="leg a" x="34" y="52" width="8" height="14" rx="4" fill="${c.d}"/><ellipse cx="42" cy="44" rx="24" ry="14" fill="${c.m}"/><path d="M28 34q3 6 0 12M38 31q3 7 0 15M48 31q3 7 0 14" stroke="${c.d}" stroke-width="2.4" fill="none" stroke-linecap="round" opacity=".55"/><ellipse cx="46" cy="52" rx="14" ry="5.5" fill="${c.l}"/><rect class="leg a" x="52" y="52" width="8" height="14" rx="4" fill="${c.m}"/><rect class="leg b" x="61" y="52" width="8" height="14" rx="4" fill="${c.m}"/><circle cx="66" cy="32" r="13" fill="${c.m}"/><path d="M55 25L57 10L66 19ZM77 25L76 10L67 19Z" fill="${c.m}"/><path d="M58 22L58.5 15L63 20ZM75 22L74.5 15L70 20Z" fill="#dccc9a"/><g class="eo"><circle cx="61" cy="31" r="2.1" fill="#290f1c"/><circle cx="71" cy="31" r="2.1" fill="#290f1c"/></g><g class="ec"><path d="M58.5 31q2.5 2.5 5 0M68.5 31q2.5 2.5 5 0" stroke="#290f1c" stroke-width="1.8" fill="none" stroke-linecap="round"/></g><path d="M64.5 36l1.5 2l1.5-2Z" fill="#bd5067"/><path d="M58 37h-8M58 39l-7 2M74 37h8M74 39l7 2" stroke="${c.d}" stroke-width=".8" opacity=".7"/></g></g>` },
    anjing: { label: 'Dog', emoji: '', speed: 58, voice: 'woof woof!', cols: [{ m: '#94764f', d: '#6f4344', l: '#e2d3a5' }, { m: '#ebe4ce', d: '#cfc29c', l: '#ffffff' }, { m: '#47323f', d: '#33222d', l: '#cdbf98' }],
      svg: c => SH + `<g class="pet-inner"><g class="bob"><path class="tail" d="M16 42Q6 34 10 22" fill="none" stroke="${c.m}" stroke-width="7" stroke-linecap="round"/><rect class="leg b" x="20" y="52" width="9" height="14" rx="4" fill="${c.d}"/><rect class="leg a" x="31" y="52" width="9" height="14" rx="4" fill="${c.d}"/><ellipse cx="38" cy="44" rx="26" ry="14" fill="${c.m}"/><ellipse cx="42" cy="52" rx="15" ry="5.5" fill="${c.l}"/><rect class="leg a" x="50" y="52" width="9" height="14" rx="4" fill="${c.m}"/><rect class="leg b" x="60" y="52" width="9" height="14" rx="4" fill="${c.m}"/><circle cx="66" cy="32" r="13" fill="${c.m}"/><ellipse cx="77" cy="37" rx="9" ry="6.5" fill="${c.l}"/><ellipse class="ear" cx="56" cy="26" rx="5.5" ry="11" fill="${c.d}" transform="rotate(14 56 26)"/><circle cx="85" cy="35" r="3" fill="#290f1c"/><g class="eo"><circle cx="69" cy="29" r="2.2" fill="#290f1c"/></g><g class="ec"><path d="M66.5 29q2.5 2.5 5 0" stroke="#290f1c" stroke-width="1.8" fill="none" stroke-linecap="round"/></g><path d="M74 43q3 3 6 0" stroke="#290f1c" stroke-width="1.2" fill="none"/><ellipse cx="78" cy="46" rx="2.6" ry="2" fill="#e1a5b3"/></g></g>` },
    kelinci: { label: 'Rabbit', emoji: '', speed: 62, voice: '*munch*', cols: [{ m: '#f1ebda', d: '#dbd1b1', l: '#f4d8de' }, { m: '#95764f', d: '#6e4740', l: '#dfd6b9' }, { m: '#ab8c99', d: '#8c6e7d', l: '#ebe1e5' }],
      svg: c => SH + `<g class="pet-inner"><g class="bob"><circle class="tail" cx="17" cy="48" r="6" fill="${c.l}"/><ellipse cx="40" cy="48" rx="23" ry="15" fill="${c.m}"/><ellipse cx="30" cy="55" rx="11" ry="9" fill="${c.d}" opacity=".35"/><rect class="leg b" x="24" y="58" width="16" height="8" rx="4" fill="${c.m}"/><rect class="leg a" x="54" y="54" width="7" height="12" rx="3.5" fill="${c.m}"/><rect class="leg b" x="62" y="54" width="7" height="12" rx="3.5" fill="${c.m}"/><ellipse class="ear" cx="58" cy="17" rx="4.2" ry="14" fill="${c.m}" transform="rotate(-10 58 17)"/><ellipse cx="58" cy="18" rx="2" ry="9" fill="${c.l}" transform="rotate(-10 58 18)"/><ellipse class="ear" cx="69" cy="16" rx="4.2" ry="14" fill="${c.m}" transform="rotate(8 69 16)"/><ellipse cx="69" cy="17" rx="2" ry="9" fill="${c.l}" transform="rotate(8 69 17)"/><circle cx="64" cy="40" r="11" fill="${c.m}"/><g class="eo"><circle cx="68" cy="38" r="2.2" fill="#290f1c"/></g><g class="ec"><path d="M65.5 38q2.5 2.5 5 0" stroke="#290f1c" stroke-width="1.8" fill="none" stroke-linecap="round"/></g><circle cx="74" cy="42" r="1.9" fill="#e1a5b3"/><path d="M72 45q2 2 4 0" stroke="${c.d}" stroke-width="1" fill="none"/></g></g>` },
    hamster: { label: 'Hamster', emoji: '', speed: 40, voice: 'squeak~', cols: [{ m: '#c6ad6d', d: '#9b7d54', l: '#f0ebd9' }, { m: '#bfa6b1', d: '#9a7b89', l: '#f3edde' }, { m: '#e7dbb1', d: '#c7b78e', l: '#f5f1e3' }],
      svg: c => SH + `<g class="pet-inner"><g class="bob"><ellipse cx="44" cy="46" rx="26" ry="19" fill="${c.m}"/><ellipse cx="48" cy="54" rx="15" ry="9" fill="${c.l}"/><ellipse class="leg b" cx="30" cy="63" rx="7" ry="4" fill="${c.d}"/><ellipse class="leg a" cx="46" cy="64" rx="7" ry="4" fill="${c.d}"/><ellipse class="leg b" cx="62" cy="63" rx="7" ry="4" fill="${c.d}"/><circle cx="62" cy="40" r="15" fill="${c.m}"/><circle class="ear" cx="53" cy="26" r="5.5" fill="${c.m}"/><circle cx="53" cy="26" r="3" fill="#dccc9a"/><circle class="ear" cx="70" cy="26" r="5.5" fill="${c.m}"/><circle cx="70" cy="26" r="3" fill="#dccc9a"/><ellipse cx="70" cy="46" rx="8" ry="6.5" fill="${c.l}"/><ellipse cx="58" cy="47" rx="4" ry="3" fill="#ecc4ce" opacity=".75"/><g class="eo"><circle cx="60" cy="37" r="2.2" fill="#290f1c"/><circle cx="70" cy="37" r="2.2" fill="#290f1c"/></g><g class="ec"><path d="M57.5 37q2.5 2.5 5 0M67.5 37q2.5 2.5 5 0" stroke="#290f1c" stroke-width="1.8" fill="none" stroke-linecap="round"/></g><circle cx="76" cy="43" r="2" fill="#bd5067"/></g></g>` },
    burung: { label: 'Bird', emoji: '', speed: 52, voice: 'tweet tweet!', cols: [{ m: '#899173', d: '#5c634b', l: '#c4aa6b' }, { m: '#a38492', d: '#7a5d6c', l: '#f2eddc' }, { m: '#c55e73', d: '#9f2d49', l: '#c4aa6b' }],
      svg: c => '<ellipse class="shadow" cx="46" cy="66" rx="16" ry="3" fill="rgba(0,0,0,.25)"/>' + `<g class="pet-inner"><g class="bob"><path class="tail" d="M34 44L14 62L22 64L38 52Z" fill="${c.d}"/><line class="leg b" x1="42" y1="56" x2="42" y2="66" stroke="#ad8d4e" stroke-width="2.4" stroke-linecap="round"/><line class="leg a" x1="51" y1="56" x2="51" y2="66" stroke="#ad8d4e" stroke-width="2.4" stroke-linecap="round"/><ellipse cx="46" cy="40" rx="17" ry="20" fill="${c.m}" transform="rotate(10 46 40)"/><ellipse cx="50" cy="46" rx="9" ry="13" fill="${c.l}" opacity=".85" transform="rotate(10 50 46)"/><path d="M34 36Q28 52 44 58Q48 46 34 36Z" fill="${c.d}"/><circle cx="54" cy="22" r="11" fill="${c.m}"/><path d="M48 13Q50 4 57 8" stroke="${c.d}" stroke-width="3" fill="none" stroke-linecap="round"/><path d="M62 20L73 25L62 29Z" fill="#b29352"/><g class="eo"><circle cx="57" cy="20" r="2.3" fill="#290f1c"/><circle cx="57.8" cy="19.2" r=".8" fill="#ffffff"/></g><g class="ec"><path d="M55 20q2 2 4 0" stroke="#290f1c" stroke-width="1.8" fill="none" stroke-linecap="round"/></g></g></g>` }
  };
  const petSVG = (type, ci) => { const t = PT[type] || PT.kucing; return '<svg viewBox="0 0 90 70" width="90" height="70">' + t.svg(t.cols[ci] || t.cols[0]) + '</svg>'; };

  /* ───────── state ───────── */
  let scale = 1, edit = false, sel = null;
  const pets = new Map();
  let progress = PROG0;                                       // {done,total,level,stage,growth,...}
  let follow = true;                                          // hewan mengikuti kursor
  try { follow = localStorage.getItem(FOLLOW_KEY) !== '0'; } catch (e) {}
  const state = { items: {}, extras: [], night: false, lamp: true, rain: false, shut: false };

  let loaded = SERVER;
  if (!loaded) { try { loaded = JSON.parse(localStorage.getItem(LS_KEY) || 'null'); } catch (e) { loaded = null; } }
  if (loaded && typeof loaded === 'object') {
    state.items = (loaded.items && typeof loaded.items === 'object') ? loaded.items : {};
    state.extras = Array.isArray(loaded.extras) ? loaded.extras.filter(e => e && EXTRA[e.t] && /^ex_\d+$/.test(e.k)).slice(0, 30) : [];
    state.night = !!loaded.night; state.lamp = loaded.lamp !== false; state.rain = !!loaded.rain; state.shut = !!loaded.shut;
  } else {
    const h = new Date().getHours(); state.night = (h >= 18 || h < 5);
  }

  const all = () => Array.from(stage.querySelectorAll('.piece'));
  const isPet = el => el.classList.contains('p-pet');
  const sc = el => { const s = state.items[el.dataset.key]; return (s && s.s) || 1; };
  const fl = el => { const s = state.items[el.dataset.key]; return (s && s.f) || 1; };
  function xform(el) { if (isPet(el)) return; const a = sc(el), f = fl(el); el.style.transform = (a === 1 && f === 1) ? '' : 'scale(' + (a * f) + ',' + a + ')'; }

  function place(el, x, y) {
    const w = num(el, 'w'), h = num(el, 'h');
    x = clamp(x, 0, W - w); y = clamp(y, 0, H - h);
    el.style.left = x + 'px'; el.style.top = y + 'px';
    const cat = el.dataset.cat;
    el.style.zIndex = cat === 'rug' ? 1 : (cat === 'wall' ? 2 : (el._z || 10 + Math.round(y + h)));
    if (el.dataset.key === 'lamp') moveGlow(x, y, el);
    if (sel === el) positionTools();
    return [x, y];
  }
  function moveGlow(x, y, el) { const g = (el.dataset.glow || '30,60').split(',').map(Number); glow.style.left = (x + g[0]) + 'px'; glow.style.top = (y + g[1]) + 'px'; }
  function posOf(el) { const s = state.items[el.dataset.key]; return (s && s.x != null) ? [s.x / 100 * W, s.y / 100 * H] : [num(el, 'dx'), num(el, 'dy')]; }
  function remember(el, x, y) {
    if (isPet(el)) return;
    const k = el.dataset.key, it = state.items[k] || {};
    it.x = +(x / W * 100).toFixed(2); it.y = +(y / H * 100).toFixed(2); state.items[k] = it;
  }

  function applyAll() {
    all().forEach(el => {
      if (isPet(el)) return;
      el.style.width = num(el, 'w') + 'px'; el.style.height = num(el, 'h') + 'px';
      const p = posOf(el); place(el, p[0], p[1]); xform(el);
    });
    stage.classList.toggle('night', state.night);
    stage.classList.toggle('lamp-on', state.lamp);
    stage.classList.toggle('rain', state.rain);
    stage.classList.toggle('curtain-closed', state.shut);
    const win = stage.querySelector('.p-window');
    if (win) win.setAttribute('aria-label', state.shut ? 'Window — curtains closed (press to open)' : 'Window — curtains open (press to close)');
    btn.curtain.textContent = state.shut ? 'Open curtains' : 'Close curtains';
    btn.curtain.classList.toggle('on', state.shut); btn.curtain.setAttribute('aria-pressed', state.shut ? 'true' : 'false');
    stage.querySelector('.p-lamp').classList.toggle('on', state.lamp);
    btn.night.textContent = state.night ? 'Day' : 'Night'; btn.night.classList.toggle('on', state.night);
    btn.lamp.classList.toggle('on', state.lamp);
    btn.rain.classList.toggle('on', state.rain);
  }

  function fit() {
    scale = wrap.clientWidth / W;
    stage.style.transform = 'scale(' + scale + ')';
    wrap.style.height = (H * scale + 14) + 'px';
    positionTools();
  }
  if ('ResizeObserver' in window) new ResizeObserver(fit).observe(wrap); else window.addEventListener('resize', fit);

  /* ───────── simpan ───────── */
  let saveT = null;
  function save() {
    clearTimeout(saveT); savedLbl.textContent = 'Menyimpan…';
    saveT = setTimeout(() => {
      const data = JSON.stringify(state);
      try { localStorage.setItem(LS_KEY, data); } catch (e) {}
      fetch('user/room_layout_api.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'layout=' + encodeURIComponent(data), credentials: 'same-origin' })
        .then(r => r.json()).then(j => { savedLbl.textContent = j && j.ok ? 'Saved ✓' : 'Saved on this device'; })
        .catch(() => { savedLbl.textContent = 'Saved on this device'; });
    }, 500);
  }

  /* ───────── efek ───────── */
  function say(x, y, text, ms) {
    const d = document.createElement('div'); d.className = 'say'; d.textContent = text;
    d.style.left = clamp(x, 40, W - 40) + 'px'; d.style.top = Math.max(26, y) + 'px'; stage.appendChild(d);
    setTimeout(() => d.remove(), ms || 1700);
  }
  const sayOn = (el, text) => say(parseFloat(el.style.left) + num(el, 'w') / 2, parseFloat(el.style.top) - 6, text);
  function fx(x, y, emoji, n) {
    if (!emoji) return;
    for (let i = 0; i < (n || 1); i++) setTimeout(() => {
      const d = document.createElement('div'); d.className = 'fx'; d.textContent = emoji;
      d.style.left = (x + rand(-16, 16)) + 'px'; d.style.top = y + 'px'; stage.appendChild(d);
      setTimeout(() => d.remove(), 1150);
    }, i * 150);
  }
  let toastT = null;
  function toast(msg) { if (!msg) return; toastEl.textContent = msg; toastEl.classList.add('show'); clearTimeout(toastT); toastT = setTimeout(() => toastEl.classList.remove('show'), 2600); }

  /* ───────── mode dekorasi + toolbar ───────── */
  function select(el) {
    if (sel) sel.classList.remove('selected');
    sel = el || null;
    if (sel) sel.classList.add('selected');
    positionTools();
  }
  function positionTools() {
    if (!sel || !edit) { tools.hidden = true; return; }
    tools.hidden = false;
    tools.querySelector('[data-a=del]').hidden = !sel.classList.contains('p-extra');
    const a = sc(sel), w = num(sel, 'w'), h = num(sel, 'h'), x = parseFloat(sel.style.left) || 0, y = parseFloat(sel.style.top) || 0;
    const vx = (x + w / 2) * scale, vtop = (y + h - h * a) * scale, vbot = (y + h) * scale;
    let top = vtop - 46; if (top < 4) top = vbot + 8;
    const tw = tools.offsetWidth || 190;
    tools.style.left = clamp(vx, tw / 2 + 4, wrap.clientWidth - tw / 2 - 4) + 'px';
    tools.style.top = top + 'px';
  }
  function setEdit(v) {
    edit = v; stage.classList.toggle('editing', v); btn.edit.classList.toggle('on', v);
    decoPanel.hidden = !v; hint.textContent = v ? HINT_ON : HINT_OFF;
    if (!v) select(null);
  }
  btn.edit.addEventListener('click', () => setEdit(!edit));

  tools.addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b || !sel) return;
    const k = sel.dataset.key, a = b.dataset.a;
    if (a === 'del') { removeExtra(sel); return; }
    const it = state.items[k] || (state.items[k] = { x: +(parseFloat(sel.style.left) / W * 100).toFixed(2), y: +(parseFloat(sel.style.top) / H * 100).toFixed(2) });
    if (a === 'smaller') it.s = clamp(+(sc(sel) - 0.1).toFixed(2), 0.5, 2.2);
    else if (a === 'bigger') it.s = clamp(+(sc(sel) + 0.1).toFixed(2), 0.5, 2.2);
    else if (a === 'flip') it.f = -fl(sel);
    else if (a === 'norm') { delete it.s; delete it.f; }
    xform(sel); positionTools(); save();
  });

  function mkExtra(k, t) {
    const d = EXTRA[t], el = document.createElement('div');
    el.className = 'piece p-extra p-x-' + t + (d.toy ? ' p-toy' : '') + (d.art ? ' p-frame' : ''); if (d.art) el.dataset.art = d.art; el.dataset.key = k; el.dataset.t = t; el.dataset.cat = d.cat;
    el.dataset.w = d.w; el.dataset.h = d.h; el.dataset.dx = d.cat === 'wall' ? 500 : 420; el.dataset.dy = d.cat === 'wall' ? 80 : 480 - d.h;
    if (d.action) el.dataset.action = d.action;
    el.tabIndex = 0; el.setAttribute('aria-label', d.label); el.innerHTML = d.svg;
    stage.appendChild(el); return el;
  }
  function addExtra(t) {
    if (state.extras.length >= 30) { toast('Maximum of 30 decorations'); return; }
    if (EXTRA[t].toy && state.extras.filter(e => EXTRA[e.t] && EXTRA[e.t].toy).length >= 6) { toast('Maximum of 6 toys'); return; }
    if ((t === 'bowl' || t === 'bed') && state.extras.filter(e => e.t === t).length >= 2) { toast('Maximum of 2 ' + EXTRA[t].label.toLowerCase()); return; }
    const max = state.extras.reduce((m, e) => Math.max(m, parseInt(e.k.slice(3), 10) || 0), 0);
    const k = 'ex_' + (max + 1), d = EXTRA[t];
    state.extras.push({ k, t });
    const el = mkExtra(k, t);
    const x = d.cat === 'wall' ? rand(300, 620) : rand(250, 680), y = d.cat === 'wall' ? rand(60, 110) : rand(440, 550) - d.h;
    state.items[k] = { x: +(x / W * 100).toFixed(2), y: +(y / H * 100).toFixed(2) };
    applyAll(); select(el); save();
    fx(x + d.w / 2, y, '', 2);
  }
  function removeExtra(el) {
    const k = el.dataset.key;
    state.extras = state.extras.filter(e => e.k !== k); delete state.items[k];
    el.remove(); select(null); save();
  }
  (function buildDecoList() {
    const host = $('decoList');
    host.innerHTML = Object.keys(EXTRA).map(t => '<button type="button" class="deco-btn" data-t="' + t + '">' + EXTRA[t].emoji + ' ' + EXTRA[t].label + '</button>').join('');
    host.addEventListener('click', e => { const b = e.target.closest('.deco-btn'); if (b) addExtra(b.dataset.t); });
  })();

  /* ───────── geser (Pointer Events: mouse + sentuh) ───────── */
  let drag = null, suppress = false;
  stage.addEventListener('pointerdown', e => {
    if (e.pointerType === 'mouse' && e.button !== 0) return;
    const el = e.target.closest('.piece'); if (!el) return;
    if (edit && !isPet(el)) select(el);
    drag = { el, sx: e.clientX, sy: e.clientY, ox: parseFloat(el.style.left), oy: parseFloat(el.style.top), moved: false };
    startHold(el);
  });
  /* v29: TEKAN LAMA mainan / dekorasi tambahan → terhapus (geser sedikit = batal) */
  let holdT = null, holdEl = null;
  function stopHold() { clearTimeout(holdT); holdT = null; if (holdEl) { holdEl.classList.remove('pressing'); holdEl = null; } }
  function startHold(el) {
    stopHold();
    if (!el.classList.contains('p-extra')) return;
    holdEl = el; el.classList.add('pressing');
    holdT = setTimeout(() => {
      holdT = null; const t = el; holdEl = null; t.classList.remove('pressing');
      if (!t.isConnected) return;
      const label = (EXTRA[t.dataset.t] || {}).label || 'item', x = cxOf(t), y = tyOf(t) + num(t, 'h') / 2;
      pets.forEach(q => { if (q.carry === t) q.carry = null; });
      drag = null; suppress = true; setTimeout(() => { suppress = false; }, 400);
      fx(x, y, '', 3); say(x, y - 20, 'removed', 1200); removeExtra(t); toast('' + label + ' removed');
    }, 650);
  }
  ['pointerup', 'pointercancel'].forEach(n => window.addEventListener(n, stopHold));
  stage.addEventListener('contextmenu', e => { if (e.target.closest('.p-extra')) e.preventDefault(); });
  window.addEventListener('pointermove', e => {
    if (!drag) return;
    const dx = (e.clientX - drag.sx) / scale, dy = (e.clientY - drag.sy) / scale;
    if (!drag.moved) {
      if (Math.hypot(dx, dy) * scale < 6) return;
      stopHold(); drag.moved = true; drag.el.classList.add('dragging'); drag.el.style.zIndex = 3000;
      if (isPet(drag.el)) { const p = pets.get(+drag.el.dataset.petid); if (p) { p.then = null; detach(p); setState(p, 'idle', 3); } }
    }
    const w = num(drag.el, 'w'), h = num(drag.el, 'h');
    const x = clamp(drag.ox + dx, 0, W - w), y = clamp(drag.oy + dy, 0, H - h);
    drag.el.style.left = x + 'px'; drag.el.style.top = y + 'px';
    if (drag.el.dataset.key === 'lamp') moveGlow(x, y, drag.el);
    if (sel === drag.el) positionTools();
    e.preventDefault();
  }, { passive: false });
  function endDrag() {
    if (!drag) return;
    const d = drag; drag = null;
    if (!d.moved) return;
    d.el.classList.remove('dragging');
    const p = place(d.el, parseFloat(d.el.style.left), parseFloat(d.el.style.top));
    if (isPet(d.el)) { const o = pets.get(+d.el.dataset.petid); if (o) { o.x = p[0] + o.w / 2; o.by = p[1] + o.h; setState(o, 'idle', 2); } }
    else { remember(d.el, p[0], p[1]); save(); }
    suppress = true; setTimeout(() => { suppress = false; }, 60);
  }
  window.addEventListener('pointerup', endDrag);
  window.addEventListener('pointercancel', endDrag);
  stage.addEventListener('dragstart', e => e.preventDefault());

  stage.addEventListener('keydown', e => {
    const el = e.target.closest('.piece'); if (!el || e.target !== el) return;
    const step = e.shiftKey ? 30 : 10, k = e.key;
    const mv = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[k];
    if (mv) {
      e.preventDefault();
      if (isPet(el)) { const o0 = pets.get(+el.dataset.petid); if (o0) detach(o0); }
      const p = place(el, parseFloat(el.style.left) + mv[0], parseFloat(el.style.top) + mv[1]);
      if (isPet(el)) { const o = pets.get(+el.dataset.petid); if (o) { o.x = p[0] + o.w / 2; o.by = p[1] + o.h; } } else { remember(el, p[0], p[1]); save(); }
    } else if (k === 'Enter' || k === ' ') { e.preventDefault(); if (edit && !isPet(el)) select(el); else activate(el); }
    else if ((k === 'Delete' || k === 'Backspace') && edit && el.classList.contains('p-extra')) { e.preventDefault(); removeExtra(el); }
  });

  /* ───────── sentuh / klik benda → bereaksi ───────── */
  const LINES = {
    sofa: ['empuk~', 'nyaman banget', '*dug*'],
    frameA: ['beautiful scenery', 'my favorite sunset', 'I want a picnic… while reading'],
    frameB: ['one chapter a day!', 'which book today?', 'reading is an adventure'],
    frame: ['so pretty', 'a little crooked… oops', 'art!']
  };
  const pick = a => a[Math.floor(Math.random() * a.length)];
  const cxOf = el => parseFloat(el.style.left) + num(el, 'w') / 2;
  const tyOf = el => parseFloat(el.style.top);
  function wobble(el, cls, ms) { el.classList.remove(cls); void el.offsetWidth; el.classList.add(cls); setTimeout(() => el.classList.remove(cls), ms || 700); }

  function toStage(e) { const r = wrap.getBoundingClientRect(); return [(e.clientX - r.left - wrap.clientLeft) / scale, (e.clientY - r.top - wrap.clientTop) / scale]; }
  function ring(x, y) { if (RM) return; const d = document.createElement('div'); d.className = 'ring'; d.style.left = x + 'px'; d.style.top = y + 'px'; stage.appendChild(d); setTimeout(() => d.remove(), 600); }
  function fly(x, y, emoji, dx, dy, ms) {
    if (!emoji) return;
    if (RM) return;
    const d = document.createElement('div'); d.className = 'fly'; d.textContent = emoji;
    d.style.left = x + 'px'; d.style.top = y + 'px'; d.style.setProperty('--dx', dx + 'px'); d.style.setProperty('--dy', dy + 'px'); d.style.animationDuration = (ms || 1800) + 'ms';
    stage.appendChild(d); setTimeout(() => d.remove(), (ms || 1800) + 100);
  }

  function toggleCurtain(el) {                               // tirai jendela: buka ⇄ tutup
    el = el || stage.querySelector('.p-window'); if (!el) return;
    state.shut = !state.shut; applyAll(); save();
    if (state.shut) {
      sayOn(el, state.night ? 'curtains drawn — sleep tight' : 'curtains closed — nice & cozy');
      fx(cxOf(el), tyOf(el) + 90, '', 2);
    } else {
      windy(el);                                             // dibuka → angin masuk, tirai berkibar
    }
  }
  function windy(el) {                                       // jendela dibuka: tirai berkibar, burung lewat
    wobble(el, 'windy', 2700);
    const x = parseFloat(el.style.left), y = parseFloat(el.style.top);
    sayOn(el, state.rain ? 'heavy rain…' : (state.night ? 'cool night breeze' : 'a cool breeze comes in'));
    fly(x + 40, y + 60, state.rain ? '' : (state.night ? '' : ''), 170, -26, 1900);
    stage.querySelectorAll('.p-plant,.p-x-pot,.p-x-vase').forEach(pl => wobble(pl, 'wiggle', 650));
  }
  function rugPuff(el) {                                     // karpet ditepuk: debu, hewan ikut rebahan
    const x = cxOf(el), y = tyOf(el) + num(el, 'h') / 2;
    wobble(el, 'bounce', 500); fx(x, y, '', 3); sayOn(el, 'pufff!');
    const list = Array.from(pets.values());
    list.forEach((p, i) => { if (!p.busy && !p.perch && p.state !== 'jump') napAt(p, x + (i - (list.length - 1) / 2) * 70, y + 10 + (i % 2) * 14, 9); });
  }
  let partyT = null;
  function party() {                                         // lampu hias berkedip warna-warni
    stage.classList.add('party'); say(500, 80, 'lampu hias berkedip!', 1900);
    clearTimeout(partyT); partyT = setTimeout(() => stage.classList.remove('party'), 5000);
  }

  function activate(el) {
    const a = el.dataset.action, k = el.dataset.key;
    if (isPet(el)) { const p = pets.get(+el.dataset.petid); if (p) doAction(p, 'pet'); return; }
    const x = cxOf(el), y = tyOf(el), bottom = y + num(el, 'h');
    if (a === 'lamp') { state.lamp = !state.lamp; applyAll(); save(); wobble(el, 'wiggle', 600); sayOn(el, state.lamp ? 'klik! terang~' : 'klik… redup'); }
    else if (a === 'clock') { wobble(el, 'wiggle', 650); sayOn(el, '' + new Date().toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' }).replace('.', ':')); }
    else if (a === 'bounce') { wobble(el, 'bounce', 500); sayOn(el, pick(LINES.sofa)); fx(x, bottom - 8, '', 2); if (PERCH[k]) invite(el); }
    else if (a === 'plant') { wobble(el, 'wiggle', 650); sayOn(el, 'segar!'); fx(x, y + num(el, 'h') * 0.3, el.classList.contains('p-x-vase') ? '' : '', 3); }
    else if (a === 'books') { wobble(el, 'wiggle', 650); sayOn(el, 'let\'s read!'); }
    else if (a === 'toy') toyClick(el);
    else if (a === 'bowl') feedViaBowl();
    else if (a === 'bed') { wobble(el, 'bounce', 500); napNearest(el); }
    else if (a === 'frame') { wobble(el, 'swing', 1100); sayOn(el, '' + (PAINT[el.dataset.art] || PAINT.starry).title); setTimeout(() => openArt(el.dataset.art), 380); }
    else if (a === 'window') toggleCurtain(el);
    else if (a === 'rug') rugPuff(el);
    else if (a === 'table') { wobble(el, 'sip', 1800); sayOn(el, 'seruput… ahh'); fx(x + 30, y + 20, '', 2); }
    else if (el.dataset.href) { wobble(el, 'bounce', 400); sayOn(el, 'membuka bukumu…'); setTimeout(() => { window.location.href = el.dataset.href; }, 320); }
  }
  stage.addEventListener('click', e => {
    if (suppress) { e.stopPropagation(); e.preventDefault(); return; }
    const q = toStage(e);
    if (!edit && e.target.closest && e.target.closest('.bulb')) { ring(q[0], q[1]); party(); return; }
    const book = e.target.closest('.bc-book');
    if (book && !edit) { ring(q[0], q[1]); wobble(book, 'pull', 320); setTimeout(() => openTopModal(book), 280); return; }
    const el = e.target.closest('.piece');
    if (!el) { if (edit) select(null); return; }
    if (edit && !isPet(el)) { select(el); return; }
    if (!isPet(el)) ring(q[0], q[1]);
    activate(el);
  }, true);

  btn.night.addEventListener('click', () => { state.night = !state.night; applyAll(); save(); });
  btn.lamp.addEventListener('click', () => { state.lamp = !state.lamp; applyAll(); save(); });
  btn.rain.addEventListener('click', () => { state.rain = !state.rain; applyAll(); save(); toast(state.rain ? (state.shut ? 'It is raining — open the curtains to watch it' : 'It is raining outside the window…') : 'The rain stopped'); });
  btn.curtain.addEventListener('click', () => toggleCurtain());
  btn.reset.addEventListener('click', () => {
    if (state.extras.length && !confirm('Resetting the layout will remove all extra decorations. Continue?')) return;
    state.extras.forEach(e => { const n = stage.querySelector('[data-key="' + e.k + '"]'); if (n) n.remove(); });
    state.extras = []; state.items = {}; select(null);
    const base = all().filter(p => !isPet(p));
    base.forEach(p => p.classList.add('settle'));
    applyAll(); save();
    setTimeout(() => base.forEach(p => p.classList.remove('settle')), 650);
  });

  /* ═════════ HEWAN PELIHARAAN ═════════ */
  const FLOOR = { x0: 50, x1: W - 50, y0: 452, y1: 606 };
  const BW = 90, BH = 70;                                       // ukuran dasar hewan (skala 1,0)
  const cur = p => {
    const h = (Date.now() - p.t0) / 3600000;
    return { kenyang: Math.max(0, Math.round(p.data.kenyang - RATES.k * h)), senang: Math.max(0, Math.round(p.data.senang - RATES.s * h)) };
  };
  const moodOf = c => { const a = (c.kenyang + c.senang) / 2; if (c.kenyang < 25) return 'Hungry'; if (c.senang < 25) return 'Bored'; if (a >= 75) return 'Happy'; if (a >= 50) return 'Content'; return 'Okay'; };

  function api(data) {
    return fetch('user/pet_api.php', { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-Token': CSRF }, body: new URLSearchParams(data).toString(), credentials: 'same-origin' })
      .then(r => r.json().catch(() => ({ ok: false, msg: 'Invalid server response' })))
      .catch(() => ({ ok: false, msg: 'Could not connect to the server' }));
  }
  function apiGet() { return fetch('user/pet_api.php', { credentials: 'same-origin' }).then(r => r.json()).catch(() => null); }

  /* ── pertumbuhan: level & ukuran dari buku yang dibaca / dipinjam ── */
  const lvText = d => 'Lv ' + d.level + (d.complete ? ' MAX' : '');
  function nameLabel(el, d) { el.querySelector('.pet-name').textContent = d.nama + ' · ' + lvText(d); el.classList.toggle('crowned', !!d.complete); }
  function applyGrowth(p) {
    const g = (p.data && p.data.growth) || 1;
    p.g = g; p.w = BW * g; p.h = BH * g;
    const e = p.el; e.dataset.w = p.w; e.dataset.h = p.h;
    e.style.width = p.w + 'px'; e.style.height = p.h + 'px'; e.style.setProperty('--g', g);
    nameLabel(e, p.data);
  }
  function rememberLv(d) { try { localStorage.setItem(LV_KEY(d.id), String(d.level)); } catch (e) {} }
  function seenLv(d) { try { const v = parseInt(localStorage.getItem(LV_KEY(d.id)), 10); return isNaN(v) ? null : v; } catch (e) { return null; } }
  function celebrate(p) {                                      // hewan naik level
    const d = p.data;
    p.el.classList.remove('grow-pop'); void p.el.offsetWidth; p.el.classList.add('grow-pop');
    setTimeout(() => p.el.classList.remove('grow-pop'), 1000);
    fx(p.x, p.by - p.h, '', 4); fx(p.x, p.by - p.h + 10, '', 2);
    petSay(p, d.complete ? 'Aku legenda!' : 'Aku tumbuh!');
    toast(d.complete ? '' + d.nama + ' reached MAX Level — you have read every book on the shelf!' : '' + d.nama + ' leveled up to Level ' + d.level + ' (' + d.stage + ') thanks to your books!');
    rememberLv(d);
  }
  const growBox = $('growBox');
  function renderGrow() {
    const g = progress;
    if (!g || !pets.size) { growBox.hidden = true; return; }
    growBox.hidden = false;
    const pips = Array.from({ length: g.max_level }, (_, i) => '<i class="' + (i < g.level ? 'on' : '') + '"></i>').join('');
    let msg;
    if (g.total <= 0) msg = 'There are no books on the library shelf yet.';
    else if (g.complete) msg = 'Max level! You have read or borrowed all ' + g.total + ' books on the shelf.';
    else msg = 'Read or borrow <b>' + g.to_next + ' more book(s)</b> to level your pet up to Level ' + g.next_level + (g.next_level >= g.max_level ? ' (MAX)' : '') + '. <a href="user/rak_buku.php">Find books</a>';
    growBox.innerHTML = '<div class="gb-top"><b>Growth · Level ' + g.level + '/' + g.max_level + ' · ' + esc(g.stage) + '</b><span>' + g.done + ' of ' + g.total + ' books read/borrowed</span></div>' +
      '<div class="lv-pips" aria-hidden="true">' + pips + '</div>' +
      '<div class="bar x"><i style="width:' + g.level_pct + '%"></i></div>' +
      '<div class="gb-msg">' + msg + '<small>Your pet grows every time you read or borrow a new book. Level 10 is only reached when every book on the shelf has been read.</small></div>';
  }
  async function syncGrowth() {                                // ambil progres terbaru (mis. habis pinjam di tab lain)
    const j = await apiGet(); if (!j || !j.ok) return;
    if (j.progress) progress = j.progress;
    (j.pets || []).forEach(d => {
      const p = pets.get(d.id); if (!p) return;
      const old = p.data.level;
      p.data = d; p.t0 = Date.now(); applyGrowth(p); movePet(p);
      if (d.level > old) celebrate(p);
    });
    renderPanel();
  }
  setInterval(() => { if (!document.hidden) syncGrowth(); }, 60000);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) syncGrowth(); });

  /* ── elemen hewan ── */
  function mkPetEl(d) {
    const el = document.createElement('div');
    el.className = 'piece p-pet'; el.dataset.key = 'pet_' + d.id; el.dataset.cat = 'floor'; el.dataset.w = BW; el.dataset.h = BH;
    el.dataset.type = d.jenis; el.dataset.petid = d.id; el.tabIndex = 0;
    el.setAttribute('aria-label', (PT[d.jenis] || PT.kucing).label + ' ' + d.nama + ' (click to pet)');
    el.innerHTML = '<span class="pet-name"></span><span class="pet-z">z</span><span class="pet-crown"></span>' + petSVG(d.jenis, d.warna);
    stage.appendChild(el); return el;
  }
  function addPet(d, spawnAtCenter) {
    const t = PT[d.jenis] || PT.kucing;
    const o = { data: d, t0: Date.now(), el: mkPetEl(d), g: 1, w: BW, h: BH, x: spawnAtCenter ? 500 : rand(FLOOR.x0, FLOOR.x1), by: spawnAtCenter ? 540 : rand(FLOOR.y0 + 10, FLOOR.y1),
      state: 'idle', t: rand(0.5, 3), speed: t.speed, busy: false, then: null, tx: 0, ty: 0, hold: 0, following: false };
    pets.set(d.id, o); applyGrowth(o); movePet(o);
    return o;
  }
  function setState(p, s, dur) {
    p.state = s; p.t = dur || 1;
    const c = p.el.classList; c.remove('walking', 'sleeping', 'eating', 'playing', 'jumping');
    if (s === 'walk') c.add('walking'); else if (s === 'sleep') c.add('sleeping'); else if (s === 'eat') c.add('eating'); else if (s === 'play') c.add('playing'); else if (s === 'jump') c.add('jumping');
  }
  const face = (p, left) => p.el.classList.toggle('faceL', !!left);
  function movePet(p) { p.x = clamp(p.x, p.w / 2, W - p.w / 2); place(p.el, p.x - p.w / 2, p.by - p.h); }
  const petSay = (p, text) => say(p.x, p.by - p.h - 20, text, 1900);

  function goTo(p, x, by, then) {
    p.tx = clamp(x, FLOOR.x0 - 30, FLOOR.x1 + 30); p.ty = clamp(by, FLOOR.y0, H - 4);
    if (RM) { p.x = p.tx; p.by = p.ty; movePet(p); if (then) then(); return; }
    p.then = then || null; setState(p, 'walk', 99);
  }
  function sleepNow(p) {
    const bed = stage.querySelector('.p-x-bed');
    const go = () => { p.hold = performance.now() + 8000; setState(p, 'sleep', rand(9, 17)); };
    if (bed) goTo(p, parseFloat(bed.style.left) + num(bed, 'w') / 2, parseFloat(bed.style.top) + num(bed, 'h') + 1, go); else go();
  }
  function napAt(p, x, by, secs) {                             // jalan ke titik lalu tidur sebentar (mis. di karpet)
    goTo(p, x, clamp(by, FLOOR.y0, FLOOR.y1), () => { p.hold = performance.now() + (secs + 2) * 1000; setState(p, 'sleep', secs); });
  }
  function napNearest(bed) {
    const list = Array.from(pets.values()).filter(q => !q.busy && q.state !== 'jump');
    if (!list.length) { sayOn(bed, pets.size ? 'pets are busy' : 'the bed is empty'); return; }
    const bx = cxOf(bed); list.sort((a, b) => Math.abs(a.x - bx) - Math.abs(b.x - bx));
    doAction(list[0], 'sleep');
  }
  function decide(p) {
    const c = cur(p), r = Math.random(), t = PT[p.data.jenis] || PT.kucing;
    if (c.kenyang < 30 && Math.random() < 0.4) petSay(p, 'hungry…');
    else if (c.senang < 30 && Math.random() < 0.35) petSay(p, 'bored…');
    if (RM) { setState(p, 'idle', rand(4, 8)); return; }
    if (r < 0.38) goTo(p, rand(FLOOR.x0, FLOOR.x1), rand(FLOOR.y0, FLOOR.y1));
    else if (r < 0.50) sleepNow(p);
    else if (r < 0.68) { if (!tryClimb(p)) setState(p, 'idle', rand(1.5, 3)); }
    else if (r < 0.80) { const toy = nearestToy(p); if (toy) chase(p, toy); else setState(p, 'idle', rand(1.5, 3.5)); }
    else { setState(p, 'idle', rand(2, 5)); if (Math.random() < 0.3) petSay(p, t.voice); }
  }

  /* ── IKUTI KURSOR ──
     Kursor (mouse) / ketukan terakhir (layar sentuh) di dalam ruangan jadi target. Hewan berlari ke arahnya,
     berhenti di jarak tertentu (jadi tidak menutupi kursor), menoleh, dan sesekali bersuara.
     Berhenti mengikuti saat: kursor keluar ruangan / diam > 12 dtk, mode dekorasi, atau tombol "Ikuti kursor" dimatikan. */
  const cursor = { x: 0, y: 0, inside: false, t: 0 };
  function track(e) { const q = toStage(e); cursor.x = q[0]; cursor.y = q[1]; cursor.inside = true; cursor.t = performance.now(); }
  wrap.addEventListener('pointermove', track);
  wrap.addEventListener('pointerdown', track);
  wrap.addEventListener('pointerleave', e => { if (e.pointerType !== 'touch') cursor.inside = false; });
  const followOn = () => follow && !RM && !edit && !(drag && drag.moved) && cursor.inside && (performance.now() - cursor.t < 12000);

  function followStep(p, dt, idx) {
    const tx = clamp(cursor.x, 0, W), ty = clamp(cursor.y, FLOOR.y0, FLOOR.y1);          // kursor di dinding → hewan berkumpul di lantai tepat di bawahnya
    const dx = tx - p.x, dy = ty - p.by, d = Math.hypot(dx, dy), stop = 40 + p.w * 0.6 + idx * 26;
    if (p.state === 'sleep') {                                                            // yang tidur hanya bangun kalau kursor mendekat
      if (d > 150) return false;
      setState(p, 'idle', rand(3, 6));
    }
    p.following = true;
    if (d > stop + 2) {                                                                   // +2 px toleransi supaya hewan benar-benar berhenti (tidak jalan di tempat)
      if (p.state !== 'walk') setState(p, 'walk', 99);
      const step = Math.min(p.speed * 1.7 * dt, d - stop);
      p.x += dx / d * step; p.by = clamp(p.by + dy / d * step, FLOOR.y0, H - 4);
      if (Math.abs(dx) > 1.5) face(p, dx < 0);
      movePet(p);
    } else {
      if (p.state !== 'idle') setState(p, 'idle', rand(3, 6));
      face(p, dx < 0);
      p.t -= dt;
      if (p.t <= 0) { p.t = rand(4, 8); if (Math.random() < 0.6) { fx(p.x, p.by - p.h - 6, '', 1); if (Math.random() < 0.4) petSay(p, (PT[p.data.jenis] || PT.kucing).voice); } }
    }
    return true;
  }
  function stepPet(p, dt, idx, fOn) {
    if (p.el.classList.contains('dragging')) return;
    const now = performance.now();
    if (p.state === 'jump' && p.jump) {                          // lompatan berbentuk parabola
      const j = p.jump; j.t += dt; const k = Math.min(1, j.t / j.dur);
      p.x = j.x0 + (j.x1 - j.x0) * k; p.by = j.y0 + (j.y1 - j.y0) * k - Math.sin(Math.PI * k) * j.arc;
      movePet(p);
      if (k >= 1) { p.jump = null; const d = j.done; setState(p, 'idle', 1); if (d) d(); }
      return;
    }
    if (p.perch) {                                               // sedang di sofa / kursi
      const pe = p.perch;
      if (!pe.el.isConnected) { detach(p); return; }
      const sp = spotOf(pe.el, pe.slot);
      p.x = sp[0]; p.by = sp[1]; p.el._z = (parseInt(pe.el.style.zIndex, 10) || 0) + 1; movePet(p);   // ikut bergeser bersama sofa
      p.t -= dt;
      let leave = now >= pe.until;
      if (!leave && fOn && now >= pe.min && !cursorOver(pe.el, 110) && (p.state !== 'sleep' || Math.hypot(cursor.x - p.x, cursor.y - p.by) < 150)) leave = true;
      if (leave) { hopDown(p); return; }
      if (p.t <= 0) {
        const r = Math.random();
        if (r < 0.45) setState(p, 'sleep', rand(8, 15));
        else { setState(p, 'idle', rand(2.5, 5)); if (r > 0.8) petSay(p, (PT[p.data.jenis] || PT.kucing).voice); }
      }
      return;
    }
    if (fOn && !p.then && p.state !== 'eat' && p.state !== 'play' && now >= p.hold) {
      const seat = seatAtCursor();
      if (seat && climb(p, seat)) return;                        // kursor di atas sofa → ikut melompat naik
      if (followStep(p, dt, idx)) return;
    }
    if (p.following) { p.following = false; setState(p, 'idle', rand(1, 2.5)); }
    p.t -= dt;
    if (p.state === 'walk') {
      const dx = p.tx - p.x, dy = p.ty - p.by, d = Math.hypot(dx, dy), v = p.speed * dt;
      if (d <= v + 0.5) {
        p.x = p.tx; p.by = p.ty; movePet(p);
        const cb = p.then; p.then = null; setState(p, 'idle', rand(1.5, 4));
        if (cb) cb();
      } else {
        p.x += dx / d * v; p.by += dy / d * v;
        if (Math.abs(dx) > 1.5) face(p, dx < 0);
        movePet(p);
      }
    } else if (p.t <= 0) decide(p);
  }
  let lastT = performance.now();
  function loop(now) {
    const dt = Math.min(0.1, (now - lastT) / 1000); lastT = now;
    const fOn = followOn(); let i = 0;
    pets.forEach(p => stepPet(p, dt, i++, fOn));
    pets.forEach(p => {                                          // mainan yang digigit mengikuti mulut hewan
      const t = p.carry; if (!t) return; if (!t.isConnected) { p.carry = null; return; }
      const bw = num(t, 'w'), bh = num(t, 'h'), dir = p.el.classList.contains('faceL') ? -1 : 1;
      t._z = (parseInt(p.el.style.zIndex, 10) || 0) + 1; place(t, p.x + dir * p.w * 0.42 - bw / 2, p.by - bh - p.h * 0.1);
    });
    requestAnimationFrame(loop);
  }
  btn.follow.classList.toggle('on', follow);
  btn.follow.addEventListener('click', () => {
    follow = !follow; btn.follow.classList.toggle('on', follow);
    try { localStorage.setItem(FOLLOW_KEY, follow ? '1' : '0'); } catch (e) {}
    toast(follow ? 'Your pets will follow your cursor' : 'Your pets will roam on their own');
  });

  /* ═════════ v27: LOMPAT / NAIK SOFA, MAINAN, TIDUR ═════════
     - Hewan berjalan ke depan sofa/kursi lalu MELOMPAT (lintasan parabola) ke dudukan, duduk/tidur di sana,
       ikut bergeser kalau sofanya digeser, dan melompat turun lagi.
     - Arahkan kursor ke sofa → hewan yang mengikuti kursor ikut naik. Klik sofa → hewan terdekat naik.
     - Mainan (bola wol, bola karet, tulang, tikus, bebek) bisa ditambah dari tombol "Mainan"; klik mainan
       → hewan berlari memainkannya. Tombol "Tidur" menidurkan hewan (di kasur, atau di sofa kalau tak ada kasur). */
  const PERCH = { sofa: { slots: [96, 150, 204], seatY: 114 }, chair: { slots: [75], seatY: 106 } };   // titik duduk (koordinat lokal perabot)
  const seats = () => Array.from(stage.querySelectorAll('.p-sofa,.p-chair'));
  function spotOf(el, i) {                                      // titik duduk → koordinat panggung (memperhitungkan ukuran & balik)
    const cfg = PERCH[el.dataset.key], w = num(el, 'w'), h = num(el, 'h'), a = sc(el), f = fl(el);
    return [parseFloat(el.style.left) + w / 2 + (cfg.slots[i] - w / 2) * a * f, parseFloat(el.style.top) + h + (cfg.seatY - h) * a];
  }
  function taken(el) {
    return Array.from(pets.values()).map(q => (q.perch && q.perch.el === el) ? q.perch.slot : ((q.claim && q.claim.el === el) ? q.claim.slot : -1)).filter(i => i >= 0);
  }
  function cursorOver(el, m) {
    const w = num(el, 'w'), h = num(el, 'h'), a = sc(el), cx = cxOf(el), bot = tyOf(el) + h;
    return cursor.x > cx - w * a / 2 - m && cursor.x < cx + w * a / 2 + m && cursor.y > bot - h * a - m && cursor.y < bot + m;
  }
  function seatAtCursor() { const l = seats(); for (let i = 0; i < l.length; i++) if (cursorOver(l[i], 0)) return l[i]; return null; }
  function detach(p) { p.perch = null; p.claim = null; p.jump = null; p.el._z = null; p.el.classList.remove('perched'); if (p.state === 'jump') setState(p, 'idle', 1); }
  function startJump(p, x, y, dur, arc, done) {
    p.jump = { t: 0, dur: dur, x0: p.x, y0: p.by, x1: x, y1: y, arc: arc, done: done };
    if (Math.abs(x - p.x) > 1) face(p, x < p.x);
    setState(p, 'jump', 99);
  }
  function climb(p, el, after) {                                 // jalan ke depan perabot → melompat naik
    const cfg = PERCH[el.dataset.key];
    if (!cfg || p.perch || p.claim || p.state === 'jump') return false;
    const used = taken(el), free = cfg.slots.map((_, i) => i).filter(i => used.indexOf(i) < 0);
    if (!free.length) return false;
    free.sort((a, b) => Math.abs(spotOf(el, a)[0] - p.x) - Math.abs(spotOf(el, b)[0] - p.x));
    const slot = free[0], sp = spotOf(el, slot), gy = clamp(tyOf(el) + num(el, 'h') + 8, FLOOR.y0, FLOOR.y1);
    if (gy - sp[1] > 150) return false;                          // terlalu tinggi untuk dilompati
    p.claim = { el: el, slot: slot }; p.hold = 0;
    const land = () => {
      const now = performance.now();
      p.claim = null; p.perch = { el: el, slot: slot, min: now + 5000, until: now + rand(14000, 28000) };
      p.el.classList.add('perched'); wobble(el, 'bounce', 500); fx(p.x, p.by - p.h * 0.3, '', 2);
      if (after) after(p); else { setState(p, 'idle', rand(2, 4)); petSay(p, pick(['hup!', 'so soft~', 'cozy here'])); }
      renderPanel();
    };
    const jump = () => {
      const s2 = spotOf(el, slot);
      p.el._z = (parseInt(el.style.zIndex, 10) || 0) + 1;       // tetap di depan sofa selama melompat
      if (RM) { p.x = s2[0]; p.by = s2[1]; movePet(p); land(); return; }
      startJump(p, s2[0], s2[1], 0.62, Math.max(26, (p.by - s2[1]) * 0.45 + 22), land);
    };
    goTo(p, sp[0], gy, jump);
    return true;
  }
  function hopDown(p, then) {                                    // melompat turun ke lantai di depan sofa
    const pe = p.perch;
    if (!pe) { if (then) then(); return; }
    const el = pe.el, gy = clamp(tyOf(el) + num(el, 'h') + 10, FLOOR.y0, FLOOR.y1), gx = clamp(p.x + rand(-40, 40), FLOOR.x0, FLOOR.x1);
    p.perch = null; p.el.classList.remove('perched');
    const done = () => { p.el._z = null; movePet(p); setState(p, 'idle', rand(1, 2)); renderPanel(); if (then) then(); };
    if (RM) { p.x = gx; p.by = gy; done(); return; }
    startJump(p, gx, gy, 0.55, 22, done);
  }
  const ground = (p, fn) => { if (p.perch) hopDown(p, fn); else fn(); };
  function tryClimb(p) {
    const l = seats().sort(() => Math.random() - 0.5);
    for (let i = 0; i < l.length; i++) if (climb(p, l[i])) return true;
    return false;
  }
  function invite(el) {                                          // klik sofa → hewan terdekat naik (kalau penuh: satu turun)
    if (!pets.size) { sayOn(el, 'adopt a pet first'); return; }
    const cx = cxOf(el), l = Array.from(pets.values()).filter(q => !q.perch && !q.claim && q.state !== 'jump').sort((a, b) => Math.abs(a.x - cx) - Math.abs(b.x - cx));
    for (let i = 0; i < l.length; i++) { l[i].then = null; if (climb(l[i], el)) return; }
    const up = Array.from(pets.values()).filter(q => q.perch && q.perch.el === el);
    if (up.length) { hopDown(up[0]); petSay(up[0], 'turun~'); }
  }
  function toggleSofa(p) {                                       // tombol "Sofa" di kartu hewan
    if (p.state === 'jump') return;
    if (p.perch) { hopDown(p); petSay(p, 'turun~'); return; }
    p.then = null; p.hold = 0;
    const l = seats().sort((a, b) => (a.dataset.key === 'sofa' ? 0 : 1) - (b.dataset.key === 'sofa' ? 0 : 1));
    for (let i = 0; i < l.length; i++) if (climb(p, l[i])) { wrap.scrollIntoView({ behavior: 'smooth', block: 'center' }); renderPanel(); return; }
    toast('The sofa is full or too high to reach');
  }

  /* ═════════ v28: MAINAN KHUSUS SPESIES + INTERAKSI NYATA ═════════
     Tiap hewan hanya mau main dengan mainan yang cocok:
       kucing: bola wol, tikus mainan, bola karet   anjing: bola karet, tulang, bebek karet
       kelinci: wortel, bola karet                    hamster: roda, wortel     burung: lonceng, bola wol
     Cara mainnya beda-beda: bat (menepuk & mengejar), carry (menggigit & membawa), chew (menggigit di tempat),
     wheel (berlari di roda), peck (mematuk lonceng). */
  const TOYPLAY = {
    yarn:   { kucing: 'bat', burung: 'chew' },
    mouse:  { kucing: 'carry' },
    ball:   { kucing: 'bat', anjing: 'carry', kelinci: 'bat' },
    bone:   { anjing: 'carry' },
    duck:   { anjing: 'carry' },
    carrot: { kelinci: 'chew', hamster: 'carry' },
    wheel:  { hamster: 'wheel' },
    bell:   { burung: 'peck' }
  };
  const TOYSAY = { yarn: ['meow!', 'pounce!', 'gotcha~'], mouse: ['gotcha!', 'mine~', 'mrrp!'], ball: ['ball!!', 'boing~', 'catch!'], bone: ['nom nom', 'grrr~ mine!', 'chomp!'],
    duck: ['squeak!', 'squeak squeak!', 'squeee!'], carrot: ['crunch', 'nom nom~', 'yum!'], wheel: ['wheee!', 'zoom zoom!', 'run run run!'], bell: ['ting!', 'ting ting!', 'tweet!'] };
  const verbOf = (p, t) => (TOYPLAY[t.dataset.t] || {})[p.data.jenis] || null;
  const canPlay = (p, t) => !!verbOf(p, t);
  const whoCan = t => Object.keys(TOYPLAY[t] || {}).map(j => (PT[j] || {}).label || '').join(', ');

  function nearestToy(p) {                                       // hanya mainan yang cocok untuk jenis hewan ini & sedang tidak dipakai
    let best = null, bd = 1e9;
    stage.querySelectorAll('.p-toy').forEach(t => { if (t._use || !canPlay(p, t)) return; const d = Math.abs(cxOf(t) - p.x) + Math.abs(tyOf(t) - p.by) * 0.5; if (d < bd) { bd = d; best = t; } });
    return best;
  }
  function bite(toy) {                                           // wortel makin pendek tiap digigit, lalu "tumbuh" lagi
    if (toy.dataset.t !== 'carrot') return;
    toy._bites = (toy._bites || 0) + 1; toy.style.setProperty('--bite', Math.min(3, toy._bites));
    if (toy._bites >= 3) setTimeout(() => { toy._bites = 0; toy.style.setProperty('--bite', 0); if (toy.isConnected) fx(cxOf(toy), tyOf(toy), '', 2); }, 1400);
  }
  function rollToy(toy, dx, dy) {                                // mainan menggelinding setelah ditepuk
    toy.classList.add('settle', 'rolling');
    const q = place(toy, clamp(parseFloat(toy.style.left) + dx, 20, W - 60), clamp(parseFloat(toy.style.top) + dy, 400, H - 38));
    remember(toy, q[0], q[1]);
    setTimeout(() => toy.classList.remove('settle', 'rolling'), 750);
  }
  function playToy(p, toy) {
    const verb = toy && verbOf(p, toy);
    if (!verb || p.busy || p.toyOn || p.state === 'jump' || toy._use) return false;
    p.then = null; p.hold = 0; p.toyOn = true; toy._use = true;
    const T = toy.dataset.t, say_ = () => petSay(p, pick(TOYSAY[T] || ['yay!']));
    const alive = () => pets.get(p.data.id) === p && toy.isConnected;
    const dirL = () => p.el.classList.contains('faceL');
    const end = () => {
      p.toyOn = false; toy._use = false; toy.classList.remove('chew', 'held', 'spin'); if (p.carry === toy) { p.carry = null; toy._z = null; }
      p.el.classList.remove('walking'); if (p.state !== 'jump') setState(p, 'idle', rand(1.5, 3)); if (toy.isConnected) save();
    };
    const wait = (ms, fn) => setTimeout(() => { if (!alive()) { end(); return; } fn(); }, ms);
    const toToy = fn => ground(p, () => goTo(p, cxOf(toy) - p.w * 0.45, tyOf(toy) + num(toy, 'h') + 2, () => { if (!alive()) { end(); return; } face(p, cxOf(toy) < p.x); fn(); }));
    const hold = ms => { p.hold = performance.now() + ms; };

    if (verb === 'bat') {                                        // menepuk → mainan menggelinding → dikejar lagi (3x)
      let n = 0;
      const hit = () => {
        setState(p, 'play', 1.4); hold(2600); fx(p.x + (dirL() ? -20 : 20), p.by - p.h * 0.3, '', 2); say_();
        rollToy(toy, rand(-150, 150), rand(-26, 26)); n++;
        wait(850, () => (n < 3 ? toToy(hit) : end()));
      };
      toToy(hit);
    } else if (verb === 'carry') {                               // menggigit → membawa ke tempat lain → menjatuhkan / mengunyah
      const release = () => {
        toy.classList.remove('chew', 'held'); p.carry = null; toy._z = null;
        const q = place(toy, p.x + (dirL() ? -1 : 1) * p.w * 0.45 - num(toy, 'w') / 2, p.by - num(toy, 'h') + 2); remember(toy, q[0], q[1]);
        if (T === 'duck') fx(q[0] + 18, q[1], '', 1);
        end();
      };
      const arrive = () => {
        if (!alive()) { end(); return; }
        if (T === 'bone' || T === 'carrot') {                     // dikunyah dulu di tempat baru
          toy.classList.add('chew'); setState(p, 'eat', 2.4); hold(3000); fx(p.x, p.by - p.h * 0.5, T === 'bone' ? '' : '', 3); say_(); bite(toy);
          wait(2000, release);
        } else release();
      };
      const pickup = () => {
        p.carry = toy; toy.classList.add('held'); hold(2200);
        fx(p.x, p.by - p.h * 0.6, '', 2); if (T === 'duck') fx(p.x, p.by - p.h * 0.8, '', 2); say_();
        const near = follow && cursor.inside, tx = near ? clamp(cursor.x + rand(-70, 70), FLOOR.x0, FLOOR.x1) : rand(FLOOR.x0, FLOOR.x1);
        wait(550, () => goTo(p, tx, rand(FLOOR.y0, FLOOR.y1), arrive));
      };
      toToy(pickup);
    } else if (verb === 'chew') {                                // gigit / patuk di tempat (3x)
      let n = 0;
      const nom = () => {
        setState(p, 'eat', 2.4); hold(2800); toy.classList.add('chew'); bite(toy);
        fx(p.x, p.by - p.h * 0.5, T === 'carrot' ? '' : '', 2); say_(); n++;
        wait(1700, () => { toy.classList.remove('chew'); if (n < 3) nom(); else end(); });
      };
      toToy(nom);
    } else if (verb === 'wheel') {                               // masuk roda dan berlari di tempat
      ground(p, () => goTo(p, cxOf(toy) + rand(-6, 6), tyOf(toy) + num(toy, 'h') - 6, () => {
        if (!alive()) { end(); return; }
        face(p, Math.random() < 0.5); setState(p, 'play', 99); p.el.classList.add('walking'); toy.classList.add('spin'); hold(7500);
        fx(p.x, p.by - p.h, '', 3); say_();
        wait(6500, () => { toy.classList.remove('spin'); end(); });
      }));
    } else if (verb === 'peck') {                                // melompat kecil & mematuk lonceng
      let n = 0;
      const hit = () => {
        face(p, cxOf(toy) < p.x); hold(1800);
        startJump(p, p.x + (dirL() ? -8 : 8), p.by, 0.35, 16, () => {
          wobble(toy, 'swing', 900); fx(cxOf(toy), tyOf(toy) + 14, '', 2); say_(); n++;
          wait(650, () => (n < 3 ? hit() : end()));
        });
      };
      toToy(hit);
    }
    return true;
  }
  function chase(p, toy) { playToy(p, toy); }                    // dipanggil dari decide() & tombol Play
  function toyClick(el) {
    const x = cxOf(el), all = Array.from(pets.values());
    const l = all.filter(q => !q.busy && !q.toyOn && q.state !== 'jump' && canPlay(q, el)).sort((a, b) => Math.abs(a.x - x) - Math.abs(b.x - x));
    wobble(el, 'bounce', 450);
    if (l.length && !el._use) { playToy(l[0], el); return; }
    if (!all.length) sayOn(el, 'adopt a pet so someone can play');
    else if (!all.some(q => canPlay(q, el))) sayOn(el, 'only for ' + whoCan(el.dataset.t) + '');
    else sayOn(el, 'busy playing…');
  }
  function renderToyList() {                                     // daftar mainan: ikon hewan yang cocok; redup kalau tak ada peliharaan yang cocok
    const mine = new Set(Array.from(pets.values()).map(q => q.data.jenis));
    $('toyList').innerHTML = Object.keys(EXTRA).filter(t => EXTRA[t].pet).map(t => {
      const ok = !EXTRA[t].toy || Object.keys(TOYPLAY[t] || {}).some(j => mine.has(j));
      return '<button type="button" class="deco-btn' + (ok ? '' : ' nopet') + '" data-t="' + t + '" title="' + (EXTRA[t].toy ? 'For ' + Object.keys(TOYPLAY[t] || {}).map(j => PT[j].label).join(', ') : '') + '">' +
        EXTRA[t].emoji + ' ' + EXTRA[t].label + (EXTRA[t].toy ? ' <small>' + whoCan(t) + '</small>' : '') + '</button>';
    }).join('');
  }

  /* tidur */
  function goSleep(p, off) {                                     // kasur > sofa > di tempat
    const dur = rand(14, 22), bed = stage.querySelector('.p-x-bed');
    const doSleep = () => {
      p.hold = performance.now() + 10000; setState(p, 'sleep', dur); fx(p.x, p.by - p.h, '', 2); petSay(p, 'zzz…');
      if (p.perch) p.perch.until = Math.max(p.perch.until, performance.now() + dur * 1000 + 1500);
    };
    if (bed) { ground(p, () => goTo(p, cxOf(bed) + (off || 0), tyOf(bed) + num(bed, 'h') + 1, doSleep)); return; }
    if (p.perch) { doSleep(); return; }
    const l = seats();
    for (let i = 0; i < l.length; i++) if (climb(p, l[i], doSleep)) return;
    doSleep();
  }

  /* aksi: makan / main / elus */
  function kickToy(y) {
    y.classList.add('settle');
    const nx = clamp(parseFloat(y.style.left) + rand(-170, 170), 20, W - 60), ny = clamp(parseFloat(y.style.top) + rand(-30, 30), 400, H - 38);
    const p = place(y, nx, ny); remember(y, p[0], p[1]); save();
    setTimeout(() => y.classList.remove('settle'), 700);
  }
  function feedViaBowl() {
    const list = Array.from(pets.values()).sort((a, b) => cur(a).kenyang - cur(b).kenyang);
    if (!list.length) { toast('Adopt a pet first'); return; }
    doAction(list[0], 'feed');
  }
  async function doAction(p, act, off) {
    if (p.busy || p.state === 'jump') return;
    p.busy = true; renderPanel();
    const j = await api({ action: act, id: p.data.id });
    p.busy = false;
    if (!j || !j.ok) {
      if (j && j.msg) toast(j.msg);
      if (j && j.short) petSay(p, j.short);
      renderPanel(); return;
    }
    if (j.progress) progress = j.progress;
    const old = p.data.level;
    p.data = j.pet; p.t0 = Date.now(); applyGrowth(p); movePet(p);
    renderPanel();
    if (p.data.level > old) celebrate(p);                      // jaga-jaga kalau progres berubah di tab lain
    const t = PT[p.data.jenis] || PT.kucing;
    if (act === 'feed') {
      const bowl = stage.querySelector('.p-x-bowl');
      const go = () => { setState(p, 'eat', 1.9); fx(p.x, p.by - p.h + 10, '', 3); petSay(p, 'nyam nyam~'); };
      ground(p, () => { if (bowl) goTo(p, parseFloat(bowl.style.left) + num(bowl, 'w') / 2 - 36, parseFloat(bowl.style.top) + num(bowl, 'h') + 2, go); else go(); });
    } else if (act === 'play') {
      const toy = nearestToy(p);
      if (toy && playToy(p, toy)) { /* bermain dengan mainan yang cocok */ }
      else ground(p, () => { setState(p, 'play', 2.2); fx(p.x, p.by - p.h + 10, '', 3); petSay(p, toy ? 'asyik!' : 'no toy for me…'); });
    } else if (act === 'sleep') {
      goSleep(p, off);
    } else if (act === 'pet') {
      if (p.state === 'sleep') setState(p, 'idle', 1);
      if (p.state !== 'walk') setState(p, 'play', 1.4);
      fx(p.x, p.by - p.h, '', 3); petSay(p, t.voice);
    }
  }

  /* panel kartu hewan */
  const grid = $('petGrid');
  function renderPanel() {
    renderGrow(); renderToyList();
    if (!pets.size) {
      grid.innerHTML = '<div class="pet-empty"><b>No pets yet</b>Adopt a cat, dog, rabbit, hamster, or bird — they roam your living room, follow your cursor, and <b style="display:inline;font-size:inherit">grow up to Level 10</b> as you read &amp; borrow books.<br><button type="button" class="room-btn" style="margin-top:10px" data-a="adopt">Adopt now</button></div>';
      return;
    }
    grid.innerHTML = Array.from(pets.values()).map(p => {
      const d = p.data, c = cur(p), t = PT[d.jenis] || PT.kucing, dis = p.busy ? ' disabled' : '', g = progress || {};
      return '<div class="pet-card" data-id="' + d.id + '">' +
        '<div class="pet-top"><div class="pet-ava" data-a="find" title="Call ' + esc(d.nama) + '">' + petSVG(d.jenis, d.warna) + '</div>' +
        '<div><div class="pet-nm" data-a="rename" title="Rename">' + esc(d.nama) + '</div><div class="pet-sub">' + t.label + ' · ' + lvText(d) + ' · ' + esc(d.stage) + '</div></div>' +
        '<div class="pet-mood">' + moodOf(c) + '</div></div>' +
        '<div class="bar-row"><span class="l">Fullness</span><div class="bar k' + (c.kenyang < 25 ? ' low' : '') + '"><i style="width:' + c.kenyang + '%"></i></div><span>' + c.kenyang + '</span></div>' +
        '<div class="bar-row"><span class="l">Happiness</span><div class="bar s' + (c.senang < 25 ? ' low' : '') + '"><i style="width:' + c.senang + '%"></i></div><span>' + c.senang + '</span></div>' +
        '<div class="bar-row"><span class="l">Tumbuh</span><div class="bar x"><i style="width:' + (g.level_pct || 0) + '%"></i></div><span>Lv ' + d.level + '</span></div>' +
        '<div class="pet-acts"><button type="button" data-a="feed"' + dis + '>Feed</button><button type="button" data-a="play"' + dis + '>Play</button><button type="button" data-a="pet"' + dis + '>Pet</button><button type="button" data-a="sleep"' + dis + '>Sleep</button><button type="button" data-a="sofa"' + dis + '>' + (p.perch ? 'Down' : 'Sofa') + '</button><button type="button" class="danger" data-a="release" title="Release"' + dis + '>Release</button></div></div>';
    }).join('');
  }
  grid.addEventListener('click', async e => {
    const b = e.target.closest('[data-a]'); if (!b) return;
    const a = b.dataset.a;
    if (a === 'adopt') { openAdopt(); return; }
    const card = b.closest('.pet-card'); const p = card && pets.get(+card.dataset.id); if (!p) return;
    if (a === 'feed' || a === 'play' || a === 'pet' || a === 'sleep') doAction(p, a);
    else if (a === 'sofa') toggleSofa(p);
    else if (a === 'find') { p.hold = 0; ground(p, () => goTo(p, rand(380, 620), rand(520, 600))); petSay(p, 'I\'m here!'); wrap.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    else if (a === 'rename') {
      const n = prompt('New name for ' + p.data.nama + ':', p.data.nama); if (n === null) return;
      const j = await api({ action: 'rename', id: p.data.id, nama: n });
      if (j && j.ok) { p.data = j.pet; p.t0 = Date.now(); nameLabel(p.el, j.pet); renderPanel(); toast('Renamed to ' + j.pet.nama + ''); } else toast((j && j.msg) || 'Failed to rename');
    } else if (a === 'release') {
      if (!confirm('Release ' + p.data.nama + ' into the wild? This cannot be undone.')) return;
      const j = await api({ action: 'release', id: p.data.id });
      if (j && j.ok) { fx(p.x, p.by - 50, '', 2); p.el.remove(); pets.delete(p.data.id); renderPanel(); toast('Goodbye, ' + p.data.nama + '!'); } else toast((j && j.msg) || 'Failed to release the pet');
    }
  });
  setInterval(renderPanel, 30000);

  /* modal adopsi */
  const am = $('adoptModal'); let aType = 'kucing', aCol = 0;
  function renderAdopt() {
    $('adoptTypes').innerHTML = Object.keys(PT).map(k => '<div class="adopt-type' + (k === aType ? ' on' : '') + '" data-t="' + k + '">' + petSVG(k, aCol) + PT[k].label + '</div>').join('');
    $('adoptCols').innerHTML = PT[aType].cols.map((c, i) => '<div class="adopt-col' + (i === aCol ? ' on' : '') + '" data-c="' + i + '" style="background:' + c.m + '"></div>').join('');
  }
  function openAdopt() {
    if (pets.size >= MAXPET) { toast('Maximum of ' + MAXPET + ' pets'); return; }
    $('adoptMsg').textContent = ''; $('adoptName').value = ''; aCol = 0; renderAdopt(); am.classList.add('show');
    setTimeout(() => $('adoptName').focus(), 150);
  }
  function closeAdopt() { am.classList.remove('show'); }
  $('adoptTypes').addEventListener('click', e => { const b = e.target.closest('.adopt-type'); if (b) { aType = b.dataset.t; aCol = 0; renderAdopt(); } });
  $('adoptCols').addEventListener('click', e => { const b = e.target.closest('.adopt-col'); if (b) { aCol = +b.dataset.c; renderAdopt(); } });
  $('adoptCancel').addEventListener('click', closeAdopt);
  am.addEventListener('click', e => { if (e.target === am) closeAdopt(); });
  window.closeAdoptModal = closeAdopt;
  $('adoptGo').addEventListener('click', async () => {
    const go = $('adoptGo'); go.disabled = true;
    const j = await api({ action: 'adopt', jenis: aType, warna: aCol, nama: $('adoptName').value });
    go.disabled = false;
    if (!j || !j.ok) { $('adoptMsg').textContent = (j && j.msg) || 'Failed to adopt'; return; }
    closeAdopt();
    if (j.progress) progress = j.progress;
    rememberLv(j.pet);
    const o = addPet(j.pet, true); renderPanel();
    fx(o.x, o.by - 60, '', 4); petSay(o, 'Hello!'); toast('Welcome, ' + j.pet.nama + '!');
    wrap.scrollIntoView({ behavior: 'smooth', block: 'center' });
  });
  btn.adopt.addEventListener('click', openAdopt);

  /* tombol: mainan / naik sofa / tidur */
  const toyPanel = $('toyPanel');
  renderToyList();
  $('toyList').addEventListener('click', e => { const b = e.target.closest('.deco-btn'); if (b) addExtra(b.dataset.t); });
  btn.toy.addEventListener('click', () => { toyPanel.hidden = !toyPanel.hidden; btn.toy.classList.toggle('on', !toyPanel.hidden); });
  btn.sofa.addEventListener('click', () => {
    const l = Array.from(pets.values());
    if (!l.length) { toast('Adopt a pet first'); return; }
    let n = 0;
    l.forEach(p => { if (p.perch || p.claim || p.state === 'jump') return; p.then = null; p.hold = 0; const ss = seats(); for (let i = 0; i < ss.length; i++) if (climb(p, ss[i])) { n++; break; } });
    if (n) toast('Your pets hopped onto the sofa!');
    else if (l.some(p => p.claim || p.state === 'jump')) return;                       // masih ada yang sedang menuju sofa: abaikan
    else if (l.some(p => p.perch)) { l.forEach(p => hopDown(p)); toast('Your pets hopped off the sofa'); }
    else toast('The sofa is out of reach');
  });
  btn.sleep.addEventListener('click', () => {
    const l = Array.from(pets.values());
    if (!l.length) { toast('Adopt a pet first'); return; }
    toast(stage.querySelector('.p-x-bed') ? 'Bedtime… your pets head to the bed' : 'Bedtime… (add a bed with the Toys button)');
    l.forEach((p, i) => setTimeout(() => doAction(p, 'sleep', (i - (l.length - 1) / 2) * 30), i * 250));
  });

  /* modal lukisan Van Gogh */
  const artModal = $('artModal');
  function openArt(k) {
    const P = PAINT[k] || PAINT.starry;
    $('artBig').innerHTML = artSVG(k in PAINT ? k : 'starry', P.w, P.h);
    $('artTitle').textContent = P.title;
    $('artOrig').textContent = P.orig + ' · ' + P.year + ' · Vincent van Gogh (1853–1890)';
    $('artMeta').innerHTML = '' + esc(P.place) + '<br>' + esc(P.museum);
    $('artText').textContent = P.text;
    $('artFact').textContent = '' + P.fact;
    artModal.classList.add('show');
  }
  function closeArt() { artModal.classList.remove('show'); }
  $('artClose').addEventListener('click', closeArt);
  artModal.addEventListener('click', e => { if (e.target === artModal) closeArt(); });
  window.closeArtModal = closeArt;
  const link = $('petAdoptLink'); if (link) link.addEventListener('click', e => { e.preventDefault(); openAdopt(); });

  /* ───────── jam dinding & lampu hias ───────── */
  function tick() {
    const d = new Date(), s = d.getSeconds(), m = d.getMinutes(), h = d.getHours() % 12;
    const set = (id, a) => { const n = document.getElementById(id); if (n) n.setAttribute('transform', 'rotate(' + a + ' 35 35)'); };
    set('hH', h * 30 + m * 0.5); set('hM', m * 6 + s * 0.1); set('hS', s * 6);
  }
  tick(); setInterval(tick, 1000);

  (function lights() {
    const path = document.getElementById('rLightsPath'), svg = document.getElementById('rLights');
    if (!path || !path.getTotalLength) return;
    const L = path.getTotalLength(), n = 14, ns = 'http://www.w3.org/2000/svg';
    for (let i = 0; i < n; i++) {
      const p = path.getPointAtLength(L * (i + .5) / n);
      const c = document.createElementNS(ns, 'circle');
      c.setAttribute('cx', p.x); c.setAttribute('cy', p.y + 6); c.setAttribute('r', 4.5); c.setAttribute('class', 'bulb');
      svg.appendChild(c);
    }
  })();

  /* ───────── mulai ───────── */
  stage.querySelectorAll('.piece[data-art]').forEach(el => { el.innerHTML = artSVG(el.dataset.art, num(el, 'w'), num(el, 'h')); });
  state.extras.forEach(e => mkExtra(e.k, e.t));
  PETS0.forEach((d, i) => {
    const o = addPet(d, false), seen = seenLv(d);
    if (seen === null || d.level < seen) rememberLv(d);                               // pertama kali / level turun (buku dihapus admin)
    else if (d.level > seen) setTimeout(() => celebrate(o), 1100 + i * 900);          // naik level sejak terakhir buka dashboard
  });
  renderPanel();
  fit(); applyAll();
  requestAnimationFrame(() => requestAnimationFrame(() => stage.classList.remove('booting')));   // tirai tidak beranimasi saat halaman baru dibuka
  requestAnimationFrame(t => { lastT = t; requestAnimationFrame(loop); });

  const hr = new Date().getHours(), gr = document.getElementById('greet');
  if (gr) gr.textContent = hr < 11 ? 'Good morning' : hr < 15 ? 'Good afternoon' : hr < 18 ? 'Good evening' : 'Good night';
  const wi = document.getElementById('wbIcon'), wd = document.getElementById('wbDate');
  if (wi) wi.textContent = hr < 5 ? '' : hr < 11 ? '' : hr < 15 ? '' : hr < 18 ? '' : '';
  if (wd) wd.textContent = new Date().toLocaleDateString('en-US', { weekday: 'long', day: 'numeric', month: 'long' });

  /* angka statistik menghitung naik */
  document.querySelectorAll('[data-count]').forEach(n => {
    const to = parseInt(n.dataset.count, 10) || 0;
    if (RM || to <= 0) return;
    const t0 = performance.now(), dur = 900;
    n.textContent = '0';
    const tick = t => { const k = Math.min(1, (t - t0) / dur); n.textContent = Math.round(to * (1 - Math.pow(1 - k, 3))); if (k < 1) requestAnimationFrame(tick); };
    setTimeout(() => requestAnimationFrame(tick), 250);
  });
})();

/* ═════════ Notifikasi, popup & modal ═════════ */
window.addEventListener('DOMContentLoaded', () => {
    const loginNotif = document.getElementById('loginNotif');
    if (loginNotif) {
        setTimeout(() => { loginNotif.classList.add('show'); setTimeout(() => loginNotif.classList.remove('show'), 4000); }, 500);
    }
    // Notifikasi dari admin tampil lebih dulu; popup pengumuman menyusul setelah ditutup
    if (document.getElementById('noticePopupOverlay')) {
        setTimeout(() => { document.getElementById('noticePopupOverlay').classList.add('show'); }, 1200);
    } else {
        <?php if (!empty($popup_announcements)): ?>
        setTimeout(() => { document.getElementById('annPopupOverlay')?.classList.add('show'); }, 1200);
        <?php endif; ?>
    }
});

function closeNoticePopup(markRead) {
    document.getElementById('noticePopupOverlay')?.classList.remove('show');
    if (markRead) {
        fetch('user/mark_notice_read.php', { method: 'POST', credentials: 'same-origin' })
            .then(() => { document.querySelector('.notif-badge')?.remove(); });
    }
    setTimeout(() => { document.getElementById('annPopupOverlay')?.classList.add('show'); }, 350);
}

function closeAnnPopup() { document.getElementById('annPopupOverlay')?.classList.remove('show'); }

function markOneRead(id, el) {
    fetch('user/mark_announcement_read.php', {
        method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'announcement_id=' + id, credentials: 'same-origin'
    }).then(r => r.json()).then(() => {
        if (el) {
            el.style.opacity = '0.4'; el.style.pointerEvents = 'none';
            const t = el.querySelector('.ann-popup-item-title');
            if (t && !t.textContent.includes('✓')) t.textContent += ' ✓';
        }
        updateBadge(-1);
    });
}
function markAllRead() {
    Promise.all(annIds.map(id => fetch('user/mark_announcement_read.php', {
        method: 'POST', headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'announcement_id=' + id, credentials: 'same-origin'
    }))).then(() => { closeAnnPopup(); document.querySelector('.notif-badge')?.remove(); });
}
function updateBadge(delta) {
    const badge = document.querySelector('.notif-badge'); if (!badge) return;
    const cur = Math.max(0, (parseInt(badge.textContent) || 0) + delta);
    if (cur === 0) badge.remove(); else badge.textContent = cur > 9 ? '9+' : cur;
}

function fillModal(title, author, cover, color, desc) {
    document.getElementById('bmTitle').textContent  = title;
    document.getElementById('bmAuthor').textContent = author ? '' + author : '';
    document.getElementById('bmDesc').textContent   = desc;
    const cov = document.getElementById('bmCover');
    cov.style.background = color; cov.textContent = '';
    if (cover) { const im = document.createElement('img'); im.src = cover; im.alt = ''; cov.appendChild(im); }
    else cov.textContent = title;
    document.getElementById('bookModal').classList.add('show');
}
function openTopModal(el) {
    const d = el.dataset, stok = parseInt(d.stok) || 0;
    fillModal(d.title, d.author, d.cover, pastelColors[d.id % pastelColors.length],
        'Rank #' + d.rank + ' · borrowed ' + d.borrowed + '× ' + (stok > 0 ? '· available' : '· out of stock'));
    const link = document.getElementById('bmLink');
    link.href = 'user/pinjam_request.php?buku_id=' + d.id;
    link.style.display = stok > 0 ? 'inline-block' : 'none';
}
function closeBookModal() { document.getElementById('bookModal').classList.remove('show'); }
document.getElementById('bookModal').addEventListener('click', e => { if (e.target === e.currentTarget) closeBookModal(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') { closeBookModal(); closeAnnPopup(); window.closeAdoptModal && window.closeAdoptModal(); window.closeArtModal && window.closeArtModal(); } });
</script>

<?php require_once 'includes/footer.php'; ?>
