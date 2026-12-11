<?php
require_once '../includes/auth_user.php';
require_once '../db.php';
require_once '../includes/functions.php';
require_once '../includes/profile.php';
require_once '../includes/pets.php';

$judul_halaman = 'My Profile';
$menu = 'profile';
$ROOT = '../';

$user_id = current_user_id($pdo);
profile_ensure_schema($pdo);

$success = $error = '';
$openPane = '';   // panel Setelan hanya dibuka otomatis kalau ada error di form
if (!empty($_SESSION['profile_flash'])) { $success = $_SESSION['profile_flash']; unset($_SESSION['profile_flash']); }
unset($_SESSION['profile_tab']);

function pf_redirect(string $msg): void {
    $_SESSION['profile_flash'] = $msg;
    header('Location: profile.php');
    exit;
}

// Semua buku (untuk pilihan favorit)
$semuaBuku = $pdo->query("SELECT id, judul, pengarang, cover_image FROM buku ORDER BY judul")->fetchAll();

/* ───────────── POST ───────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($m = post_overflow_message()) {
        $error = $m;
    } elseif (!profile_csrf_ok()) {
        $error = 'Your session expired. Reload the page and try again.';
    } elseif ($action === 'update_profile') {
        $openPane = 'pane-profil';
        $nama = trim($_POST['nama'] ?? '');
        $bio  = safe_substr(trim(strip_tags($_POST['bio'] ?? '')), 300);
        if (!$nama) { $error = 'Name cannot be empty.'; }
        else {
            $pdo->prepare("UPDATE users SET nama=?, bio=? WHERE id=?")->execute([$nama, $bio, $user_id]);
            $_SESSION['nama'] = $nama;
            pf_redirect('Profile updated successfully.');
        }
    } elseif ($action === 'change_password') {
        $openPane = 'pane-password';
        $pw  = $_POST['password'] ?? '';
        $pw2 = $_POST['password2'] ?? '';
        if ($pw === '') { $error = 'Enter a new password.'; }
        elseif ($pw !== $pw2) { $error = 'Password confirmation does not match.'; }
        else {
            $hash = password_hash($pw, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password=? WHERE id=?")->execute([$hash, $user_id]);
            if (!empty($_SESSION['username'])) {
                $pdo->prepare("UPDATE anggota SET password=? WHERE LOWER(username)=LOWER(?)")
                    ->execute([$hash, $_SESSION['username']]);
            }
            pf_redirect('Password changed successfully.');
        }
    } elseif ($action === 'save_about') {
        $openPane = 'pane-about';
        $stext = safe_substr(trim(strip_tags($_POST['status_text'] ?? '')), 80);
        $quote = safe_substr(trim(strip_tags($_POST['fav_quote'] ?? '')), 220);
        $qby   = safe_substr(trim(strip_tags($_POST['quote_by'] ?? '')), 60);
        $goal  = max(1, min(500, (int)($_POST['reading_goal'] ?? 12)));
        $pdo->prepare("UPDATE users SET status_emoji='', status_text=?, fav_quote=?, quote_by=?, reading_goal=? WHERE id=?")
            ->execute([$stext, $quote, $qby, $goal, $user_id]);
        pf_redirect('About me saved.');
    } elseif ($action === 'save_favorit') {
        $openPane = 'pane-favorit';
        $pilihanIds = array_filter(array_map('intval', $_POST['favorit'] ?? []));
        $pilihanIds = array_slice(array_values(array_unique($pilihanIds)), 0, 5);
        $pdo->prepare("DELETE FROM favorit_buku WHERE user_id = ?")->execute([$user_id]);
        foreach ($pilihanIds as $urutan => $bukuId) {
            if ($bukuId > 0) {
                $pdo->prepare("INSERT INTO favorit_buku (user_id, buku_id, urutan) VALUES (?,?,?)")
                    ->execute([$user_id, $bukuId, $urutan + 1]);
            }
        }
        pf_redirect('Favorite books saved.');
    }
}

/* ───────────── DATA ───────────── */
$user = profile_get_user($pdo, $user_id);
$ov   = profile_overview($pdo, $user);
$s = $ov['s']; $lv = $ov['lv']; $badges = $ov['badges'];

