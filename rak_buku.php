<?php
require_once 'includes/auth_admin.php';
require_once 'db.php';
require_once 'includes/functions.php';

$judul_halaman = 'Bookshelf';
$menu = 'rak_buku';

// Pastikan kolom baru ada
try {
    db_add_column($pdo, 'buku', 'cover_image', 'VARCHAR(255) DEFAULT NULL');
    buku_ensure_schema($pdo); // kolom sinopsis + AUTO_INCREMENT
} catch (Throwable $e) {}

$shelves = [];
$pastelColors = ['#d2bfc8','#f6e1e5','#d9c7cf','#dbe0ce','#eae0b9','#dfd0d7','#dfd0d7','#dfd0d7','#ebe1bc','#dbe0ce','#dfd0d7','#f4d9df','#e4dcc2'];
$kategoriList = $pdo->query("SELECT * FROM kategori ORDER BY id")->fetchAll();
foreach ($kategoriList as $kat) {
    $stmt = $pdo->prepare("SELECT * FROM buku WHERE kategori_id = ? ORDER BY id DESC");
    $stmt->execute([$kat['id']]);
    $booksFormatted = [];
    foreach ($stmt->fetchAll() as $b) {
        $booksFormatted[] = [
            'id'         => $b['id'],
            'title'      => $b['judul'],
            'pengarang'  => $b['pengarang'] ?? '',
            'tahun'      => $b['tahun'] ?? '',
            'color'      => $pastelColors[$b['id'] % count($pastelColors)],
            'cover_url'  => $b['cover_image'] ? 'uploads/covers/' . $b['cover_image'] : '',
            'sinopsis'   => $b['sinopsis'] ?? '',
        ];
    }
    $shelves[] = ['id' => $kat['id'], 'genre' => $kat['nama'], 'books' => $booksFormatted];
}
$totalBooks = array_sum(array_map(fn($s) => count($s['books']), $shelves));

