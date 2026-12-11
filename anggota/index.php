<?php
require_once '../includes/auth_admin.php';
require_once '../db.php';
require_once '../includes/profile.php';

$judul_halaman = 'Data Members';
$menu = 'anggota';

profile_ensure_schema($pdo);

require_once '../includes/header_admin.php';

$search = $_GET['q'] ?? '';
$list = [];
try {
    $stmt = $pdo->prepare("
        SELECT u.*,
            (SELECT COUNT(*) FROM pinjam p JOIN anggota a ON p.anggota_id = a.id WHERE a.username = u.username) AS total_pinjam,
            (SELECT COUNT(*) FROM favorit_buku f WHERE f.user_id = u.id) AS total_favorit,
            (SELECT COUNT(*) FROM pinjam_request pr WHERE pr.user_id = u.id AND pr.status = 'pending') AS pending_request,
            (SELECT COUNT(*) FROM pinjam p2 JOIN anggota a2 ON p2.anggota_id = a2.id WHERE a2.username = u.username AND p2.status = 'dipinjam' AND p2.tgl_kembali < CURDATE()) AS overdue
        FROM users u
        WHERE u.role = 'user' AND (u.nama LIKE ? OR u.username LIKE ? OR u.email LIKE ?)
        ORDER BY u.nama
    ");
    $stmt->execute(["%$search%", "%$search%", "%$search%"]);
    $list = $stmt->fetchAll();
} catch (Exception $e) {
    echo '<div class="alert alert-danger">Error: '.htmlspecialchars($e->getMessage()).'</div>';
}
?>

<style>
/* --- THEME COLORS (BROWN AESTHETIC) --- */
:root {
    --primary-brown: #5E233C; /* Cokelat Tua */
    --accent-brown: #886945;  /* Cokelat Muda */
    --bg-light: #F4EFE0;      /* Krem Background */
    --card-shadow: rgba(97,38,63, 0.12);
}

.member-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%,320px),1fr));
    gap: 20px;
    margin-top: 4px;
}

.member-card {
    background: #ffffff;
    border-radius: 16px;
    box-shadow: 0 4px 15px var(--card-shadow);
    overflow: hidden;
    transition: .25s;
    display: flex;
    flex-direction: column; /* BIAR TINGGI KARTU BISA FLEXIBEL TAPI TETAP RAPI */
    height: 100%; /* SAMA RATA TINGGINYA */
}

.member-card:hover {
    box-shadow: 0 8px 25px rgba(97,38,63, 0.2);
    transform: translateY(-2px);
}

