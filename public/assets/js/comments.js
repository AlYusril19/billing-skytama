/**
 * Skytama Billing — @mention di form komentar (<x-comments>).
 * Ketik "@" + huruf → daftar user yang BERHAK melihat objek (dari server). Memilih nama
 * menyisipkan "@Nama Lengkap " dan menambah input tersembunyi mentions[]. Server tetap
 * memvalidasi ulang (user tanpa akses ditolak).
 */
(function () {
  'use strict';

  const init = (form) => {
    const input = form.querySelector('[data-mention-input]');
    const menu = form.querySelector('[data-mention-menu]');
    const ids = form.querySelector('[data-mention-ids]');
    let timer = null;
    let active = -1;
    let query = null; // {start, text}

    const close = () => { menu.classList.remove('show'); active = -1; query = null; };

    const current = () => {
      const pos = input.selectionStart;
      const before = input.value.slice(0, pos);
      const m = before.match(/(^|\s)@([^\s@]{0,30}(?:\s[^\s@]{0,30})?)$/);
      return m ? { start: pos - m[2].length - 1, text: m[2] } : null;
    };

    const pick = (user) => {
      if (!query) return;
      const pos = input.selectionStart;
      const insert = `@${user.name} `;
      input.value = input.value.slice(0, query.start) + insert + input.value.slice(pos);
      const caret = query.start + insert.length;
      input.setSelectionRange(caret, caret);
      if (!ids.querySelector(`input[value="${user.id}"]`)) {
        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'mentions[]';
        hidden.value = user.id;
        ids.appendChild(hidden);
      }
      close();
      input.focus();
    };

    const render = (users) => {
      menu.innerHTML = '';
      if (!users.length) {
        const empty = document.createElement('span');
        empty.className = 'dropdown-item-text small text-muted';
        empty.textContent = 'Tidak ada user berhak dengan nama itu.';
        menu.appendChild(empty);
      }
      users.forEach((u, i) => {
        const item = document.createElement('button');
        item.type = 'button';
        item.className = 'dropdown-item';
        item.setAttribute('role', 'option');
        item.textContent = u.name;
        item.addEventListener('mousedown', (e) => { e.preventDefault(); pick(u); });
        item.dataset.index = i;
        menu.appendChild(item);
      });
      menu._users = users;
      active = users.length ? 0 : -1;
      highlight();
      menu.classList.add('show');
    };

    const highlight = () => menu.querySelectorAll('.dropdown-item').forEach((el, i) => el.classList.toggle('active', i === active));

    input.addEventListener('input', () => {
      query = current();
      if (!query) { close(); return; }
      clearTimeout(timer);
      timer = setTimeout(async () => {
        try {
          const res = await fetch(`${form.dataset.mentionUrl}?q=${encodeURIComponent(query ? query.text : '')}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin',
          });
          if (!res.ok) return;
          const { users } = await res.json();
          if (query) render(users);
        } catch (e) { close(); }
      }, 200);
    });

    input.addEventListener('keydown', (e) => {
      if (!menu.classList.contains('show') || !menu._users?.length) return;
      if (e.key === 'ArrowDown') { e.preventDefault(); active = (active + 1) % menu._users.length; highlight(); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); active = (active - 1 + menu._users.length) % menu._users.length; highlight(); }
      else if (e.key === 'Enter' || e.key === 'Tab') { if (active >= 0) { e.preventDefault(); pick(menu._users[active]); } }
      else if (e.key === 'Escape') { close(); }
    });
    input.addEventListener('blur', () => setTimeout(close, 150));
  };

  document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('form[data-comment-form]').forEach(init));
})();
