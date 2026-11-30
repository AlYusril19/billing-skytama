/*
 * Skytama Billing: logout otomatis saat tidak ada aktivitas.
 *
 * Konfigurasi dari <meta name="idle-timeout"> (layouts/partials/head.blade.php,
 * nilai dari SESSION_IDLE_TIMEOUT). Cara kerja:
 * - Aktivitas = gerak mouse, klik, ketik, scroll, sentuh. Dicatat di localStorage,
 *   jadi aktivitas di satu tab menjaga tab Billing lain tetap masuk.
 * - Saat ada aktivitas setelah >= 30 detik diam, browser mengirim POST session/ping
 *   supaya server tahu user masih ada (server punya batas yang sama + 60 detik).
 * - `warning` detik sebelum batas muncul peringatan dengan hitung mundur.
 * - Saat batas tercapai: POST logout (reason=idle), semua tab Billing diarahkan ke login.
 * Tidak ada polling ke server selama user diam; hitung mundur murni di browser.
 */
(function () {
  'use strict';

  const meta = document.querySelector('meta[name="idle-timeout"]');
  const timeout = meta ? parseInt(meta.content, 10) * 1000 : 0;
  if (!timeout) return;

  const warning = Math.min(parseInt(meta.dataset.warning || '60', 10) * 1000, Math.floor(timeout / 2));
  const urls = { ping: meta.dataset.ping, logout: meta.dataset.logout, login: meta.dataset.login };
  const KEY_ACTIVE = 'sky:last-activity';
  const KEY_PENDING = 'sky:idle-logout-pending';
  const KEY_DONE = 'sky:idle-logout';
  const PING_GAP = 30000;

  const store = {
    get(key) { try { return parseInt(localStorage.getItem(key) || '0', 10) || 0; } catch (e) { return 0; } },
    set(key, value) { try { localStorage.setItem(key, String(value)); } catch (e) { /* mode privat */ } },
  };
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

  // Halaman baru dibuka = aktivitas (server juga sudah mencatatnya).
  let localActivity = Date.now();
  let lastPing = Date.now();
  let finished = false;
  let dialog = null;
  store.set(KEY_ACTIVE, localActivity);

  const lastActivity = () => Math.max(localActivity, store.get(KEY_ACTIVE));

  function ping() {
    lastPing = Date.now();
    fetch(urls.ping, {
      method: 'POST',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
      credentials: 'same-origin',
      cache: 'no-store',
    }).then((res) => {
      // Server sudah mengakhiri sesi (mis. laptop tidur lama): langsung ke login.
      if (res.status === 401 || res.status === 419) goToLogin();
    }).catch(() => { /* offline: dicoba lagi pada aktivitas berikutnya */ });
  }

  function activity() {
    if (finished) return;
    const now = Date.now();
    if (now - localActivity < 1000) return; // mousemove sangat sering: cukup 1x per detik
    localActivity = now;
    store.set(KEY_ACTIVE, now);
    if (dialog) hideWarning();
    if (now - lastPing >= PING_GAP) ping();
  }

  function format(ms) {
    const s = Math.max(0, Math.ceil(ms / 1000));
    return s >= 60 ? `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}` : `${s} detik`;
  }

  function showWarning(remaining) {
    if (!dialog) {
      dialog = document.createElement('div');
      dialog.className = 'sky-idle';
      dialog.innerHTML = `
        <div class="sky-idle-box" role="alertdialog" aria-modal="true" aria-labelledby="sky-idle-title" aria-describedby="sky-idle-text">
          <i class="bx bx-time-five sky-idle-icon" aria-hidden="true"></i>
          <h5 id="sky-idle-title" class="mb-1">Masih di sana?</h5>
          <p id="sky-idle-text" class="mb-3">Demi keamanan, Anda akan keluar otomatis dalam
            <strong data-idle-count></strong> karena tidak ada aktivitas.</p>
          <div class="d-flex gap-2 justify-content-center flex-wrap">
            <button type="button" class="btn btn-primary" data-idle-stay>Saya masih di sini</button>
            <button type="button" class="btn btn-outline-secondary" data-idle-out>Keluar sekarang</button>
          </div>
        </div>`;
      dialog.querySelector('[data-idle-stay]').addEventListener('click', () => {
        localActivity = 0; // paksa dicatat walau baru saja ada gerakan
        activity();
      });
      dialog.querySelector('[data-idle-out]').addEventListener('click', () => logout());
      document.body.appendChild(dialog);
      dialog.querySelector('[data-idle-stay]').focus({ preventScroll: true });
      document.title = `⚠ ${document.title.replace(/^⚠ /, '')}`;
    }
    dialog.querySelector('[data-idle-count]').textContent = format(remaining);
  }

  function hideWarning() {
    if (!dialog) return;
    dialog.remove();
    dialog = null;
    document.title = document.title.replace(/^⚠ /, '');
  }

  function goToLogin() {
    finished = true;
    window.location.replace(urls.login);
  }

  function showLeaving() {
    hideWarning();
    const el = document.createElement('div');
    el.className = 'sky-idle';
    el.innerHTML = '<div class="sky-idle-box" role="status"><span class="spinner-border text-primary mb-2" aria-hidden="true"></span><p class="mb-0">Mengakhiri sesi…</p></div>';
    document.body.appendChild(el);
  }

  async function logout() {
    if (finished) return;
    finished = true;
    showLeaving();

    // Tab lain mungkin sedang logout pada detik yang sama: cukup satu yang mengirim.
    const pending = store.get(KEY_PENDING);
    if (Date.now() - pending > 10000) {
      store.set(KEY_PENDING, Date.now());
      try {
        const body = new URLSearchParams({ _token: csrf(), reason: 'idle' });
        // redirect: manual → pesan "otomatis keluar" tidak terpakai oleh fetch, tapi oleh halaman login.
        await fetch(urls.logout, { method: 'POST', body, credentials: 'same-origin', redirect: 'manual' });
      } catch (e) { /* tetap ke login; server juga mengakhiri sesi sendiri */ }
      store.set(KEY_DONE, Date.now());
    }
    goToLogin();
  }

  function check() {
    if (finished) return;
    const remaining = lastActivity() + timeout - Date.now();
    if (remaining <= 0) logout();
    else if (remaining <= warning) showWarning(remaining);
    else hideWarning();
  }

  ['mousemove', 'mousedown', 'keydown', 'wheel', 'scroll', 'touchstart', 'pointerdown'].forEach((type) => {
    window.addEventListener(type, activity, { passive: true, capture: true });
  });

  // Aktivitas / logout di tab lain.
  window.addEventListener('storage', (e) => {
    if (e.key === KEY_ACTIVE) check();
    if (e.key === KEY_DONE && !finished) { finished = true; showLeaving(); goToLogin(); }
  });

  // Timer di tab latar belakang diperlambat browser; laptop bisa tidur. Cek ulang saat kembali.
  document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });
  window.addEventListener('focus', check);

  setInterval(check, 1000);
})();