.mc-banner { height: 92px; background-size: cover; background-repeat: no-repeat; position: relative; }
.mc-banner::after { content:""; position:absolute; inset:0; background:linear-gradient(180deg,rgba(0,0,0,0) 40%,rgba(63,22,40,.35)); }
.mc-header { padding: 0 18px; display: flex; align-items: flex-start; gap: 12px; position: relative; z-index: 2; }
.mc-header .av-ring { width: 68px; height: 68px; margin-top: -34px; }
.mc-header .mc-ident { margin-top: 10px; min-width: 0; flex: 1; }
.mc-header .mc-name { color: var(--primary-brown); font-size: 1.02rem; font-family: 'Playfair Display', serif; }
.mc-header .mc-username { color: #91724c; display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.mc-chips { display: flex; gap: 6px; flex-wrap: wrap; min-height: 22px; margin: 12px 0 4px; }
.mc-status { font-size: .78rem; color: #6b5a45; font-style: italic; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-height: 18px; margin-top: 10px; }
.mc-xp { height:6px; background:#f0ebd9; border-radius:6px; overflow:hidden; margin:8px 0 3px; }
.mc-xp > i { display:block; height:100%; background:linear-gradient(90deg,#5E233C,#886945); }
.mc-lastseen { font-size:.7rem; color:#a99066; display:flex; justify-content:space-between; gap:8px; }
.mc-badges { display:flex; gap:4px; align-items:center; font-size:1rem; min-height:24px; margin-top:10px; }
.mc-badges small { font-size:.7rem; color:#91724c; font-weight:700; margin-left:4px; }
.mc-badges .none { font-size:.72rem; color:#cbbc94; font-style:italic; }
.mc-goal { font-size:.7rem; color:#91724c; margin-top:8px; display:flex; align-items:center; gap:8px; }
.mc-goal .bar { flex:1; height:5px; background:#f0ebd9; border-radius:5px; overflow:hidden; }
.mc-goal .bar i { display:block; height:100%; background:#886945; }
.badge-overdue { background:#f6dde2; color:#8a2a44; border:1px solid #ecc3cc; padding:2px 8px; border-radius:10px; font-size:.65rem; font-weight:700; }
.mc-stat.warn .val { color:#a02a47; }
.member-card { position: relative; }
.mc-name { color: var(--primary-brown); }
.mc-header .mc-username { color: #91724c; }
.mc-status { font-size: .76rem; color: #6b5a45; margin: 10px 0 2px; font-style: italic; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.badge-overdue { background:#f6dde2; color:#8a2a44; border:1px solid #ecc3cc; padding:2px 8px; border-radius:10px; font-size:.65rem; font-weight:700; }
.mc-xp { height:5px; background:#f0ebd9; border-radius:5px; overflow:hidden; margin:6px 0 2px; }
.mc-xp > i { display:block; height:100%; background:linear-gradient(90deg,#5E233C,#886945); }
.mc-lastseen { font-size:.7rem; color:#a99066; }

.mc-avatar {
    width: 54px;
    height: 54px;
    border-radius: 50%;
    background: rgba(255, 255, 255, 0.2);
    border: 2px solid rgba(255, 255, 255, 0.5);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.3rem;
    font-weight: 800;
    color: #ffffff;
    flex-shrink: 0;
}

.mc-name { color: #ffffff; font-weight: 700; font-size: .98rem; }
.mc-username { color: rgba(255, 255, 255, 0.8); font-size: .78rem; margin-top: 2px; }

.mc-body {
    padding: 18px;
    display: flex;
    flex-direction: column;
    flex-grow: 1; /* BIAR BODY NARIK KE ATAS */
}

.mc-info-row {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: .82rem;
    color: #612740;
    margin-bottom: 8px;
}

.mc-stats {
    display: flex;
    gap: 10px;
    margin: 15px 0;
    padding: 12px 0;
    border-top: 1px dashed #dfd6b8;
    border-bottom: 1px dashed #dfd6b8;
}

.mc-stat { flex: 1; text-align: center; }
.mc-stat .val { font-size: 1.2rem; font-weight: 800; color: var(--primary-brown); }
.mc-stat .lbl { font-size: .65rem; color: #91724c; text-transform: uppercase; font-weight: 700; }

.mc-fav {
    margin-top: 5px;
    margin-bottom: 15px;
    min-height: 92px; /* JAGA BIAR JARAK TETAP KONSISTEN MESKIPUN BUKU DIKIT */
}

.mc-fav-title { font-size: .72rem; font-weight: 800; color: var(--accent-brown); text-transform: uppercase; margin-bottom: 8px; display: flex; align-items: center; gap: 4px; }
.mc-fav-item { font-size: .78rem; color: #501d33; margin-bottom: 4px; display: flex; align-items: center; gap: 6px; }
.mc-fav-item .star { color: #927441; font-size: .75rem; }

.mc-actions {
    display: flex;
    gap: 10px;
    margin-top: auto; /* TOMBOL AKAN SELALU DI PALING BAWAH */
}

.mc-btn {
    flex: 1;
    padding: 9px;
    border: none;
    border-radius: 10px;
    font-size: .8rem;
    font-weight: 700;
    cursor: pointer;
    text-align: center;
    text-decoration: none;
    transition: .2s;
}

.mc-btn-detail { background: #f0ebd9; color: var(--primary-brown); }
.mc-btn-detail:hover { background: var(--primary-brown); color: #ffffff; }

.mc-btn-del { background: #faebee; color: #937542; }
.mc-btn-del:hover { background: #937542; color: #ffffff; }

.badge-pending {
    background: #efe6c4; color: #644d2d; border: 1px solid #e9deb7;
    padding: 2px 8px; border-radius: 10px; font-size: .65rem; font-weight: 700;
}

/* --- SEARCH BAR BROWN STYLE --- */
.search-bar {
    background: #ffffff; border-radius: 14px; padding: 18px 22px;
    box-shadow: 0 4px 15px var(--card-shadow); margin-bottom: 25px;
    display: flex; gap: 12px; align-items: center;
}

.search-input {
    flex: 1; padding: 10px 15px; border: 2px solid #f0ebd9;
    border-radius: 10px; outline: none; transition: .2s;
}

.search-input:focus { border-color: var(--accent-brown); }

.search-btn {
    padding: 10px 25px; background: var(--primary-brown);
    color: #ffffff; border: none; border-radius: 10px; font-weight: 700; cursor: pointer;
}

.total-badge {
    background: #f0ebd9; color: var(--primary-brown);
    padding: 6px 14px; border-radius: 20px; font-size: .85rem; font-weight: 700;
}
</style>

<?php if (isset($_GET['message'])): ?>
    <div class="alert alert-success" style="background:#e1e5d6; color:#353c2b; border-radius:10px; padding:15px; margin-bottom:20px;">
        <?= htmlspecialchars($_GET['message']) ?>
    </div>
<?php endif; ?>

<div class="search-bar">
    <form method="GET" style="display:flex; gap:10px; flex:1; flex-wrap:wrap;">
        <input type="text" name="q" class="search-input" placeholder="Search name, username, or email..." value="<?= htmlspecialchars($search) ?>">
        <button type="submit" class="search-btn">Search</button>
        <?php if ($search): ?>
            <a href="index.php" class="mc-btn mc-btn-detail" style="flex:none; padding:10px 15px;">✕ Reset</a>
        <?php endif; ?>
    </form>
    <span class="total-badge"><?= count($list) ?> Members</span>
</div>

<?php if (empty($list)): ?>
    <div style="text-align:center; padding:80px; color:#a99066;">
        <div style="font-size:4rem; margin-bottom:15px;"></div>
        <p style="font-weight:600;">No members found.</p>
    </div>
<?php else: ?>
    <div class="member-grid">
        <?php foreach ($list as $m):
            $c = profile_admin_card($pdo, $m, '../');
            $nama = $c['name'];
            $favsStmt = $pdo->prepare("SELECT b.judul FROM favorit_buku f JOIN buku b ON f.buku_id=b.id WHERE f.user_id=? LIMIT 3");
            $favsStmt->execute([$m['id']]);
            $favs = $favsStmt->fetchAll();
            $bannerStyle = $c['banner_url']
                ? "background-image:url('" . htmlspecialchars($c['banner_url'], ENT_QUOTES) . "');background-position:50% " . $c['banner_pos'] . "%"
                : "background-image:" . $c['gradient'];
        ?>
        <div class="member-card">
            <div class="mc-banner" style="<?= $bannerStyle ?>"></div>
            <div class="mc-header">
                <div class="av-ring frame-<?= htmlspecialchars($c['frame']) ?>">
                    <div class="av-inner"><?php if ($c['avatar_url']): ?><img src="<?= htmlspecialchars($c['avatar_url']) ?>" alt=""><?php else: ?><?= htmlspecialchars($c['initials']) ?><?php endif; ?></div>
                </div>
                <div class="mc-ident">
                    <div class="mc-name" style="white-space:nowrap; text-overflow:ellipsis; overflow:hidden;" title="<?= htmlspecialchars($nama) ?>"><?= htmlspecialchars($nama) ?></div>
                    <div class="mc-username">@<?= htmlspecialchars($m['username']) ?> <span class="lv-pill">Lv <?= $c['lv']['level'] ?> · <?= htmlspecialchars($c['lv']['title']) ?></span></div>
                </div>
            </div>

            <div class="mc-body">
                <?php $st = trim($c['user']['status_text'] ?? ''); ?>
                <div class="mc-status" title="<?= htmlspecialchars($st) ?>"><?= $st !== '' ? htmlspecialchars($st) : '<span style="color:#cbbc94">No status set</span>' ?></div>

                <div class="mc-xp" title="<?= $c['xp'] ?> XP"><i style="width:<?= (int)$c['lv']['pct'] ?>%"></i></div>
                <div class="mc-lastseen">
                    <span><?= $c['xp'] ?> XP<?= $c['lv']['max'] ? ' · max' : ' · ' . $c['lv']['to_next'] . ' to next' ?></span>
                    <span><?= $c['last_login'] ? 'seen ' . date('d M Y', strtotime($c['last_login'])) : 'never logged in' ?></span>
                </div>

                <div class="mc-goal"><?= $c['goal']['year'] ?> goal <div class="bar"><i style="width:<?= (int)$c['goal']['pct'] ?>%"></i></div> <?= $c['goal']['done'] ?>/<?= $c['goal']['goal'] ?></div>

                <?php $earned = array_values(array_filter($c['badges'], fn($b) => $b['got'])); ?>
                <div class="mc-badges" title="Badges earned">
                    <?php if (!$earned): ?><span class="none">No badges yet</span>
                    <?php else: foreach (array_slice($earned, 0, 6) as $bd): ?><span title="<?= htmlspecialchars($bd['name']) ?>"><?= htmlspecialchars($bd['name']) ?></span><?php endforeach; ?>
                        <small><?= count($earned) ?>/<?= count($c['badges']) ?></small>
                    <?php endif; ?>
                </div>

                <div class="mc-info-row" style="margin-top:12px;"> <?= htmlspecialchars($m['email'] ?: '-') ?></div>
                <div class="mc-info-row"> <?= htmlspecialchars($m['no_hp'] ?: '-') ?></div>

                <div class="mc-stats">
                    <div class="mc-stat"><div class="val"><?= $m['total_pinjam'] ?></div><div class="lbl">Loans</div></div>
                    <div class="mc-stat"><div class="val"><?= $m['total_favorit'] ?></div><div class="lbl">Favorites</div></div>
                    <div class="mc-stat"><div class="val"><?= $m['pending_request'] ?></div><div class="lbl">Pending</div></div>
                    <div class="mc-stat <?= $m['overdue'] > 0 ? 'warn' : '' ?>"><div class="val"><?= $m['overdue'] ?></div><div class="lbl">Overdue</div></div>
                </div>

                <div class="mc-fav">
                    <div class="mc-fav-title">Favorite Books</div>
                    <?php if (empty($favs)): ?>
                        <div style="font-size:.75rem; color:#cbbc94; font-style:italic;">No favorites yet</div>
                    <?php else: ?>
                        <?php foreach ($favs as $fav): ?>
                            <div class="mc-fav-item" title="<?= htmlspecialchars($fav['judul']) ?>">
                                <span class="star">★</span> 
                                <span style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                                    <?= htmlspecialchars($fav['judul']) ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                        <?php if ($m['total_favorit'] > 3): ?>
                            <div style="font-size:.7rem; color:#91724c; margin-left:14px; font-weight:600;">
                                +<?= $m['total_favorit'] - 3 ?> more...
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <div class="mc-actions">
                    <a href="detail.php?id=<?= $m['id'] ?>" class="mc-btn mc-btn-detail">Detail</a>
                    <a href="delete.php?id=<?= $m['id'] ?>" class="mc-btn mc-btn-del" 
                       onclick="return confirm('Delete member <?= htmlspecialchars($m['username']) ?>?')">Delete</a>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?= profile_admin_css() ?>
<?php require_once '../includes/footer.php'; ?>