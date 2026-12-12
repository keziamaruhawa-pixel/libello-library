<?php
require_once '../includes/auth_user.php';
require_once '../db.php';

$judul_halaman = 'Bookshelf';
$menu = 'rak_buku';
$ROOT = '../';

// Ambil anggota_id dari session username
$stmtA = $pdo->prepare("SELECT id FROM anggota WHERE username = ?");
$stmtA->execute([$_SESSION['username']]);
$anggota = $stmtA->fetch();
$anggota_id = $anggota ? (int)$anggota['id'] : 0;

// Handle aksi pinjam
$pesan = '';
$pesanTipe = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'pinjam') {
    $buku_id = (int)($_POST['buku_id'] ?? 0);
    if ($buku_id && $anggota_id) {
        try {
            $cekStock = $pdo->prepare("SELECT stok, judul FROM buku WHERE id = ?");
            $cekStock->execute([$buku_id]);
            $buku = $cekStock->fetch();

            if (!$buku) {
                $pesan = 'Book not found.';
                $pesanTipe = 'error';
            } elseif ($buku['stok'] <= 0) {
                $pesan = '"' . $buku['judul'] . '" is currently unavailable.';
                $pesanTipe = 'error';
            } else {
                $cekPinjam = $pdo->prepare("SELECT id FROM pinjam WHERE buku_id = ? AND anggota_id = ? AND status = 'dipinjam'");
                $cekPinjam->execute([$buku_id, $anggota_id]);
                if ($cekPinjam->fetch()) {
                    $pesan = 'You have already borrowed this book and have not returned it yet.';
                    $pesanTipe = 'error';
                } else {
                    $pdo->beginTransaction();
                    $pdo->prepare("INSERT INTO pinjam (buku_id, anggota_id, tgl_pinjam, status) VALUES (?, ?, CURDATE(), 'dipinjam')")
                        ->execute([$buku_id, $anggota_id]);
                    $pdo->prepare("UPDATE buku SET stok = stok - 1 WHERE id = ? AND stok > 0")
                        ->execute([$buku_id]);
                    $pdo->commit();
                    $pesan = 'Successfully borrowed "' . $buku['judul'] . '"! Check the My Loans menu.';
                    $pesanTipe = 'success';
                }
            }
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $pesan = 'An error occurred: ' . $e->getMessage();
            $pesanTipe = 'error';
        }
    }
}

// Ambil data rak + buku + status stok
$shelves = [];
$pastelColors = ['#d2bfc8','#f6e1e5','#d9c7cf','#dbe0ce','#eae0b9','#dfd0d7','#dfd0d7','#dfd0d7','#ebe1bc','#dbe0ce','#dfd0d7','#f4d9df','#e4dcc2'];
$kategoriList = $pdo->query("SELECT * FROM kategori ORDER BY id")->fetchAll();

// Ambil ID buku yang sudah dikonfirmasi rusak (hilang dari rak)
try {
    $rusakConfirmed = $pdo->query("SELECT DISTINCT buku_id FROM damaged_books WHERE status IN ('confirmed','dikonfirmasi')")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $rusakConfirmed = [];
}

// Ambil ID buku yang dilaporkan rusak (pending - tetap tampil dengan badge rusak)
try {
    $rusakPending = $pdo->query("SELECT DISTINCT buku_id FROM damaged_books WHERE status = 'pending'")->fetchAll(PDO::FETCH_COLUMN);
} catch (Exception $e) {
    $rusakPending = [];
}

// Penanda buku yang pernah dipinjam / sudah dibaca user
$pernahIds = [];
$sudahBacaIds = [];
if ($anggota_id) {
    try {
        $q = $pdo->prepare("SELECT DISTINCT buku_id FROM pinjam WHERE anggota_id = ?");
        $q->execute([$anggota_id]);
        $pernahIds = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
    } catch (Exception $e) {}
    try {
        $q = $pdo->prepare("SELECT buku_id FROM sudah_dibaca WHERE anggota_id = ?");
        $q->execute([$anggota_id]);
        $sudahBacaIds = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
    } catch (Exception $e) {}
}

foreach ($kategoriList as $kat) {
    $stmt = $pdo->prepare("SELECT * FROM buku WHERE kategori_id = ? ORDER BY id DESC");
    $stmt->execute([$kat['id']]);
    $booksFormatted = [];

    foreach ($stmt->fetchAll() as $b) {
        if (in_array($b['id'], $rusakConfirmed)) continue;

        $cekUser = $pdo->prepare("SELECT id FROM pinjam WHERE buku_id = ? AND anggota_id = ? AND status = 'dipinjam'");
        $cekUser->execute([$b['id'], $anggota_id]);
        $dipinjamUser = (bool)$cekUser->fetch();

        $tersedia = ((int)$b['stok']) > 0;
        $dilaporkan_rusak = in_array($b['id'], $rusakPending);

        $booksFormatted[] = [
            'id'               => (int)$b['id'],
            'title'            => $b['judul'],
            'pengarang'        => $b['pengarang'] ?? '',
            'tahun'            => $b['tahun'] ?? '',
            'stok'             => (int)$b['stok'],
            'tersedia'         => $tersedia,
            'dipinjam_user'    => $dipinjamUser,
            'dilaporkan_rusak' => $dilaporkan_rusak,
            'pernah'           => in_array((int)$b['id'], $pernahIds, true),
            'sudah_baca'       => in_array((int)$b['id'], $sudahBacaIds, true),
            'color'            => $pastelColors[$b['id'] % count($pastelColors)],
            'sinopsis'         => $b['sinopsis'] ?? '',
            'cover_url'        => !empty($b['cover_image']) ? '../uploads/covers/' . $b['cover_image'] : '',
        ];
    }

    $shelves[] = [
        'id'    => (int)$kat['id'],
        'genre' => $kat['nama'],
        'books' => $booksFormatted
    ];
}

$totalBooks    = array_sum(array_map(fn($s) => count($s['books']), $shelves));
$totalTersedia = array_sum(array_map(fn($s) => count(array_filter($s['books'], fn($b) => $b['tersedia'])), $shelves));
$totalDipinjam = $totalBooks - $totalTersedia;

