/* Panel "Atur tampilan" (layouts/partials/theme-panel) dan tombol ciutkan menu samping.
   Pilihan langsung diterapkan ke <html>, lalu disimpan; atribut dari server yang dipakai akhirnya. Warna turunan hanya dihitung
   di App\Services\Appearance\ThemeService, supaya pratinjau selalu sama dengan halaman berikutnya. */
(function () {
  'use strict';
  const root = document.documentElement;
  const panel = document.getElementById('theme-panel');
  const toggle = document.getElementById('sidebar-toggle');
  const relayout = () => setTimeout(() => window.dispatchEvent(new Event('resize')), 230); // grafik & peta menyesuaikan lebar

  /* ---- menu samping ciut: per perangkat, dibaca lebih awal di layouts/partials/head supaya tidak berkedip ---- */
  function syncSidebar() {
    const collapsed = root.hasAttribute('data-collapsed');
    if (toggle) {
      toggle.setAttribute('aria-expanded', String(!collapsed));
      toggle.title = collapsed ? 'Lebarkan menu samping' : 'Ciutkan menu samping';
      toggle.setAttribute('aria-label', toggle.title);
    }
    if (panel) panel.querySelectorAll('[name=menu]').forEach((r) => { r.checked = (r.value === 'collapsed') === collapsed; });
  }
  function collapse(collapsed) {
    root.toggleAttribute('data-collapsed', collapsed);
    try { localStorage.setItem('sidebarCollapsed', collapsed ? '1' : '0'); } catch (e) { /* penyimpanan diblokir: berlaku di halaman ini saja */ }
    syncSidebar();
    relayout();
  }
  if (toggle) toggle.addEventListener('click', () => collapse(!root.hasAttribute('data-collapsed')));
  syncSidebar();

  if (!panel || !panel.show) return;
  const status = document.getElementById('theme-status');
  const accent = document.getElementById('theme-accent');
  const HINT = status.textContent;
  let saved = JSON.parse(panel.dataset.current);
  let queue = {};
  let busy = false;
  let timer = null;
  let opener = null;
  const shown = {}; // pilihan terakhir yang diklik

  /** CSS tema dimuat saat pertama diperlukan. */
  function css() {
    let link = document.getElementById('theme-css');
    if (link) return link.ready || Promise.resolve();
    link = document.createElement('link');
    link.rel = 'stylesheet';
    link.id = 'theme-css';
    link.media = 'screen';
    link.href = panel.dataset.css;
    link.ready = new Promise((resolve, reject) => { link.onload = resolve; link.onerror = () => { link.remove(); reject(new Error('css')); }; });
    document.head.append(link);
    return link.ready;
  }

  function apply(state) {
    Object.entries(state.attributes).forEach(([name, value]) => root.setAttribute(name, value));
    panel.querySelectorAll('input[type=radio]:not([name=menu])').forEach((r) => { r.checked = r.value === state.settings[r.name]; });
    panel.querySelector('[name=sidebar]').checked = state.settings.sidebar === 'dark';
    accent.value = state.settings.accent;
    accent.parentElement.classList.toggle('is-custom', !panel.querySelector('input[name=accent]:checked'));
    saved = state;
    document.dispatchEvent(new CustomEvent('theme:changed'));
    relayout();
  }

  /** Satu permintaan pada satu waktu; perubahan selama menunggu digabung. */
  function send() {
    if (busy || !Object.keys(queue).length) return;
    const data = queue;
    queue = {};
    busy = true;
    status.textContent = 'Menyimpan…';
    Promise.all([css(), fetch(panel.dataset.url, {
      method: 'PUT', credentials: 'same-origin', body: JSON.stringify(data),
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
    }).then((response) => { if (!response.ok || response.redirected) throw new Error(response.status); return response.json(); })])
      .then(([, state]) => { if (Object.keys(queue).length) saved = state; else apply(state); status.textContent = 'Tersimpan'; })
      .catch((error) => {
        if (!Object.keys(queue).length) apply(saved); // kembali ke pilihan yang benar-benar tersimpan
        status.textContent = ['401', '419'].includes(error.message)
          ? 'Sesi berakhir. Muat ulang halaman lalu coba lagi.' : 'Gagal menyimpan. Periksa koneksi lalu coba lagi.';
      })
      .finally(() => { busy = false; send(); });
  }

  function change(data, delay) {
    Object.assign(queue, data);
    Object.assign(shown, data);
    css().then(() => Object.keys(data).forEach((key) => { if (key !== 'accent' && key !== 'reset') root.setAttribute('data-' + key, shown[key]); })).catch(() => {});
    clearTimeout(timer);
    timer = setTimeout(send, delay || 0);
  }

  function close() {
    panel.close();
    if (opener) opener.focus();
  }
  document.querySelectorAll('[data-theme-open]').forEach((button) => button.addEventListener('click', () => {
    opener = button;
    status.textContent = HINT;
    syncSidebar();
    if (!panel.open) panel.show();
    css().catch(() => {});
  }));
  document.getElementById('theme-close').addEventListener('click', close);
  panel.addEventListener('keydown', (event) => { if (event.key === 'Escape') { event.stopPropagation(); close(); } });
  panel.addEventListener('change', (event) => {
    const input = event.target;
    if (input.name === 'menu') collapse(input.value === 'collapsed');
    else if (input.name === 'sidebar') change({ sidebar: input.checked ? 'dark' : 'auto' });
    else if (input.type === 'radio') change({ [input.name]: input.value });
  });
  accent.addEventListener('input', () => change({ accent: accent.value }, 300));
  document.getElementById('theme-reset').addEventListener('click', () => { queue = {}; collapse(false); change({ reset: true }); });
})();