require_once 'includes/header_admin.php';
?>
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;600;700&family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
<style>
:root{--wd:#3e1627;--wm:#61263f;--ws:#876844;--sbg:#efe6c4;--td:#311120;--tm:#61263f;--sh:rgba(62,22,39,.35);}
.bw{padding:0 0 40px}
.sbar{display:flex;gap:20px;padding:12px 20px;background:rgba(134,35,59,.08);border-radius:8px;margin-bottom:20px;flex-wrap:wrap;align-items:center}
.si{font-size:.85rem;color:var(--tm)}.si strong{color:var(--wd)}
.shint{margin-left:auto;font-size:.76rem;color:var(--tm)}
.bookcase{background:var(--wd);border-radius:12px;padding:20px 18px 24px;box-shadow:0 8px 32px var(--sh),inset 0 2px 8px rgba(255,255,255,.07),inset 0 -4px 12px rgba(0,0,0,.25);position:relative}
.bookcase::before{content:'';position:absolute;inset:0;border-radius:12px;background:repeating-linear-gradient(92deg,transparent,transparent 60px,rgba(255,255,255,.025) 60px,rgba(255,255,255,.025) 62px);pointer-events:none}
.shelf-row{margin-bottom:18px}
.shelf-header{display:flex;align-items:center;gap:8px;margin-bottom:6px;padding:0 4px;flex-wrap:wrap}
.genre-label{background:rgba(255,255,255,.18);color:#f0e7eb;font-family:'Playfair Display',serif;font-size:.82rem;font-weight:600;padding:3px 14px;border-radius:20px;letter-spacing:.5px;border:1px solid rgba(255,255,255,.25);cursor:pointer;transition:.15s}
.genre-label:hover{background:rgba(255,255,255,.3)}
.sha{display:flex;gap:5px;margin-left:auto;flex-wrap:wrap}
.plank{background:var(--sbg);border-radius:6px 6px 0 0;padding:10px 12px 0;min-height:120px;display:flex;align-items:flex-end;gap:4px;overflow-x:auto;scrollbar-width:thin;scrollbar-color:var(--wm) transparent;position:relative;flex-wrap:nowrap}
.plank::after{content:'';position:absolute;bottom:0;left:0;right:0;height:3px;background:linear-gradient(90deg,var(--wm),var(--ws),var(--wm));border-radius:0 0 4px 4px;pointer-events:none}
.rail{height:18px;background:linear-gradient(180deg,var(--wm) 0%,var(--wd) 100%);border-radius:0 0 6px 6px;box-shadow:0 4px 10px rgba(0,0,0,.3)}
.empty-msg{color:rgba(134,35,59,.4);font-size:.82rem;font-style:italic;padding:20px 10px;align-self:center;white-space:nowrap}
/* BOOK SPINE */
.book{width:40px;min-width:34px;height:110px;border-radius:3px 3px 0 0;display:flex;align-items:center;justify-content:center;cursor:pointer;position:relative;flex-shrink:0;box-shadow:2px 0 6px rgba(0,0,0,.18),inset 1px 0 3px rgba(255,255,255,.4);transform-origin:bottom center;transition:transform .18s cubic-bezier(.22,.68,0,1.3),box-shadow .18s;will-change:transform;touch-action:manipulation;overflow:hidden}
.book:hover{transform:translateY(-10px);box-shadow:3px -4px 16px rgba(0,0,0,.22),inset 1px 0 3px rgba(255,255,255,.4);z-index:5}
.book.pulling{animation:bookPull .62s cubic-bezier(.25,.46,.45,.94) forwards;z-index:50!important;pointer-events:none}
@keyframes bookPull{0%{transform:translateY(0) rotate(0deg) scale(1)}18%{transform:translateY(-8px) rotate(-4deg) scale(1.04)}55%{transform:translateY(-46px) rotate(-2deg) scale(1.08)}100%{transform:translateY(-130px) rotate(0deg) scale(1.07);opacity:.7}}
.book.lean-left{transform:translateX(-3px) rotate(-1.5deg);transition:transform .35s ease}
.book.lean-right{transform:translateX(3px) rotate(1.5deg);transition:transform .35s ease}
.book-cover-img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:3px 3px 0 0}
.book-title{writing-mode:vertical-lr;text-orientation:mixed;transform:rotate(0deg);font-size:.68rem;font-weight:700;color:rgba(80,18,33,.8);line-height:1.2;padding:6px 3px;text-align:center;word-break:break-word;max-height:100%;overflow:hidden;font-family:'Lato',sans-serif;letter-spacing:.3px;position:relative;z-index:1}
.book-cover-img + .book-title{color:rgba(255,255,255,.9);text-shadow:0 1px 3px rgba(0,0,0,.7)}
.book-del{position:absolute;top:2px;right:2px;width:16px;height:16px;border-radius:50%;background:rgba(170,53,79,.85);color:#ffffff;font-size:.55rem;line-height:16px;text-align:center;cursor:pointer;opacity:0;transition:opacity .15s;z-index:20;font-weight:900}
.book:hover .book-del{opacity:1}
/* BUTTONS */
.bsb{padding:4px 10px;font-size:.75rem;border-radius:6px;font-weight:700;cursor:pointer;border:none;transition:.18s;white-space:nowrap}
.bab{background:rgba(255,255,255,.22);color:#f0e7eb;border:1px solid rgba(255,255,255,.35)}.bab:hover{background:rgba(255,255,255,.38)}
.brb{background:rgba(255,255,255,.12);color:#f0e7eb;border:1px solid rgba(255,255,255,.2)}.brb:hover{background:rgba(255,255,255,.28)}
.bdb{background:rgba(175,56,82,.35);color:#f6dee4;border:1px solid rgba(221,155,169,.3)}.bdb:hover{background:rgba(175,56,82,.6)}
.add-shelf-section{margin-top:16px;text-align:center}
.add-shelf-btn{background:rgba(255,255,255,.12);border:2px dashed rgba(255,255,255,.35);color:#f0e7eb;padding:10px 28px;border-radius:8px;font-size:.9rem;font-family:'Playfair Display',serif;cursor:pointer;transition:.2s}
.add-shelf-btn:hover{background:rgba(255,255,255,.22);border-color:rgba(255,255,255,.6)}
/* DUST & RIPPLE */
.dust-p{position:absolute;width:4px;height:4px;border-radius:50%;background:rgba(164,138,96,.55);pointer-events:none;z-index:99;animation:dustF .7s ease-out forwards}
@keyframes dustF{0%{transform:translate(0,0) scale(1);opacity:.7}100%{transform:translate(var(--dx),var(--dy)) scale(0);opacity:0}}
.tap-rip{position:absolute;border-radius:50%;background:rgba(255,255,255,.5);pointer-events:none;animation:ripO .4s ease-out forwards;transform:scale(0);z-index:10}
@keyframes ripO{to{transform:scale(3.5);opacity:0}}
/* COVER MODAL */
.co{display:none;position:fixed;inset:0;background:rgba(43,27,36,.75);z-index:300;align-items:center;justify-content:center;backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);padding:16px}
.co.active{display:flex}
.cc{background:#ffffff;border-radius:20px;width:min(460px,96vw);overflow:hidden;box-shadow:0 30px 80px rgba(0,0,0,.45);animation:cIn .35s cubic-bezier(.34,1.56,.64,1) forwards;position:relative;max-height:92vh;overflow-y:auto}
@keyframes cIn{from{transform:scale(.7) translateY(40px);opacity:0}to{transform:scale(1) translateY(0);opacity:1}}
.c3w{perspective:800px;display:flex;justify-content:center;align-items:center;padding:30px 28px 20px;background:linear-gradient(145deg,#f0e8ec,#e6d9df);position:relative}
.c3b{width:150px;height:210px;position:relative;transform-style:preserve-3d;animation:bFl 3s ease-in-out infinite,bSp .7s cubic-bezier(.34,1.2,.64,1) forwards;cursor:grab}
.c3b:active{cursor:grabbing}
@keyframes bFl{0%,100%{transform:rotateY(-25deg) translateY(0)}50%{transform:rotateY(-25deg) translateY(-8px)}}
@keyframes bSp{from{transform:rotateY(-180deg) scale(.6)}to{transform:rotateY(-25deg) scale(1)}}
.cf{position:absolute;inset:0;border-radius:3px 10px 10px 3px;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:14px 10px;backface-visibility:hidden;box-shadow:6px 6px 24px rgba(0,0,0,.35),inset -3px 0 8px rgba(0,0,0,.12);overflow:hidden}
.cf::before{content:'';position:absolute;top:0;left:0;bottom:0;width:16px;background:rgba(0,0,0,.12);border-right:1px solid rgba(255,255,255,.18)}
.cf::after{content:'';position:absolute;inset:0;background:linear-gradient(135deg,rgba(255,255,255,.22) 0%,transparent 60%);pointer-events:none;border-radius:inherit}
.cf-img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:3px 10px 10px 3px}
.cs{position:absolute;left:-20px;top:0;bottom:0;width:20px;transform:rotateY(-90deg) translateX(-10px);transform-origin:right center;border-radius:3px 0 0 3px;background:rgba(0,0,0,.15)}
.cbk{position:absolute;inset:0;border-radius:3px 10px 10px 3px;backface-visibility:hidden;transform:rotateY(180deg);background:rgba(0,0,0,.08)}
.ct{font-family:'Playfair Display',serif;font-size:.95rem;font-weight:700;color:rgba(43,27,36,.88);text-align:center;z-index:1;line-height:1.3;word-break:break-word}
.cd{width:36px;height:2px;background:rgba(80,18,33,.3);border-radius:2px;margin:7px 0;z-index:1}
.ca{font-family:'Lato',sans-serif;font-size:.62rem;color:rgba(43,27,36,.55);z-index:1;letter-spacing:1px;text-transform:uppercase}
/* Detail panel */
.ci{padding:18px 22px 20px}
.ci h3{font-family:'Playfair Display',serif;font-size:1.15rem;color:var(--wd);margin-bottom:4px}
.c-tag{display:inline-block;background:#f0e8ec;color:var(--tm);font-size:.72rem;font-weight:700;padding:2px 10px;border-radius:20px;margin-bottom:10px}
.c-meta{font-size:.83rem;color:var(--tm);margin-bottom:14px;line-height:1.7}
.c-meta span{display:inline-block;margin-right:16px}
.c-meta strong{color:var(--td)}
.car{display:flex;gap:8px;flex-wrap:wrap}
.cb{flex:1;padding:9px 12px;border:none;border-radius:10px;font-family:'Lato',sans-serif;font-weight:700;font-size:.83rem;cursor:pointer;transition:.2s;min-width:100px}
.cb-edit{background:#f3edf0;color:#614755}.cb-edit:hover{background:#e7dbe0}
.cb-del{background:#faedf0;color:#ad3651}.cb-del:hover{background:#f2d3da}
.cb-cls{background:#f0e8ec;color:var(--tm)}.cb-cls:hover{background:#e2d4db}
.cx{position:absolute;top:10px;right:12px;background:rgba(255,255,255,.6);border:none;border-radius:50%;width:30px;height:30px;font-size:.9rem;cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--td);transition:.2s;z-index:10}.cx:hover{background:#ffffff}
/* MODALS */
.mb{display:none;position:fixed;inset:0;background:rgba(43,27,36,.65);z-index:400;align-items:center;justify-content:center;padding:16px}
.mb.active{display:flex}
.mx{background:#ffffff;border-radius:16px;padding:24px 24px 20px;width:min(420px,96vw);box-shadow:0 20px 60px rgba(0,0,0,.35);animation:cIn .3s ease forwards;max-height:90vh;overflow-y:auto}
.mx h5{font-family:'Playfair Display',serif;color:var(--wd);margin-bottom:14px;font-size:1.05rem}
.form-row{margin-bottom:12px}
.form-row label{display:block;font-size:.8rem;font-weight:700;color:var(--tm);margin-bottom:4px}
.form-row input[type=text],.form-row input[type=number]{width:100%;padding:8px 12px;border:1.5px solid #e0d1d8;border-radius:8px;font-size:.9rem;outline:none;transition:.18s;font-family:'Lato',sans-serif;box-sizing:border-box}
.form-row input:focus,.form-row textarea:focus{border-color:var(--wm)}
.form-row textarea{width:100%;padding:8px 12px;border:1.5px solid #e0d1d8;border-radius:8px;font-size:.9rem;outline:none;transition:.18s;font-family:'Lato',sans-serif;box-sizing:border-box;resize:vertical;min-height:96px}
.syn-count{font-size:.72rem;color:#b69ba7;text-align:right;margin-top:2px}
.c-syn{font-size:.85rem;color:var(--td);line-height:1.6;background:#f4efe0;border-left:3px solid var(--ws);border-radius:6px;padding:10px 12px;margin-bottom:14px;max-height:150px;overflow-y:auto;white-space:pre-line}
.c-syn.kosong{color:#b69ba7;font-style:italic}
.c-syn-h{font-size:.72rem;font-weight:700;color:var(--tm);margin-bottom:4px;text-transform:uppercase;letter-spacing:.5px}
.cover-preview{width:100%;max-height:120px;object-fit:contain;border-radius:8px;margin-top:6px;border:1px solid #f1ebda;display:none}
.cover-preview.show{display:block}
.file-upload-area{border:2px dashed #e0d1d8;border-radius:8px;padding:14px;text-align:center;cursor:pointer;transition:.18s;position:relative}
.file-upload-area:hover{border-color:var(--wm);background:#efe6c4}
.file-upload-area input[type=file]{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%}
.file-upload-text{font-size:.8rem;color:var(--tm)}
.ma{display:flex;gap:8px;margin-top:14px}
.mbtn{flex:1;padding:9px;border:none;border-radius:8px;font-weight:700;font-size:.85rem;cursor:pointer;transition:.18s}
.mbtn-ok{background:var(--wd);color:#ffffff}.mbtn-ok:hover{background:var(--wm)}
.mbtn-no{background:#f0e8ec;color:var(--tm)}.mbtn-no:hover{background:#e2d4db}
.toast{position:fixed;bottom:24px;right:24px;background:#392733;color:#ffffff;padding:10px 18px;border-radius:10px;font-size:.83rem;z-index:999;opacity:0;transform:translateY(12px);transition:.3s;pointer-events:none}
.toast.show{opacity:1;transform:translateY(0)}.toast.err{background:#ad3651}
</style>

<div class="bw">
  <div class="sbar">
    <div class="si" id="stB">Total Books: <strong><?= $totalBooks ?></strong></div>
    <div class="si" id="stS">Shelves: <strong><?= count($shelves) ?></strong></div>
    <span class="shint">Click a shelf name to rename it &nbsp;·&nbsp; Hover over a book for edit/delete options</span>
  </div>

  <?php include __DIR__ . '/includes/shelf_search.php'; ?>

  <div class="bookcase" id="bookcase">
    <?php foreach ($shelves as $shelf): ?>
    <div class="shelf-row" data-shelf-id="<?= $shelf['id'] ?>">
      <div class="shelf-header">
        <span class="genre-label" title="Click to rename" onclick="openRename(<?= $shelf['id'] ?>,this)"><?= htmlspecialchars($shelf['genre']) ?></span>
        <div class="sha">
          <button class="bsb bab" onclick="openAddBook(<?= $shelf['id'] ?>,'<?= htmlspecialchars($shelf['genre'],ENT_QUOTES) ?>')">＋ Book</button>
          <button class="bsb bdb" onclick="confirmDelShelf(<?= $shelf['id'] ?>,'<?= htmlspecialchars($shelf['genre'],ENT_QUOTES) ?>',this)">Shelf</button>
        </div>
      </div>
      <div class="plank" id="plank-<?= $shelf['id'] ?>">
        <?php if (empty($shelf['books'])): ?>
          <div class="empty-msg" id="emp-<?= $shelf['id'] ?>">Empty shelf — add a book!</div>
        <?php endif; ?>
        <?php foreach ($shelf['books'] as $book): ?>
        <div class="book"
          style="background-color:<?= htmlspecialchars($book['color']) ?>;"
          data-id="<?= $book['id'] ?>"
          data-title="<?= htmlspecialchars($book['title'],ENT_QUOTES) ?>"
          data-pengarang="<?= htmlspecialchars($book['pengarang'],ENT_QUOTES) ?>"
          data-tahun="<?= htmlspecialchars($book['tahun'],ENT_QUOTES) ?>"
          data-genre="<?= htmlspecialchars($shelf['genre'],ENT_QUOTES) ?>"
          data-color="<?= htmlspecialchars($book['color']) ?>"
          data-cover="<?= htmlspecialchars($book['cover_url'],ENT_QUOTES) ?>"
          data-sinopsis="<?= htmlspecialchars($book['sinopsis'],ENT_QUOTES) ?>"
          onclick="handleBookClick(event,this)"
          ontouchstart="handleBookTouch(event,this)">
          <?php if ($book['cover_url']): ?>
            <img class="book-cover-img" src="<?= htmlspecialchars($book['cover_url']) ?>" alt="">
          <?php endif; ?>
          <span class="book-title"><?= htmlspecialchars($book['title']) ?></span>
          <span class="book-del" onclick="quickDel(event,this,<?= $book['id'] ?>,'<?= htmlspecialchars($book['title'],ENT_QUOTES) ?>')">✕</span>
        </div>
        <?php endforeach; ?>
      </div>
      <div class="rail"></div>
    </div>
    <?php endforeach; ?>

    <div class="add-shelf-section">
      <button class="add-shelf-btn" onclick="openAddShelf()">＋ Add New Shelf</button>
    </div>
  </div>
</div>

<!-- COVER / DETAIL MODAL -->
<div class="co" id="coverModal">
  <div class="cc" id="coverCard">
    <button class="cx" onclick="closeCover()">&#x2715;</button>
    <div class="c3w">
      <div class="c3b" id="c3b">
        <div class="cf" id="cf">
          <img class="cf-img" id="cfImg" src="" alt="" style="display:none">
          <div class="cd"></div>
          <div class="ct" id="ctxt"></div>
          <div class="cd"></div>
          <div class="ca" id="cauth">Library</div>
        </div>
        <div class="cs" id="csp"></div>
        <div class="cbk"></div>
      </div>
    </div>
    <div class="ci">
      <h3 id="ciTitle"></h3>
      <div class="c-tag" id="ciGenre"></div>
      <div class="c-meta">
        <span><strong id="ciAuthor">—</strong></span>
        <span><strong id="ciTahun">—</strong></span>
      </div>
      <div class="c-syn-h">Synopsis</div>
      <div class="c-syn" id="ciSyn"></div>
      <div class="car" id="ciActions"></div>
    </div>
  </div>
</div>

<!-- ADD / EDIT BOOK MODAL -->
<div class="mb" id="modalBook">
  <div class="mx">
    <h5 id="modalBookTitle">＋ Add Book</h5>
    <input type="hidden" id="bookId" value="">
    <input type="hidden" id="bookShelfId" value="">
    <div class="form-row">
      <label>Book Title *</label>
      <input type="text" id="fTitle" placeholder="Book title..." maxlength="200">
    </div>
    <div class="form-row">
      <label>Author Name *</label>
      <input type="text" id="fAuthor" placeholder="Author name..." maxlength="100">
    </div>
    <div class="form-row">
      <label>Publication Year</label>
      <input type="number" id="fTahun" placeholder="cth: 2023" min="1000" max="2099" style="width:140px">
    </div>
    <div class="form-row">
      <label>Synopsis (optional)</label>
      <textarea id="fSinopsis" maxlength="3000" placeholder="Story summary / book description (shown to members when the book is opened on the shelf)..." oninput="document.getElementById('synCount').textContent=this.value.length+' / 3000'"></textarea>
      <div class="syn-count" id="synCount">0 / 3000</div>
    </div>
    <div class="form-row">
      <label>Book Cover (optional)</label>
      <div class="file-upload-area" id="dropArea">
        <input type="file" id="fCover" accept="image/*" onchange="previewCover(this)">
        <div class="file-upload-text">Click or drag a cover photo here<br><small style="color:#b69ba7">JPG, PNG, WebP — max 3MB</small></div>
      </div>
      <img class="cover-preview" id="coverPreview" src="" alt="Preview">
    </div>
    <div class="ma">
      <button class="mbtn mbtn-ok" id="btnSaveBook" onclick="saveBook()">Save</button>
      <button class="mbtn mbtn-no" onclick="closeM('modalBook')">Cancel</button>
    </div>
  </div>
</div>

<!-- ADD SHELF MODAL -->
<div class="mb" id="modalShelf">
  <div class="mx">
    <h5>＋ Add New Shelf</h5>
    <div class="form-row">
      <label>Shelf Name / Genre *</label>
      <input type="text" id="fShelf" placeholder="e.g. Comics, Biography..." maxlength="100" onkeydown="if(event.key==='Enter')doAddShelf()">
    </div>
    <div class="ma">
      <button class="mbtn mbtn-ok" onclick="doAddShelf()">Create Shelf</button>
      <button class="mbtn mbtn-no" onclick="closeM('modalShelf')">Cancel</button>
    </div>
  </div>
</div>

<!-- RENAME MODAL -->
<div class="mb" id="modalRename">
  <div class="mx">
    <h5>Rename Shelf</h5>
    <div class="form-row">
      <label>New Name *</label>
      <input type="text" id="fRename" placeholder="New name..." maxlength="100" onkeydown="if(event.key==='Enter')doRename()">
    </div>
    <div class="ma">
      <button class="mbtn mbtn-ok" onclick="doRename()">Save</button>
      <button class="mbtn mbtn-no" onclick="closeM('modalRename')">Cancel</button>
    </div>
  </div>
</div>

<div class="toast" id="toast"></div>

<script>
const API='rak_buku_api.php';
const PC=['#d2bfc8','#f6e1e5','#d9c7cf','#dbe0ce','#eae0b9','#dfd0d7','#dfd0d7','#dfd0d7','#ebe1bc','#dbe0ce','#dfd0d7','#f4d9df','#e4dcc2'];
let _renId=null,_renEl=null,_curBookId=null,_coverFile=null;

function toast(m,err=false){const t=document.getElementById('toast');t.textContent=m;t.className='toast show'+(err?' err':'');clearTimeout(t._t);t._t=setTimeout(()=>t.className='toast',2800);}
function openM(id){document.getElementById(id).classList.add('active');}
function closeM(id){document.getElementById(id).classList.remove('active');}
function escH(s){return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');}
function escJ(s){return String(s).replace(/\\/g,'\\\\').replace(/'/g,"\\\'");}
function shade(h,n){let r=parseInt(h.slice(1,3),16),g=parseInt(h.slice(3,5),16),b=parseInt(h.slice(5,7),16);r=Math.min(255,Math.max(0,r+n));g=Math.min(255,Math.max(0,g+n));b=Math.min(255,Math.max(0,b+n));return'#'+[r,g,b].map(x=>x.toString(16).padStart(2,'0')).join('');}
async function api(data,files=null){
  const fd=new FormData();
  Object.entries(data).forEach(([k,v])=>fd.append(k,v));
  if(files)Object.entries(files).forEach(([k,v])=>fd.append(k,v));
  try{
    const r=await fetch(API,{method:'POST',body:fd});
    const txt=await r.text();
    try{return JSON.parse(txt);}
    catch(e){return{ok:false,msg:'Invalid server response: '+txt.replace(/<[^>]*>/g,' ').trim().slice(0,200)};}
  }catch(e){return{ok:false,msg:'Could not reach the server: '+e.message};}
}
function updateStats(){
  const rows=document.querySelectorAll('.shelf-row');
  let n=0;rows.forEach(r=>n+=r.querySelectorAll('.book').length);
  document.getElementById('stB').innerHTML='Total Books: <strong>'+n+'</strong>';
  document.getElementById('stS').innerHTML='Shelves: <strong>'+rows.length+'</strong>';
}

/* ── SHELF ── */
function openAddShelf(){document.getElementById('fShelf').value='';openM('modalShelf');setTimeout(()=>document.getElementById('fShelf').focus(),100);}
async function doAddShelf(){
  const nama=document.getElementById('fShelf').value.trim();
  if(!nama){toast('Shelf name cannot be empty.',true);return;}
  closeM('modalShelf');
  const res=await api({action:'add_shelf',nama});
  if(!res.ok){toast(res.msg,true);return;}
  const row=document.createElement('div');row.className='shelf-row';row.dataset.shelfId=res.id;
  row.innerHTML=`<div class="shelf-header"><span class="genre-label" onclick="openRename(${res.id},this)">${escH(res.nama)}</span><div class="sha"><button class="bsb bab" onclick="openAddBook(${res.id},'${escJ(res.nama)}')">＋ Book</button><button class="bsb bdb" onclick="confirmDelShelf(${res.id},'${escJ(res.nama)}',this)">Shelf</button></div></div><div class="plank" id="plank-${res.id}"><div class="empty-msg" id="emp-${res.id}">Empty shelf — add a book!</div></div><div class="rail"></div>`;
  row.style.opacity='0';row.style.transform='translateY(-10px)';
  document.getElementById('bookcase').insertBefore(row,document.querySelector('.add-shelf-section'));
  requestAnimationFrame(()=>{row.style.transition='opacity .35s,transform .35s';row.style.opacity='1';row.style.transform='translateY(0)';});
  updateStats();toast('Shelf "'+res.nama+'" added!');
}
async function confirmDelShelf(id,nama,btn){
  if(!confirm('Delete shelf "'+nama+'"?\nAll books on this shelf will also be deleted.'))return;
  const res=await api({action:'delete_shelf',id});
  if(!res.ok){toast(res.msg,true);return;}
  const row=btn.closest('.shelf-row');
  row.style.transition='opacity .3s,transform .3s';row.style.opacity='0';row.style.transform='scaleY(0)';
  setTimeout(()=>{row.remove();updateStats();},320);
  toast('Shelf "'+nama+'" deleted.');
}
function openRename(id,el){_renId=id;_renEl=el;document.getElementById('fRename').value=el.textContent.trim();openM('modalRename');setTimeout(()=>document.getElementById('fRename').focus(),100);}
async function doRename(){
  const nama=document.getElementById('fRename').value.trim();
  if(!nama){toast('Name cannot be empty.',true);return;}
  closeM('modalRename');
  const res=await api({action:'rename_shelf',id:_renId,nama});
  if(!res.ok){toast(res.msg,true);return;}
  _renEl.textContent=nama;
  const row=_renEl.closest('.shelf-row');
  const ab=row.querySelector('.bab');if(ab)ab.setAttribute('onclick',`openAddBook(${_renId},'${escJ(nama)}')`);
  const db=row.querySelector('.bdb');if(db)db.setAttribute('onclick',`confirmDelShelf(${_renId},'${escJ(nama)}',this)`);
  toast('Shelf renamed to "'+nama+'".');
}

/* ── BOOK FORM ── */
function previewCover(input){
  _coverFile=input.files[0]||null;
  const prev=document.getElementById('coverPreview');
  if(_coverFile){const url=URL.createObjectURL(_coverFile);prev.src=url;prev.classList.add('show');}
  else{prev.classList.remove('show');}
}
function openAddBook(shelfId,shelfName){
  document.getElementById('modalBookTitle').textContent='＋ Add Book to "'+shelfName+'"';
  document.getElementById('bookId').value='';
  document.getElementById('bookShelfId').value=shelfId;
  document.getElementById('fTitle').value='';
  document.getElementById('fAuthor').value='';
  document.getElementById('fTahun').value='';
  document.getElementById('fCover').value='';
  document.getElementById('fSinopsis').value='';
  document.getElementById('synCount').textContent='0 / 3000';
  document.getElementById('coverPreview').classList.remove('show');
  _coverFile=null;
  document.getElementById('btnSaveBook').textContent='Add Book';
  openM('modalBook');setTimeout(()=>document.getElementById('fTitle').focus(),100);
}
function openEditBook(id,title,pengarang,tahun,coverUrl,sinopsis){
  closeM('coverModal');
  document.getElementById('modalBookTitle').textContent='Edit Book';
  document.getElementById('bookId').value=id;
  document.getElementById('bookShelfId').value='';
  document.getElementById('fTitle').value=title;
  document.getElementById('fAuthor').value=pengarang;
  document.getElementById('fTahun').value=tahun||'';
  document.getElementById('fCover').value='';
  document.getElementById('fSinopsis').value=sinopsis||'';
  document.getElementById('synCount').textContent=(sinopsis||'').length+' / 3000';
  _coverFile=null;
  const prev=document.getElementById('coverPreview');
  if(coverUrl){prev.src=coverUrl;prev.classList.add('show');}else{prev.classList.remove('show');}
  document.getElementById('btnSaveBook').textContent='Save Changes';
  openM('modalBook');setTimeout(()=>document.getElementById('fTitle').focus(),100);
}
async function saveBook(){
  const id=document.getElementById('bookId').value;
  const judul=document.getElementById('fTitle').value.trim();
  const pengarang=document.getElementById('fAuthor').value.trim();
  const tahun=document.getElementById('fTahun').value.trim();
  const shelfId=document.getElementById('bookShelfId').value;
  const sinopsis=document.getElementById('fSinopsis').value.trim();
  if(!judul){toast('Title cannot be empty.',true);return;}
  if(!pengarang){toast('Author name cannot be empty.',true);return;}
  const data=id?{action:'edit_book',id,judul,pengarang,tahun,sinopsis}:{action:'add_book',judul,pengarang,tahun,sinopsis,kategori_id:shelfId};
  const files=_coverFile?{cover_image:_coverFile}:null;
  const btn=document.getElementById('btnSaveBook');const btnTxt=btn.textContent;
  btn.disabled=true;btn.textContent='Menyimpan...';
  const res=await api(data,files);
  btn.disabled=false;btn.textContent=btnTxt;
  if(!res.ok){toast(res.msg,true);return;} // modal tetap terbuka supaya isian tidak hilang
  closeM('modalBook');
  if(id){
    // Update existing book element
    const bookEl=document.querySelector('.book[data-id="'+id+'"]');
    if(bookEl){
      bookEl.dataset.title=res.judul;
      bookEl.dataset.pengarang=res.pengarang;
      bookEl.dataset.tahun=res.tahun||'';
      bookEl.dataset.cover=res.cover_url||'';
      bookEl.dataset.sinopsis=res.sinopsis||'';
      bookEl.querySelector('.book-title').textContent=res.judul;
      let img=bookEl.querySelector('.book-cover-img');
      if(res.cover_url){
        if(!img){img=document.createElement('img');img.className='book-cover-img';bookEl.insertBefore(img,bookEl.firstChild);}
        img.src=res.cover_url+'?t='+Date.now();
      }
    }
    toast('"'+res.judul+'" berhasil diperbarui!');
  } else {
    // Add new book to shelf
    const plank=document.getElementById('plank-'+shelfId);
    const emp=document.getElementById('emp-'+shelfId);if(emp)emp.remove();
    const row=document.querySelector('.shelf-row[data-shelf-id="'+shelfId+'"]');
    const genre=row?row.querySelector('.genre-label').textContent.trim():'';
    const bookEl=document.createElement('div');
    bookEl.className='book';bookEl.style.backgroundColor=res.color;
    bookEl.dataset.id=res.id;bookEl.dataset.title=res.judul;
    bookEl.dataset.pengarang=res.pengarang;bookEl.dataset.tahun=res.tahun||'';
    bookEl.dataset.genre=genre;bookEl.dataset.color=res.color;bookEl.dataset.cover=res.cover_url||'';bookEl.dataset.sinopsis=res.sinopsis||'';
    bookEl.setAttribute('onclick','handleBookClick(event,this)');
    bookEl.setAttribute('ontouchstart','handleBookTouch(event,this)');
    bookEl.innerHTML=(res.cover_url?`<img class="book-cover-img" src="${res.cover_url}" alt="">`:'')
      +`<span class="book-title">${escH(res.judul)}</span><span class="book-del" onclick="quickDel(event,this,${res.id},'${escJ(res.judul)}')">✕</span>`;
    bookEl.style.opacity='0';bookEl.style.transform='translateY(-20px)';
    plank.appendChild(bookEl);
    requestAnimationFrame(()=>{bookEl.style.transition='opacity .35s,transform .35s';bookEl.style.opacity='1';bookEl.style.transform='translateY(0)';});
    updateStats();toast('"'+res.judul+'" ditambahkan!');
  }
}

/* ── DELETE BOOK ── */
async function quickDel(e,delEl,id,title){
  e.stopPropagation();
  if(!confirm('Delete book "'+title+'" from the shelf?'))return;
  const bookEl=delEl.parentElement;
  const res=await api({action:'delete_book',id});
  if(!res.ok){toast(res.msg,true);return;}
  const plank=bookEl.parentElement;
  bookEl.style.transition='opacity .25s,transform .25s';bookEl.style.opacity='0';bookEl.style.transform='scale(.7)';
  setTimeout(()=>{bookEl.remove();const sid=plank.id.replace('plank-','');if(!plank.querySelector('.book')){const e2=document.createElement('div');e2.className='empty-msg';e2.id='emp-'+sid;e2.textContent='Empty shelf — add a book!';plank.appendChild(e2);}updateStats();},270);
  toast('"'+title+'" deleted.');
}
async function delFromModal(){
  if(!_curBookId)return;
  const bookEl=document.querySelector('.book[data-id="'+_curBookId+'"]');
  const title=bookEl?bookEl.dataset.title:'';
  if(!confirm('Delete book "'+title+'"?'))return;
  const res=await api({action:'delete_book',id:_curBookId});
  if(!res.ok){toast(res.msg,true);return;}
  closeCover();
  if(bookEl){const plank=bookEl.parentElement;bookEl.remove();const sid=plank.id.replace('plank-','');if(!plank.querySelector('.book')){const e2=document.createElement('div');e2.className='empty-msg';e2.id='emp-'+sid;e2.textContent='Empty shelf — add a book!';plank.appendChild(e2);}}
  updateStats();toast('"'+title+'" deleted.');
}

/* ── ANIMATIONS ── */
function spawnDust(el){const r=el.getBoundingClientRect(),cx=r.left+r.width/2,cy=r.top+10;for(let i=0;i<7;i++){const p=document.createElement('div');p.className='dust-p';const a=(Math.random()*180)-90,d=20+Math.random()*35,rad=a*Math.PI/180;p.style.setProperty('--dx',Math.sin(rad)*d+'px');p.style.setProperty('--dy',(-Math.abs(Math.cos(rad)*d))+'px');p.style.left=(cx+scrollX-2)+'px';p.style.top=(cy+scrollY-2)+'px';p.style.position='absolute';document.body.appendChild(p);setTimeout(()=>p.remove(),800);}}
function leanN(el){const p=el.previousElementSibling,n=el.nextElementSibling;if(p&&p.classList.contains('book')){p.classList.add('lean-left');setTimeout(()=>p.classList.remove('lean-left'),700);}if(n&&n.classList.contains('book')){n.classList.add('lean-right');setTimeout(()=>n.classList.remove('lean-right'),700);}}
function spawnRipple(el,cx,cy){const r=el.getBoundingClientRect(),rp=document.createElement('div');rp.className='tap-rip';const sz=Math.max(r.width,r.height)*.8;rp.style.cssText=`width:${sz}px;height:${sz}px;left:${cx-r.left-sz/2}px;top:${cy-r.top-sz/2}px`;el.appendChild(rp);setTimeout(()=>rp.remove(),450);}
let pullLock=false;
function triggerPull(el,cx,cy){if(pullLock||el.classList.contains('pulling'))return;pullLock=true;spawnRipple(el,cx,cy);spawnDust(el);leanN(el);el.classList.add('pulling');setTimeout(()=>openCoverModal(el),420);setTimeout(()=>{el.classList.remove('pulling');pullLock=false;},700);}
function handleBookClick(e,el){if(e.target.classList.contains('book-del'))return;e.stopPropagation();triggerPull(el,e.clientX,e.clientY);}
let _ts=0,_ty=0;
function handleBookTouch(e,el){_ts=Date.now();_ty=e.touches[0].clientY;function end(te){te.preventDefault();if(Math.abs(te.changedTouches[0].clientY-_ty)<15&&Date.now()-_ts<500)triggerPull(el,te.changedTouches[0].clientX,te.changedTouches[0].clientY);el.removeEventListener('touchend',end);}el.addEventListener('touchend',end,{passive:false});}

/* ── COVER MODAL ── */
function openCoverModal(el){
  const title=el.dataset.title,color=el.dataset.color,genre=el.dataset.genre;
  const pengarang=el.dataset.pengarang||'—',tahun=el.dataset.tahun||'—';
  const coverUrl=el.dataset.cover||'';
  const sinopsis=(el.dataset.sinopsis||'').trim();
  _curBookId=el.dataset.id;
  // 3D book
  const cfEl=document.getElementById('cf');
  cfEl.style.background=`linear-gradient(145deg,${color} 0%,${shade(color,-12)} 100%)`;
  document.getElementById('csp').style.background=shade(color,-20);
  const cfImg=document.getElementById('cfImg');
  if(coverUrl){cfImg.src=coverUrl;cfImg.style.display='block';}else{cfImg.style.display='none';}
  document.getElementById('ctxt').textContent=title;
  document.getElementById('cauth').textContent=pengarang!=='—'?''+pengarang:'Library';
  // Info panel
  document.getElementById('ciTitle').textContent=title;
  document.getElementById('ciGenre').textContent=genre;
  document.getElementById('ciAuthor').textContent=pengarang;
  document.getElementById('ciTahun').textContent=tahun!=='—'?tahun+'':'—';
  const synEl=document.getElementById('ciSyn');
  synEl.textContent=sinopsis||'No synopsis yet. Click Edit to add one.';
  synEl.classList.toggle('kosong',!sinopsis);
  // Actions
  const ac=document.getElementById('ciActions');ac.innerHTML='';
  const eb=document.createElement('button');eb.className='cb cb-edit';eb.textContent='Edit';
  eb.onclick=()=>openEditBook(_curBookId,title,pengarang==='—'?'':pengarang,tahun==='—'?'':tahun,coverUrl,sinopsis);
  const db=document.createElement('button');db.className='cb cb-del';db.textContent='Delete';db.onclick=delFromModal;
  const cb=document.createElement('button');cb.className='cb cb-cls';cb.textContent='Close';cb.onclick=closeCover;
  ac.appendChild(eb);ac.appendChild(db);ac.appendChild(cb);
  // Reset spin
  const c3=document.getElementById('c3b');c3.style.animation='none';void c3.offsetHeight;c3.style.animation='';
  document.getElementById('coverModal').classList.add('active');
}
function closeCover(){
  const card=document.getElementById('coverCard');
  card.style.animation='cOut .22s ease forwards';
  setTimeout(()=>{document.getElementById('coverModal').classList.remove('active');card.style.animation='';},220);
}
document.head.insertAdjacentHTML('beforeend','<style>@keyframes cOut{from{transform:scale(1);opacity:1}to{transform:scale(.82) translateY(30px);opacity:0}}</style>');
document.getElementById('coverModal').addEventListener('click',e=>{if(e.target===e.currentTarget)closeCover();});
document.querySelectorAll('.mb').forEach(m=>m.addEventListener('click',e=>{if(e.target===e.currentTarget)closeM(m.id);}));
document.addEventListener('keydown',e=>{if(e.key==='Escape'){closeCover();['modalBook','modalShelf','modalRename'].forEach(closeM);}});
// 3D drag
(function(){const b=document.getElementById('c3b');let drag=false,sx=0,rot=-25;b.addEventListener('mousedown',e=>{drag=true;sx=e.clientX;b.style.animation='bFl 3s ease-in-out infinite';e.preventDefault();});document.addEventListener('mousemove',e=>{if(!drag)return;rot=Math.max(-80,Math.min(80,rot+(e.clientX-sx)*.5));b.style.transform=`rotateY(${rot}deg)`;sx=e.clientX;});document.addEventListener('mouseup',()=>drag=false);})();
</script>

<?php require_once 'includes/footer.php'; ?>