require_once '../includes/header_user.php';
?>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;600;700&family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
<style>
:root{--wd:#3e1627;--wm:#61263f;--ws:#876844;--sbg:#efe6c4;--td:#311120;--tm:#61263f;--sh:rgba(62,22,39,.35);}
.bw{padding:0 0 40px}

/* SEARCH & SHELF LOCATOR */
.shelf-search-box{background:#ffffff;border:1.5px solid #e6dcc2;border-radius:14px;padding:14px 16px;margin-bottom:16px;box-shadow:0 4px 16px rgba(62,22,39,.06)}
.shelf-search-row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}
.shelf-search-input{flex:1;min-width:220px;padding:10px 14px;border:1.5px solid #dfd3b8;border-radius:10px;font-size:.9rem;font-family:'Lato',sans-serif;color:var(--td);background:#fcfaf4;transition:.18s}
.shelf-search-input:focus{outline:none;border-color:var(--wm);background:#ffffff;box-shadow:0 0 0 3px rgba(97,38,63,.1)}
.shelf-search-clear{padding:9px 14px;border:none;border-radius:10px;background:#f3ece0;color:var(--tm);font-weight:700;font-size:.82rem;cursor:pointer;display:none}
.shelf-search-clear.show{display:inline-block}
.search-results-panel{margin-top:12px;display:none;flex-direction:column;gap:8px;max-height:270px;overflow-y:auto;padding-right:2px}
.search-results-panel.show{display:flex}
.sr-item{display:flex;justify-content:space-between;align-items:center;gap:12px;background:#faf6eb;border:1px solid #e7dec5;border-radius:10px;padding:10px 14px;flex-wrap:wrap}
.sr-title{font-weight:700;color:var(--wd);font-size:.92rem}
.sr-loc{display:inline-flex;align-items:center;gap:6px;margin-top:5px;background:#efe6c4;color:#5b3d22;border:1px solid #d5c18d;padding:3px 11px;border-radius:20px;font-size:.76rem;font-weight:700;flex-wrap:wrap}
.sr-go{padding:7px 14px;border:none;border-radius:8px;background:var(--wm);color:#ffffff;font-size:.78rem;font-weight:700;cursor:pointer;white-space:nowrap;transition:.18s}
.sr-go:hover{background:var(--wd);transform:translateY(-1px)}
.book.search-highlight{outline:3px solid #f7d060;box-shadow:0 0 0 4px rgba(247,208,96,.6),0 -10px 24px rgba(0,0,0,.38)!important;transform:translateY(-15px) scale(1.07)!important;z-index:25!important}

.sbar{display:flex;gap:10px;padding:10px 16px;background:rgba(134,35,59,.08);border-radius:8px;margin-bottom:14px;flex-wrap:wrap;align-items:center}
.si{font-size:.85rem;color:var(--tm);padding:5px 12px;border-radius:20px;cursor:pointer;transition:.18s;border:1px solid transparent;user-select:none}.si strong{color:var(--wd)}
.si:hover{background:rgba(255,255,255,.65);border-color:#d7c9a6}
.si.active{background:#ffffff;border-color:#61263f;box-shadow:0 2px 8px rgba(62,22,39,.12);font-weight:700}

.legend{display:flex;gap:8px;align-items:center;font-size:.78rem;color:var(--tm);margin-bottom:14px;flex-wrap:wrap}
.leg-item{display:flex;align-items:center;gap:5px;padding:4px 10px;border-radius:20px;cursor:pointer;transition:.18s;border:1px solid transparent;user-select:none}
.leg-item:hover{background:rgba(255,255,255,.7);border-color:#d7c9a6}
.leg-item.active{background:#ffffff;border-color:#61263f;box-shadow:0 2px 8px rgba(62,22,39,.12);font-weight:700}
.leg-dot{width:12px;height:12px;border-radius:3px;box-shadow:1px 0 3px rgba(0,0,0,.18)}
.leg-dot.tersedia{background:#d2bfc8}
.leg-dot.dipinjam{background:#b69ba7;opacity:.45;filter:grayscale(.8)}
.leg-dot.rusak{background:#c76276;opacity:.8}

.filter-status-bar{display:none;align-items:center;justify-content:space-between;gap:10px;background:#faf5e6;border:1.5px solid #d7c9a6;border-radius:10px;padding:8px 14px;margin-bottom:14px;font-size:.82rem;color:var(--wd)}
.filter-status-bar.show{display:flex}
.filter-reset-btn{border:0;background:var(--wm);color:#ffffff;font-size:.75rem;font-weight:700;padding:4px 12px;border-radius:14px;cursor:pointer}
.filter-reset-btn:hover{background:var(--wd)}

.bookcase.filter-on .book:not(.filter-match){opacity:.18!important;filter:grayscale(.85)!important;transform:none!important}
.bookcase.filter-on .book.filter-match{opacity:1!important;filter:none!important;box-shadow:0 0 0 2px #efe6c4,0 6px 16px rgba(0,0,0,.35)}

/* Buku dilaporkan rusak (pending) */
.book.dilaporkan-rusak{opacity:.6;filter:sepia(.6) hue-rotate(-10deg) brightness(.85);cursor:pointer}
.book.dilaporkan-rusak:hover{opacity:.75;transform:translateY(-6px)!important}
.book-badge-rusak{position:absolute;top:3px;left:50%;transform:translateX(-50%);background:rgba(173,54,81,.85);color:#ffffff;font-size:.4rem;font-weight:900;padding:1px 4px;border-radius:4px;letter-spacing:.4px;white-space:nowrap;z-index:10;text-transform:uppercase}

/* BOOKCASE */
.bookcase{background:var(--wd);border-radius:12px;padding:20px 18px 24px;box-shadow:0 8px 32px var(--sh),inset 0 2px 8px rgba(255,255,255,.07),inset 0 -4px 12px rgba(0,0,0,.25);position:relative}
.bookcase::before{content:'';position:absolute;inset:0;border-radius:12px;background:repeating-linear-gradient(92deg,transparent,transparent 60px,rgba(255,255,255,.025) 60px,rgba(255,255,255,.025) 62px);pointer-events:none}
.shelf-row{margin-bottom:18px}
.shelf-header{display:flex;align-items:center;gap:8px;margin-bottom:6px;padding:0 4px}
.genre-label{background:rgba(255,255,255,.18);color:#f0e7eb;font-family:'Playfair Display',serif;font-size:.82rem;font-weight:600;padding:3px 14px;border-radius:20px;letter-spacing:.5px;border:1px solid rgba(255,255,255,.25)}
.plank{background:var(--sbg);border-radius:6px 6px 0 0;padding:10px 12px 0;min-height:120px;display:flex;align-items:flex-end;gap:4px;overflow-x:auto;scrollbar-width:thin;scrollbar-color:var(--wm) transparent;position:relative;flex-wrap:nowrap}
.plank::after{content:'';position:absolute;bottom:0;left:0;right:0;height:3px;background:linear-gradient(90deg,var(--wm),var(--ws),var(--wm));border-radius:0 0 4px 4px;pointer-events:none}
.rail{height:18px;background:linear-gradient(180deg,var(--wm) 0%,var(--wd) 100%);border-radius:0 0 6px 6px;box-shadow:0 4px 10px rgba(0,0,0,.3)}
.empty-msg{color:rgba(134,35,59,.4);font-size:.82rem;font-style:italic;padding:20px 10px;align-self:center;white-space:nowrap}

/* BOOK SPINE */
.book{width:40px;min-width:34px;height:110px;border-radius:3px 3px 0 0;display:flex;align-items:center;justify-content:center;cursor:pointer;position:relative;flex-shrink:0;box-shadow:2px 0 6px rgba(0,0,0,.18),inset 1px 0 3px rgba(255,255,255,.4);transform-origin:bottom center;transition:transform .18s cubic-bezier(.22,.68,0,1.3),box-shadow .18s,opacity .18s;will-change:transform;touch-action:manipulation;overflow:hidden}
.book:hover{transform:translateY(-10px);box-shadow:3px -4px 16px rgba(0,0,0,.22),inset 1px 0 3px rgba(255,255,255,.4);z-index:5}
.book.habis{opacity:.32;filter:grayscale(.85) brightness(.8);cursor:pointer;transform:rotate(-2deg)!important;}
.book.habis:hover{transform:rotate(-2deg) translateY(-4px)!important;opacity:.4}
.book.dipinjam-saya{opacity:.5;filter:sepia(.5) brightness(.75);cursor:pointer}
.book.dipinjam-saya:hover{opacity:.65;transform:translateY(-6px)!important}
.book.pulling{animation:bookPull .62s cubic-bezier(.25,.46,.45,.94) forwards;z-index:50!important;pointer-events:none}
@keyframes bookPull{0%{transform:translateY(0) rotate(0deg) scale(1)}18%{transform:translateY(-8px) rotate(-4deg) scale(1.04)}55%{transform:translateY(-46px) rotate(-2deg) scale(1.08)}100%{transform:translateY(-130px) rotate(0deg) scale(1.07);opacity:.7}}
.book.lean-left{transform:translateX(-3px) rotate(-1.5deg);transition:transform .35s ease}
.book.lean-right{transform:translateX(3px) rotate(1.5deg);transition:transform .35s ease}
.book-cover-img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:3px 3px 0 0}
.book-title{writing-mode:vertical-lr;text-orientation:mixed;transform:rotate(0deg);font-size:.68rem;font-weight:700;color:rgba(80,18,33,.8);line-height:1.2;padding:6px 3px;text-align:center;word-break:break-word;max-height:100%;overflow:hidden;font-family:'Lato',sans-serif;letter-spacing:.3px;position:relative;z-index:1}
.book-cover-img+.book-title{color:rgba(255,255,255,.9);text-shadow:0 1px 3px rgba(0,0,0,.7)}
.book-badge{position:absolute;top:3px;left:50%;transform:translateX(-50%);background:rgba(80,18,33,.75);color:#ffffff;font-size:.44rem;font-weight:900;padding:1px 5px;border-radius:4px;letter-spacing:.5px;white-space:nowrap;z-index:10;text-transform:uppercase}

/* DUST & RIPPLE */
.dust-p{position:absolute;width:4px;height:4px;border-radius:50%;background:rgba(164,138,96,.55);pointer-events:none;z-index:99;animation:dustF .7s ease-out forwards}
@keyframes dustF{0%{transform:translate(0,0) scale(1);opacity:.7}100%{transform:translate(var(--dx),var(--dy)) scale(0);opacity:0}}
.tap-rip{position:absolute;border-radius:50%;background:rgba(255,255,255,.5);pointer-events:none;animation:ripO .4s ease-out forwards;transform:scale(0);z-index:10}
@keyframes ripO{to{transform:scale(3.5);opacity:0}}

/* COVER MODAL */
.co{display:none;position:fixed;inset:0;background:rgba(43,27,36,.75);z-index:300;align-items:center;justify-content:center;backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);padding:16px}
.co.active{display:flex}
.cc{background:#ffffff;border-radius:20px;width:min(520px,96vw);max-height:94vh;overflow-y:auto;overflow-x:hidden;box-shadow:0 30px 80px rgba(0,0,0,.45);animation:cIn .35s cubic-bezier(.34,1.56,.64,1) forwards;position:relative}
@keyframes cIn{from{transform:scale(.7) translateY(40px);opacity:0}to{transform:scale(1) translateY(0);opacity:1}}
.ci{padding:18px 22px 20px}
.ci h3{font-family:'Playfair Display',serif;font-size:1.15rem;color:var(--wd);margin-bottom:4px}
.c-tag{display:inline-block;background:#f0e8ec;color:var(--tm);font-size:.72rem;font-weight:700;padding:2px 10px;border-radius:20px;margin-bottom:10px}
.c-meta{font-size:.83rem;color:var(--tm);margin-bottom:12px;line-height:1.8}
.c-meta span{display:inline-block;margin-right:16px}
.c-meta strong{color:var(--td)}

/* BUKU TERBUKA */
.ob-stage{--bw:clamp(128px,37vw,205px);position:relative;display:flex;flex-direction:column;align-items:center;padding:36px 12px 20px;background:radial-gradient(ellipse at 50% 0%,#f1e8c8 0%,#dfd5b8 70%,#d4c7a4 100%);overflow:hidden}
.ob-wrap{animation:obIn .55s cubic-bezier(.22,1.2,.4,1) both}
@keyframes obIn{from{transform:translateY(26px) scale(.82)}to{transform:none}}
.ob-slide{position:relative;width:var(--bw);height:calc(var(--bw)*1.4);perspective:1500px;transition:transform 1.05s cubic-bezier(.5,0,.2,1)}
.ob-slide.open{transform:translateX(calc(var(--bw)/2))}
.ob-slide::after{content:'';position:absolute;left:4%;width:92%;bottom:-18px;height:16px;background:radial-gradient(ellipse at center,rgba(62,22,39,.4),transparent 70%);transition:left 1.05s cubic-bezier(.5,0,.2,1),width 1.05s cubic-bezier(.5,0,.2,1);pointer-events:none}
.ob-slide.open::after{left:-96%;width:192%}
.ob-book{position:relative;width:100%;height:100%;transform-style:preserve-3d;transform:rotateX(4deg) rotateY(-24deg);transition:transform 1.05s cubic-bezier(.5,0,.2,1);cursor:pointer;outline:none}
.ob-slide.open .ob-book{transform:rotateX(0) rotateY(0)}
.ob-book:focus-visible{outline:3px solid rgba(135,104,68,.75);outline-offset:8px;border-radius:6px}
.ob-pages{position:absolute;inset:0;transform-style:preserve-3d;visibility:hidden;transition:visibility 0s linear 1s}
.ob-slide.open .ob-pages{visibility:visible;transition-delay:0s}
.ob-leaf{position:absolute;inset:0;transform-origin:left center;transform-style:preserve-3d;transform:rotateY(0deg);translate:0 0 var(--zu);transition:transform .8s cubic-bezier(.5,0,.2,1),translate 0s linear .4s;cursor:pointer}
.ob-leaf.flipped{transform:rotateY(-180deg);translate:0 0 var(--zf)}
.ob-face{position:absolute;inset:0;backface-visibility:hidden;-webkit-backface-visibility:hidden;display:flex;flex-direction:column;overflow:hidden}
.ob-face.r,.ob-base{border-radius:2px 8px 8px 2px;background:linear-gradient(90deg,#dbd1b1 0,#f3eede 11%,#f3eede 100%);padding:calc(var(--bw)*.09) calc(var(--bw)*.07) calc(var(--bw)*.05) calc(var(--bw)*.15);box-shadow:inset -2px 0 0 #e4dbc1}
.ob-face.l{transform:rotateY(180deg);border-radius:8px 2px 2px 8px;background:linear-gradient(270deg,#dbd1b1 0,#f3eede 11%,#f3eede 100%);padding:calc(var(--bw)*.09) calc(var(--bw)*.15) calc(var(--bw)*.05) calc(var(--bw)*.07);box-shadow:inset 2px 0 0 #e4dbc1}
.ob-base{position:absolute;inset:0;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 10px 24px rgba(62,22,39,.35),inset -2px 0 0 #e4dbc1,3px 0 0 #ece2be,5px 0 0 #dbd0b0;cursor:default}
.ob-end{margin:auto;color:var(--ws);font-size:1.4rem;opacity:.6}
.ob-syn-h{font-family:'Playfair Display',serif;font-weight:700;font-size:.85rem;color:var(--wd);margin-bottom:7px;padding-bottom:6px;border-bottom:1px solid rgba(62,22,39,.22);flex:0 0 auto;white-space:nowrap}
.ob-syn{flex:1;min-height:0;overflow-y:auto;font-family:'Lato',sans-serif;font-size:.74rem;line-height:1.62;color:#42172a;white-space:pre-line;word-break:break-word;padding:0 2px 0 0;scrollbar-width:thin;scrollbar-color:#beac81 transparent;-webkit-overflow-scrolling:touch;overscroll-behavior:contain}
.ob-syn.kosong{font-style:italic;color:#987a52}
.ob-pn{flex:0 0 auto;text-align:center;font-family:'Lato',sans-serif;font-size:.62rem;color:#987a52;letter-spacing:.5px;padding-top:4px;min-height:16px}
.ob-nav{display:flex;align-items:center;justify-content:center;gap:10px;margin-top:26px;flex-wrap:wrap}
.ob-nav .ob-toggle{margin-top:0}
.ob-arrow{border:none;border-radius:50%;width:34px;height:34px;font-size:1.1rem;line-height:1;cursor:pointer;background:#ffffff;color:var(--wm);box-shadow:0 3px 10px rgba(62,22,39,.22);transition:background .2s,transform .2s,opacity .2s}
.ob-arrow:hover:not(:disabled){background:#f3edf0;transform:translateY(-1px)}
.ob-arrow:disabled{opacity:.35;cursor:default}
.ob-arrow[hidden]{display:none}
.ob-ind{font-family:'Lato',sans-serif;font-size:.72rem;font-weight:700;color:var(--tm);margin-top:10px;text-align:center}
.ob-ind[hidden]{display:none}
.ob-cover{position:absolute;inset:0;transform-origin:left center;transform-style:preserve-3d;transition:transform 1.05s cubic-bezier(.5,0,.2,1)}
.ob-slide.open .ob-cover{transform:rotateY(-180deg)}
.ob-front,.ob-inside{position:absolute;inset:0;backface-visibility:hidden;-webkit-backface-visibility:hidden;overflow:hidden}
.ob-front{border-radius:3px 9px 9px 3px;box-shadow:5px 6px 20px rgba(0,0,0,.32),inset -3px 0 8px rgba(0,0,0,.12);display:flex;align-items:center;justify-content:center;padding:12px 10px}
.ob-front::before{content:'';position:absolute;top:0;bottom:0;left:0;width:9%;background:rgba(0,0,0,.14);border-right:1px solid rgba(255,255,255,.2);z-index:2}
.ob-front::after{content:'';position:absolute;inset:0;background:linear-gradient(135deg,rgba(255,255,255,.24) 0%,transparent 60%);pointer-events:none;z-index:2}
.ob-front.habis-3d{filter:grayscale(.8) brightness(.75)}
.ob-img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.ob-ft{position:relative;z-index:1;text-align:center;font-family:'Playfair Display',serif;font-size:.95rem;font-weight:700;line-height:1.3;color:rgba(43,27,36,.88);word-break:break-word;padding-left:8%}
.ob-inside{transform:rotateY(180deg);border-radius:9px 2px 2px 9px;background:linear-gradient(270deg,#dbd1b1 0,#f3eede 11%,#f3eede 100%);display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;gap:6px;padding:14px calc(var(--bw)*.15) 14px calc(var(--bw)*.08)}
.ob-in-genre{font-family:'Lato',sans-serif;font-size:.68rem;font-weight:700;color:var(--tm);background:#e7dfc7;border-radius:20px;padding:2px 10px}
.ob-in-title{font-family:'Playfair Display',serif;font-size:.98rem;font-weight:700;line-height:1.3;color:var(--wd);word-break:break-word}
.ob-in-meta{font-family:'Lato',sans-serif;font-size:.72rem;line-height:1.5;color:var(--tm);word-break:break-word}
.ob-toggle{margin-top:26px;border:none;border-radius:20px;padding:8px 20px;font-family:'Lato',sans-serif;font-weight:700;font-size:.82rem;cursor:pointer;background:var(--wm);color:#ffffff;transition:background .2s,transform .2s;box-shadow:0 3px 10px rgba(62,22,39,.25)}
.ob-toggle:hover{background:var(--wd);transform:translateY(-1px)}
.ob-reset,.ob-reset *,.ob-reset *::after,.ob-pages.ob-reset,.ob-pages.ob-reset *{transition:none!important}
@media (prefers-reduced-motion:reduce){.ob-wrap{animation:none}.ob-slide,.ob-slide::after,.ob-book,.ob-cover,.ob-leaf{transition-duration:.01s!important}}

/* Status badge di modal */
.status-badge{display:inline-flex;align-items:center;gap:6px;padding:5px 14px;border-radius:20px;font-size:.8rem;font-weight:700;margin-bottom:14px}
.status-tersedia{background:#eceee3;color:#646b51;border:1px solid #c4cab3}
.status-habis{background:#faedf0;color:#ad3651;border:1px solid #f2d3da}
.status-saya{background:#f3edde;color:#a08148;border:1px solid #d7c48d}
.status-dot{width:8px;height:8px;border-radius:50%}
.status-tersedia .status-dot{background:#646b51}
.status-habis .status-dot{background:#ad3651}
.status-saya .status-dot{background:#a08148}
.car{display:flex;gap:8px;flex-wrap:wrap}
.cb{flex:1;padding:10px 12px;border:none;border-radius:10px;font-family:'Lato',sans-serif;font-weight:700;font-size:.85rem;cursor:pointer;transition:.2s;min-width:110px}
.cb-pinjam{background:#f3edf0;color:#614755}.cb-pinjam:hover{background:#e7dbe0;transform:translateY(-1px)}
.cb-habis{background:#f2eddc;color:#b69ba7;cursor:not-allowed}

/* Penanda & ulasan */
.book-seen{position:absolute;bottom:5px;left:50%;transform:translateX(-50%);background:#646b51;color:#ffffff;font-size:.55rem;font-weight:900;width:15px;height:15px;border-radius:50%;display:flex;align-items:center;justify-content:center;z-index:10;box-shadow:0 1px 3px rgba(0,0,0,.3);line-height:1}
.book-seen.pinjam{background:#ffffff;color:#3e1627;font-size:.6rem}
.mk-wrap{display:flex;gap:6px;flex-wrap:wrap;margin:-4px 0 12px}
.mk{display:inline-flex;align-items:center;gap:5px;padding:3px 11px;border-radius:20px;font-size:.73rem;font-weight:700}
.mk-read{background:#eceee3;color:#646b51;border:1px solid #c4cab3}
.mk-loan{background:#f3edf0;color:#614755;border:1px solid #e6d9df}
.mk-want{background:#efe6c4;color:#61263f;border:1px solid #d8cdab}
.rv-sum{display:flex;gap:16px;align-items:center;background:#f5f1e3;border-radius:12px;padding:12px 14px;margin:0 0 12px}
.rv-avg{text-align:center;min-width:64px}
.rv-avg .n{font-size:1.9rem;font-weight:800;color:var(--wd);line-height:1}
.rv-stars{color:#9f8047;letter-spacing:1px;font-size:.9rem}
.rv-avg .c{font-size:.7rem;color:#a78895;margin-top:2px}
.rv-bars{flex:1}
.rv-bar{display:flex;align-items:center;gap:6px;font-size:.66rem;color:#a78895;line-height:1.5}
.rv-bar .t{flex:1;height:5px;background:#e6dec5;border-radius:3px;overflow:hidden}
.rv-bar .f{height:100%;background:#9f8047;border-radius:3px}
.rv-h{font-family:'Playfair Display',serif;font-size:.95rem;color:var(--wd);margin:14px 0 8px;font-weight:700}
.rv-list{max-height:210px;overflow-y:auto;display:flex;flex-direction:column;gap:8px;padding-right:2px}
.rv-item{background:#ffffff;border:1px solid #ece5d0;border-radius:10px;padding:9px 12px;font-size:.8rem}
.rv-item.saya{border-color:#beac81;background:#f7f3e7}
.rv-item .top{display:flex;justify-content:space-between;gap:8px;margin-bottom:2px}
.rv-item .who{font-weight:700;color:var(--td)}
.rv-item .dt{color:#b69ba7;font-size:.68rem}
.rv-item .tx{color:#634957;line-height:1.45;word-break:break-word;white-space:pre-line}
.rv-empty,.rv-load,.rv-note{font-size:.8rem;color:#a78895;text-align:center;padding:10px 4px}
.rv-note{background:#f2eddd;border-radius:10px;color:#61263f}
.rv-form{border-top:1px dashed #e2d9bd;margin-top:12px;padding-top:12px}
.rv-pick{display:flex;gap:2px;margin-bottom:8px}
.rv-pick button{background:none;border:none;font-size:1.6rem;line-height:1;cursor:pointer;color:#e0d1d8;padding:0 2px;transition:.12s}
.rv-pick button.on{color:#9f8047}
.rv-pick button:hover{transform:scale(1.15)}
.rv-form textarea{width:100%;border:1.5px solid #e2d9bd;border-radius:10px;padding:8px 10px;font-size:.82rem;font-family:'Lato',sans-serif;resize:vertical;min-height:62px}
.rv-form textarea:focus{outline:none;border-color:var(--ws)}
.rv-btns{display:flex;gap:8px;margin-top:8px}
.rv-btns button{flex:1;padding:8px 10px;border:none;border-radius:9px;font-weight:700;font-size:.82rem;cursor:pointer;font-family:'Lato',sans-serif}
.rv-send{background:var(--wm);color:#ffffff}.rv-send:hover{background:var(--wd)}
.rv-del{background:#faedf0;color:#ad3651;flex:0 0 auto!important}
.rv-readbar{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-top:12px}
.rv-read{flex:1;padding:9px 12px;border:none;border-radius:10px;background:#eceee3;color:#646b51;font-weight:700;font-size:.82rem;cursor:pointer;font-family:'Lato',sans-serif}
.rv-read:hover{background:#dbdfcd}
.rv-readok{flex:1;font-size:.8rem;font-weight:700;color:#646b51}
.rv-unread{background:none;border:none;color:#a78895;font-size:.74rem;text-decoration:underline;cursor:pointer}
.rv-send:disabled{opacity:.6;cursor:wait}
.cb-cls{background:#f0e8ec;color:var(--tm)}.cb-cls:hover{background:#e2d4db}
.cb-rusak{background:#faedf0;color:#ad3651}.cb-rusak:hover{background:#f2d3da;transform:translateY(-1px)}
.cx{position:absolute;top:10px;right:12px;background:rgba(255,255,255,.6);border:none;border-radius:50%;width:30px;height:30px;font-size:.9rem;cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--td);transition:.2s;z-index:10}.cx:hover{background:#ffffff}

/* Toast */
.toast-msg{position:fixed;bottom:24px;right:24px;padding:12px 20px;border-radius:12px;font-size:.85rem;font-family:'Lato',sans-serif;font-weight:600;z-index:999;opacity:0;transform:translateY(12px);transition:.3s;pointer-events:none;max-width:320px}
.toast-msg.show{opacity:1;transform:translateY(0)}
.toast-msg.ok{background:#646b51;color:#ffffff}
.toast-msg.err{background:#ad3651;color:#ffffff}
</style>

<?php if ($pesan): ?>
<div class="alert alert-<?= $pesanTipe === 'success' ? 'success' : 'danger' ?> mb-3">
  <?= htmlspecialchars($pesan) ?>
</div>
<?php endif; ?>

<div class="bw">
  <div class="sbar">
    <div class="si active" data-filter="all" onclick="toggleShelfFilter('all')">Total Books: <strong><?= $totalBooks ?></strong></div>
    <div class="si" data-filter="available" onclick="toggleShelfFilter('available')">Available: <strong style="color:#646b51"><?= $totalTersedia ?></strong></div>
    <div class="si" data-filter="borrowed" onclick="toggleShelfFilter('borrowed')">Borrowed: <strong style="color:#ad3651"><?= $totalDipinjam ?></strong></div>
  </div>

  <div class="legend">
    <div class="leg-item" data-filter="available" onclick="toggleShelfFilter('available')"><div class="leg-dot tersedia"></div> Available</div>
    <div class="leg-item" data-filter="borrowed" onclick="toggleShelfFilter('borrowed')"><div class="leg-dot dipinjam"></div> Currently Borrowed</div>
    <div class="leg-item" data-filter="damaged" onclick="toggleShelfFilter('damaged')"><div class="leg-dot rusak"></div> Reported Damaged</div>
    <div class="leg-item" data-filter="read" onclick="toggleShelfFilter('read')"><span class="book-seen" style="position:static;transform:none">✓</span> Already read</div>
    <div class="leg-item" data-filter="previously" onclick="toggleShelfFilter('previously')"><span class="book-seen pinjam" style="position:static;transform:none">&bull;</span> Previously borrowed</div>
    <span style="color:#c7b0ba">· Click a filter above or click a book to open it</span>
  </div>

  <div class="filter-status-bar" id="filterStatusBar">
    <span id="filterStatusText"></span>
    <button type="button" class="filter-reset-btn" onclick="resetShelfFilter()">Show All Books</button>
  </div>

  <?php include __DIR__ . '/../includes/shelf_search.php'; ?>

  <div class="bookcase">
    <?php foreach ($shelves as $shelfIdx => $shelf): ?>
    <div class="shelf-row" id="shelf-row-<?= $shelf['id'] ?>">
      <div class="shelf-header">
        <span class="genre-label">Rak <?= $shelfIdx + 1 ?> · <?= htmlspecialchars($shelf['genre']) ?></span>
      </div>
      <div class="plank">
        <?php if (empty($shelf['books'])): ?>
          <div class="empty-msg">The shelf is still empty.</div>
        <?php endif; ?>
        <?php foreach ($shelf['books'] as $bookIdx => $book): ?>
        <?php
          $extraClass = '';
          if ($book['dipinjam_user']) $extraClass = 'dipinjam-saya';
          elseif ($book['dilaporkan_rusak']) $extraClass = 'dilaporkan-rusak';
          elseif (!$book['tersedia']) $extraClass = 'habis';
        ?>
        <div class="book <?= $extraClass ?>"
          style="background-color:<?= htmlspecialchars($book['color']) ?>;"
          data-id="<?= $book['id'] ?>"
          data-shelf-no="<?= $shelfIdx + 1 ?>"
          data-shelf-pos="<?= $bookIdx + 1 ?>"
          data-title="<?= htmlspecialchars($book['title'], ENT_QUOTES) ?>"
          data-pengarang="<?= htmlspecialchars($book['pengarang'], ENT_QUOTES) ?>"
          data-tahun="<?= htmlspecialchars($book['tahun'], ENT_QUOTES) ?>"
          data-genre="<?= htmlspecialchars($shelf['genre'], ENT_QUOTES) ?>"
          data-color="<?= htmlspecialchars($book['color']) ?>"
          data-cover="<?= htmlspecialchars($book['cover_url'], ENT_QUOTES) ?>"
          data-sinopsis="<?= htmlspecialchars($book['sinopsis'], ENT_QUOTES) ?>"
          data-tersedia="<?= $book['tersedia'] ? '1' : '0' ?>"
          data-dipinjam-saya="<?= $book['dipinjam_user'] ? '1' : '0' ?>"
          data-rusak="<?= $book['dilaporkan_rusak'] ? '1' : '0' ?>"
          data-stok="<?= $book['stok'] ?>"
          data-pernah="<?= $book['pernah'] ? '1' : '0' ?>"
          data-sudah-baca="<?= $book['sudah_baca'] ? '1' : '0' ?>"
          onclick="handleBookClick(event,this)"
          ontouchstart="handleBookTouch(event,this)">
          <?php if ($book['cover_url']): ?>
            <img class="book-cover-img" src="<?= htmlspecialchars($book['cover_url']) ?>" alt="">
          <?php endif; ?>
          <span class="book-title"><?= htmlspecialchars($book['title']) ?></span>
          <?php if ($book['dilaporkan_rusak']): ?>
            <span class="book-badge" style="background:rgba(173,54,81,.85);">DAMAGED</span>
          <?php elseif (!$book['tersedia']): ?>
            <span class="book-badge">Sold out</span>
          <?php elseif ($book['dipinjam_user']): ?>
            <span class="book-badge" style="background:rgba(129,101,58,.8)">You</span>
          <?php endif; ?>
          <?php if ($book['sudah_baca']): ?>
            <span class="book-seen" title="You have read this">✓</span>
          <?php elseif ($book['pernah']): ?>
            <span class="book-seen pinjam" title="You have borrowed this before">&bull;</span>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
      <div class="rail"></div>
    </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- COVER / DETAIL MODAL -->
<div class="co" id="coverModal">
  <div class="cc" id="coverCard">
    <button class="cx" onclick="closeCover()">&#x2715;</button>
    <div class="ob-stage" id="obStage">
      <div class="ob-wrap" id="obWrap">
        <div class="ob-slide" id="obSlide">
          <div class="ob-book" id="obBook" role="button" tabindex="0" aria-expanded="false" aria-label="Open the book to read the synopsis">
            <div class="ob-pages" id="obPages"></div>
            <div class="ob-cover">
              <div class="ob-front" id="obFront">
                <img class="ob-img" id="obImg" src="" alt="" style="display:none" onerror="this.style.display='none';document.getElementById('obFt').style.display=''">
                <div class="ob-ft" id="obFt"></div>
              </div>
              <div class="ob-inside">
                <div class="ob-in-genre" id="obInGenre"></div>
                <div class="ob-in-title" id="obInTitle"></div>
                <div class="ob-in-meta" id="obInMeta"></div>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="ob-nav">
        <button type="button" class="ob-arrow" id="obPrev" aria-label="Previous page" hidden>‹</button>
        <button type="button" class="ob-toggle" id="obToggle">Open book</button>
        <button type="button" class="ob-arrow" id="obNext" aria-label="Next page" hidden>›</button>
      </div>
      <div class="ob-ind" id="obInd" hidden></div>
    </div>
    <div class="ci">
      <h3 id="ciTitle"></h3>
      <div class="c-tag" id="ciGenre"></div>
      <div id="ciStatusBadge"></div>
      <div id="ciMarks"></div>
      <div class="c-meta">
        <span>Author: <strong id="ciAuthor">—</strong></span><br>
        <span>Publication Year: <strong id="ciTahun">—</strong></span>
      </div>
      <div class="car" id="ciActions"></div>
      <div id="ciExtra"></div>
    </div>
  </div>
</div>

<!-- Overlay animasi redirect ke request pinjam -->
<div id="redirectOverlay" style="display:none;position:fixed;inset:0;z-index:9999;background:rgba(38,24,32,.85);backdrop-filter:blur(8px);align-items:center;justify-content:center;flex-direction:column;">
  <div style="color:#ffffff;font-family:'Playfair Display',serif;font-size:1.3rem;font-weight:700;margin-bottom:8px;" id="redirectTitle">Sending request...</div>
  <div style="color:rgba(255,255,255,.65);font-size:.88rem;margin-bottom:28px;">You will be redirected to the Borrow Request page</div>
  <div style="display:flex;gap:8px;" id="redirectSparkles"></div>
</div>
<style>
@keyframes sparkleFloat{0%{opacity:1;transform:translateY(0) scale(1)}100%{opacity:0;transform:translateY(-60px) scale(.4)}}
</style>

<div class="toast-msg" id="toastMsg"></div>

<script>
const esc = t => String(t == null ? '' : t).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const starStr = n => '★'.repeat(Math.round(n)) + '☆'.repeat(5 - Math.round(n));

// ── FILTER RAK BERDASARKAN TOMBOL STATISTIK & LEGENDA ──
let activeShelfFilter = 'all';

function toggleShelfFilter(type) {
  if (type === 'all' || activeShelfFilter === type) {
    resetShelfFilter();
    return;
  }
  activeShelfFilter = type;

  document.querySelectorAll('.si, .leg-item').forEach(el => {
    el.classList.toggle('active', el.dataset.filter === type);
  });

  const bookcase = document.querySelector('.bookcase');
  const books = Array.from(document.querySelectorAll('.bookcase .book'));
  bookcase.classList.add('filter-on');

  let matchCount = 0;
  books.forEach(el => {
    let matched = false;
    if (type === 'available') {
      matched = el.dataset.tersedia === '1';
    } else if (type === 'borrowed') {
      matched = el.dataset.tersedia !== '1';
    } else if (type === 'damaged') {
      matched = el.dataset.rusak === '1';
    } else if (type === 'read') {
      matched = el.dataset.sudahBaca === '1';
    } else if (type === 'previously') {
      matched = el.dataset.pernah === '1';
    }
    el.classList.toggle('filter-match', matched);
    if (matched) matchCount++;
  });

  const labels = {
    available: 'Available Books',
    borrowed: 'Currently Borrowed Books',
    damaged: 'Reported Damaged Books',
    read: 'Already Read Books',
    previously: 'Previously Borrowed Books'
  };

  const bar = document.getElementById('filterStatusBar');
  document.getElementById('filterStatusText').innerHTML =
    `Showing <strong>${matchCount}</strong> ${labels[type] || 'books'}`;
  bar.classList.add('show');
}

function resetShelfFilter() {
  activeShelfFilter = 'all';
  document.querySelectorAll('.si, .leg-item').forEach(el => {
    el.classList.toggle('active', el.dataset.filter === 'all');
  });
  const bookcase = document.querySelector('.bookcase');
  if (bookcase) bookcase.classList.remove('filter-on');
  document.querySelectorAll('.book.filter-match').forEach(el => el.classList.remove('filter-match'));
  document.getElementById('filterStatusBar').classList.remove('show');
}

// ── SEARCH BOOK & SHELF LOCATOR ──
function searchBookshelf() {
  const input = document.getElementById('shelfSearchInput');
  const clearBtn = document.getElementById('shelfSearchClear');
  const panel = document.getElementById('searchResultsPanel');
  if (!input || !clearBtn || !panel) return;
  const q = input.value.trim().toLowerCase();

  document.querySelectorAll('.book.search-highlight').forEach(b => b.classList.remove('search-highlight'));

  if (!q) {
    clearBtn.classList.remove('show');
    panel.classList.remove('show');
    panel.innerHTML = '';
    return;
  }

  clearBtn.classList.add('show');
  const allBooks = Array.from(document.querySelectorAll('.bookcase .book'));
  const matches = allBooks.filter(el => {
    const t = (el.dataset.title || '').toLowerCase();
    const a = (el.dataset.pengarang || '').toLowerCase();
    const g = (el.dataset.genre || '').toLowerCase();
    return t.includes(q) || a.includes(q) || g.includes(q);
  });

  if (matches.length === 0) {
    panel.innerHTML = '<div style="font-size:.84rem;color:#997b89;padding:6px 4px;">Book not found on any shelf.</div>';
    panel.classList.add('show');
    return;
  }

  panel.innerHTML = matches.map(el => {
    const id = el.dataset.id;
    const title = esc(el.dataset.title);
    const author = esc(el.dataset.pengarang || 'Unknown author');
    const genre = esc(el.dataset.genre);
    const shelfNo = el.dataset.shelfNo;
    const shelfPos = el.dataset.shelfPos;

    let statusBadge = '<span style="color:#646b51;">• Available</span>';
    if (el.dataset.rusak === '1') {
      statusBadge = '<span style="color:#ad3651;">• Reported Damaged</span>';
    } else if (el.dataset.dipinjamSaya === '1') {
      statusBadge = '<span style="color:#a08148;">• Borrowed by You</span>';
    } else if (el.dataset.tersedia !== '1') {
      statusBadge = '<span style="color:#ad3651;">• Out of Stock</span>';
    }

    return `
      <div class="sr-item">
        <div>
          <div class="sr-title">${title} <small style="font-weight:400;color:#7a5b69;">— ${author}</small></div>
          <div class="sr-loc">📍 Lokasi: Rak ${shelfNo} (${genre}) • Buku ke-${shelfPos} dari kiri ${statusBadge}</div>
        </div>
        <button type="button" class="sr-go" onclick="locateBookOnShelf('${id}')">Tunjukkan di Rak</button>
      </div>
    `;
  }).join('');

  panel.classList.add('show');
}

function locateBookOnShelf(bukuId) {
  document.querySelectorAll('.book.search-highlight').forEach(b => b.classList.remove('search-highlight'));
  const target = document.querySelector('.bookcase .book[data-id="' + String(bukuId).replace(/[^0-9]/g, '') + '"]');
  if (!target) return;

  target.scrollIntoView({ behavior: 'smooth', block: 'center', inline: 'center' });
  target.classList.add('search-highlight');
  setTimeout(() => {
    target.classList.remove('search-highlight');
  }, 4500);
}

function clearBookshelfSearch() {
  const input = document.getElementById('shelfSearchInput');
  if (input) input.value = '';
  searchBookshelf();
}

// ── ANIMASI BUKU DI RAK ──
function shade(h,n){let r=parseInt(h.slice(1,3),16),g=parseInt(h.slice(3,5),16),b=parseInt(h.slice(5,7),16);r=Math.min(255,Math.max(0,r+n));g=Math.min(255,Math.max(0,g+n));b=Math.min(255,Math.max(0,b+n));return'#'+[r,g,b].map(x=>x.toString(16).padStart(2,'0')).join('');}
function spawnDust(el){const r=el.getBoundingClientRect(),cx=r.left+r.width/2,cy=r.top+10;for(let i=0;i<7;i++){const p=document.createElement('div');p.className='dust-p';const a=(Math.random()*180)-90,d=20+Math.random()*35,rad=a*Math.PI/180;p.style.setProperty('--dx',Math.sin(rad)*d+'px');p.style.setProperty('--dy',(-Math.abs(Math.cos(rad)*d))+'px');p.style.left=(cx+scrollX-2)+'px';p.style.top=(cy+scrollY-2)+'px';p.style.position='absolute';document.body.appendChild(p);setTimeout(()=>p.remove(),800);}}
function leanN(el){const p=el.previousElementSibling,n=el.nextElementSibling;if(p&&p.classList.contains('book')){p.classList.add('lean-left');setTimeout(()=>p.classList.remove('lean-left'),700);}if(n&&n.classList.contains('book')){n.classList.add('lean-right');setTimeout(()=>n.classList.remove('lean-right'),700);}}
function spawnRipple(el,cx,cy){const r=el.getBoundingClientRect(),rp=document.createElement('div');rp.className='tap-rip';const sz=Math.max(r.width,r.height)*.8;rp.style.cssText=`width:${sz}px;height:${sz}px;left:${cx-r.left-sz/2}px;top:${cy-r.top-sz/2}px`;el.appendChild(rp);setTimeout(()=>rp.remove(),450);}
let pullLock=false;
function triggerPull(el,cx,cy){if(pullLock||el.classList.contains('pulling'))return;pullLock=true;spawnRipple(el,cx,cy);spawnDust(el);leanN(el);el.classList.add('pulling');setTimeout(()=>openCover(el),420);setTimeout(()=>{el.classList.remove('pulling');pullLock=false;},700);}
function handleBookClick(e,el){e.stopPropagation();triggerPull(el,e.clientX,e.clientY);}
let _ts=0,_ty=0;
function handleBookTouch(e,el){_ts=Date.now();_ty=e.touches[0].clientY;function end(te){te.preventDefault();if(Math.abs(te.changedTouches[0].clientY-_ty)<15&&Date.now()-_ts<500)triggerPull(el,te.changedTouches[0].clientX,te.changedTouches[0].clientY);el.removeEventListener('touchend',end);}el.addEventListener('touchend',end,{passive:false});}

// ── BUKU TERBUKA + LEMBARAN OTOMATIS ──
let obTimer=null, obPageTexts=[], obLeaves=0, obSpread=0, obSynText='', obResizeT=null;
const obSlideEl=()=>document.getElementById('obSlide');
const obIsOpen=()=>obSlideEl().classList.contains('open');

function setBookOpen(open){
  const slide=obSlideEl(), book=document.getElementById('obBook'), tg=document.getElementById('obToggle');
  slide.classList.toggle('open',open);
  book.setAttribute('aria-expanded',open?'true':'false');
  book.setAttribute('aria-label',open?'Close book':'Open the book to read the synopsis');
  tg.textContent=open?'Close book':'Open book';
  if(!open) setSpread(0);
  updateNav();
}
function toggleBook(){ clearTimeout(obTimer); setBookOpen(!obIsOpen()); }

function paginateSynopsis(text, probe){
  const toks=(text||'').replace(/\r/g,'').match(/[^\s]+|\n/g)||[];
  const build=(a,b)=>{ let s='',prevNL=true; for(let i=a;i<b;i++){ const t=toks[i]; if(t==='\n'){ s+='\n'; prevNL=true; } else { s+=(prevNL?'':' ')+t; prevNL=false; } } return s; };
  const fits=s=>{ probe.textContent=s; return probe.scrollHeight<=probe.clientHeight+1; };
  const pages=[]; let i=0;
  while(i<toks.length){
    while(i<toks.length && toks[i]==='\n') i++;
    if(i>=toks.length) break;
    let lo=1, hi=toks.length-i;
    if(fits(build(i,i+hi))) lo=hi;
    else { while(lo<hi){ const mid=Math.ceil((lo+hi)/2); if(fits(build(i,i+mid))) lo=mid; else hi=mid-1; } }
    let end=i+lo;
    while(end>i+1 && toks[end-1]==='\n') end--;
    pages.push(build(i,end)); i=end;
  }
  probe.textContent='';
  return pages;
}

const obInner=(n,total,kosong)=>
  '<div class="ob-syn-h">Synopsis</div><div class="ob-syn'+(kosong?' kosong':'')+'"></div><div class="ob-pn">'+(total>1&&!kosong?'— '+n+' / '+total+' —':'')+'</div>';
const obFaceHTML=(cls,n,total,kosong)=>'<div class="ob-face '+cls+'">'+obInner(n,total,kosong)+'</div>';

function buildPages(){
  const box=document.getElementById('obPages');
  const text=obSynText, kosong=!text;
  box.innerHTML='<div class="ob-base" id="obBase"><div class="ob-syn-h">Synopsis</div><div class="ob-syn" id="obProbe"></div><div class="ob-pn">&nbsp;</div></div>';
  const probe=document.getElementById('obProbe');
  let pages;
  if(kosong) pages=['No synopsis is available for this book yet.'];
  else pages=paginateSynopsis(text,probe);
  if(!pages.length) pages=[''];
  obPageTexts=pages;
  const n=pages.length, S=Math.floor(n/2)+1;
  obLeaves=S-1;
  const lastRight=2*(S-1)+1;
  const base=document.getElementById('obBase');
  if(lastRight<=n){
    base.innerHTML=obInner(lastRight,n,kosong);
    const bs=base.querySelector('.ob-syn'); bs.textContent=pages[lastRight-1];
  } else {
    base.innerHTML='<div class="ob-end"></div>';
  }
  box.style.setProperty('--zn',obLeaves);
  let frag='';
  for(let j=0;j<obLeaves;j++){
    const f=2*j+1, b=2*j+2;
    frag+='<div class="ob-leaf" data-j="'+j+'" style="--zu:'+(-(j+1))+'px;--zf:'+(j+1)+'px">'
        + obFaceHTML('r',f,n,false)
        + obFaceHTML('l',b,n,false)
        + '</div>';
  }
  box.insertAdjacentHTML('beforeend',frag);
  box.querySelectorAll('.ob-leaf').forEach(lf=>{
    const j=+lf.dataset.j, f=2*j+1, b=2*j+2;
    lf.querySelector('.ob-face.r .ob-syn').textContent=pages[f-1];
    lf.querySelector('.ob-face.l .ob-syn').textContent=pages[b-1];
    lf.addEventListener('click',e=>{ e.stopPropagation(); if(!obIsOpen()) return; setSpread(lf.classList.contains('flipped')?j:j+1); });
  });
  base.style.translate='0 0 '+(-(obLeaves+2))+'px';
  obSpread=0;
  updateNav();
}

function setSpread(k,instant){
  k=Math.max(0,Math.min(obLeaves,k));
  const box=document.getElementById('obPages');
  if(instant){ box.classList.add('ob-reset'); }
  box.querySelectorAll('.ob-leaf').forEach(lf=>lf.classList.toggle('flipped',+lf.dataset.j<k));
  if(instant){ void box.offsetHeight; box.classList.remove('ob-reset'); }
  obSpread=k;
  updateNav();
}

function updateNav(){
  const prev=document.getElementById('obPrev'), next=document.getElementById('obNext'), ind=document.getElementById('obInd');
  const multi=obLeaves>0, open=obIsOpen();
  prev.hidden=next.hidden=!multi;
  ind.hidden=!multi;
  prev.disabled=!open||obSpread<=0;
  next.disabled=!open||obSpread>=obLeaves;
  if(multi){
    const n=obPageTexts.length;
    const left=obSpread===0?0:2*obSpread, right=2*obSpread+1;
    ind.textContent=(left>0?left+'–':'')+Math.min(right,n)+' / '+n;
    if(right>n) ind.textContent=n+' / '+n;
  }
}

function resetBook(){
  clearTimeout(obTimer);
  const st=document.getElementById('obStage'), w=document.getElementById('obWrap');
  st.classList.add('ob-reset');
  buildPages();
  setBookOpen(false);
  w.style.animation='none'; void st.offsetHeight; w.style.animation='';
  st.classList.remove('ob-reset');
  obTimer=setTimeout(()=>setBookOpen(true),800);
}

(function(){
  const book=document.getElementById('obBook');
  book.addEventListener('click',e=>{ if(e.target.closest('.ob-pages')) return; toggleBook(); });
  book.addEventListener('keydown',e=>{
    if(e.key==='Enter'||e.key===' '){ e.preventDefault(); toggleBook(); }
    else if(e.key==='ArrowRight'){ e.preventDefault(); if(obIsOpen()) setSpread(obSpread+1); }
    else if(e.key==='ArrowLeft'){ e.preventDefault(); if(obIsOpen()) setSpread(obSpread-1); }
  });
  document.getElementById('obToggle').addEventListener('click',toggleBook);
  document.getElementById('obPrev').addEventListener('click',()=>setSpread(obSpread-1));
  document.getElementById('obNext').addEventListener('click',()=>setSpread(obSpread+1));
  document.addEventListener('keydown',e=>{
    if(!document.getElementById('coverModal').classList.contains('active')) return;
    if(e.target.closest&&e.target.closest('textarea,input')) return;
    if(e.key==='ArrowRight'&&obIsOpen()) setSpread(obSpread+1);
    if(e.key==='ArrowLeft'&&obIsOpen()) setSpread(obSpread-1);
  });
  let sx=0,sy=0;
  const stage=document.getElementById('obStage');
  stage.addEventListener('touchstart',e=>{sx=e.touches[0].clientX;sy=e.touches[0].clientY;},{passive:true});
  stage.addEventListener('touchend',e=>{
    const dx=e.changedTouches[0].clientX-sx, dy=e.changedTouches[0].clientY-sy;
    if(Math.abs(dx)>40&&Math.abs(dx)>Math.abs(dy)*1.5&&obIsOpen()) setSpread(obSpread+(dx<0?1:-1));
  },{passive:true});
  const repaginate=()=>{
    if(!document.getElementById('coverModal').classList.contains('active')) return;
    const keep=obSpread, wasOpen=obIsOpen();
    const st=document.getElementById('obStage'); st.classList.add('ob-reset');
    buildPages(); if(wasOpen){ obSlideEl().classList.add('open'); } setSpread(Math.min(keep,obLeaves),true);
    void st.offsetHeight; st.classList.remove('ob-reset'); updateNav();
  };
  window.addEventListener('resize',()=>{ clearTimeout(obResizeT); obResizeT=setTimeout(repaginate,200); });
  if(document.fonts&&document.fonts.ready) document.fonts.ready.then(()=>{ if(document.getElementById('coverModal').classList.contains('active')) repaginate(); });
})();

function openCover(el){
  const title=el.dataset.title, color=el.dataset.color, genre=el.dataset.genre;
  const pengarang=el.dataset.pengarang||'—', tahun=el.dataset.tahun||'—';
  const coverUrl=el.dataset.cover||'';
  const tersedia=el.dataset.tersedia==='1';
  const dipinjamSaya=el.dataset.dipinjamSaya==='1';
  const isRusak=el.dataset.rusak==='1';
  const bukuId=el.dataset.id;
  const shelfNo=el.dataset.shelfNo||'';
  const shelfPos=el.dataset.shelfPos||'';

  const front=document.getElementById('obFront');
  front.style.background=`linear-gradient(145deg,${color} 0%,${shade(color,-12)} 100%)`;
  front.className='ob-front' + (!tersedia ? ' habis-3d' : '');
  const obImg=document.getElementById('obImg'), obFt=document.getElementById('obFt');
  obFt.textContent=title;
  if(coverUrl){obImg.src=coverUrl;obImg.style.display='block';obFt.style.display='none';}
  else{obImg.removeAttribute('src');obImg.style.display='none';obFt.style.display='';}
  document.getElementById('obInGenre').textContent=genre;
  document.getElementById('obInTitle').textContent=title;
  document.getElementById('obInMeta').innerHTML=esc(pengarang)+(tahun!=='—'?'<br>'+esc(tahun):'');
  obSynText=(el.dataset.sinopsis||'').trim();

  document.getElementById('ciTitle').textContent=title;
  document.getElementById('ciGenre').textContent=`Rak ${shelfNo} · ${genre} (Posisi ke-${shelfPos})`;
  document.getElementById('ciAuthor').textContent=pengarang;
  document.getElementById('ciTahun').textContent=tahun!=='—'?tahun:'—';

  const badge=document.getElementById('ciStatusBadge');
  if(isRusak){
    badge.innerHTML='<div class="status-badge" style="background:#fcf2f4;color:#ad3651;border:1px solid #f2d3da;"><div class="status-dot" style="background:#ad3651;"></div>Reported Damaged</div>';
  } else if(dipinjamSaya){
    badge.innerHTML='<div class="status-badge status-saya"><div class="status-dot"></div>Currently borrowed by you</div>';
  } else if(tersedia){
    badge.innerHTML='<div class="status-badge status-tersedia"><div class="status-dot"></div>Available</div>';
  } else {
    badge.innerHTML='<div class="status-badge status-habis"><div class="status-dot"></div>Not Available</div>';
  }

  const ac=document.getElementById('ciActions');ac.innerHTML='';
  if(isRusak){
    const rb2=document.createElement('button');
    rb2.className='cb cb-habis';rb2.style.cssText='background:#fcf2f4;color:#ad3651;cursor:default;';
    rb2.textContent='This Book Is Reported Damaged';rb2.disabled=true;
    ac.appendChild(rb2);
  } else if(tersedia && !dipinjamSaya){
    const pb=document.createElement('button');
    pb.className='cb cb-pinjam';pb.textContent='Request Borrow';
    pb.onclick=()=>{ closeCover(); setTimeout(()=>doRedirectRequest(bukuId, title), 300); };
    ac.appendChild(pb);
  } else if(dipinjamSaya){
    const nb=document.createElement('button');
    nb.className='cb';nb.style.cssText='background:#f3edde;color:#a08148;cursor:default';
    nb.textContent='Currently Borrowed';nb.disabled=true;
    ac.appendChild(nb);
  } else {
    const nb=document.createElement('button');
    nb.className='cb cb-habis';nb.textContent='Out of Stock';nb.disabled=true;
    ac.appendChild(nb);
  }

  const rb=document.createElement('button');
  rb.className='cb cb-rusak';rb.textContent='Report Damaged';
  rb.onclick=()=>{ closeCover(); setTimeout(()=>openModalRusak(bukuId, title), 300); };
  ac.appendChild(rb);

  const cb=document.createElement('button');cb.className='cb cb-cls';cb.textContent='Close';cb.onclick=closeCover;
  ac.appendChild(cb);

  document.getElementById('coverModal').classList.add('active');
  resetBook();
  loadDetail(bukuId);
}

// ── PENANDA, RATING & ULASAN ──
let curBookId=null, curRate=0;
function rvToast(msg,ok){const t=document.getElementById('toastMsg');t.textContent=msg;t.className='toast-msg show '+(ok?'ok':'err');setTimeout(()=>t.className='toast-msg',3200);}
async function loadDetail(id){
  curBookId=id;
  document.getElementById('ciMarks').innerHTML='';
  const box=document.getElementById('ciExtra');
  box.innerHTML='<div class="rv-load">Loading reviews…</div>';
  try{
    const res=await fetch('book_detail_api.php?id='+encodeURIComponent(id),{credentials:'same-origin'});
    const d=await res.json();
    if(curBookId!==id) return;
    if(!d.ok){box.innerHTML='<div class="rv-load">'+esc(d.msg||'Failed to load reviews.')+'</div>';return;}
    renderDetail(d,id);
  }catch(e){ if(curBookId===id) box.innerHTML='<div class="rv-load">Failed to load reviews.</div>'; }
}
function renderDetail(d,id){
  let mk='';
  if(d.sudahBaca) mk+='<span class="mk mk-read">You have read this'+(d.tglBaca?' · '+esc(d.tglBaca):'')+'</span>';
  if(d.pernah.sedang) mk+='<span class="mk mk-loan">Currently borrowed by you</span>';
  else if(d.pernah.kali>0) mk+='<span class="mk mk-loan">You have borrowed this before '+d.pernah.kali+'×'+(d.pernah.terakhir?' · last on '+esc(d.pernah.terakhir):'')+'</span>';
  if(d.mauBaca && !d.sudahBaca) mk+='<span class="mk mk-want">On your Want-to-Read list</span>';
  document.getElementById('ciMarks').innerHTML=mk?'<div class="mk-wrap">'+mk+'</div>':'';

  let h='';
  if(d.count>0){
    const max=Math.max(1,...Object.values(d.dist));
    let bars='';
    for(let s=5;s>=1;s--) bars+='<div class="rv-bar"><span>'+s+'★</span><div class="t"><div class="f" style="width:'+Math.round(d.dist[s]/max*100)+'%"></div></div><span>'+d.dist[s]+'</span></div>';
    h+='<div class="rv-sum"><div class="rv-avg"><div class="n">'+d.avg.toFixed(1)+'</div><div class="rv-stars">'+starStr(d.avg)+'</div><div class="c">'+d.count+' reviews</div></div><div class="rv-bars">'+bars+'</div></div>';
  } else {
    h+='<div class="rv-sum"><div class="rv-empty" style="width:100%">No ratings for this book yet.</div></div>';
  }

  h+='<div class="rv-h">Reader reviews</div>';
  if(d.reviews.length){
    h+='<div class="rv-list">'+d.reviews.map(r=>'<div class="rv-item'+(r.saya?' saya':'')+'"><div class="top"><span class="who">'+esc(r.nama)+(r.saya?' (you)':'')+'</span><span class="dt">'+esc(r.tanggal)+'</span></div><div class="rv-stars">'+starStr(r.rating)+'</div>'+(r.komentar?'<div class="tx">'+esc(r.komentar)+'</div>':'')+'</div>').join('')+'</div>';
  } else h+='<div class="rv-empty">Be the first to write a review.</div>';

  h+='<div class="rv-readbar">'+(d.sudahBaca
      ? '<span class="rv-readok">You have already read this book</span><button type="button" class="rv-unread" id="rvUnread">Unmark</button>'
      : '<button type="button" class="rv-read" id="rvRead">Mark as read</button>')+'</div>';

  if(d.bolehUlas){
    curRate=d.mine?d.mine.rating:0;
    h+='<div class="rv-form" id="rvForm"><div class="rv-h" style="margin-top:0">'+(d.mine?'Edit your review':'Rate & review')+'</div>'
      +'<div class="rv-pick" id="rvPick">'+[1,2,3,4,5].map(n=>'<button type="button" data-n="'+n+'" aria-label="'+n+' stars">★</button>').join('')+'</div>'
      +'<textarea id="rvText" maxlength="1000" placeholder="Tell us what you think about this book (optional)">'+esc(d.mine?d.mine.komentar:'')+'</textarea>'
      +'<div class="rv-btns"><button type="button" class="rv-send" id="rvSend">'+(d.mine?'Update':'Submit review')+'</button>'+(d.mine?'<button type="button" class="rv-del" id="rvDel">Delete</button>':'')+'</div></div>';
  } else {
    h+='<div class="rv-note" style="margin-top:12px">Mark this book as <strong>read</strong> (or borrow it) to give a rating & review.</div>';
  }
  document.getElementById('ciExtra').innerHTML=h;

  const rd=document.getElementById('rvRead'); if(rd) rd.onclick=()=>postReview(id,'tandai_baca');
  const ur=document.getElementById('rvUnread'); if(ur) ur.onclick=()=>{ if(confirm('Remove the "read" mark for this book?')) postReview(id,'batal_baca'); };
  if(d.bolehUlas){
    const paint=()=>document.querySelectorAll('#rvPick button').forEach(b=>b.classList.toggle('on',Number(b.dataset.n)<=curRate));
    document.querySelectorAll('#rvPick button').forEach(b=>b.onclick=()=>{curRate=Number(b.dataset.n);paint();});
    paint();
    document.getElementById('rvSend').onclick=()=>submitReview(id,'simpan');
    const del=document.getElementById('rvDel'); if(del) del.onclick=()=>{ if(confirm('Delete your review?')) submitReview(id,'hapus'); };
  }
}

function paintShelfBadge(id,read){
  const el=document.querySelector('.book[data-id="'+String(id).replace(/[^0-9]/g,'')+'"]'); if(!el) return;
  el.dataset.sudahBaca=read?'1':'0';
  let b=el.querySelector('.book-seen');
  if(read){
    if(!b){b=document.createElement('span');b.title='You have read this';el.appendChild(b);}
    b.className='book-seen'; b.textContent='✓'; b.title='You have read this';
  } else if(b && el.dataset.pernah!=='1'){ b.remove(); }
  else if(b){ b.className='book-seen pinjam'; b.textContent='\u2022'; b.title='You have borrowed this before'; }
}

async function postReview(id,aksi,extra){
  const fd=new FormData(); fd.append('aksi',aksi); fd.append('buku_id',id);
  if(extra) Object.keys(extra).forEach(k=>fd.append(k,extra[k]));
  let res,txt;
  try{ res=await fetch('review_api.php',{method:'POST',body:fd,credentials:'same-origin'}); txt=await res.text(); }
  catch(e){ rvToast('Could not connect to the server.',false); return null; }
  let d; try{ d=JSON.parse(txt); }catch(e){ rvToast('Invalid server response'+(res.redirected?' (login session expired, please log in again)':'')+'.',false); return null; }
  rvToast(d.msg||(d.ok?'Success.':'Failed.'),d.ok);
  if(d.ok){
    if(aksi==='tandai_baca') paintShelfBadge(id,true);
    if(aksi==='batal_baca')  paintShelfBadge(id,false);
    if(aksi==='simpan')      paintShelfBadge(id,true);
    await loadDetail(id);
  }
  return d;
}

async function submitReview(id,aksi){
  if(aksi==='simpan' && !curRate){rvToast('Please choose a star rating first.',false);return;}
  const btn=document.getElementById('rvSend'); if(btn){btn.disabled=true;btn.textContent='Saving…';}
  const extra=aksi==='simpan'?{rating:curRate,komentar:document.getElementById('rvText').value}:null;
  const d=await postReview(id,aksi,extra);
  if(!d||!d.ok){ const b2=document.getElementById('rvSend'); if(b2){b2.disabled=false;b2.textContent='Submit review';} }
}

window.addEventListener('load',()=>{
  const o=new URLSearchParams(location.search).get('open');
  if(!o) return;
  const el=document.querySelector('.book[data-id="'+String(o).replace(/[^0-9]/g,'')+'"]');
  if(el){el.scrollIntoView({block:'center',behavior:'smooth'});setTimeout(()=>openCover(el),500);}
});

function closeCover(){
  clearTimeout(obTimer);
  const card=document.getElementById('coverCard');
  card.style.animation='cOut .22s ease forwards';
  setTimeout(()=>{document.getElementById('coverModal').classList.remove('active');card.style.animation='';},220);
}
document.head.insertAdjacentHTML('beforeend','<style>@keyframes cOut{from{transform:scale(1);opacity:1}to{transform:scale(.82) translateY(30px);opacity:0}}</style>');
document.getElementById('coverModal').addEventListener('click',e=>{if(e.target===e.currentTarget)closeCover();});
document.addEventListener('keydown',e=>{if(e.key==='Escape')closeCover();});

function doRedirectRequest(bukuId, title) {
  const overlay = document.getElementById('redirectOverlay');
  overlay.style.display = 'flex';
  document.getElementById('redirectTitle').textContent = 'Request: "' + title + '"';

  const colors = ['#9f8047','#646b51','#997a88','#c76276','#997a88','#9c7d46','#656c51'];
  const cont = document.getElementById('redirectSparkles');
  cont.innerHTML = '';
  for (let i = 0; i < 8; i++) {
    const s = document.createElement('div');
    s.style.cssText = `width:10px;height:10px;border-radius:50%;background:${colors[i%colors.length]};animation:sparkleFloat ${.6+Math.random()*.6}s ease-out ${Math.random()*.3}s infinite;`;
    cont.appendChild(s);
  }

  setTimeout(() => {
    window.location.href = 'pinjam_request.php?buku_id=' + bukuId;
  }, 1400);
}

<?php if ($pesan): ?>
window.addEventListener('load',()=>{
  const t=document.getElementById('toastMsg');
  t.textContent=<?= json_encode($pesan) ?>;
  t.className='toast-msg show <?= $pesanTipe === 'success' ? 'ok' : 'err' ?>';
  setTimeout(()=>t.className='toast-msg',3500);
});
<?php endif; ?>
</script>

<!-- MODAL LAPORKAN BUKU RUSAK -->
<div id="modalRusakBg" style="display:none;position:fixed;inset:0;background:rgba(54,12,24,.78);z-index:600;align-items:center;justify-content:center;padding:16px;backdrop-filter:blur(7px);">
  <div style="background:#ffffff;border-radius:20px;width:min(440px,96vw);overflow:hidden;box-shadow:0 28px 80px rgba(0,0,0,.4);">
    <div style="background:linear-gradient(135deg,#c76276,#ad3651);padding:20px 24px;display:flex;align-items:center;gap:12px;">
      <div style="flex:1;min-width:0;">
        <div style="color:#ffffff;font-weight:800;font-size:1rem;">Report Damaged Book</div>
        <div style="color:rgba(255,255,255,.8);font-size:.8rem;margin-top:2px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;" id="mrusakSubtitle">Book title</div>
      </div>
      <button onclick="closeModalRusak()" style="background:rgba(255,255,255,.2);border:none;border-radius:50%;width:32px;height:32px;color:#ffffff;font-size:1rem;cursor:pointer;flex-shrink:0;">✕</button>
    </div>
    <div style="padding:20px 22px 22px;">
      <div id="mrusakAlert" style="display:none;padding:10px 14px;border-radius:10px;font-size:.84rem;font-weight:600;margin-bottom:14px;"></div>
      <div style="background:#fcf2f4;border:1px solid #faedf0;border-radius:10px;padding:10px 14px;margin-bottom:16px;font-size:.81rem;color:#ad3651;">
        <span>The report will be sent to the admin right away. You must describe the damage <strong>clearly and in detail</strong> (min. 10 characters).</span>
      </div>
      <label style="font-size:.77rem;font-weight:700;color:#634957;text-transform:uppercase;letter-spacing:.5px;display:block;margin-bottom:6px;">
        Damage Description <span style="color:#c76276;">*</span>
      </label>
      <textarea id="mrusakKet" rows="4" maxlength="500"
        placeholder="Required! Example:&#10;- Pages 12-15 are torn&#10;- Cover is wet from water&#10;- Spine is broken"
        style="width:100%;padding:10px 14px;border:2px solid #eee7d4;border-radius:10px;font-size:.88rem;outline:none;resize:vertical;box-sizing:border-box;font-family:inherit;transition:.18s;min-height:100px;"
        onfocus="this.style.borderColor='#c76276'"
        onblur="this.style.borderColor=this.value.trim().length>=10?'#646b51':'#eee7d4'"
        oninput="updateRusakCount()"></textarea>
      <div style="display:flex;justify-content:space-between;margin-top:5px;">
        <span id="mrusakHint" style="font-size:.72rem;color:#b69ba7;">Minimum 10 characters</span>
        <span id="mrusakCount" style="font-size:.72rem;color:#b69ba7;">0 / 500</span>
      </div>
      <div style="display:flex;gap:8px;margin-top:16px;">
        <button onclick="submitLaporRusak()" id="btnSubmitRusak"
          style="flex:2;padding:12px;background:linear-gradient(135deg,#c76276,#ad3651);color:#ffffff;border:none;border-radius:10px;font-weight:700;font-size:.9rem;cursor:pointer;transition:.2s;">
          Submit Report to Admin
        </button>
        <button onclick="closeModalRusak()"
          style="flex:1;padding:12px;background:#f5f0e2;color:#785b6a;border:none;border-radius:10px;font-weight:700;font-size:.9rem;cursor:pointer;">
          Cancel
        </button>
      </div>
    </div>
  </div>
</div>

<script>
let _rusakBukuId = null;

function openModalRusak(bukuId, title) {
  _rusakBukuId = bukuId;
  document.getElementById('mrusakSubtitle').textContent = title;
  document.getElementById('mrusakKet').value = '';
  document.getElementById('mrusakKet').style.borderColor = '#eee7d4';
  document.getElementById('mrusakAlert').style.display = 'none';
  document.getElementById('mrusakCount').textContent = '0 / 500';
  document.getElementById('mrusakHint').textContent = 'Minimum 10 characters';
  document.getElementById('mrusakHint').style.color = '#b69ba7';
  document.getElementById('btnSubmitRusak').textContent = 'Submit Report to Admin';
  document.getElementById('btnSubmitRusak').disabled = false;
  document.getElementById('modalRusakBg').style.display = 'flex';
  setTimeout(() => document.getElementById('mrusakKet').focus(), 150);
}

function closeModalRusak() {
  document.getElementById('modalRusakBg').style.display = 'none';
}

function updateRusakCount() {
  const val = document.getElementById('mrusakKet').value;
  const len = val.trim().length;
  const hint = document.getElementById('mrusakHint');
  document.getElementById('mrusakCount').textContent = val.length + ' / 500';
  if (len === 0) {
    hint.textContent = 'Minimum 10 characters';
    hint.style.color = '#b69ba7';
  } else if (len < 10) {
    hint.textContent = (10 - len) + ' more characters...';
    hint.style.color = '#c76276';
  } else {
    hint.textContent = '✓ Description is sufficient';
    hint.style.color = '#646b51';
  }
}

async function submitLaporRusak() {
  const ket = document.getElementById('mrusakKet').value.trim();
  const btn = document.getElementById('btnSubmitRusak');

  if (!ket) {
    showRusakAlert('The damage description cannot be empty.', false);
    return;
  }
  if (ket.length < 10) {
    showRusakAlert('The damage description must be at least 10 characters.', false);
    return;
  }

  btn.textContent = 'Sending...';
  btn.disabled = true;

  try {
    const fd = new FormData();
    fd.append('action', 'lapor_rusak');
    fd.append('buku_id', _rusakBukuId);
    fd.append('keterangan', ket);
    const res  = await fetch('../user/rak_buku_rusak_api.php', { method:'POST', body:fd });
    const data = await res.json();

    if (data.ok) {
      showRusakAlert('Report sent successfully! The admin will follow up soon.', true);
      btn.textContent = 'Sent!';
      setTimeout(() => closeModalRusak(), 2000);
    } else {
      showRusakAlert(data.msg || 'An error occurred.', false);
      btn.textContent = 'Submit Report to Admin';
      btn.disabled = false;
    }
  } catch(e) {
    showRusakAlert('Could not connect to the server.', false);
    btn.textContent = 'Submit Report to Admin';
    btn.disabled = false;
  }
}

function showRusakAlert(msg, isOk) {
  const el = document.getElementById('mrusakAlert');
  el.textContent = msg;
  el.style.cssText = isOk
    ? 'display:block;padding:10px 14px;border-radius:10px;font-size:.84rem;font-weight:600;margin-bottom:14px;background:#eceee3;color:#646b51;border:1px solid #c4cab3;'
    : 'display:block;padding:10px 14px;border-radius:10px;font-size:.84rem;font-weight:600;margin-bottom:14px;background:#faedf0;color:#ad3651;border:1px solid #f2d3da;';
}

document.getElementById('modalRusakBg').addEventListener('click', e => {
  if (e.target === e.currentTarget) closeModalRusak();
});
</script>

<?php require_once '../includes/footer.php'; ?>