try {
    $favStmt = $pdo->prepare("
        SELECT f.urutan, b.id AS buku_id, b.judul, b.pengarang, b.cover_image
        FROM favorit_buku f JOIN buku b ON f.buku_id = b.id
        WHERE f.user_id = ? ORDER BY f.urutan ASC LIMIT 5");
    $favStmt->execute([$user_id]);
    $favoritBuku = $favStmt->fetchAll();
} catch (Exception $e) { $favoritBuku = []; }
$favBukuIds = array_column($favoritBuku, 'buku_id');

$pets = [];
try { $pets = pets_list($pdo, $user_id); } catch (Throwable $e) { $pets = []; }
$petName = ['kucing' => 'Cat', 'anjing' => 'Dog', 'kelinci' => 'Rabbit', 'hamster' => 'Hamster', 'burung' => 'Bird'];

$active = fetch_all_safe($pdo, "SELECT p.id, p.tgl_kembali, DATEDIFF(p.tgl_kembali, CURDATE()) AS days_left,
        b.judul, b.pengarang, b.cover_image
    FROM pinjam p JOIN buku b ON b.id = p.buku_id
    WHERE p.anggota_id = ? AND p.status = 'dipinjam' ORDER BY p.tgl_kembali ASC LIMIT 6", [$ov['aid']]);

$presets = profile_presets();
$frames  = profile_frames();
$presetKey = isset($presets[$user['banner_preset']]) ? $user['banner_preset'] : 'library';
$preset    = $presets[$presetKey];
$frame     = (isset($frames[$user['avatar_frame']]) && $lv['level'] >= $frames[$user['avatar_frame']][1]) ? $user['avatar_frame'] : 'classic';

$namaUser  = $user['nama'] ?: $user['username'];
$inisial   = profile_initials($namaUser);
$avatarUrl = profile_url($user['avatar'], '../');
$bannerUrl = profile_url($user['banner'], '../');
$memberNo  = 'LBL-' . str_pad((string)$user_id, 4, '0', STR_PAD_LEFT);

$pinKeys = array_values(array_filter(explode(',', (string)$user['pinned_badges'])));
$badgeByKey = [];
foreach ($badges as $b) $badgeByKey[$b['key']] = $b;
$pinned = [];
foreach ($pinKeys as $k) if (!empty($badgeByKey[$k]['got'])) $pinned[] = $badgeByKey[$k];
$pinnedKeys = array_column($pinned, 'key');
$gotCount = count(array_filter($badges, fn($b) => $b['got']));

$goalInfo = profile_goal_info($s['year_done'], (int)$user['reading_goal']);
$arche    = profile_archetype($s['genres']);
$heat     = profile_heat_grid($s['heat']);
$topGenre = max(1, (int)($s['genres'][0]['c'] ?? 1));
$ringC    = 314.16;

$coverMap = [];
foreach ($semuaBuku as $b) if (!empty($b['cover_image'])) $coverMap[(int)$b['id']] = '../uploads/covers/' . rawurlencode($b['cover_image']);

$js = [
    'csrf'   => profile_csrf(),
    'level'  => $lv['level'],
    'hasBanner' => $bannerUrl !== '',
    'bannerUrl' => $bannerUrl,
    'bannerPos' => (int)$user['banner_pos'],
    'presets' => array_map(fn($p) => ['name' => $p[0], 'gradient' => $p[1], 'pattern' => $p[2]], $presets),
    'frames'  => array_map(fn($f) => ['name' => $f[0], 'min' => $f[1]], $frames),
    'pins'    => $pinnedKeys,
    'covers'  => $coverMap,
    'card' => [
        'name' => $namaUser, 'user' => '@' . $user['username'], 'no' => $memberNo, 'since' => $s['member_since'],
        'level' => $lv['level'], 'title' => $lv['title'], 'avatar' => $avatarUrl, 'initials' => $inisial,
    ],
];
$jsFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

require_once '../includes/header_user.php';
?>

<style>
.pf,.pf-ov,.pf-toast{--wine:#5E233C;--wine-d:#3F1628;--brass:#886945;--oak:#CDBF98;--paper:#FAF7EE;--paper2:#F4EFE0;--ink:#533B26;--sage:#525844;--line:#D9CEAA;--rose:#A33550;--muted:#8a7a6a}
.pf [hidden],.pf-ov[hidden]{display:none!important}
.pf-card{background:var(--paper);border:1px solid var(--line);border-radius:16px;box-shadow:0 3px 16px rgba(86,32,55,.09);margin-bottom:20px;overflow:hidden}
.pf-card-h{padding:14px 20px;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;gap:10px;font-family:'Playfair Display',serif;font-weight:700;font-size:1.02rem;color:var(--wine-d)}
.pf-card-h small{font-family:'Lato',sans-serif;font-weight:400;font-size:.78rem;color:var(--muted);text-align:right}
.pf-card-b{padding:18px 20px}
.pf-empty{text-align:center;color:var(--muted);padding:14px 10px;font-size:.88rem}
.pf-empty b{display:block;font-size:2rem;margin-bottom:4px}

/* ── HERO ── */
.pf-banner{position:relative;height:216px;background-size:cover;background-position:50% 50%;background-repeat:no-repeat;overflow:hidden}
.pf-banner::after{content:"";position:absolute;inset:0;pointer-events:none}
.pf-banner.has-img::after{background:linear-gradient(180deg,rgba(0,0,0,0) 55%,rgba(0,0,0,.3))}
.pat-spines::after{background:url("data:image/svg+xml,%3Csvg%20xmlns='http://www.w3.org/2000/svg'%20width='240'%20height='92'%20viewBox='0%200%20240%2092'%3E%3Cg%20fill='%23000'%20fill-opacity='.26'%3E%3Crect%20x='4'%20y='30'%20width='16'%20height='62'%20rx='2'/%3E%3Crect%20x='22'%20y='12'%20width='12'%20height='80'%20rx='2'/%3E%3Crect%20x='36'%20y='40'%20width='18'%20height='52'%20rx='2'/%3E%3Crect%20x='58'%20y='22'%20width='14'%20height='70'%20rx='2'/%3E%3Crect%20x='74'%20y='8'%20width='20'%20height='84'%20rx='2'/%3E%3Crect%20x='96'%20y='36'%20width='12'%20height='56'%20rx='2'/%3E%3Crect%20x='110'%20y='18'%20width='16'%20height='74'%20rx='2'/%3E%3Crect%20x='128'%20y='44'%20width='20'%20height='48'%20rx='2'/%3E%3Crect%20x='150'%20y='14'%20width='13'%20height='78'%20rx='2'/%3E%3Crect%20x='165'%20y='28'%20width='17'%20height='64'%20rx='2'/%3E%3Crect%20x='184'%20y='6'%20width='12'%20height='86'%20rx='2'/%3E%3Crect%20x='198'%20y='38'%20width='18'%20height='54'%20rx='2'/%3E%3Crect%20x='218'%20y='20'%20width='16'%20height='72'%20rx='2'/%3E%3C/g%3E%3C/svg%3E") repeat-x left bottom/240px 92px}
.pat-stars::after{background:radial-gradient(1.5px 1.5px at 20px 30px,#fff,transparent),radial-gradient(1px 1px at 70px 70px,#fff,transparent),radial-gradient(1.5px 1.5px at 140px 20px,rgba(255,255,255,.8),transparent),radial-gradient(1px 1px at 190px 90px,#fff,transparent);background-size:220px 120px}
.pat-dots::after{background:radial-gradient(rgba(255,255,255,.24) 2px,transparent 2.5px) 0 0/22px 22px}
.pat-lines::after{background:repeating-linear-gradient(135deg,rgba(255,255,255,.13) 0 2px,transparent 2px 16px)}
.pat-grid::after{background:linear-gradient(rgba(255,255,255,.1) 1px,transparent 1px) 0 0/28px 28px,linear-gradient(90deg,rgba(255,255,255,.1) 1px,transparent 1px) 0 0/28px 28px}
.pf-banner.repos{cursor:ns-resize;touch-action:none;outline:3px solid var(--oak);outline-offset:-3px}
.pf-btools{position:absolute;top:12px;right:12px;display:flex;gap:6px;z-index:2;flex-wrap:wrap;justify-content:flex-end}
.pf-glass{display:inline-flex;align-items:center;gap:5px;padding:6px 12px;border-radius:20px;border:1px solid rgba(255,255,255,.35);background:rgba(30,12,20,.5);backdrop-filter:blur(4px);color:#fff;font-size:.78rem;font-weight:700;cursor:pointer;margin:0;line-height:1.2}
.pf-glass:hover{background:rgba(30,12,20,.72);color:#fff}
.pf-rbar{position:absolute;left:0;right:0;bottom:0;z-index:3;display:flex;align-items:center;justify-content:center;gap:10px;padding:10px;background:rgba(30,12,20,.72);color:#fff;font-size:.82rem}
.pf-rbar button{border:none;border-radius:16px;padding:5px 14px;font-weight:700;font-size:.8rem;cursor:pointer}
.pf-rbar .ok{background:var(--oak);color:var(--wine-d)}.pf-rbar .no{background:transparent;color:#fff;border:1px solid rgba(255,255,255,.5)}

.pf-hero-body{display:flex;gap:22px;padding:0 24px 18px;flex-wrap:wrap}
.av-ring{position:relative;flex:none;width:140px;height:140px;margin-top:-72px;border-radius:50%;padding:6px;background:#fff;box-shadow:0 6px 18px rgba(63,22,40,.28);z-index:2}
.av-inner{width:100%;height:100%;border-radius:50%;overflow:hidden;background:linear-gradient(135deg,#61263f,#886945);color:#fff;display:flex;align-items:center;justify-content:center;font:700 2.7rem 'Playfair Display',serif}
.av-inner img{width:100%;height:100%;object-fit:cover;display:block}
.av-cam{position:absolute;right:2px;bottom:6px;width:36px;height:36px;border-radius:50%;border:3px solid #fff;background:var(--wine);color:#fff;font-size:.9rem;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0}
.av-cam:hover{background:var(--brass)}
.frame-classic{background:#fff}
.frame-gold{background:conic-gradient(from 200deg,#8a6a2b,#f3d98b,#b8892f,#fff1b8,#8a6a2b)}
.frame-rose{background:linear-gradient(135deg,#f7c6d0,#ab8c99 50%,#5E233C)}
.frame-laurel{background:repeating-conic-gradient(from 0deg,#525844 0 12deg,#8f9a6c 12deg 24deg)}
.frame-aurora{background:linear-gradient(120deg,#7ee8c8,#7aa2ff,#d28bff,#ff9ec4,#7ee8c8);background-size:300% 300%;animation:pfAurora 6s linear infinite}
.frame-legend{background:conic-gradient(from 0deg,#ffcf5a,#e0457b,#5E233C,#ffcf5a);animation:pfLegend 2.8s ease-in-out infinite}
@keyframes pfAurora{from{background-position:0 50%}to{background-position:300% 50%}}
@keyframes pfLegend{0%,100%{box-shadow:0 6px 18px rgba(63,22,40,.28)}50%{box-shadow:0 0 22px 6px rgba(255,207,90,.55),0 6px 18px rgba(63,22,40,.28)}}
@media (prefers-reduced-motion:reduce){.frame-aurora,.frame-legend{animation:none}}

.pf-id{flex:1;min-width:240px;padding-top:14px}
.pf-name{font-size:1.75rem;margin:0 0 2px;line-height:1.15}
.pf-user{color:var(--muted);font-size:.88rem;display:flex;gap:14px;flex-wrap:wrap}
.pf-lvrow{display:flex;align-items:center;gap:10px;margin:12px 0 6px;flex-wrap:wrap}
.pf-lv{background:linear-gradient(135deg,var(--wine),var(--brass));color:#fff;font-weight:700;font-size:.78rem;border-radius:14px;padding:3px 12px}
.pf-lvtitle{font-family:'Playfair Display',serif;font-weight:700;color:var(--wine-d)}
.pf-xp{height:8px;border-radius:6px;background:#E8E0C8;overflow:hidden;max-width:360px}
.pf-xp i{display:block;height:100%;background:linear-gradient(90deg,var(--brass),var(--wine));border-radius:6px}
.pf-xp-note{font-size:.76rem;color:var(--muted);margin-top:4px}
.pf-status{display:inline-flex;align-items:center;gap:8px;margin-top:12px;padding:4px 14px 4px 10px;background:var(--paper2);border:1px dashed var(--brass);border-radius:18px;font-family:'Caveat',cursive;font-size:1.2rem;color:var(--wine-d);line-height:1.3}
.pf-bio{margin:12px 0 0;max-width:62ch;line-height:1.55;white-space:pre-line}
.pf-pins{display:flex;gap:8px;margin-top:12px;flex-wrap:wrap}
.pf-pins:empty{display:none}
.pf-pin{display:inline-flex;align-items:center;gap:6px;background:#fff;border:1px solid var(--oak);border-radius:16px;padding:3px 11px 3px 8px;font-size:.78rem;font-weight:700;color:var(--wine-d)}
.pf-actions{display:flex;gap:8px;padding-top:14px;align-self:flex-start;flex-wrap:wrap}
.pf-btn{border:none;border-radius:10px;padding:9px 16px;font-weight:700;font-size:.85rem;cursor:pointer;background:linear-gradient(135deg,var(--wine),var(--brass));color:#fff}
.pf-btn:hover{opacity:.9}
.pf-btn:disabled{opacity:.6;cursor:wait}
.pf-btn.ghost{background:#fff;color:var(--wine);border:1.5px solid var(--oak)}
.pf-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));border-top:1px solid var(--line);background:var(--paper2)}
.pf-stat{padding:12px 8px;text-align:center;border-right:1px solid var(--line)}
.pf-stat:last-child{border-right:none}
.pf-stat b{display:block;font:700 1.45rem 'Playfair Display',serif;color:var(--wine-d)}
.pf-stat span{font-size:.78rem;color:var(--muted)}

/* ── GRID ── */
.pf-grid{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);gap:22px;align-items:start}
.pf-duo{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:20px;margin-bottom:20px}
.pf-duo>.pf-card{margin-bottom:0}
@media(max-width:1100px){.pf-grid{grid-template-columns:minmax(0,1fr)}}
@media(max-width:720px){.pf-duo{grid-template-columns:minmax(0,1fr)}.pf-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.pf-stat:nth-child(2){border-right:none}.pf-stat:nth-child(-n+2){border-bottom:1px solid var(--line)}.pf-banner{height:170px}.pf-hero-body{padding:0 16px 16px}.av-ring{margin-left:auto;margin-right:auto}.pf-id{text-align:center}.pf-user,.pf-lvrow,.pf-pins{justify-content:center}.pf-xp{margin:0 auto}.pf-actions{width:100%;justify-content:center}}

/* ── on my desk ── */
.pf-desk{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,250px),1fr));gap:12px}
.pf-desk a{display:flex;gap:12px;text-decoration:none;color:inherit;background:#fff;border:1px solid var(--line);border-radius:12px;padding:10px;transition:border-color .15s}
.pf-desk a:hover{border-color:var(--brass)}
.pf-desk img,.pf-desk .ph{width:48px;height:70px;border-radius:5px;object-fit:cover;flex:none;background:var(--paper2);display:flex;align-items:center;justify-content:center;font-size:1.4rem}
.pf-desk .t{font-weight:700;font-size:.86rem;line-height:1.3;color:var(--wine-d);overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
.pf-desk .a{font-size:.75rem;color:var(--muted);margin:2px 0 6px}
.pf-due{display:inline-block;font-size:.72rem;font-weight:700;border-radius:10px;padding:2px 9px;background:#E6E9DC;color:#363a2b}
.pf-due.soon{background:#F4EFE0;color:#6a5230}.pf-due.late{background:#F6E1E6;color:#6e2236}

/* ── goal ring ── */
.pf-ring{position:relative;width:132px;height:132px;margin:0 auto 10px}
.pf-ring svg{width:100%;height:100%;transform:rotate(-90deg)}
.pf-ring .bg{stroke:#E8E0C8}.pf-ring .fg{stroke:var(--wine);stroke-linecap:round}
.pf-ring.done .fg{stroke:var(--sage)}
.pf-ring-t{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center}
.pf-ring-t b{font:700 1.7rem 'Playfair Display',serif;color:var(--wine-d);line-height:1}
.pf-ring-t span{font-size:.72rem;color:var(--muted)}
.pf-goal-note{text-align:center;font-size:.84rem;line-height:1.45}

/* ── reader type + genres ── */
.pf-type{display:flex;gap:12px;align-items:center;margin-bottom:14px}
.pf-type .ic{font-size:2.3rem;flex:none}
.pf-type b{font-family:'Playfair Display',serif;font-size:1.1rem;color:var(--wine-d);display:block}
.pf-type p{margin:0;font-size:.8rem;color:var(--muted);line-height:1.4}
.pf-bar{display:grid;grid-template-columns:96px minmax(0,1fr) 22px;gap:8px;align-items:center;font-size:.78rem;margin-bottom:6px}
.pf-bar .n{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.pf-bar .tr{height:9px;background:#E8E0C8;border-radius:5px;overflow:hidden}
.pf-bar .tr i{display:block;height:100%;background:linear-gradient(90deg,var(--brass),var(--wine));border-radius:5px}

/* ── heatmap ── */
.pf-heat-wrap{overflow-x:auto;padding-bottom:6px}
.pf-heat-m,.pf-heat{display:grid;grid-template-columns:repeat(26,12px);gap:3px;width:max-content}
.pf-heat-m{font-size:.68rem;color:var(--muted);height:14px;margin-bottom:3px}
.pf-heat-m span{white-space:nowrap;overflow:visible}
.pf-heat{grid-template-columns:none;grid-template-rows:repeat(7,12px);grid-auto-flow:column;grid-auto-columns:12px}
.pf-heat i{width:12px;height:12px;border-radius:3px;background:#EAE2CB}
.pf-heat i.l1{background:#DFC4CF}.pf-heat i.l2{background:#BC8398}.pf-heat i.l3{background:#8E4262}.pf-heat i.l4{background:#5E233C}
.pf-heat i.fut{visibility:hidden}
.pf-heat-f{display:flex;gap:18px;flex-wrap:wrap;margin-top:12px;font-size:.82rem;align-items:center}
.pf-heat-f b{font-family:'Playfair Display',serif;font-size:1.1rem;color:var(--wine-d)}
.pf-legend{display:inline-flex;align-items:center;gap:3px;margin-left:auto;font-size:.7rem;color:var(--muted)}
.pf-legend i{width:11px;height:11px;border-radius:3px;display:inline-block}

/* ── favorites display ── */
.pf-favs{display:grid;grid-template-columns:repeat(auto-fill,minmax(96px,1fr));gap:14px}
.pf-fav{position:relative;border-radius:10px;overflow:hidden;background:#fff;box-shadow:0 3px 12px rgba(0,0,0,.12)}
.pf-fav img,.pf-fav .ph{width:100%;aspect-ratio:2/3;object-fit:cover;display:flex;align-items:center;justify-content:center;font-size:1.8rem;background:var(--paper2)}
.pf-fav .r{position:absolute;top:6px;left:6px;width:22px;height:22px;border-radius:50%;background:var(--wine);color:#fff;font-size:.68rem;font-weight:800;display:flex;align-items:center;justify-content:center;z-index:1}
.pf-fav .t{padding:6px 8px 8px;font-size:.7rem;font-weight:700;color:var(--wine-d);line-height:1.25;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}

/* ── badges ── */
.pf-badges{display:grid;grid-template-columns:repeat(auto-fill,minmax(116px,1fr));gap:10px}
.pf-badge{position:relative;border:1px solid var(--line);border-radius:12px;background:#fff;padding:12px 8px 10px;text-align:center;font:inherit;color:inherit;width:100%}
.pf-badge .ic{width:38px;height:38px;margin:0 auto;border-radius:50%;display:flex;align-items:center;justify-content:center;background:var(--paper2);border:1px solid var(--oak);font:700 1.05rem 'Playfair Display',serif;color:var(--wine)}
.pf-badge.off .ic{background:#eee;border-color:var(--line);color:var(--muted)}
.pf-badge .n{display:block;font-weight:700;font-size:.78rem;margin-top:6px;color:var(--wine-d)}
.pf-badge .d{display:block;font-size:.68rem;color:var(--muted);line-height:1.3;margin-top:2px}
.pf-badge.off{opacity:.5;filter:grayscale(1);cursor:default}
.pf-badge.on{cursor:pointer;border-color:var(--oak)}
.pf-badge.on:hover{border-color:var(--brass)}
.pf-badge.pin{background:var(--paper2);border-color:var(--brass);box-shadow:inset 0 0 0 1px var(--brass)}
.pf-badge.pin::after{content:"Pinned";position:absolute;top:5px;right:6px;font-size:.6rem;font-weight:700;letter-spacing:.3px;text-transform:uppercase;color:var(--brass)}

/* ── editor ── */
.pf-fl{font-size:.82rem;font-weight:700;color:var(--brass);margin:0 0 5px;display:block}
.pf-in{width:100%;padding:9px 13px;border:1.5px solid var(--line);border-radius:10px;font-size:.9rem;outline:none;background:#f9f6ec}
.pf-in:focus{border-color:var(--brass);background:#fff}
.pf-in:disabled{color:#b09b8a;cursor:not-allowed}
.pf-fg{margin-bottom:14px}
.pf-hint{font-size:.74rem;color:var(--muted);margin-top:4px;display:flex;justify-content:space-between;gap:10px}
.pf-box{background:var(--paper2);border-radius:12px;padding:14px;margin-bottom:16px}
.pf-sec{font-size:.88rem;font-weight:700;color:var(--wine-d);margin:4px 0 10px;font-family:'Playfair Display',serif}
.pf-submit{width:100%;padding:11px;border:none;border-radius:10px;background:linear-gradient(135deg,var(--wine),var(--brass));color:#fff;font-weight:700;cursor:pointer}
.pf-submit:hover{opacity:.9}
.pf-row{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px}
.pf-sw{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin-bottom:10px}
.pf-sw button{border:2px solid transparent;border-radius:10px;height:54px;color:#fff;font-size:.66rem;font-weight:700;cursor:pointer;display:flex;align-items:flex-end;justify-content:flex-start;padding:5px 6px;text-shadow:0 1px 3px rgba(0,0,0,.6);background-size:cover;line-height:1.1;text-align:left}
.pf-sw button.sel{border-color:var(--wine);box-shadow:0 0 0 2px #fff inset}
.pf-fr{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-bottom:6px}
.pf-fr button{border:1.5px solid var(--line);border-radius:12px;background:#fff;padding:10px 4px 8px;cursor:pointer;font-size:.74rem;font-weight:700;color:var(--wine-d)}
.pf-fr button.sel{border-color:var(--wine);background:var(--paper2)}
.pf-fr button .dot{width:38px;height:38px;border-radius:50%;padding:4px;margin:0 auto 5px;display:block;box-shadow:0 1px 4px rgba(0,0,0,.2)}
.pf-fr button .dot::after{content:"";display:block;width:100%;height:100%;border-radius:50%;background:#E8E0C8}
.pf-fr button.lock{opacity:.55}
.pf-fr button small{display:block;font-weight:400;color:var(--muted);font-size:.66rem}
.pf-emo{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px}
.pf-emo button{width:36px;height:36px;border-radius:10px;border:1.5px solid var(--line);background:#fff;font-size:1.15rem;cursor:pointer;padding:0}
.pf-emo button:hover{border-color:var(--brass)}
.pf-slot{display:flex;align-items:center;gap:10px;margin-bottom:10px}
.pf-slot .num{width:26px;height:26px;border-radius:50%;background:var(--wine);color:#fff;font-size:.74rem;font-weight:800;display:flex;align-items:center;justify-content:center;flex:none}
.pf-slot [data-th]{width:30px;height:44px;border-radius:4px;overflow:hidden;background:var(--paper2);flex:none;display:flex;align-items:center;justify-content:center;font-size:.9rem}
.pf-slot [data-th] img{width:100%;height:100%;object-fit:cover}
.pf-slot select{flex:1;min-width:0;padding:8px 10px;border:1.5px solid var(--line);border-radius:10px;font-size:.82rem;background:#f9f6ec}

/* ── quote + pets ── */
.pf-quote{background:linear-gradient(180deg,#fffdf6,var(--paper2));border-left:5px solid var(--wine);padding:18px 22px;position:relative}
.pf-quote p{font-family:'Caveat',cursive;font-size:1.55rem;line-height:1.3;color:var(--wine-d);margin:0 0 6px}
.pf-quote small{color:var(--muted)}
.pf-quote::before{content:"“";position:absolute;right:16px;top:-6px;font:700 5rem 'Playfair Display',serif;color:rgba(136,105,69,.18)}
.pf-pet{display:flex;align-items:center;gap:12px;padding:8px 0;border-bottom:1px dashed var(--line)}
.pf-pet:last-child{border-bottom:none}
.pf-pet .e{font-size:1.8rem}
.pf-pet b{display:block;color:var(--wine-d)}
.pf-pet small{color:var(--muted)}
.pf-mini{height:6px;background:#E8E0C8;border-radius:4px;overflow:hidden;width:70px;display:inline-block;vertical-align:middle;margin-left:4px}
.pf-mini i{display:block;height:100%;background:var(--sage)}

/* ── alerts + toast ── */
.pf-alert{padding:12px 18px;border-radius:10px;font-size:.88rem;margin-bottom:18px;font-weight:600}
.pf-alert.ok{background:#E6E9DC;color:#363a2b;border:1px solid #C5CBB2}.pf-alert.err{background:#F6E1E6;color:#6e2236;border:1px solid #E3B5C0}
.pf-toast{position:fixed;left:50%;bottom:26px;transform:translateX(-50%) translateY(20px);background:var(--wine-d);color:#fff;padding:10px 20px;border-radius:22px;font-size:.86rem;font-weight:700;opacity:0;pointer-events:none;transition:.25s;z-index:3000;max-width:90vw;text-align:center}
.pf-toast.show{opacity:1;transform:translateX(-50%)}.pf-toast.err{background:var(--rose)}

/* ── modals ── */
.pf-ov{position:fixed;inset:0;background:rgba(30,12,20,.68);z-index:2000;display:flex;align-items:center;justify-content:center;padding:16px}
.pf-modal{background:var(--paper);border-radius:18px;padding:22px;width:min(92vw,380px);text-align:center;box-shadow:0 20px 60px rgba(0,0,0,.4)}
.pf-modal h4{margin:0 0 4px;font-size:1.15rem}.pf-modal p{font-size:.8rem;color:var(--muted);margin:0 0 14px}
.pf-crop{position:relative;width:300px;max-width:100%;height:300px;margin:0 auto 14px;border-radius:12px;overflow:hidden;background:#222;touch-action:none;cursor:grab}
.pf-crop canvas{display:block;width:300px;height:300px}
.pf-crop::after{content:"";position:absolute;inset:0;border-radius:50%;box-shadow:0 0 0 400px rgba(30,12,20,.55);pointer-events:none;border:2px solid rgba(255,255,255,.85)}
.pf-modal input[type=range]{width:100%;accent-color:var(--wine);margin-bottom:14px}
.pf-modal .acts{display:flex;gap:8px;justify-content:center}

/* ── library card ── */
.pf-cardwrap{width:min(92vw,440px);perspective:1200px;text-align:center}
.pf-flip{position:relative;width:100%;aspect-ratio:1.586;transform-style:preserve-3d;transition:transform .6s cubic-bezier(.3,.7,.2,1);cursor:pointer}
.pf-flip.back{transform:rotateY(180deg)}
.pf-face{position:absolute;inset:0;backface-visibility:hidden;-webkit-backface-visibility:hidden;border-radius:16px;padding:18px 20px;color:#fff;overflow:hidden;box-shadow:0 18px 50px rgba(0,0,0,.45);background:linear-gradient(135deg,#3F1628 0%,#5E233C 55%,#886945 120%);border:1.5px solid rgba(205,191,152,.7);text-align:left;display:flex;flex-direction:column}
.pf-face.bk{transform:rotateY(180deg);background:linear-gradient(135deg,#46192c,#3F1628)}
.pf-face::before{content:"";position:absolute;inset:0;background:url("data:image/svg+xml,%3Csvg%20xmlns='http://www.w3.org/2000/svg'%20width='240'%20height='92'%20viewBox='0%200%20240%2092'%3E%3Cg%20fill='%23000'%20fill-opacity='.26'%3E%3Crect%20x='4'%20y='30'%20width='16'%20height='62'%20rx='2'/%3E%3Crect%20x='22'%20y='12'%20width='12'%20height='80'%20rx='2'/%3E%3Crect%20x='36'%20y='40'%20width='18'%20height='52'%20rx='2'/%3E%3Crect%20x='58'%20y='22'%20width='14'%20height='70'%20rx='2'/%3E%3Crect%20x='74'%20y='8'%20width='20'%20height='84'%20rx='2'/%3E%3Crect%20x='96'%20y='36'%20width='12'%20height='56'%20rx='2'/%3E%3Crect%20x='110'%20y='18'%20width='16'%20height='74'%20rx='2'/%3E%3Crect%20x='128'%20y='44'%20width='20'%20height='48'%20rx='2'/%3E%3Crect%20x='150'%20y='14'%20width='13'%20height='78'%20rx='2'/%3E%3Crect%20x='165'%20y='28'%20width='17'%20height='64'%20rx='2'/%3E%3Crect%20x='184'%20y='6'%20width='12'%20height='86'%20rx='2'/%3E%3Crect%20x='198'%20y='38'%20width='18'%20height='54'%20rx='2'/%3E%3Crect%20x='218'%20y='20'%20width='16'%20height='72'%20rx='2'/%3E%3C/g%3E%3C/svg%3E") repeat-x left bottom/200px 77px;opacity:.5;pointer-events:none}
.cd-top{position:relative;display:flex;justify-content:space-between;align-items:baseline;font-family:'Playfair Display',serif;font-weight:700;letter-spacing:.3px}
.cd-top small{font-family:'Lato',sans-serif;font-weight:400;font-size:.66rem;color:var(--oak)}
.cd-mid{display:flex;gap:14px;align-items:center;margin:auto 0;position:relative}
.cd-av{width:74px;height:74px;border-radius:50%;border:2.5px solid var(--oak);overflow:hidden;background:rgba(255,255,255,.15);display:flex;align-items:center;justify-content:center;font:700 1.6rem 'Playfair Display',serif;flex:none}
.cd-av img{width:100%;height:100%;object-fit:cover}
.cd-name{font-family:'Playfair Display',serif;font-weight:700;font-size:1.2rem;line-height:1.15}
.cd-sub{font-size:.74rem;color:var(--oak)}
.cd-bot{position:relative;display:flex;justify-content:space-between;align-items:flex-end;font-size:.7rem;color:var(--oak)}
.cd-bot b{display:block;color:#fff;font-size:.95rem;letter-spacing:1.5px}
.cd-bar{background:#fff;border-radius:6px;padding:8px 10px 4px;margin:auto 0 6px;position:relative}
.cd-bar svg{display:block;width:100%;height:46px}.cd-bar div{color:#333;font-size:.7rem;letter-spacing:3px;text-align:center}
.cd-sum{position:relative;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin:10px 0;text-align:center}
.cd-sum b{display:block;font:700 1.3rem 'Playfair Display',serif}.cd-sum span{font-size:.66rem;color:var(--oak)}
.pf-cardwrap .acts{margin-top:14px;display:flex;gap:8px;justify-content:center}
.pf-cardwrap .tip{color:#f1e8cc;font-size:.74rem;margin-top:10px}
@media (prefers-reduced-motion:reduce){.pf-flip{transition:none}}

/* ── settings drawer ── */
.pf-dr-ov{justify-content:flex-end;align-items:stretch;padding:0}
.pf-drawer{width:min(100vw,440px);height:100%;background:var(--paper);box-shadow:-12px 0 40px rgba(0,0,0,.3);display:flex;flex-direction:column;animation:pfSlide .22s ease-out}
@keyframes pfSlide{from{transform:translateX(40px);opacity:0}to{transform:none;opacity:1}}
@media (prefers-reduced-motion:reduce){.pf-drawer{animation:none}}
.pf-dr-h{display:flex;align-items:center;gap:10px;padding:14px 16px;border-bottom:1px solid var(--line);background:var(--paper2)}
.pf-dr-h h3{flex:1;margin:0;font-size:1.05rem;color:var(--wine-d);font-family:'Playfair Display',serif}
.pf-dr-btn{border:none;background:transparent;color:var(--wine);font-weight:700;font-size:.85rem;cursor:pointer;padding:6px 10px;border-radius:8px}
.pf-dr-btn:hover{background:#fff}
.pf-dr-btn[hidden]{display:none}
.pf-dr-b{flex:1;overflow-y:auto;padding:16px 18px 24px}
.pf-menu{display:flex;flex-direction:column;gap:8px}
.pf-menu[hidden]{display:none}
.pf-menu button{display:flex;align-items:center;justify-content:space-between;gap:12px;width:100%;text-align:left;background:#fff;border:1px solid var(--line);border-radius:12px;padding:13px 16px;cursor:pointer;color:var(--wine-d);font:inherit}
.pf-menu button:hover{border-color:var(--brass);background:var(--paper2)}
.pf-menu b{display:block;font-size:.92rem}
.pf-menu small{display:block;color:var(--muted);font-size:.76rem;margin-top:2px}
.pf-menu i{font-style:normal;font-size:1.4rem;color:var(--brass)}
.pf-pane{padding:0}.pf-pane[hidden]{display:none}
.pf-note{font-size:.8rem;color:var(--muted);margin:0 0 12px}
</style>

<div class="pf">

<?php if ($success): ?><div class="pf-alert ok"><?= pf_h($success) ?></div><?php endif; ?>
<?php if ($error && $openPane === ''): ?><div class="pf-alert err"><?= pf_h($error) ?></div><?php endif; ?>

<!-- ═══════════════ HERO ═══════════════ -->
<section class="pf-card" id="pfHero">
  <div class="pf-banner <?= $bannerUrl ? 'has-img' : 'pat-' . $preset[2] ?>" id="pfBanner"
       style="background-image:<?= $bannerUrl ? "url('" . pf_h($bannerUrl) . "')" : $preset[1] ?>;background-position:50% <?= (int)$user['banner_pos'] ?>%">
    <div class="pf-btools">
      <label class="pf-glass" for="bannerFile">Banner</label>
      <button type="button" class="pf-glass" id="btnRepos" <?= $bannerUrl ? '' : 'hidden' ?>>↕ Reposition</button>
      <button type="button" class="pf-glass" id="btnStyles">Styles</button>
      <button type="button" class="pf-glass" id="btnRmBanner" <?= $bannerUrl ? '' : 'hidden' ?> title="Remove banner photo" aria-label="Remove banner photo">✕</button>
    </div>
    <div class="pf-rbar" id="pfRbar" hidden>
      <span>Drag the photo up or down</span>
      <button type="button" class="ok" id="rpSave">Save position</button>
      <button type="button" class="no" id="rpCancel">Cancel</button>
    </div>
  </div>
  <input type="file" id="bannerFile" accept="image/*" hidden>
  <input type="file" id="avFile" accept="image/*" hidden>

  <div class="pf-hero-body">
    <div class="av-ring frame-<?= pf_h($frame) ?>" id="pfRing">
      <div class="av-inner" id="pfAv"><?php if ($avatarUrl): ?><img src="<?= pf_h($avatarUrl) ?>" alt="Profile photo"><?php else: ?><?= pf_h($inisial) ?><?php endif; ?></div>
      <button type="button" class="av-cam" id="btnAv" title="Change photo" aria-label="Change profile photo"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg></button>
    </div>

    <div class="pf-id">
      <h2 class="pf-name"><?= pf_h($namaUser) ?></h2>
      <div class="pf-user"><span>@<?= pf_h($user['username']) ?></span><span>Member since <?= pf_h($s['member_since']) ?></span></div>

      <div class="pf-lvrow">
        <span class="pf-lv">Level <?= $lv['level'] ?></span>
        <span class="pf-lvtitle"><?= pf_h($lv['title']) ?></span>
      </div>
      <div class="pf-xp" role="progressbar" aria-label="Progress to next level" aria-valuenow="<?= $lv['pct'] ?>" aria-valuemin="0" aria-valuemax="100"><i style="width:<?= $lv['pct'] ?>%"></i></div>
      <div class="pf-xp-note"><?= $lv['max'] ? $lv['xp'] . ' XP, top level reached' : $lv['xp'] . ' XP, ' . $lv['to_next'] . ' more to become “' . pf_h($lv['next_title']) . '”' ?></div>

      <?php if ($user['status_emoji'] !== '' || $user['status_text'] !== ''): ?>
      <div class="pf-status"><span><?= pf_h($user['status_emoji']) ?></span><?= pf_h($user['status_text']) ?></div>
      <?php endif; ?>
      <?php if (trim($user['bio']) !== ''): ?><p class="pf-bio"><?= pf_h($user['bio']) ?></p><?php endif; ?>
      <div class="pf-pins" id="pfPins"><?php foreach ($pinned as $b): ?><span class="pf-pin" title="<?= pf_h($b['desc']) ?>"><?= pf_h($b['name']) ?></span><?php endforeach; ?></div>
    </div>

    <div class="pf-actions">
      <button type="button" class="pf-btn" id="btnCard">Library card</button>
      <button type="button" class="pf-btn ghost" id="btnSettings" aria-haspopup="dialog">Settings</button>
    </div>
  </div>

  <div class="pf-stats">
    <div class="pf-stat"><b><?= $s['read'] ?></b><span>Books read</span></div>
    <div class="pf-stat"><b><?= $s['year_done'] ?></b><span>Finished in <?= date('Y') ?></span></div>
    <div class="pf-stat"><b><?= $s['reviews'] ?></b><span>Reviews written</span></div>
    <div class="pf-stat"><b><?= $s['streak']['current'] ?></b><span>Day streak</span></div>
  </div>
</section>

<div class="pf-grid">
<!-- ═══════════════ KOLOM KIRI ═══════════════ -->
<div>

  <div class="pf-card">
    <div class="pf-card-h">On my desk <small><a href="loans.php">All loans</a></small></div>
    <div class="pf-card-b">
    <?php if (!$active): ?>
      <div class="pf-empty">Nothing on your desk right now.<br><a href="rak_buku.php">Pick something from the Bookshelf</a></div>
    <?php else: ?>
      <div class="pf-desk">
      <?php foreach ($active as $a):
          $dl = (int)$a['days_left'];
          $cls = $dl < 0 ? 'late' : ($dl <= 2 ? 'soon' : '');
          $txt = $dl < 0 ? abs($dl) . ' day' . (abs($dl) > 1 ? 's' : '') . ' overdue' : ($dl === 0 ? 'Due today' : 'Due in ' . $dl . ' day' . ($dl > 1 ? 's' : '')); ?>
        <a href="loans.php">
          <?php if (!empty($a['cover_image'])): ?><img src="../uploads/covers/<?= pf_h(rawurlencode($a['cover_image'])) ?>" alt=""><?php else: ?><div class="ph"></div><?php endif; ?>
          <div><div class="t"><?= pf_h($a['judul']) ?></div><div class="a"><?= pf_h($a['pengarang']) ?></div><span class="pf-due <?= $cls ?>"><?= $txt ?></span></div>
        </a>
      <?php endforeach; ?>
      </div>
    <?php endif; ?>
    </div>
  </div>

  <div class="pf-duo">
    <div class="pf-card">
      <div class="pf-card-h"><?= $goalInfo['year'] ?> reading goal</div>
      <div class="pf-card-b">
        <div class="pf-ring <?= $goalInfo['reached'] ? 'done' : '' ?>">
          <svg viewBox="0 0 120 120" aria-hidden="true"><circle class="bg" cx="60" cy="60" r="50" fill="none" stroke-width="11"/><circle class="fg" cx="60" cy="60" r="50" fill="none" stroke-width="11" stroke-dasharray="<?= round($ringC * $goalInfo['pct'] / 100, 1) ?> <?= $ringC ?>"/></svg>
          <div class="pf-ring-t"><b><?= $goalInfo['done'] ?>/<?= $goalInfo['goal'] ?></b><span>books</span></div>
        </div>
        <div class="pf-goal-note">
          <?php if ($goalInfo['reached']): ?>Goal reached Anything more is a bonus.
          <?php elseif ($goalInfo['done'] === 0): ?>Finish your first book this year to get the ring moving.
          <?php else: ?><?= $goalInfo['remaining'] ?> to go. About <b><?= $goalInfo['per_month'] ?></b> a month keeps you on track.<?php endif; ?>
        </div>
      </div>
    </div>

    <div class="pf-card">
      <div class="pf-card-h">Reader type</div>
      <div class="pf-card-b">
        <div class="pf-type"><div><b><?= pf_h($arche[1]) ?></b><p><?= pf_h($arche[2]) ?></p></div></div>
        <?php foreach (array_slice($s['genres'], 0, 4) as $g): ?>
          <div class="pf-bar"><span class="n" title="<?= pf_h($g['nama']) ?>"><?= pf_h($g['nama']) ?></span><span class="tr"><i style="width:<?= max(6, round($g['c'] / $topGenre * 100)) ?>%"></i></span><span><?= (int)$g['c'] ?></span></div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="pf-card">
    <div class="pf-card-h">Reading rhythm <small>last 6 months</small></div>
    <div class="pf-card-b">
      <div class="pf-heat-wrap">
        <div class="pf-heat-m"><?php foreach ($heat['grid'] as $w => $col):
            $m = (new DateTime($col[0]['date']))->format('M');
            $pm = $w > 0 ? (new DateTime($heat['grid'][$w - 1][0]['date']))->format('M') : '';
            echo '<span>' . ($m !== $pm ? $m : '') . '</span>';
        endforeach; ?></div>
        <div class="pf-heat">
          <?php foreach ($heat['grid'] as $col): foreach ($col as $cell):
              $l = $cell['c'] <= 0 ? 0 : max(1, min(4, (int)ceil($cell['c'] / max(1, $heat['max']) * 4)));
              echo '<i class="' . ($cell['future'] ? 'fut' : ($l ? 'l' . $l : '')) . '" title="' . pf_h($cell['label'] . ($cell['c'] ? ': ' . $cell['c'] . ' activit' . ($cell['c'] > 1 ? 'ies' : 'y') : '')) . '"></i>';
          endforeach; endforeach; ?>
        </div>
      </div>
      <div class="pf-heat-f">
        <span><b><?= $s['streak']['current'] ?></b> day streak</span>
        <span><b><?= $s['streak']['longest'] ?></b> longest</span>
        <span><b><?= $s['streak']['active_days'] ?></b> active days</span>
        <span class="pf-legend">Less <i style="background:#EAE2CB"></i><i style="background:#DFC4CF"></i><i style="background:#BC8398"></i><i style="background:#8E4262"></i><i style="background:#5E233C"></i> More</span>
      </div>
      <div class="pf-hint" style="margin-top:8px"><span>Visits, borrows, returns, finished books, and reviews all count.</span></div>
    </div>
  </div>

  <div class="pf-card">
    <div class="pf-card-h">My favorite books</div>
    <?php if (!$favoritBuku): ?>
      <div class="pf-card-b"><div class="pf-empty">No favorites yet. Open Settings, then Favorite books, to pick up to five.</div></div>
    <?php else: ?>
      <div class="pf-card-b"><div class="pf-favs">
      <?php foreach ($favoritBuku as $f): ?>
        <div class="pf-fav" title="<?= pf_h($f['judul']) ?> — <?= pf_h($f['pengarang']) ?>">
          <span class="r"><?= (int)$f['urutan'] ?></span>
          <?php if (!empty($f['cover_image'])): ?><img src="../uploads/covers/<?= pf_h(rawurlencode($f['cover_image'])) ?>" alt=""><?php else: ?><div class="ph"></div><?php endif; ?>
          <div class="t"><?= pf_h($f['judul']) ?></div>
        </div>
      <?php endforeach; ?>
      </div></div>
    <?php endif; ?>
  </div>

  <div class="pf-card">
    <div class="pf-card-h">Badge shelf <small><?= $gotCount ?> of <?= count($badges) ?> earned. Tap an earned badge to pin it (<span id="pfPinN"><?= count($pinned) ?></span>/3).</small></div>
    <div class="pf-card-b"><div class="pf-badges" id="pfBadges">
    <?php foreach ($badges as $b): $isPin = in_array($b['key'], $pinnedKeys, true); ?>
      <button type="button" class="pf-badge <?= $b['got'] ? 'on' : 'off' ?> <?= $isPin ? 'pin' : '' ?>"
              data-key="<?= pf_h($b['key']) ?>" data-name="<?= pf_h($b['name']) ?>" data-desc="<?= pf_h($b['desc']) ?>" data-got="<?= $b['got'] ? 1 : 0 ?>"
              title="<?= pf_h($b['desc']) ?>">
        <span class="ic"><?= pf_h(mb_strtoupper(mb_substr($b['name'], 0, 1))) ?></span>
        <span class="n"><?= pf_h($b['name']) ?></span>
        <span class="d"><?= $b['got'] ? pf_h($b['desc']) : pf_h($b['desc']) . ' (' . $b['cur'] . '/' . $b['goal'] . ')' ?></span>
      </button>
    <?php endforeach; ?>
    </div></div>
  </div>

</div>

<!-- ═══════════════ KOLOM KANAN ═══════════════ -->
<div>

  <?php if (trim($user['fav_quote']) !== ''): ?>
  <div class="pf-card pf-quote">
    <p><?= pf_h($user['fav_quote']) ?></p>
    <?php if (trim($user['quote_by']) !== ''): ?><small>— <?= pf_h($user['quote_by']) ?></small><?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="pf-card">
    <div class="pf-card-h">My pets <small><a href="../index_user.php">Living room</a></small></div>
    <div class="pf-card-b">
    <?php if (!$pets): ?>
      <div class="pf-empty">No pets yet. Adopt one in your living room and it grows as you read.</div>
    <?php else: foreach ($pets as $p): ?>
      <div class="pf-pet">
        <div><b><?= pf_h($p['nama']) ?></b><small><?= pf_h($petName[$p['jenis']] ?? 'Pet') ?> · Lv <?= (int)$p['level'] ?> <?= pf_h($p['stage']) ?></small><br>
          <small>Fullness<span class="pf-mini"><i style="width:<?= (int)$p['kenyang'] ?>%"></i></span> &nbsp;Happiness<span class="pf-mini"><i style="width:<?= (int)$p['senang'] ?>%"></i></span></small></div>
      </div>
    <?php endforeach; endif; ?>
    </div>
  </div>

</div>
</div><!-- /grid -->
</div><!-- /pf -->

<!-- Settings drawer -->
<div class="pf-ov pf-dr-ov" id="setOv" hidden>
  <aside class="pf-drawer" role="dialog" aria-modal="true" aria-labelledby="setTitle">
    <div class="pf-dr-h">
      <button type="button" class="pf-dr-btn" id="setBack" hidden>&larr; Back</button>
      <h3 id="setTitle">Settings</h3>
      <button type="button" class="pf-dr-btn" id="setClose" aria-label="Close settings">&#10005;</button>
    </div>
    <div class="pf-dr-b">

      <nav class="pf-menu" id="setMenu" aria-label="Settings menu">
        <button type="button" data-pane="pane-profil"><span><b>Edit profile</b><small>Name and bio</small></span><i>&rsaquo;</i></button>
        <button type="button" data-pane="pane-password"><span><b>Change password</b><small>Update your sign-in password</small></span><i>&rsaquo;</i></button>
        <button type="button" data-pane="pane-look"><span><b>Appearance</b><small>Photo, banner, and avatar frame</small></span><i>&rsaquo;</i></button>
        <button type="button" data-pane="pane-about"><span><b>About me</b><small>Status, favorite quote, reading goal</small></span><i>&rsaquo;</i></button>
        <button type="button" data-pane="pane-favorit"><span><b>Favorite books</b><small>Pick up to five</small></span><i>&rsaquo;</i></button>
      </nav>

      <!-- Edit profile -->
      <section class="pf-pane" id="pane-profil" data-title="Edit profile" hidden>
        <?php if ($error && $openPane === 'pane-profil'): ?><div class="pf-alert err"><?= pf_h($error) ?></div><?php endif; ?>
        <form method="POST">
          <input type="hidden" name="csrf" value="<?= pf_h($js['csrf']) ?>">
          <input type="hidden" name="action" value="update_profile">
          <div class="pf-fg"><label class="pf-fl" for="fNama">Full name</label>
            <input type="text" id="fNama" name="nama" class="pf-in" value="<?= pf_h($_POST['nama'] ?? $user['nama']) ?>" required placeholder="Your full name"></div>
          <div class="pf-fg"><label class="pf-fl" for="fUser">Username</label>
            <input type="text" id="fUser" class="pf-in" value="@<?= pf_h($user['username']) ?>" disabled></div>
          <div class="pf-fg"><label class="pf-fl" for="bioIn">Bio</label>
            <textarea name="bio" id="bioIn" class="pf-in" rows="4" maxlength="300" placeholder="Tell other readers what you love to read"><?= pf_h($_POST['bio'] ?? $user['bio']) ?></textarea>
            <div class="pf-hint"><span>Shown under your name.</span><span id="bioCount">0/300</span></div></div>
          <button type="submit" class="pf-submit">Save changes</button>
        </form>
      </section>

      <!-- Change password -->
      <section class="pf-pane" id="pane-password" data-title="Change password" hidden>
        <?php if ($error && $openPane === 'pane-password'): ?><div class="pf-alert err"><?= pf_h($error) ?></div><?php endif; ?>
        <form method="POST" autocomplete="off">
          <input type="hidden" name="csrf" value="<?= pf_h($js['csrf']) ?>">
          <input type="hidden" name="action" value="change_password">
          <div class="pf-fg"><label class="pf-fl" for="fPw">New password</label>
            <input type="password" id="fPw" name="password" class="pf-in" placeholder="Enter a new password" autocomplete="new-password" required></div>
          <div class="pf-fg"><label class="pf-fl" for="fPw2">Confirm password</label>
            <input type="password" id="fPw2" name="password2" class="pf-in" placeholder="Repeat the new password" autocomplete="new-password" required></div>
          <button type="submit" class="pf-submit">Update password</button>
        </form>
      </section>

      <!-- Appearance -->
      <section class="pf-pane" id="pane-look" data-title="Appearance" hidden>
        <div class="pf-sec">Photo</div>
        <div class="pf-row">
          <button type="button" class="pf-btn" id="btnAv2">Upload and crop</button>
          <button type="button" class="pf-btn ghost" id="btnRmAv" <?= $avatarUrl ? '' : 'hidden' ?>>Remove photo</button>
        </div>
        <div class="pf-sec">Banner style</div>
        <div class="pf-sw" id="pfPresets">
        <?php foreach ($presets as $k => $pr): ?>
          <button type="button" data-k="<?= pf_h($k) ?>" class="<?= (!$bannerUrl && $k === $presetKey) ? 'sel' : '' ?>" style="background-image:<?= $pr[1] ?>"><?= pf_h($pr[0]) ?></button>
        <?php endforeach; ?>
        </div>
        <div class="pf-hint" style="margin:0 0 18px"><span>Or upload your own photo with the Banner button on your banner.</span></div>
        <div class="pf-sec">Avatar frame</div>
        <div class="pf-fr" id="pfFrames">
        <?php foreach ($frames as $k => $f): $locked = $lv['level'] < $f[1]; ?>
          <button type="button" data-k="<?= pf_h($k) ?>" class="<?= $k === $frame ? 'sel' : '' ?> <?= $locked ? 'lock' : '' ?>">
            <span class="dot frame-<?= pf_h($k) ?>"></span><?= pf_h($f[0]) ?><small><?= $locked ? 'Unlocks at level ' . $f[1] : 'Level ' . $f[1] ?></small>
          </button>
        <?php endforeach; ?>
        </div>
        <div class="pf-hint"><span>Frames unlock as your reader level goes up.</span></div>
      </section>

      <!-- About me -->
      <section class="pf-pane" id="pane-about" data-title="About me" hidden>
        <?php if ($error && $openPane === 'pane-about'): ?><div class="pf-alert err"><?= pf_h($error) ?></div><?php endif; ?>
        <form method="POST">
          <input type="hidden" name="csrf" value="<?= pf_h($js['csrf']) ?>">
          <input type="hidden" name="action" value="save_about">
          <div class="pf-fg"><label class="pf-fl" for="fStatus">Status</label>
            <input type="text" id="fStatus" name="status_text" class="pf-in" maxlength="80" value="<?= pf_h($user['status_text']) ?>" placeholder="Reading something slow and cozy"></div>
          <div class="pf-fg"><label class="pf-fl" for="fQuote">Favorite quote</label>
            <textarea id="fQuote" name="fav_quote" class="pf-in" rows="3" maxlength="220" placeholder="A line you keep coming back to"><?= pf_h($user['fav_quote']) ?></textarea></div>
          <div class="pf-fg"><label class="pf-fl" for="fQby">Quote source</label>
            <input type="text" id="fQby" name="quote_by" class="pf-in" maxlength="60" value="<?= pf_h($user['quote_by']) ?>" placeholder="Who said it, or which book"></div>
          <div class="pf-fg"><label class="pf-fl" for="fGoal">Books to finish in <?= date('Y') ?></label>
            <input type="number" id="fGoal" name="reading_goal" class="pf-in" min="1" max="500" value="<?= (int)$user['reading_goal'] ?>"></div>
          <button type="submit" class="pf-submit">Save about me</button>
        </form>
      </section>

      <!-- Favorite books -->
      <section class="pf-pane" id="pane-favorit" data-title="Favorite books" hidden>
        <p class="pf-note">Select up to 5 of your favorite books.</p>
        <form method="POST">
          <input type="hidden" name="csrf" value="<?= pf_h($js['csrf']) ?>">
          <input type="hidden" name="action" value="save_favorit">
          <?php for ($i = 0; $i < 5; $i++): $curId = $favBukuIds[$i] ?? 0; ?>
          <div class="pf-slot">
            <span class="num"><?= $i + 1 ?></span>
            <span data-th><?php if ($curId && isset($coverMap[$curId])): ?><img alt="" src="<?= pf_h($coverMap[$curId]) ?>"><?php endif; ?></span>
            <select name="favorit[]" aria-label="Favorite book <?= $i + 1 ?>">
              <option value="0">Select a book</option>
              <?php foreach ($semuaBuku as $bk): ?>
                <option value="<?= (int)$bk['id'] ?>" <?= $curId == $bk['id'] ? 'selected' : '' ?>><?= pf_h($bk['judul']) ?> — <?= pf_h($bk['pengarang']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php endfor; ?>
          <button type="submit" class="pf-submit" style="margin-top:6px">Save favorite books</button>
        </form>
      </section>

    </div>
  </aside>
</div>

<!-- Crop modal -->
<div class="pf-ov" id="cropOv" hidden>
  <div class="pf-modal">
    <h4>Crop your photo</h4><p>Drag to move, use the slider to zoom.</p>
    <div class="pf-crop" id="cropBox"><canvas id="cropCv" width="300" height="300"></canvas></div>
    <input type="range" id="cropZoom" min="1" max="4" step="0.01" value="1" aria-label="Zoom">
    <div class="acts"><button type="button" class="pf-btn ghost" id="cropNo">Cancel</button><button type="button" class="pf-btn" id="cropOk">Use photo</button></div>
  </div>
</div>

<!-- Library card modal -->
<div class="pf-ov" id="cardOv" hidden>
  <div class="pf-cardwrap">
    <div class="pf-flip" id="cardFlip">
      <div class="pf-face">
        <div class="cd-top"><span>Libello Library</span><small>Member card</small></div>
        <div class="cd-mid">
          <div class="cd-av"><?php if ($avatarUrl): ?><img src="<?= pf_h($avatarUrl) ?>" alt=""><?php else: ?><?= pf_h($inisial) ?><?php endif; ?></div>
          <div><div class="cd-name"><?= pf_h($namaUser) ?></div><div class="cd-sub">@<?= pf_h($user['username']) ?></div><div class="cd-sub">Level <?= $lv['level'] ?>, <?= pf_h($lv['title']) ?></div></div>
        </div>
        <div class="cd-bot"><div>Member no.<b><?= pf_h($memberNo) ?></b></div><div style="text-align:right">Since<b><?= pf_h($s['member_since']) ?></b></div></div>
      </div>
      <div class="pf-face bk">
        <div class="cd-top"><span><?= pf_h($arche[1]) ?></span><small><?= pf_h($memberNo) ?></small></div>
        <div class="cd-sum"><div><b><?= $s['read'] ?></b><span>books read</span></div><div><b><?= $s['reviews'] ?></b><span>reviews</span></div><div><b><?= $gotCount ?></b><span>badges</span></div></div>
        <div class="cd-bar"><svg id="cdBarcode" preserveAspectRatio="none" aria-hidden="true"></svg><div><?= pf_h($memberNo) ?></div></div>
      </div>
    </div>
    <div class="acts"><button type="button" class="pf-btn" id="cardDl">Save as image</button><button type="button" class="pf-btn ghost" id="cardX">Close</button></div>
    <div class="tip">Tap the card to flip it.</div>
  </div>
</div>

<div class="pf-toast" id="pfToast" role="status" aria-live="polite"></div>

<script>
const PF = <?= json_encode($js, $jsFlags) ?>;
const $ = (id) => document.getElementById(id);
let toastT;
function toast(msg, err) {
  const t = $('pfToast'); t.textContent = msg; t.className = 'pf-toast show' + (err ? ' err' : '');
  clearTimeout(toastT); toastT = setTimeout(() => t.className = 'pf-toast' + (err ? ' err' : ''), 3200);
}
async function api(action, data = {}, files = {}) {
  const fd = new FormData();
  fd.append('action', action); fd.append('csrf', PF.csrf);
  Object.entries(data).forEach(([k, v]) => Array.isArray(v) ? v.forEach(x => fd.append(k + '[]', x)) : fd.append(k, v));
  Object.entries(files).forEach(([k, blob]) => fd.append(k, blob, blob.name || (k + '.jpg')));
  let j;
  try {
    const r = await fetch('profile_api.php', { method: 'POST', body: fd, credentials: 'same-origin' });
    j = await r.json();
  } catch (e) { throw new Error('Could not reach the server. Check your connection and try again.'); }
  if (!j.ok) throw new Error(j.error || 'Something went wrong.');
  return j;
}

/* ── settings drawer ── */
const setOv = $('setOv'), setMenu = $('setMenu'), setTitle = $('setTitle'), setBack = $('setBack');
function showMenu() {
  document.querySelectorAll('#setOv .pf-pane').forEach(p => p.hidden = true);
  setMenu.hidden = false; setBack.hidden = true; setTitle.textContent = 'Settings';
}
function showPane(id) {
  const p = $(id); if (!p) return showMenu();
  setMenu.hidden = true;
  document.querySelectorAll('#setOv .pf-pane').forEach(x => x.hidden = x.id !== id);
  setBack.hidden = false; setTitle.textContent = p.dataset.title || 'Settings';
  setOv.querySelector('.pf-dr-b').scrollTop = 0;
}
function openSettings(id) {
  setOv.hidden = false; document.body.style.overflow = 'hidden';
  id ? showPane(id) : showMenu();
}
function closeSettings() { setOv.hidden = true; document.body.style.overflow = ''; }
document.querySelectorAll('#setMenu button').forEach(b => b.addEventListener('click', () => showPane(b.dataset.pane)));
setBack.onclick = showMenu;
$('setClose').onclick = closeSettings;
setOv.addEventListener('click', (e) => { if (e.target === setOv) closeSettings(); });
$('btnSettings').onclick = () => openSettings();
$('btnStyles').onclick = () => openSettings('pane-look');
<?php if ($openPane !== ''): ?>openSettings(<?= json_encode($openPane) ?>);<?php endif; ?>

/* ── bio counter ── */
const bio = $('bioIn'), bioC = $('bioCount');
if (bio) { const u = () => bioC.textContent = bio.value.length + '/300'; bio.addEventListener('input', u); u(); }

/* ── avatar: pilih → crop → upload ── */
function setAvatarDom(url) {
  if (url) $('pfAv').innerHTML = '<img alt="Profile photo" src="' + url + '">'; else $('pfAv').textContent = PF.card.initials;
  $('btnRmAv').hidden = !url;
  PF.card.avatar = url || '';
  const ta = document.querySelector('.top-avatar');
  if (ta) ta.innerHTML = url ? '<img alt="" src="' + url + '">' : PF.card.initials;
  document.querySelectorAll('.cd-av').forEach(el => el.innerHTML = url ? '<img alt="" src="' + url + '">' : PF.card.initials);
}
$('btnAv').onclick = $('btnAv2').onclick = () => $('avFile').click();
$('btnRmAv').onclick = async () => {
  if (!confirm('Remove your profile photo?')) return;
  try { await api('remove_avatar'); setAvatarDom(''); toast('Photo removed.'); } catch (e) { toast(e.message, true); }
};

const CROP = 300, cv = $('cropCv'), cx2 = cv.getContext('2d'), zoom = $('cropZoom');
let cimg = null, cmin = 1, cs = 1, ox = 0, oy = 0, drag = null;
function cdraw() {
  const w = cimg.naturalWidth * cs, h = cimg.naturalHeight * cs;
  ox = Math.min(0, Math.max(CROP - w, ox)); oy = Math.min(0, Math.max(CROP - h, oy));
  cx2.fillStyle = '#fff'; cx2.fillRect(0, 0, CROP, CROP); cx2.drawImage(cimg, ox, oy, w, h);
}
$('avFile').addEventListener('change', (e) => {
  const f = e.target.files[0]; e.target.value = '';
  if (!f) return;
  if (!f.type.startsWith('image/')) { toast('Please choose an image file.', true); return; }
  const im = new Image();
  im.onload = () => {
    cimg = im; cmin = Math.max(CROP / im.naturalWidth, CROP / im.naturalHeight); cs = cmin;
    ox = (CROP - im.naturalWidth * cs) / 2; oy = (CROP - im.naturalHeight * cs) / 2; zoom.value = 1;
    cdraw(); $('cropOv').hidden = false;
  };
  im.onerror = () => toast('That image could not be opened. Try a JPG or PNG.', true);
  im.src = URL.createObjectURL(f);
});
zoom.addEventListener('input', () => {
  const old = cs; cs = cmin * parseFloat(zoom.value); const m = CROP / 2;
  ox = m - (m - ox) * (cs / old); oy = m - (m - oy) * (cs / old); cdraw();
});
cv.addEventListener('pointerdown', (e) => { drag = { x: e.clientX, y: e.clientY, ox, oy }; cv.setPointerCapture(e.pointerId); });
cv.addEventListener('pointermove', (e) => { if (!drag) return; ox = drag.ox + e.clientX - drag.x; oy = drag.oy + e.clientY - drag.y; cdraw(); });
cv.addEventListener('pointerup', () => drag = null);
$('cropNo').onclick = () => { $('cropOv').hidden = true; };
$('cropOk').onclick = async () => {
  const out = document.createElement('canvas'); out.width = out.height = 512;
  out.getContext('2d').drawImage(cimg, -ox / cs, -oy / cs, CROP / cs, CROP / cs, 0, 0, 512, 512);
  const btn = $('cropOk'); btn.disabled = true; btn.textContent = 'Uploading…';
  try {
    const blob = await new Promise(r => out.toBlob(r, 'image/jpeg', 0.9));
    const j = await api('upload_avatar', {}, { avatar: new File([blob], 'avatar.jpg', { type: 'image/jpeg' }) });
    setAvatarDom(j.url); $('cropOv').hidden = true; toast('Profile photo updated');
  } catch (e) { toast(e.message, true); }
  btn.disabled = false; btn.textContent = 'Use photo';
};

/* ── banner ── */
const banner = $('pfBanner');
function markPreset(k) { document.querySelectorAll('#pfPresets button').forEach(b => b.classList.toggle('sel', b.dataset.k === k)); }
function setBannerPhoto(url) {
  banner.className = 'pf-banner has-img'; banner.style.backgroundImage = 'url("' + url + '")'; banner.style.backgroundPosition = '50% 50%';
  PF.hasBanner = true; PF.bannerUrl = url; PF.bannerPos = 50;
  $('btnRepos').hidden = false; $('btnRmBanner').hidden = false; markPreset(null);
}
function setBannerPreset(k) {
  const p = PF.presets[k];
  banner.className = 'pf-banner pat-' + p.pattern; banner.style.backgroundImage = p.gradient; banner.style.backgroundPosition = '50% 50%';
  PF.hasBanner = false; PF.bannerUrl = '';
  $('btnRepos').hidden = true; $('btnRmBanner').hidden = true; markPreset(k);
}
function downscale(file, maxW) {
  return new Promise((resolve) => {
    const im = new Image();
    im.onload = () => {
      const sc = Math.min(1, maxW / im.naturalWidth), c = document.createElement('canvas');
      c.width = Math.round(im.naturalWidth * sc); c.height = Math.round(im.naturalHeight * sc);
      const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(im, 0, 0, c.width, c.height);
      c.toBlob(b => resolve(b ? new File([b], 'banner.jpg', { type: 'image/jpeg' }) : file), 'image/jpeg', 0.88);
    };
    im.onerror = () => resolve(file);
    im.src = URL.createObjectURL(file);
  });
}
$('bannerFile').addEventListener('change', async (e) => {
  const f = e.target.files[0]; e.target.value = '';
  if (!f) return;
  if (!f.type.startsWith('image/')) { toast('Please choose an image file.', true); return; }
  toast('Uploading banner…');
  try {
    endRepos();
    const j = await api('upload_banner', {}, { banner: await downscale(f, 1600) });
    setBannerPhoto(j.url); toast('Banner updated. Drag it to reposition'); startRepos();
  } catch (err) { toast(err.message, true); }
});
$('btnRmBanner').onclick = async () => {
  if (!confirm('Remove your banner photo and go back to the style banner?')) return;
  try { await api('remove_banner'); endRepos(); setBannerPreset(<?= json_encode($presetKey) ?>); toast('Banner photo removed.'); } catch (e) { toast(e.message, true); }
};

/* reposisi banner: seret naik/turun */
let rp = null;
function startRepos() {
  if (!PF.hasBanner) return;
  const im = new Image();
  im.onload = () => {
    const bw = banner.clientWidth, bh = banner.clientHeight, sc = Math.max(bw / im.naturalWidth, bh / im.naturalHeight);
    const overflow = im.naturalHeight * sc - bh;
    if (overflow < 4) { toast('This photo already fits the banner. A taller photo can be moved up and down.'); return; }
    rp = { overflow, pos: PF.bannerPos, s: null };
    banner.classList.add('repos'); $('pfRbar').hidden = false;
  };
  im.src = PF.bannerUrl;
}
function endRepos() { rp = null; banner.classList.remove('repos'); $('pfRbar').hidden = true; }
$('btnRepos').onclick = startRepos;
banner.addEventListener('pointerdown', (e) => { if (!rp || e.target.closest('.pf-rbar,.pf-btools')) return; rp.s = { y: e.clientY, p: rp.pos }; banner.setPointerCapture(e.pointerId); });
banner.addEventListener('pointermove', (e) => {
  if (!rp || !rp.s) return;
  rp.pos = Math.max(0, Math.min(100, rp.s.p - (e.clientY - rp.s.y) / rp.overflow * 100));
  banner.style.backgroundPosition = '50% ' + rp.pos + '%';
});
banner.addEventListener('pointerup', () => { if (rp) rp.s = null; });
$('rpCancel').onclick = () => { banner.style.backgroundPosition = '50% ' + PF.bannerPos + '%'; endRepos(); };
$('rpSave').onclick = async () => {
  if (!rp) return;
  try { const j = await api('set_banner_pos', { pos: Math.round(rp.pos) }); PF.bannerPos = j.pos; endRepos(); toast('Banner position saved.'); }
  catch (e) { toast(e.message, true); }
};

/* gaya banner */
document.querySelectorAll('#pfPresets button').forEach(b => b.onclick = async () => {
  if (PF.hasBanner && !confirm('Replace your banner photo with this style?')) return;
  try { await api('set_preset', { preset: b.dataset.k }); endRepos(); setBannerPreset(b.dataset.k); toast('Banner style changed.'); }
  catch (e) { toast(e.message, true); }
});

/* frame avatar */
document.querySelectorAll('#pfFrames button').forEach(b => b.onclick = async () => {
  const fr = PF.frames[b.dataset.k];
  if (PF.level < fr.min) { toast('Reach level ' + fr.min + ' to unlock the ' + fr.name + ' frame.', true); return; }
  try {
    await api('set_frame', { frame: b.dataset.k });
    $('pfRing').className = 'av-ring frame-' + b.dataset.k;
    document.querySelectorAll('#pfFrames button').forEach(x => x.classList.toggle('sel', x === b));
    toast(fr.name + ' frame applied.');
  } catch (e) { toast(e.message, true); }
});

/* pin badge */
function renderPins() {
  const box = $('pfPins'); box.innerHTML = '';
  PF.pins.forEach(k => {
    const t = document.querySelector('.pf-badge[data-key="' + k + '"]'); if (!t) return;
    const s = document.createElement('span'); s.className = 'pf-pin'; s.title = t.dataset.desc; s.textContent = t.dataset.name; box.appendChild(s);
  });
  $('pfPinN').textContent = PF.pins.length;
  document.querySelectorAll('.pf-badge').forEach(t => t.classList.toggle('pin', PF.pins.includes(t.dataset.key)));
}
document.querySelectorAll('.pf-badge').forEach(t => t.addEventListener('click', async () => {
  if (t.dataset.got !== '1') { toast('Locked: ' + t.dataset.desc + '.'); return; }
  const k = t.dataset.key, prev = PF.pins.slice();
  if (PF.pins.includes(k)) PF.pins = PF.pins.filter(x => x !== k);
  else { if (PF.pins.length >= 3) { toast('You can pin up to 3 badges. Unpin one first.', true); return; } PF.pins.push(k); }
  renderPins();
  try { await api('save_pins', { pins: PF.pins }); } catch (e) { PF.pins = prev; renderPins(); toast(e.message, true); }
}));

/* favorit: pratinjau cover + cegah duplikat */
document.querySelectorAll('#tab-favorit select').forEach(sel => sel.addEventListener('change', () => {
  const v = sel.value, th = sel.parentNode.querySelector('[data-th]');
  if (v !== '0') {
    const dup = Array.from(document.querySelectorAll('#tab-favorit select')).some(o => o !== sel && o.value === v);
    if (dup) { toast('That book is already in your list.', true); sel.value = '0'; th.textContent = ''; return; }
  }
  th.innerHTML = PF.covers[v] ? '<img alt="" src="' + PF.covers[v] + '">' : '';
}));

/* ── kartu perpustakaan ── */
const C39 = {'0':'nnnwwnwnn','1':'wnnwnnnnw','2':'nnwwnnnnw','3':'wnwwnnnnn','4':'nnnwwnnnw','5':'wnnwwnnnn','6':'nnwwwnnnn','7':'nnnwnnwnw','8':'wnnwnnwnn','9':'nnwwnnwnn','A':'wnnnnwnnw','B':'nnwnnwnnw','C':'wnwnnwnnn','D':'nnnnwwnnw','E':'wnnnwwnnn','F':'nnwnwwnnn','G':'nnnnnwwnw','H':'wnnnnwwnn','I':'nnwnnwwnn','J':'nnnnwwwnn','K':'wnnnnnnww','L':'nnwnnnnww','M':'wnwnnnnwn','N':'nnnnwnnww','O':'wnnnwnnwn','P':'nnwnwnnwn','Q':'nnnnnnwww','R':'wnnnnnwwn','S':'nnwnnnwwn','T':'nnnnwnwwn','U':'wwnnnnnnw','V':'nwwnnnnnw','W':'wwwnnnnnn','X':'nwnnwnnnw','Y':'wwnnwnnnn','Z':'nwwnwnnnn','-':'nwnnnnwnw','.':'wwnnnnwnn',' ':'nwwnnnwnn','*':'nwnnwnwnn'};
function code39(text) {
  const bars = []; let x = 0;
  ('*' + text.toUpperCase() + '*').split('').forEach((ch, i) => {
    const p = C39[ch]; if (!p) return;
    if (i) x += 1;
    for (let k = 0; k < 9; k++) { const w = p[k] === 'w' ? 3 : 1; if (k % 2 === 0) bars.push([x, w]); x += w; }
  });
  return { bars, width: x };
}
(function () {
  const b = code39(PF.card.no), svg = $('cdBarcode');
  svg.setAttribute('viewBox', '0 0 ' + b.width + ' 10');
  svg.innerHTML = b.bars.map(([x, w]) => '<rect x="' + x + '" y="0" width="' + w + '" height="10" fill="#222"/>').join('');
})();
$('btnCard').onclick = () => { $('cardOv').hidden = false; };
$('cardX').onclick = () => { $('cardOv').hidden = true; };
$('cardFlip').onclick = () => $('cardFlip').classList.toggle('back');
$('cardOv').addEventListener('click', (e) => { if (e.target === $('cardOv')) $('cardOv').hidden = true; });
$('cropOv').addEventListener('click', (e) => { if (e.target === $('cropOv')) $('cropOv').hidden = true; });
document.addEventListener('keydown', (e) => {
  if (e.key !== 'Escape') return;
  if (!$('cardOv').hidden || !$('cropOv').hidden) { $('cardOv').hidden = true; $('cropOv').hidden = true; return; }
  if (!setOv.hidden) { setMenu.hidden ? showMenu() : closeSettings(); }
});

$('cardDl').onclick = async () => {
  const W = 1012, H = 638, c = document.createElement('canvas'); c.width = W; c.height = H; const g = c.getContext('2d');
  try { await document.fonts.load('700 40px "Playfair Display"'); await document.fonts.load('400 24px "Lato"'); } catch (e) {}
  const rr = (x, y, w, h, r) => { g.beginPath(); g.moveTo(x + r, y); g.arcTo(x + w, y, x + w, y + h, r); g.arcTo(x + w, y + h, x, y + h, r); g.arcTo(x, y + h, x, y, r); g.arcTo(x, y, x + w, y, r); g.closePath(); };
  const bg = g.createLinearGradient(0, 0, W, H); bg.addColorStop(0, '#3F1628'); bg.addColorStop(.55, '#5E233C'); bg.addColorStop(1, '#886945');
  rr(0, 0, W, H, 36); g.fillStyle = bg; g.fill(); rr(6, 6, W - 12, H - 12, 32); g.strokeStyle = 'rgba(205,191,152,.7)'; g.lineWidth = 3; g.stroke();
  g.fillStyle = 'rgba(0,0,0,.22)'; const hs = [70, 110, 60, 95, 120, 75, 100, 65, 115, 85];
  for (let i = 0, x = 40; x < W - 40; i++) { const w = 30 + (i * 7) % 22, h = hs[i % hs.length]; g.fillRect(x, H - h, w, h); x += w + 6; }
  g.fillStyle = '#fff'; g.font = '700 44px "Playfair Display", serif'; g.fillText('Libello Library', 52, 88);
  g.fillStyle = '#CDBF98'; g.font = '400 24px Lato, sans-serif'; g.textAlign = 'right'; g.fillText('Member card', W - 52, 86); g.textAlign = 'left';
  const ax = 52, ay = 170, ad = 190;
  g.save(); g.beginPath(); g.arc(ax + ad / 2, ay + ad / 2, ad / 2, 0, Math.PI * 2); g.closePath(); g.clip();
  g.fillStyle = 'rgba(255,255,255,.18)'; g.fillRect(ax, ay, ad, ad);
  let drew = false;
  if (PF.card.avatar) {
    try { const im = await new Promise((res, rej) => { const i = new Image(); i.onload = () => res(i); i.onerror = rej; i.src = PF.card.avatar; }); g.drawImage(im, ax, ay, ad, ad); drew = true; } catch (e) {}
  }
  if (!drew) { g.fillStyle = '#fff'; g.font = '700 80px "Playfair Display", serif'; g.textAlign = 'center'; g.fillText(PF.card.initials, ax + ad / 2, ay + ad / 2 + 28); g.textAlign = 'left'; }
  g.restore(); g.beginPath(); g.arc(ax + ad / 2, ay + ad / 2, ad / 2, 0, Math.PI * 2); g.strokeStyle = '#CDBF98'; g.lineWidth = 6; g.stroke();
  g.fillStyle = '#fff'; g.font = '700 54px "Playfair Display", serif'; g.fillText(PF.card.name.length > 20 ? PF.card.name.slice(0, 19) + '…' : PF.card.name, 280, 232);
  g.fillStyle = '#CDBF98'; g.font = '400 28px Lato, sans-serif'; g.fillText(PF.card.user, 280, 276); g.fillText('Level ' + PF.card.level + ', ' + PF.card.title, 280, 316);
  g.fillStyle = '#CDBF98'; g.font = '400 24px Lato, sans-serif'; g.fillText('Member no.', 52, 480); g.textAlign = 'right'; g.fillText('Since', W - 52, 480);
  g.fillStyle = '#fff'; g.font = '700 38px "Playfair Display", serif'; g.textAlign = 'left'; g.fillText(PF.card.no, 52, 526); g.textAlign = 'right'; g.fillText(PF.card.since, W - 52, 526); g.textAlign = 'left';
  const b = code39(PF.card.no), bx = 52, bw = 420, u = bw / b.width;
  rr(bx - 14, 546, bw + 28, 70, 10); g.fillStyle = '#fff'; g.fill(); g.fillStyle = '#222';
  b.bars.forEach(([x, w]) => g.fillRect(bx + x * u, 556, w * u, 50));
  c.toBlob(blob => { const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = 'libello-card-' + PF.card.no + '.png'; document.body.appendChild(a); a.click(); a.remove(); toast('Card saved.'); });
};
</script>

<?php require_once '../includes/footer.php'; ?>