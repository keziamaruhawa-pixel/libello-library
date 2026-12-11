/**
 * Libello — efek suara notifikasi untuk member (v32)
 * Suara dibuat langsung oleh browser (Web Audio), jadi tidak butuh file audio / internet.
 *   notify  : pengumuman / notifikasi umum
 *   success : denda lunas, buku berhasil dikembalikan, aksi berhasil
 *   alert   : peringatan dari admin (mis. foto profil/banner dihapus) atau aksi gagal
 * Config dari server: window.LIBELLO_SFX = { uid, notice:{id,type,title}|null, ann, onload, poll }
 */
(function () {
  'use strict';
  var cfg = window.LIBELLO_SFX || {};
  var uid = cfg.uid || 0;
  var MUTE_KEY = 'libello_sfx_muted';
  var POLL_MS = 20000;

  /* ---------- penyimpanan aman ---------- */
  function sget(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function sset(k, v) { try { localStorage.setItem(k, String(v)); } catch (e) {} }
  function muted() { return sget(MUTE_KEY) === '1'; }

  /* ---------- Web Audio ---------- */
  var ctx = null, pendingName = null, pendingAt = 0;

  function getCtx() {
    if (ctx) return ctx;
    var AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) return null;
    try { ctx = new AC(); } catch (e) { ctx = null; }
    return ctx;
  }

  // [frekuensi Hz, mulai (detik), durasi (detik), bentuk gelombang, volume]
  var SOUNDS = {
    notify:  [[880, 0, 0.30, 'sine', 0.22], [1318.5, 0.14, 0.50, 'sine', 0.20]],
    success: [[523.25, 0, 0.22, 'triangle', 0.20], [659.25, 0.09, 0.22, 'triangle', 0.20],
              [783.99, 0.18, 0.24, 'triangle', 0.20], [1046.5, 0.28, 0.55, 'triangle', 0.22]],
    alert:   [[659.25, 0, 0.26, 'triangle', 0.20], [493.88, 0.17, 0.45, 'triangle', 0.20]]
  };

  function run(name) {
    var c = getCtx();
    if (!c) return;
    var seq = SOUNDS[name] || SOUNDS.notify;
    var t0 = c.currentTime + 0.03;
    seq.forEach(function (n) {
      var o = c.createOscillator(), g = c.createGain(), t = t0 + n[1];
      o.type = n[3];
      o.frequency.setValueAtTime(n[0], t);
      g.gain.setValueAtTime(0.0001, t);
      g.gain.exponentialRampToValueAtTime(n[4], t + 0.015);
      g.gain.exponentialRampToValueAtTime(0.0001, t + n[2]);
      o.connect(g); g.connect(c.destination);
      o.start(t); o.stop(t + n[2] + 0.05);
    });
  }

  // Browser memblokir suara sebelum ada interaksi; kalau terblokir, suara ditunda sampai klik/ketik pertama.
  function afterUnlock() {
    if (pendingName && Date.now() - pendingAt < 30000) { var n = pendingName; pendingName = null; run(n); }
    pendingName = null;
  }
  function unlock() {
    var c = getCtx();
    if (!c) return;
    if (c.state === 'suspended') { c.resume().then(afterUnlock).catch(function () {}); }
    else { afterUnlock(); removeUnlockListeners(); }
  }
  var UNLOCK_EVENTS = ['pointerdown', 'keydown', 'touchstart'];
  function removeUnlockListeners() { UNLOCK_EVENTS.forEach(function (ev) { document.removeEventListener(ev, unlock); }); }
  UNLOCK_EVENTS.forEach(function (ev) { document.addEventListener(ev, unlock, { passive: true }); });

  function play(name) {
    if (muted()) return;
    var c = getCtx();
    if (!c) return;
    if (c.state === 'running') { run(name); return; }
    pendingName = name; pendingAt = Date.now();
    try { c.resume().then(function () { if (c.state === 'running') afterUnlock(); }).catch(function () {}); } catch (e) {}
  }

  window.LibelloSfx = { play: play, isMuted: muted };

  function soundFor(type) {
    if (type === 'fine_paid' || type === 'book_returned') return 'success';
    if (type === 'avatar_removed' || type === 'banner_removed') return 'alert';
    return 'notify';
  }

  /* ---------- UI: tombol bisu + toast + badge ---------- */
  function ready(fn) { if (document.readyState !== 'loading') fn(); else document.addEventListener('DOMContentLoaded', fn); }

  function injectMuteButton() {
    var host = document.querySelector('.top-bar .top-right');
    if (!host || document.getElementById('sfxToggle')) return;
    var b = document.createElement('button');
    b.type = 'button'; b.id = 'sfxToggle';
    b.style.cssText = 'background:none;border:none;cursor:pointer;font-size:.8rem;font-weight:600;line-height:1;padding:2px 4px;border-radius:8px;';
    function paint() {
      b.textContent = muted() ? 'Sound off' : 'Sound on';
      b.title = muted() ? 'Notification sound: off (click to turn on)' : 'Notification sound: on (click to mute)';
      b.setAttribute('aria-label', b.title);
    }
    b.addEventListener('click', function () {
      sset(MUTE_KEY, muted() ? '0' : '1');
      paint();
      if (!muted()) play('notify'); // contoh suara saat dinyalakan
    });
    paint();
    host.insertBefore(b, host.firstChild);
  }

  var toastEl = null, toastTimer = null;
  function toast(text) {
    if (!text) return;
    if (!toastEl) {
      toastEl = document.createElement('a');
      toastEl.href = (cfg.announcements || 'announcements.php');
      toastEl.style.cssText = 'position:fixed;right:18px;bottom:18px;z-index:2000;max-width:320px;background:#3F1628;color:#F4EFE0;' +
        'padding:12px 16px;border-radius:12px;border:2px solid #CDBF98;box-shadow:0 10px 30px rgba(53,19,34,.35);' +
        'font:700 .85rem Lato,sans-serif;text-decoration:none;opacity:0;transform:translateY(12px);transition:opacity .25s,transform .25s;';
      document.body.appendChild(toastEl);
    }
    toastEl.textContent = '' + text;
    requestAnimationFrame(function () { toastEl.style.opacity = '1'; toastEl.style.transform = 'translateY(0)'; });
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { toastEl.style.opacity = '0'; toastEl.style.transform = 'translateY(12px)'; }, 6000);
  }

  function setBadge(n) {
    var wrap = document.querySelector('.notif-bell-wrap');
    if (!wrap) return;
    var badge = wrap.querySelector('.notif-badge');
    if (n <= 0) { if (badge) badge.remove(); return; }
    if (!badge) { badge = document.createElement('span'); badge.className = 'notif-badge'; wrap.appendChild(badge); }
    badge.textContent = n > 9 ? '9+' : String(n);
  }

  /* ---------- logika: bunyi sekali per notifikasi baru ---------- */
  function key(n) { return 'libello_sfx_' + n + '_' + uid; }
  var lastNotice = parseInt(sget(key('notice')), 10) || 0;
  var lastAnn = parseInt(sget(key('ann')), 10) || 0;

  function onLoad() {
    var played = false;
    if (cfg.notice && cfg.notice.id > lastNotice) { play(soundFor(cfg.notice.type)); played = true; }
    if (cfg.notice && cfg.notice.id > lastNotice) { lastNotice = cfg.notice.id; sset(key('notice'), lastNotice); }
    if (cfg.ann > lastAnn) { if (!played) { play('notify'); played = true; } lastAnn = cfg.ann; sset(key('ann'), lastAnn); }
    if (cfg.onload && !played) play(cfg.onload);
  }

  function poll() {
    if (document.hidden || !cfg.poll) return;
    fetch(cfg.poll, { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d || !d.ok) return;
        var fresh = false;
        if (d.notice && d.notice.id > lastNotice) {
          lastNotice = d.notice.id; sset(key('notice'), lastNotice);
          play(soundFor(d.notice.type)); toast(d.notice.title); fresh = true;
        }
        if (d.ann > lastAnn) {
          lastAnn = d.ann; sset(key('ann'), lastAnn);
          if (!fresh) { play('notify'); toast('New announcement from the library'); }
        }
        setBadge(d.total || 0);
      })
      .catch(function () {});
  }

  ready(function () {
    injectMuteButton();
    if (uid > 0) {
      onLoad();
      setInterval(poll, POLL_MS);
      document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); });
    } else if (cfg.onload) { play(cfg.onload); }
  });
})();
