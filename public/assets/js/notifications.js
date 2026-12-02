/**
 * Skytama Billing — lonceng Notification Center di header (tanpa build step).
 *
 * - Isi dropdown dimuat dari server (GET pusat-notifikasi/lonceng) setiap kali dibuka.
 * - Badge belum dibaca diperbarui dari polling /live/summary milik live.js (event
 *   "sky:live-summary", tiap 60 detik). Bila event itu tidak datang (mis. halaman tanpa
 *   menu samping), lonceng melakukan polling sendiri. Tidak bergantung pada WebSocket.
 * - Toast saat ada notifikasi baru (id terbaru bertambah) — sekali per notifikasi per tab.
 */
(function () {
  'use strict';

  const storage = {
    get(key) { try { return window.sessionStorage.getItem(key); } catch (e) { return null; } },
    set(key, value) { try { window.sessionStorage.setItem(key, value); } catch (e) { /* abaikan */ } },
  };

  const Bell = {
    init() {
      this.root = document.querySelector('[data-inbox-bell]');
      if (!this.root) return;
      this.badge = this.root.querySelector('[data-inbox-count]');
      this.toggle = this.root.querySelector('[data-inbox-toggle]');
      this.menu = this.root.querySelector('[data-inbox-menu]');
      this.lastEvent = 0;

      this.root.addEventListener('show.bs.dropdown', () => this.load());
      document.addEventListener('sky:live-summary', (e) => {
        this.lastEvent = Date.now();
        if (e.detail && e.detail.inbox) this.update(e.detail.inbox);
      });

      // Fallback: polling sendiri bila live.js tidak mengirim ringkasan dalam 75 detik.
      setInterval(() => {
        if (!document.hidden && Date.now() - this.lastEvent > 75000) this.poll();
      }, 75000);

      // "Tandai semua dibaca" di dropdown tanpa memuat ulang halaman.
      this.menu.addEventListener('submit', async (event) => {
        const form = event.target.closest('form[data-inbox-read-all]');
        if (!form) return;
        event.preventDefault();
        try {
          const res = await fetch(form.action, {
            method: 'POST',
            body: new FormData(form),
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
          });
          const data = await res.json().catch(() => ({}));
          if (typeof data.unread === 'number') this.setCount(data.unread);
          if (data.message && window.SkyToast) window.SkyToast.show(data.message, { type: res.ok ? 'success' : 'danger', timeout: 3000 });
          this.load();
        } catch (e) { /* jaringan putus */ }
      });
    },

    async load() {
      try {
        const res = await fetch(this.root.dataset.url, {
          headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
          credentials: 'same-origin',
          cache: 'no-store',
        });
        if (!res.ok || res.redirected) throw new Error('HTTP ' + res.status);
        this.menu.innerHTML = await res.text();
        if (window.SkyRelative) window.SkyRelative.refresh(this.menu);
      } catch (e) {
        this.menu.innerHTML = '<p class="text-center text-muted small py-4 mb-0">Notifikasi tidak dapat dimuat. '
          + `<a href="${this.toggle.getAttribute('href')}">Buka Pusat Notifikasi</a></p>`;
      }
    },

    async poll() {
      try {
        const res = await fetch(this.root.dataset.summary || '/live/summary', {
          headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
          credentials: 'same-origin',
          cache: 'no-store',
        });
        if (!res.ok || res.redirected) return;
        const data = await res.json();
        if (data.inbox) this.update(data.inbox);
      } catch (e) { /* coba lagi nanti */ }
    },

    setCount(count) {
      this.badge.textContent = count > 99 ? '99+' : String(count);
      this.badge.hidden = count === 0;
      this.toggle.setAttribute('aria-label', count ? `Notifikasi, ${count} belum dibaca` : 'Notifikasi');
    },

    update(inbox) {
      this.setCount(inbox.unread || 0);
      const seen = parseInt(storage.get('inbox-latest') || '0', 10);
      if (inbox.latest_id && inbox.latest_id > seen) {
        if (seen > 0 && window.SkyToast) {
          window.SkyToast.show(inbox.latest_title || 'Ada notifikasi baru.', { type: 'info', href: inbox.url, linkText: 'Lihat', timeout: 8000 });
        }
        storage.set('inbox-latest', String(inbox.latest_id));
      }
    },
  };

  document.addEventListener('DOMContentLoaded', () => Bell.init());
})();
