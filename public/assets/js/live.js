/**
 * Skytama Billing — tampilan dinamis & pemantauan langsung (tanpa build step).
 *
 * 1. Halaman live      : <x-live-indicator interval="15" /> + elemen [data-live-region="nama"].
 *                        Setiap N detik halaman yang sama diminta ulang dengan header
 *                        X-Live-Refresh (server hanya merender isi konten), lalu region yang
 *                        berubah diganti. Berhenti saat tab tidak terlihat / offline / dijeda.
 * 2. Waktu relatif     : <time data-relative datetime="ISO">  → "3 menit lalu".
 * 3. Badge menu & toast: GET /live/summary tiap 60 detik → angka di menu + toast saat bertambah.
 * 4. UX formulir       : tombol submit memuat (spinner) & tidak bisa diklik dua kali,
 *                        select[data-auto-submit], alert sukses hilang sendiri.
 * 5. Aksi cepat        : <button data-live-action="URL"> → POST AJAX + toast + refresh region.
 * 6. Filter otomatis   : form[data-live-filter] (komponen <x-filter>) tanpa tombol Cari; hasil
 *                        diganti di tempat. form[data-auto-submit-form]: muat ulang penuh.
 */
(function () {
  'use strict';

  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
  const storage = {
    get(key) { try { return window.localStorage.getItem(key); } catch (e) { return null; } },
    set(key, value) { try { window.localStorage.setItem(key, value); } catch (e) { /* mode privat */ } },
    sget(key) { try { return window.sessionStorage.getItem(key); } catch (e) { return null; } },
    sset(key, value) { try { window.sessionStorage.setItem(key, value); } catch (e) { /* abaikan */ } },
  };
  const pad = (n) => String(n).padStart(2, '0');
  const clock = (d) => `${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
  const escapeHtml = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  // ── Toast ───────────────────────────────────────────────────────────────
  const Toast = {
    container() {
      let el = document.getElementById('sky-toasts');
      if (!el) {
        el = document.createElement('div');
        el.id = 'sky-toasts';
        el.className = 'sky-toasts';
        el.setAttribute('role', 'status');
        el.setAttribute('aria-live', 'polite');
        document.body.appendChild(el);
      }
      return el;
    },
    show(message, opts = {}) {
      const type = opts.type || 'info';
      const icon = { success: 'bx-check-circle', danger: 'bx-error-circle', warning: 'bx-error', info: 'bx-bell' }[type] || 'bx-bell';
      const toast = document.createElement('div');
      toast.className = `sky-toast sky-toast-${type}`;
      toast.innerHTML = `<i class="bx ${icon}" aria-hidden="true"></i><div class="sky-toast-body">${escapeHtml(message)}`
        + (opts.href ? ` <a href="${escapeHtml(opts.href)}">${escapeHtml(opts.linkText || 'Buka')}</a>` : '')
        + '</div><button type="button" class="btn-close btn-close-sm" aria-label="Tutup"></button>';
      toast.querySelector('button').addEventListener('click', () => toast.remove());
      this.container().appendChild(toast);
      requestAnimationFrame(() => toast.classList.add('show'));
      setTimeout(() => { toast.classList.remove('show'); setTimeout(() => toast.remove(), 300); }, opts.timeout || 7000);
    },
  };
  window.SkyToast = Toast;

  // ── Waktu relatif ───────────────────────────────────────────────────────
  const Relative = {
    format(date) {
      const sec = Math.round((Date.now() - date.getTime()) / 1000);
      if (sec < 45) return 'baru saja';
      const min = Math.round(sec / 60);
      if (min < 60) return `${min} menit lalu`;
      const hour = Math.round(min / 60);
      if (hour < 24) return `${hour} jam lalu`;
      const day = Math.round(hour / 24);
      if (day < 30) return `${day} hari lalu`;
      return date.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
    },
    refresh(root = document) {
      root.querySelectorAll('time[data-relative]').forEach((el) => {
        const date = new Date(el.getAttribute('datetime'));
        if (isNaN(date)) return;
        el.textContent = this.format(date); // judul (tanggal lengkap) dirender server
      });
    },
  };
  window.SkyRelative = Relative;

  // ── Halaman live ────────────────────────────────────────────────────────
  // Perbandingan isi region: abaikan teks waktu relatif (diubah di browser) & sorotan sementara.
  const normalize = (html) => html
    .replace(/(<time\b[^>]*data-relative[^>]*>)[\s\S]*?(<\/time>)/g, '$1$2')
    .replace(/\s?live-changed/g, '')
    .replace(/\s+/g, ' ')
    .trim();

  const LivePage = {
    el: null,
    timer: null,
    busy: false,
    failures: 0,
    lastAt: null,

    init() {
      this.el = document.querySelector('[data-live-page]');
      if (!this.el) return;

      this.base = Math.max(5, parseInt(this.el.dataset.interval || '20', 10));
      this.key = 'live-paused:' + location.pathname;
      this.paused = storage.get(this.key) === '1';
      this.lastAt = new Date();

      this.el.querySelector('[data-live-toggle]')?.addEventListener('click', () => this.toggle());
      this.el.querySelector('[data-live-now]')?.addEventListener('click', () => this.tick(true));
      document.addEventListener('visibilitychange', () => {
        if (!document.hidden && !this.paused && Date.now() - this.lastAt.getTime() > this.base * 1000) this.tick();
        this.render();
      });
      window.addEventListener('online', () => { this.failures = 0; this.tick(); });
      window.addEventListener('offline', () => this.render('offline'));

      this.render();
      this.schedule();
      // Jam berjalan & umur data diperbarui tiap detik (hanya teks, tanpa request ke server).
      setInterval(() => this.renderClock(), 1000);
    },

    interval() {
      // Gagal berturut-turut → jeda makin panjang (maks. 5 menit).
      return Math.min(300, this.base * Math.pow(2, this.failures)) * 1000;
    },

    schedule() {
      clearTimeout(this.timer);
      if (this.paused || this.state === 'expired') return;
      this.timer = setTimeout(() => this.tick(), this.interval());
    },

    toggle() {
      this.paused = !this.paused;
      storage.set(this.key, this.paused ? '1' : '0');
      this.render();
      if (this.paused) clearTimeout(this.timer); else this.tick(true);
    },

    async tick(manual = false) {
      if (this.busy) return;
      if (!manual && (this.paused || document.hidden || !navigator.onLine)) { this.schedule(); return; }

      this.busy = true;
      this.render('loading');
      try {
        const res = await fetch(this.el.dataset.url || location.href, {
          headers: { 'X-Live-Refresh': '1', 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
          credentials: 'same-origin',
          cache: 'no-store',
        });

        if (res.status === 401 || res.status === 419 || (res.redirected && /\/login(\?|$)/.test(res.url))) {
          this.state = 'expired';
          this.render();
          return;
        }
        if (!res.ok) throw new Error('HTTP ' + res.status);

        const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
        const changed = this.apply(doc);
        this.failures = 0;
        this.state = 'ok';
        this.lastAt = new Date();
        if (manual) Toast.show(changed ? 'Data diperbarui.' : 'Data sudah yang terbaru.', { type: 'success', timeout: 2500 });
      } catch (e) {
        this.failures += 1;
        this.state = 'error';
      } finally {
        this.busy = false;
        this.render();
        this.schedule();
      }
    },

    /** Ganti region yang berubah. Region yang sedang dipakai user (fokus / dropdown terbuka) dilewati. */
    apply(doc) {
      let changed = 0;
      document.querySelectorAll('[data-live-region]').forEach((region) => {
        const name = region.dataset.liveRegion;
        const fresh = doc.querySelector(`[data-live-region="${CSS.escape(name)}"]`);
        if (!fresh) return;
        if (region.contains(document.activeElement) && document.activeElement !== document.body) return;
        if (region.querySelector('.dropdown-menu.show, .modal.show')) return;
        if (normalize(fresh.innerHTML) === normalize(region.innerHTML)) return;

        const before = {};
        region.querySelectorAll('[data-live-value]').forEach((el) => { before[el.dataset.liveValue] = el.textContent.trim(); });

        region.innerHTML = fresh.innerHTML;
        changed += 1;

        region.querySelectorAll('[data-live-value]').forEach((el) => {
          const key = el.dataset.liveValue;
          if (key in before && before[key] !== el.textContent.trim()) {
            el.classList.add('live-changed');
            setTimeout(() => el.classList.remove('live-changed'), 2500);
          }
        });
        Relative.refresh(region);
        region.dispatchEvent(new CustomEvent('live:updated', { bubbles: true, detail: { name } }));
      });
      return changed;
    },

    render(transient) {
      if (!this.el) return;
      const state = transient || this.state || 'ok';
      const dot = this.el.querySelector('[data-live-dot]');
      const text = this.el.querySelector('[data-live-text]');
      const toggle = this.el.querySelector('[data-live-toggle]');
      const labels = {
        loading: 'Memperbarui…',
        offline: 'Offline: menunggu koneksi',
        expired: 'Sesi berakhir: muat ulang halaman',
        error: 'Gagal memperbarui, mencoba lagi…',
      };
      let mode = state;
      let label = labels[state];
      if (!label) {
        if (this.paused) { mode = 'paused'; label = 'Dijeda'; }
        else if (document.hidden) { mode = 'paused'; label = 'Menunggu tab aktif'; }
        else { mode = 'ok'; label = null; } // jam berjalan, diisi renderClock()
      }
      this.mode = mode;
      this.el.dataset.state = mode;
      if (dot) dot.className = 'live-dot live-dot-' + mode;
      if (text && label) text.textContent = label;
      this.renderClock();
      if (toggle && toggle.dataset.paused !== String(this.paused)) {
        toggle.dataset.paused = String(this.paused);
        toggle.setAttribute('aria-pressed', this.paused ? 'true' : 'false');
        toggle.innerHTML = this.paused
          ? '<i class="bx bx-play" aria-hidden="true"></i><span class="visually-hidden">Lanjutkan pemantauan</span>'
          : '<i class="bx bx-pause" aria-hidden="true"></i><span class="visually-hidden">Jeda pemantauan</span>';
        toggle.title = this.paused ? 'Lanjutkan pembaruan otomatis' : 'Jeda pembaruan otomatis';
      }
    },

    /** Tiap detik: jam sekarang (saat live) & umur data terakhir ("data 8 dtk lalu"). */
    renderClock() {
      if (!this.el || !this.lastAt) return;
      const text = this.el.querySelector('[data-live-text]');
      const age = this.el.querySelector('[data-live-age]');
      if (this.mode === 'ok' && !this.busy && text) text.textContent = 'Live · ' + clock(new Date());
      if (age) {
        const sec = Math.max(0, Math.round((Date.now() - this.lastAt.getTime()) / 1000));
        const ago = sec < 60 ? `${sec} dtk` : sec < 3600 ? `${Math.floor(sec / 60)} mnt` : `${Math.floor(sec / 3600)} jam`;
        age.textContent = ['loading', 'expired'].includes(this.mode) ? '' : `· data ${ago} lalu`;
        age.title = 'Data terakhir diambil pukul ' + clock(this.lastAt)
          + (this.paused ? '' : `, pembaruan otomatis tiap ${this.base} detik`);
      }
    },
  };
  window.SkyLive = LivePage;

  // ── Badge menu & toast ──────────────────────────────────────────────────
  const Badges = {
    init() {
      const menu = document.querySelector('[data-live-badges]');
      if (!menu) return;
      this.menu = menu;
      this.url = menu.dataset.liveBadges;
      this.tick();
      setInterval(() => { if (!document.hidden) this.tick(); }, 60000);
      document.addEventListener('visibilitychange', () => { if (!document.hidden) this.tick(); });
    },

    async tick() {
      try {
        const res = await fetch(this.url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' });
        if (!res.ok || res.redirected) return;
        const data = await res.json();
        const items = data.items;
        this.render(items || {});
        this.notify(items || {});
        // Lonceng Notification Center (assets/js/notifications.js) memakai data yang sama.
        document.dispatchEvent(new CustomEvent('sky:live-summary', { detail: data }));
      } catch (e) { /* jaringan putus: coba lagi di putaran berikutnya */ }
    },

    render(items) {
      let total = 0;
      this.menu.querySelectorAll('[data-badge-key]').forEach((link) => {
        const count = link.dataset.badgeKey.split(',').reduce((sum, k) => sum + (items[k]?.count || 0), 0);
        let badge = link.querySelector('.menu-live-badge');
        if (!badge) {
          badge = document.createElement('span');
          badge.className = 'badge rounded-pill bg-danger ms-auto menu-live-badge';
          link.appendChild(badge);
        }
        badge.textContent = count > 99 ? '99+' : String(count);
        badge.hidden = count === 0;
        badge.setAttribute('aria-label', `${count} perlu perhatian`);
      });
      // Badge grup = jumlah anak (terlihat saat grup tertutup).
      this.menu.querySelectorAll('[data-badge-group]').forEach((group) => {
        let sum = 0;
        group.querySelectorAll('.menu-sub .menu-live-badge').forEach((b) => { if (!b.hidden) sum += parseInt(b.textContent, 10) || 0; });
        let badge = group.querySelector(':scope > .menu-link .menu-live-badge-group');
        if (!badge) {
          badge = document.createElement('span');
          badge.className = 'badge badge-center rounded-pill bg-danger ms-auto menu-live-badge-group';
          group.querySelector(':scope > .menu-link')?.appendChild(badge);
        }
        badge.textContent = sum > 99 ? '99+' : String(sum);
        badge.hidden = sum === 0;
      });
      Object.values(items).forEach((item) => { total += item.count; });
      document.title = document.title.replace(/^\(\d+\+?\) /, '');
      if (total > 0) document.title = `(${total > 99 ? '99+' : total}) ${document.title}`;
    },

    notify(items) {
      // Toast hanya saat angka BERTAMBAH dibanding pengecekan sebelumnya (antar halaman, satu tab).
      const previous = JSON.parse(storage.sget('live-badges') || 'null');
      const counts = {};
      Object.entries(items).forEach(([key, item]) => {
        counts[key] = item.count;
        if (previous && item.count > (previous[key] || 0)) {
          const diff = item.count - (previous[key] || 0);
          Toast.show(`${diff} ${item.label}.`, { type: key.includes('failed') || key.includes('offline') ? 'danger' : 'warning', href: item.url, linkText: 'Lihat', timeout: 10000 });
        }
      });
      storage.sset('live-badges', JSON.stringify(counts));
    },
  };

  // ── UX formulir & aksi cepat ────────────────────────────────────────────
  const Forms = {
    init() {
      // Tombol submit menampilkan proses & tidak bisa diklik dua kali.
      document.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || !(form instanceof HTMLFormElement) || form.hasAttribute('data-no-loading')) return;
        // Filter (GET) & form yang membuka tab baru / mengunduh file tidak berpindah halaman.
        if ((form.getAttribute('method') || 'get').toLowerCase() === 'get' || form.target === '_blank') return;
        const button = event.submitter || form.querySelector('[type="submit"]');
        if (!button || button.hasAttribute('data-no-loading') || button.classList.contains('is-loading')) return;
        // Nilai tombol (name/value) tetap terkirim: dinonaktifkan setelah event selesai.
        setTimeout(() => {
          button.dataset.originalHtml = button.innerHTML;
          button.disabled = true;
          button.classList.add('is-loading');
          button.insertAdjacentHTML('afterbegin', '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>');
          // Pengaman: bila respons berupa unduhan (halaman tidak berganti), tombol aktif lagi.
          setTimeout(() => restore(button), 20000);
        }, 0);
      });
      // Kembali lewat tombol Back (bfcache): pulihkan tombol.
      const restore = (b) => {
        if (!b.classList.contains('is-loading')) return;
        b.disabled = false;
        b.classList.remove('is-loading');
        if (b.dataset.originalHtml) b.innerHTML = b.dataset.originalHtml;
      };
      window.addEventListener('pageshow', () => document.querySelectorAll('button.is-loading').forEach(restore));

      document.addEventListener('change', (event) => {
        const el = event.target;
        if (el.matches?.('[data-auto-submit]') && el.form) el.form.requestSubmit();
      });

      // Alert sukses hilang sendiri; alert error tetap sampai ditutup.
      document.querySelectorAll('.alert-success.alert-dismissible').forEach((alert) => {
        setTimeout(() => { alert.classList.remove('show'); setTimeout(() => alert.remove(), 300); }, 8000);
      });

      document.addEventListener('click', async (event) => {
        const button = event.target.closest?.('[data-live-action]');
        if (!button) return;
        event.preventDefault();
        if (button.dataset.confirm && !window.confirm(button.dataset.confirm)) return;

        const original = button.innerHTML;
        button.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>' + (button.dataset.busyText || 'Memproses…');
        try {
          const res = await fetch(button.dataset.liveAction, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
          });
          const data = await res.json().catch(() => ({}));
          Toast.show(data.message || (res.ok ? 'Selesai.' : 'Gagal memproses.'), { type: res.ok ? 'success' : 'danger' });
          LivePage.tick();
        } catch (e) {
          Toast.show('Koneksi terputus. Coba lagi.', { type: 'danger' });
        } finally {
          button.disabled = false;
          button.innerHTML = original;
        }
      });
    },
  };

  // ── Filter otomatis (tanpa tombol Cari) ─────────────────────────────────
  // form[data-live-filter]: pilihan berubah → langsung; mengetik → setelah berhenti 450 ms.
  // Halaman diminta dengan X-Live-Refresh (hanya konten), lalu semua isi konten di
  // sekitar form diganti; form itu sendiri tetap (fokus & ketikan tidak hilang).
  // form[data-auto-submit-form]: sama, tetapi memuat ulang halaman penuh.
  const TEXT_INPUT = 'input[type="text"], input[type="search"], input[type="number"], input[type="email"], input[type="tel"], input:not([type])';
  const LiveFilter = {
    timers: new WeakMap(),
    controller: null,
    current: location.href,

    init() {
      const onInput = (event) => {
        const el = event.target;
        const form = el?.form;
        if (!form || !this.handles(form)) return;
        if (event.type === 'input') {
          if (el.matches(TEXT_INPUT)) this.later(form, 450);
        } else {
          this.later(form, 0); // select/tanggal/centang; teks saat blur (tidak dikirim ulang bila URL sama)
        }
      };
      document.addEventListener('input', onInput);
      // Select2 memicu "change" lewat jQuery (tidak sampai ke addEventListener), jadi
      // "change" didengarkan lewat jQuery bila ada (event asli juga tertangkap di sini).
      if (window.jQuery) window.jQuery(document).on('change', 'form[data-live-filter] :input, form[data-auto-submit-form] :input', (e) => onInput({ type: 'change', target: e.target }));
      else document.addEventListener('change', onInput);

      document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-live-filter')) return;
        event.preventDefault();
        this.run(form);
      });
    },

    handles(form) {
      return form.hasAttribute('data-live-filter') || form.hasAttribute('data-auto-submit-form');
    },

    later(form, delay) {
      clearTimeout(this.timers.get(form));
      this.timers.set(form, setTimeout(() => {
        if (form.hasAttribute('data-live-filter')) this.run(form);
        else if (this.urlFor(form).href !== location.href) form.submit();
      }, delay));
    },

    /** URL hasil filter: nilai kosong & nomor halaman dibuang supaya URL tetap rapi. */
    urlFor(form) {
      const url = new URL(form.getAttribute('action') || location.href, location.href);
      url.search = '';
      new FormData(form).forEach((value, key) => {
        if (typeof value === 'string' && value.trim() !== '' && key !== 'page') url.searchParams.append(key, value);
      });
      return url;
    },

    async run(form) {
      const url = this.urlFor(form);
      if (url.href === this.current) return;
      this.current = url.href;

      const content = document.querySelector('[data-live-content]');
      if (!content || !content.contains(form)) { location.href = url.href; return; }

      this.controller?.abort();
      const controller = new AbortController();
      this.controller = controller;
      this.busy(form, content, true);

      try {
        const res = await fetch(url.href, {
          headers: { 'X-Live-Refresh': '1', 'X-Live-Filter': '1', 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
          credentials: 'same-origin',
          cache: 'no-store',
          signal: controller.signal,
        });
        if (!res.ok || (res.redirected && new URL(res.url).pathname !== url.pathname)) throw new Error('HTTP ' + res.status);

        const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
        if (!this.swap(form, content, doc)) throw new Error('struktur berbeda');
        history.replaceState(history.state, '', url.href);
      } catch (e) {
        if (e.name === 'AbortError') return;
        location.href = url.href; // cadangan: muat halaman penuh
      } finally {
        if (this.controller === controller) {
          this.controller = null;
          this.busy(form, content, false);
        }
      }
    },

    busy(form, content, on) {
      content.classList.toggle('is-filtering', on);
      form.setAttribute('aria-busy', on ? 'true' : 'false');
      form.querySelectorAll('[data-filter-busy]').forEach((el) => el.classList.toggle('d-none', !on));
    },

    /**
     * Ganti semua isi konten kecuali form yang sedang dipakai: dari form naik ke
     * kontainer konten, saudara-saudara di tiap tingkat diganti versi baru.
     */
    swap(form, content, doc) {
      const index = [...content.querySelectorAll('form[data-live-filter]')].indexOf(form);
      const fresh = doc.querySelectorAll('form[data-live-filter]')[index];
      if (!fresh) return false;

      // Pastikan kedalaman jalur sama sebelum mengubah apa pun.
      let a = form; let b = fresh;
      while (a !== content) {
        a = a.parentNode; b = b.parentNode;
        if (!a || !b) return false;
        if ((a === content) !== (b === doc.body)) return false;
      }

      // Bagian dalam form yang ikut berubah (mis. tombol Reset).
      const freshSync = fresh.querySelectorAll('[data-filter-sync]');
      form.querySelectorAll('[data-filter-sync]').forEach((el, i) => { if (freshSync[i]) el.innerHTML = freshSync[i].innerHTML; });

      const keepLive = LivePage.el;
      let oldNode = form; let newNode = fresh;
      while (oldNode !== content) {
        const oldParent = oldNode.parentNode; const newParent = newNode.parentNode;
        [...oldParent.childNodes].forEach((n) => { if (n !== oldNode) n.remove(); });
        let before = true;
        [...newParent.childNodes].forEach((n) => {
          if (n === newNode) { before = false; return; }
          const node = document.importNode(n, true);
          if (before) oldParent.insertBefore(node, oldNode); else oldParent.appendChild(node);
        });
        oldNode = oldParent; newNode = newParent;
      }

      // Indikator live lama dipertahankan (pengatur jedanya tetap terhubung).
      const freshLive = content.querySelector('[data-live-page]');
      if (keepLive && freshLive && freshLive !== keepLive) freshLive.replaceWith(keepLive);

      Relative.refresh(content);
      content.dispatchEvent(new CustomEvent('live:swapped', { bubbles: true }));
      return true;
    },
  };

  document.addEventListener('DOMContentLoaded', () => {
    Relative.refresh();
    setInterval(() => Relative.refresh(), 30000);
    Forms.init();
    LivePage.init();
    Badges.init();
    LiveFilter.init();
  });
})();
