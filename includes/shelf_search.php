<?php
// includes/shelf_search.php — Pencarian buku di halaman Bookshelf (Admin & Member)
?>
<style>
.ssx {
  margin: 0 0 18px;
  position: relative;
}
.ssx-bar {
  display: flex;
  align-items: center;
  gap: 10px;
  background: #ffffff;
  border: 1.5px solid #d7c9a6;
  border-radius: 14px;
  padding: 6px 8px 6px 14px;
  box-shadow: 0 2px 10px rgba(62, 22, 39, .08);
  transition: .18s;
}
.ssx-bar:focus-within {
  border-color: #61263f;
  box-shadow: 0 0 0 3px rgba(97, 38, 63, .14);
}
.ssx-bar svg {
  flex: 0 0 auto;
  color: #876844;
}
.ssx-bar input {
  flex: 1;
  min-width: 0;
  border: 0;
  outline: 0;
  background: transparent;
  font: inherit;
  font-size: .95rem;
  color: #311120;
  padding: 8px 0;
}
.ssx-bar input::-webkit-search-cancel-button {
  -webkit-appearance: none;
  appearance: none;
}
.ssx-clear {
  border: 0;
  background: #f0e8ec;
  color: #61263f;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  cursor: pointer;
  font-size: .8rem;
  line-height: 1;
  display: none;
}
.ssx-clear.show {
  display: block;
}
.ssx-clear:hover {
  background: #e2d4db;
}
.ssx-meta {
  font-size: .78rem;
  color: #61263f;
  margin: 8px 4px 0;
  min-height: 1.1em;
}
.ssx-res {
  margin-top: 8px;
  background: #ffffff;
  border: 1.5px solid #e6dcc0;
  border-radius: 14px;
  max-height: 340px;
  overflow-y: auto;
  display: none;
  box-shadow: 0 6px 22px rgba(62, 22, 39, .10);
}
.ssx-res.show {
  display: block;
}
.ssx-item {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 14px;
  border-bottom: 1px solid #f3ecd7;
  cursor: pointer;
  transition: background .15s;
}
.ssx-item:last-child {
  border-bottom: 0;
}
.ssx-item:hover,
.ssx-item:focus {
  background: #faf5e6;
  outline: 0;
}
.ssx-spine {
  flex: 0 0 auto;
  width: 34px;
  height: 48px;
  border-radius: 3px;
  background-size: cover;
  background-position: center;
  box-shadow: 2px 0 5px rgba(0, 0, 0, .18), inset 1px 0 3px rgba(255, 255, 255, .4);
}
.ssx-info {
  flex: 1;
  min-width: 0;
}
.ssx-title {
  font-weight: 700;
  color: #311120;
  font-size: .92rem;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.ssx-title mark,
.ssx-sub mark {
  background: #efe6c4;
  color: inherit;
  border-radius: 3px;
  padding: 0 1px;
}
.ssx-sub {
  font-size: .78rem;
  color: #7a6070;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.ssx-loc {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 4px;
  align-items: center;
}
.ssx-shelf {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  background: #61263f;
  color: #f6eef1;
  font-size: .72rem;
  font-weight: 700;
  padding: 2px 10px;
  border-radius: 20px;
}
.ssx-pos {
  font-size: .72rem;
  color: #876844;
  font-weight: 700;
}
.ssx-st {
  font-size: .68rem;
  font-weight: 700;
  padding: 2px 8px;
  border-radius: 10px;
  border: 1px solid;
}
.ssx-st.ok {
  background: #eceee3;
  color: #646b51;
  border-color: #c4cab3;
}
.ssx-st.no {
  background: #faedf0;
  color: #ad3651;
  border-color: #f2d3da;
}
.ssx-st.me {
  background: #f3edde;
  color: #a08148;
  border-color: #d7c48d;
}
.ssx-go {
  flex: 0 0 auto;
  border: 0;
  background: #3e1627;
  color: #ffffff;
  font-weight: 700;
  font-size: .76rem;
  padding: 7px 12px;
  border-radius: 9px;
  cursor: pointer;
  white-space: nowrap;
}
.ssx-go:hover {
  background: #61263f;
}
.ssx-empty {
  padding: 18px 16px;
  color: #7a6070;
  font-size: .88rem;
  text-align: center;
}

.bookcase.ssx-on .book:not(.ssx-hit) {
  opacity: .28;
  filter: saturate(.5);
}
.bookcase.ssx-on .book.ssx-hit {
  opacity: 1;
  box-shadow: 0 0 0 2px #efe6c4, 0 6px 16px rgba(0, 0, 0, .35);
}
.book.ssx-focus {
  animation: ssxPulse 1.1s ease-in-out 3;
  z-index: 60 !important;
  opacity: 1 !important;
  filter: none !important;
}
@keyframes ssxPulse {
  0%, 100% {
    transform: translateY(-12px) scale(1.04);
    box-shadow: 0 0 0 3px #efe6c4, 0 0 22px 6px rgba(239, 230, 196, .95);
  }
  50% {
    transform: translateY(-22px) scale(1.12);
    box-shadow: 0 0 0 4px #ffffff, 0 0 30px 10px rgba(239, 230, 196, .95);
  }
}
.shelf-row.ssx-focus .genre-label {
  background: #efe6c4 !important;
  color: #3e1627 !important;
  border-color: #efe6c4 !important;
  transition: .2s;
}
@media (max-width: 560px) {
  .ssx-go { display: none; }
  .ssx-item { padding: 9px 10px; }
}
</style>

<div class="ssx" id="ssx">
  <div class="ssx-bar" role="search">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
      <circle cx="11" cy="11" r="7"/>
      <path d="M21 21l-4.3-4.3"/>
    </svg>
    <input type="search" id="ssxInput" placeholder="Search a book by title, author, year or shelf…" autocomplete="off" aria-label="Search books on the shelves" aria-controls="ssxRes">
    <button type="button" class="ssx-clear" id="ssxClear" aria-label="Clear search">&#x2715;</button>
  </div>
  <div class="ssx-meta" id="ssxMeta" aria-live="polite"></div>
  <div class="ssx-res" id="ssxRes" role="listbox"></div>
</div>

<script>
(function () {
  const input = document.getElementById('ssxInput');
  const clr   = document.getElementById('ssxClear');
  const res   = document.getElementById('ssxRes');
  const meta  = document.getElementById('ssxMeta');
  const LIMIT = 30;
  let timer   = null;

  function norm(s) {
    let str = String(s || '').toLowerCase();
    try {
      str = str.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    } catch (e) {}
    return str;
  }

  function esc(s) {
    return String(s).replace(/[&<>"']/g, c => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;'
    }[c]));
  }

  function hl(text, tokens) {
    const raw = String(text || '');
    const n   = norm(raw);
    if (n.length !== raw.length) return esc(raw);

    const mark = new Array(raw.length).fill(false);
    tokens.forEach(t => {
      if (!t) return;
      let i = n.indexOf(t);
      while (i > -1) {
        for (let k = i; k < i + t.length; k++) mark[k] = true;
        i = n.indexOf(t, i + t.length);
      }
    });

    let out = '';
    let open = false;
    for (let j = 0; j < raw.length; j++) {
      if (mark[j] && !open) { out += '<mark>'; open = true; }
      if (!mark[j] && open) { out += '</mark>'; open = false; }
      out += esc(raw[j]);
    }
    return out + (open ? '</mark>' : '');
  }

  function collect() {
    const list = [];
    document.querySelectorAll('.bookcase .shelf-row').forEach(row => {
      const lab   = row.querySelector('.genre-label');
      const shelf = lab ? lab.textContent.trim() : '';
      const books = row.querySelectorAll('.plank .book');

      books.forEach((b, i) => {
        const d = b.dataset;
        list.push({
          el: b,
          row: row,
          shelf: shelf,
          pos: i + 1,
          total: books.length,
          title: d.title || '',
          author: d.pengarang || '',
          year: d.tahun || '',
          cover: d.cover || '',
          color: d.color || '#d9c7cf',
          tersedia: d.tersedia,
          mine: d.dipinjamSaya,
          hay: norm([d.title, d.pengarang, d.tahun, shelf].join(' '))
        });
      });
    });
    return list;
  }

  function status(b) {
    if (b.mine === '1')     return '<span class="ssx-st me">Borrowed by you</span>';
    if (b.tersedia === '0') return '<span class="ssx-st no">Not available</span>';
    if (b.tersedia === '1') return '<span class="ssx-st ok">Available</span>';
    return '';
  }

  function run() {
    const q = input.value.trim();
    clr.classList.toggle('show', q.length > 0);

    const bc = document.querySelector('.bookcase');
    document.querySelectorAll('.book.ssx-hit').forEach(b => b.classList.remove('ssx-hit'));

    if (!q) {
      res.classList.remove('show');
      res.innerHTML = '';
      meta.textContent = '';
      if (bc) bc.classList.remove('ssx-on');
      return;
    }

    res._hits = [];
    const tokens = norm(q).split(/\s+/).filter(Boolean);
    const all    = collect();
    const hits   = all.filter(b => tokens.every(t => b.hay.indexOf(t) > -1));

    if (bc) bc.classList.add('ssx-on');
    hits.forEach(h => h.el.classList.add('ssx-hit'));

    if (!hits.length) {
      res.innerHTML = `<div class="ssx-empty">No book matches “${esc(q)}”. Try another title, author or shelf name.</div>`;
      res.classList.add('show');
      meta.textContent = '0 results';
      return;
    }

    meta.textContent = hits.length + (hits.length === 1 ? ' book found' : ' books found') + (hits.length > LIMIT ? ` — showing the first ${LIMIT}` : '');
    res.innerHTML = hits.slice(0, LIMIT).map((h, idx) => {
      const bg = h.cover
        ? `background-image:url(&quot;${esc(h.cover)}&quot;);background-color:${esc(h.color)}`
        : `background-color:${esc(h.color)}`;

      return `<div class="ssx-item" role="option" tabindex="0" data-i="${idx}">
        <div class="ssx-spine" style="${bg}"></div>
        <div class="ssx-info">
          <div class="ssx-title">${hl(h.title, tokens)}</div>
          <div class="ssx-sub">${hl(h.author || 'Unknown author', tokens)}${h.year ? ' · ' + hl(h.year, tokens) : ''}</div>
          <div class="ssx-loc">
            <span class="ssx-shelf">&#128205; Shelf: ${hl(h.shelf, tokens)}</span>
            <span class="ssx-pos">Book ${h.pos} of ${h.total} from the left</span>
            ${status(h)}
          </div>
        </div>
        <button type="button" class="ssx-go">Show on shelf</button>
      </div>`;
    }).join('');

    res.classList.add('show');
    res._hits = hits.slice(0, LIMIT);
  }

  function showOnShelf(h) {
    document.querySelectorAll('.book.ssx-focus, .shelf-row.ssx-focus').forEach(x => x.classList.remove('ssx-focus'));
    const plank = h.row.querySelector('.plank');
    h.row.scrollIntoView({ behavior: 'smooth', block: 'center' });

    if (plank) {
      const left = h.el.offsetLeft - (plank.clientWidth / 2) + (h.el.offsetWidth / 2);
      try {
        plank.scrollTo({ left: Math.max(0, left), behavior: 'smooth' });
      } catch (e) {
        plank.scrollLeft = Math.max(0, left);
      }
    }

    h.row.classList.add('ssx-focus');
    h.el.classList.add('ssx-focus');
    setTimeout(() => {
      h.el.classList.remove('ssx-focus');
      h.row.classList.remove('ssx-focus');
    }, 4200);
  }

  res.addEventListener('click', e => {
    const it = e.target.closest('.ssx-item');
    if (!it || !res._hits) return;
    showOnShelf(res._hits[+it.dataset.i]);
  });

  res.addEventListener('keydown', e => {
    const it = e.target.closest('.ssx-item');
    if (!it) return;
    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      showOnShelf(res._hits[+it.dataset.i]);
    }
    if (e.key === 'ArrowDown' && it.nextElementSibling) {
      e.preventDefault();
      it.nextElementSibling.focus();
    }
    if (e.key === 'ArrowUp') {
      e.preventDefault();
      (it.previousElementSibling || input).focus();
    }
  });

  input.addEventListener('input', () => {
    clearTimeout(timer);
    timer = setTimeout(run, 110);
  });

  input.addEventListener('keydown', e => {
    if (e.key === 'Enter') {
      e.preventDefault();
      clearTimeout(timer);
      run();
      if (res._hits && res._hits[0]) showOnShelf(res._hits[0]);
    }
    if (e.key === 'Escape') {
      input.value = '';
      run();
    }
    if (e.key === 'ArrowDown') {
      const f = res.querySelector('.ssx-item');
      if (f) {
        e.preventDefault();
        f.focus();
      }
    }
  });

  clr.addEventListener('click', () => {
    input.value = '';
    run();
    input.focus();
  });
})();
</script>