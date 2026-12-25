/* Pencarian menyeluruh di bar atas (layouts/partials/navbar) dan halaman hasilnya (search/index).
   Menu dicari langsung dari menu samping, jadi otomatis hanya yang boleh dibuka; data & panduan dari server. */
(function () {
  'use strict';
  const form = document.querySelector('[data-global-search]');
  if (!form) return;
  const input = form.querySelector('input[type=search]');
  const box = form.querySelector('.search-results');
  const status = form.querySelector('[data-search-status]');
  const MIN = 2;
  let timer = null;
  let request = null;
  let active = -1;

  const words = (text) => text.toLowerCase().split(/\s+/).filter(Boolean);

  function el(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text) node.textContent = text;
    return node;
  }

  /** Teks biasa dengan kata yang cocok dibungkus <mark>. */
  function marked(tag, text, terms) {
    const node = el(tag);
    const pattern = terms.map((t) => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|');
    text.split(new RegExp('(' + pattern + ')', 'i')).forEach((part, i) => node.append(i % 2 ? el('mark', '', part) : part));
    return node;
  }

  function menuGroup(query) {
    const terms = words(query);
    const items = [];
    document.querySelectorAll('#layout-menu .menu-item > a.menu-link:not(.menu-toggle)').forEach((link) => {
      const title = link.querySelector('div').textContent.trim();
      const parent = link.closest('.menu-sub')?.parentElement.querySelector(':scope > .menu-toggle > div').textContent.trim() || '';
      const text = (parent + ' ' + title).toLowerCase();
      if (terms.every((t) => text.includes(t))) items.push({ title, subtitle: parent, url: link.href, own: terms.some((t) => title.toLowerCase().includes(t)) });
    });
    items.sort((a, b) => b.own - a.own);
    return { key: 'menu', label: 'Menu', icon: 'bx-menu', total: items.length, more: null, items: items.slice(0, 5) };
  }

  function row(item, icon, terms) {
    const link = el('a', 'search-item');
    link.href = item.url;
    const mark = el('i', 'bx ' + icon);
    mark.setAttribute('aria-hidden', 'true');
    const text = el('span');
    text.append(marked('b', item.title, terms));
    if (item.subtitle) text.append(marked('small', item.subtitle, terms));
    link.append(mark, text);
    return link;
  }

  /* ---- halaman hasil: tambahkan kelompok Menu ---- */
  const page = document.querySelector('[data-search-page]');
  if (page) {
    const group = menuGroup(page.dataset.searchPage);
    if (group.items.length) {
      const card = el('section', 'card search-card');
      card.append(el('h2', 'search-group', group.label), ...group.items.map((item) => row(item, group.icon, words(page.dataset.searchPage))));
      page.prepend(card);
      document.querySelector('[data-search-empty]').hidden = true;
    }
  }

  /* ---- dropdown ---- */
  const options = () => [...box.querySelectorAll('a')];

  function select(index) {
    const all = options();
    active = all.length ? (index + all.length) % all.length : -1;
    all.forEach((option, i) => {
      option.classList.toggle('active', i === active);
      option.setAttribute('aria-selected', String(i === active));
    });
    if (active < 0) return input.removeAttribute('aria-activedescendant');
    input.setAttribute('aria-activedescendant', all[active].id);
    all[active].scrollIntoView({ block: 'nearest' });
  }

  function open(show) {
    box.hidden = !show;
    input.setAttribute('aria-expanded', String(show));
    if (!show) { active = -1; input.removeAttribute('aria-activedescendant'); }
  }

  function render(query, groups, note) {
    const terms = words(query);
    box.replaceChildren();
    groups.filter((g) => g.items.length).forEach((group) => {
      const part = el('div');
      const head = el('div', 'search-group', group.label);
      head.id = 'search-group-' + group.key;
      part.setAttribute('role', 'group');
      part.setAttribute('aria-labelledby', head.id);
      part.append(head, ...group.items.map((item) => row(item, group.icon, terms)));
      if (group.more) {
        const more = el('a', 'search-more', 'Lihat semua ' + group.total + ' hasil');
        more.href = group.more;
        part.append(more);
      }
      box.append(part);
    });
    options().forEach((option, i) => { option.id = 'search-option-' + i; option.tabIndex = -1; option.setAttribute('role', 'option'); option.setAttribute('aria-selected', 'false'); });
    if (note) box.append(el('p', 'search-note', note));
    active = -1;
    input.removeAttribute('aria-activedescendant');
    open(true);
  }

  function run() {
    const query = input.value.trim();
    if (request) request.abort();
    if (query.length < MIN) return open(false);
    const menu = menuGroup(query);
    render(query, [menu], 'Mencari…');
    request = new AbortController();
    const signal = request.signal;
    fetch(form.action + '?q=' + encodeURIComponent(query), { headers: { Accept: 'application/json' }, credentials: 'same-origin', signal })
      .then((response) => { if (!response.ok || response.redirected) throw new Error(response.status); return response.json(); })
      .then((data) => {
        if (signal.aborted) return;
        const keep = active; // pilihan panah yang sudah dibuat di kelompok Menu tidak hilang
        render(query, [menu, ...data.groups], '');
        const count = options().length;
        if (!count) render(query, [], 'Tidak ada hasil untuk “' + query + '”. Coba kata yang lebih pendek.');
        else if (keep >= 0 && keep < menu.items.length) select(keep);
        status.textContent = count ? count + ' hasil' : 'Tidak ada hasil';
      })
      .catch((error) => {
        if (error.name === 'AbortError') return;
        render(query, [menu], ['401', '419'].includes(error.message) ? 'Sesi berakhir. Muat ulang halaman lalu masuk lagi.'
          : error.message === '429' ? 'Terlalu banyak pencarian. Tunggu sebentar lalu coba lagi.' : 'Pencarian gagal. Periksa koneksi lalu coba lagi.');
      });
  }

  input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(run, 250); });
  input.addEventListener('focus', () => { if (box.hidden && input.value.trim().length >= MIN && !page) run(); });
  input.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !box.hidden) { event.preventDefault(); open(false); }
    else if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && !box.hidden) { event.preventDefault(); select(event.key === 'ArrowDown' ? active + 1 : (active < 0 ? -1 : active - 1)); }
    else if (event.key === 'Enter' && !box.hidden && active >= 0) { event.preventDefault(); options()[active].click(); }
  });
  form.addEventListener('submit', (event) => { if (input.value.trim().length < MIN) event.preventDefault(); });
  document.addEventListener('pointerdown', (event) => { if (!form.contains(event.target)) open(false); });
  form.addEventListener('focusout', (event) => { if (event.relatedTarget && !form.contains(event.relatedTarget)) open(false); });

  // Ctrl/⌘+K di mana saja; di halaman Panduan pintasan itu milik kotak cari panduan (guide.js).
  document.addEventListener('keydown', (event) => {
    if (!(event.ctrlKey || event.metaKey) || event.key.toLowerCase() !== 'k' || document.querySelector('[data-guide-search]')) return;
    event.preventDefault();
    input.focus();
    input.select();
  });
})();
