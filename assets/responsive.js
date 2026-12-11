/* Libello — responsive.js
   1) Drawer sidebar (HP & iPad portrait): buka/tutup, ESC, klik backdrop, auto-tutup saat pindah halaman / layar membesar
   2) Bungkus <table> otomatis dengan .rs-table-wrap agar bisa di-scroll horizontal di layar kecil */
(function () {
    'use strict';
    var body = document.body;
    var MQ = window.matchMedia('(max-width: 991.98px)');

    function toggleBtn() { return document.querySelector('.nav-toggle'); }
    function setOpen(open) {
        body.classList.toggle('sb-open', open);
        var t = toggleBtn();
        if (t) {
            t.setAttribute('aria-expanded', open ? 'true' : 'false');
            t.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
        }
        var sb = document.getElementById('appSidebar');
        if (sb) { if (MQ.matches) sb.setAttribute('aria-hidden', open ? 'false' : 'true'); else sb.removeAttribute('aria-hidden'); }
        if (open && sb) { var a = sb.querySelector('.list-group-item.active') || sb.querySelector('a'); if (a && a.scrollIntoView) a.scrollIntoView({ block: 'nearest' }); }
    }

    document.addEventListener('click', function (e) {
        if (e.target.closest('.nav-toggle')) { setOpen(!body.classList.contains('sb-open')); return; }
        if (e.target.closest('.sb-close') || e.target.closest('.sb-backdrop')) { setOpen(false); return; }
        if (body.classList.contains('sb-open') && e.target.closest('#appSidebar a[href]')) { setOpen(false); }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && body.classList.contains('sb-open')) { setOpen(false); var t = toggleBtn(); if (t) t.focus(); }
    });
    function onMQ() { if (!MQ.matches) setOpen(false); else setOpen(body.classList.contains('sb-open')); }
    if (MQ.addEventListener) MQ.addEventListener('change', onMQ); else if (MQ.addListener) MQ.addListener(onMQ);
    window.addEventListener('pageshow', function () { setOpen(false); }); // tombol Back (bfcache)

    /* Tabel → scroll horizontal otomatis */
    function wrapTables(root) {
        (root || document).querySelectorAll('.konten-inner table').forEach(function (tb) {
            var p = tb.parentElement;
            if (!p || p.classList.contains('rs-table-wrap') || p.classList.contains('table-responsive')) return;
            var cs = window.getComputedStyle(p);
            if (cs.overflowX === 'auto' || cs.overflowX === 'scroll') return;
            var w = document.createElement('div');
            w.className = 'rs-table-wrap';
            p.insertBefore(w, tb);
            w.appendChild(tb);
        });
    }
    function init() { setOpen(false); wrapTables(); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
    // tabel yang dirender belakangan (AJAX / modal)
    if (window.MutationObserver) {
        var t;
        new MutationObserver(function () { clearTimeout(t); t = setTimeout(wrapTables, 80); })
            .observe(document.body, { childList: true, subtree: true });
    }
})();
