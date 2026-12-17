/**
 * Panduan Pengguna (tanpa library):
 * 1. Pencarian langsung: indeks GET /panduan/indeks (hanya panduan yang boleh dibaca user),
 *    hasil saat mengetik, kata disorot, ↑/↓ + Enter, "/" atau Ctrl+K untuk fokus, Esc menutup.
 *    Aturan nilai sama dengan App\Support\UserGuides::search().
 * 2. Halaman panduan: bagian ## bisa dilipat, salin tautan bagian, daftar isi menyorot bagian aktif,
 *    sorotan kata dari ?sorot=..., bilah kemajuan baca, tombol kembali ke atas.
 */
(function () {
  'use strict';

  var ACCENTS = {
    'à': 'a', 'á': 'a', 'â': 'a', 'ä': 'a', 'ã': 'a', 'å': 'a', 'è': 'e', 'é': 'e', 'ê': 'e', 'ë': 'e',
    'ì': 'i', 'í': 'i', 'î': 'i', 'ï': 'i', 'ò': 'o', 'ó': 'o', 'ô': 'o', 'ö': 'o', 'õ': 'o',
    'ù': 'u', 'ú': 'u', 'û': 'u', 'ü': 'u', 'ç': 'c', 'ñ': 'n', 'ý': 'y'
  };
  var MAX_DROPDOWN = 8;

  /** Huruf kecil + tanpa aksen, panjang tetap (indeks huruf sama dengan teks asli). */
  function fold(text) {
    var out = '';
    text = String(text);
    for (var i = 0; i < text.length; i++) {
      var c = text[i].toLowerCase();
      if (c.length !== 1) c = text[i];
      out += ACCENTS[c] || c;
    }
    return out;
  }

  function terms(query) {
    var seen = {};
    return fold(String(query).slice(0, 100)).split(/[^\p{L}\p{N}]+/u).filter(function (w) {
      if (w.length < 2 || seen[w]) return false;
      seen[w] = true;
      return true;
    }).slice(0, 8);
  }

  function escapeHtml(text) {
    return String(text).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function countOf(haystack, needle) {
    var n = 0;
    for (var at = haystack.indexOf(needle); at !== -1; at = haystack.indexOf(needle, at + needle.length)) n++;
    return n;
  }

  /** Rentang [awal, akhir) tiap kata kunci di teks (sudah digabung bila bertumpuk). */
  function ranges(text, words) {
    var folded = fold(text);
    var marks = [];
    words.forEach(function (w) {
      for (var at = folded.indexOf(w); at !== -1; at = folded.indexOf(w, at + w.length)) marks.push([at, at + w.length]);
    });
    marks.sort(function (a, b) { return a[0] - b[0]; });
    var merged = [];
    marks.forEach(function (m) {
      var last = merged[merged.length - 1];
      if (last && m[0] <= last[1]) last[1] = Math.max(last[1], m[1]);
      else merged.push(m.slice());
    });
    return merged;
  }

  function highlight(text, words) {
    var html = '';
    var pos = 0;
    ranges(text, words).forEach(function (r) {
      html += escapeHtml(text.slice(pos, r[0])) + '<mark>' + escapeHtml(text.slice(r[0], r[1])) + '</mark>';
      pos = r[1];
    });
    return html + escapeHtml(text.slice(pos));
  }

  function snippet(text, words) {
    var folded = fold(text);
    var pos = -1;
    words.forEach(function (w) {
      var at = folded.indexOf(w);
      if (at !== -1 && (pos === -1 || at < pos)) pos = at;
    });
    var start = Math.max(0, (pos === -1 ? 0 : pos) - 60);
    if (start > 0) {
      var space = text.indexOf(' ', start);
      if (space !== -1 && space < (pos === -1 ? start + 1 : pos)) start = space + 1;
    }
    var out = text.slice(start, start + 180);
    if (start + 180 < text.length) out = out.replace(/\s+\S*$/, '') + ' …';
    return (start > 0 ? '… ' : '') + out;
  }

  function search(index, query) {
    var words = terms(query);
    if (!words.length) return { words: words, results: [] };
    var phrase = words.join(' ');
    var results = [];
    index.sections.forEach(function (s, order) {
      var guide = index.guides[s.g];
      if (!guide) return;
      if (!s._f) s._f = { title: fold(guide.title), heading: fold(s.h), text: fold(s.t) };
      var f = s._f;
      var score = 0;
      for (var i = 0; i < words.length; i++) {
        var w = words[i];
        var inHeading = f.heading.indexOf(w) !== -1;
        var inTitle = f.title.indexOf(w) !== -1;
        var count = countOf(f.text, w);
        if (!inHeading && !inTitle && count === 0) return;
        score += (inHeading ? 8 : 0) + (inTitle ? 3 : 0) + Math.min(count, 5);
      }
      if (words.length > 1) {
        score += (f.heading.indexOf(phrase) !== -1 ? 10 : 0) + (f.text.indexOf(phrase) !== -1 ? 4 : 0);
      }
      results.push({ section: s, guide: guide, score: score, order: order });
    });
    results.sort(function (a, b) { return b.score - a.score || a.order - b.order; });
    return { words: words, results: results };
  }

  function resultUrl(guide, section, query) {
    return guide.url + '?sorot=' + encodeURIComponent(query) + (section.id ? '#' + section.id : '');
  }

  var toastTimer;
  function toast(message) {
    var el = document.querySelector('.guide-toast');
    if (!el) {
      el = document.createElement('div');
      el.className = 'guide-toast';
      el.setAttribute('role', 'status');
      document.body.appendChild(el);
    }
    el.textContent = message;
    el.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { el.hidden = true; }, 2200);
  }

  function copyText(text) {
    if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(text);
    return new Promise(function (resolve, reject) {
      var area = document.createElement('textarea');
      area.value = text;
      area.setAttribute('readonly', '');
      area.style.position = 'fixed';
      area.style.opacity = '0';
      document.body.appendChild(area);
      area.select();
      try { document.execCommand('copy') ? resolve() : reject(); } catch (e) { reject(e); }
      area.remove();
    });
  }

  // ── 1. Pencarian ──────────────────────────────────────────────────────
  function initSearch(form) {
    var input = form.querySelector('input[type="search"]');
    var panel = form.querySelector('.guide-results');
    var status = form.querySelector('[data-guide-status]');
    var index = null;
    var loading = null;
    var items = [];
    var active = -1;
    var timer;

    function load() {
      if (!loading) {
        loading = fetch(form.dataset.indexUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
          .then(function (data) { index = data; return data; })
          .catch(function (e) { loading = null; throw e; });
      }
      return loading;
    }

    function open(html) {
      panel.innerHTML = html;
      panel.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      items = Array.prototype.slice.call(panel.querySelectorAll('.guide-result'));
      setActive(items.length ? 0 : -1, false);
    }

    function close() {
      panel.hidden = true;
      input.setAttribute('aria-expanded', 'false');
      input.removeAttribute('aria-activedescendant');
      active = -1;
    }

    function setActive(i, scroll) {
      items.forEach(function (el, n) {
        el.classList.toggle('is-active', n === i);
        el.setAttribute('aria-selected', n === i ? 'true' : 'false');
      });
      active = i;
      if (i >= 0) {
        input.setAttribute('aria-activedescendant', items[i].id);
        if (scroll) items[i].scrollIntoView({ block: 'nearest' });
      } else {
        input.removeAttribute('aria-activedescendant');
      }
    }

    function render() {
      var query = input.value.trim();
      if (!query) { close(); status.textContent = ''; return; }
      if (!index) {
        open('<div class="guide-results-status">Memuat panduan…</div>');
        load().then(render, function () {
          open('<div class="guide-results-status">Pencarian langsung tidak bisa dimuat. Tekan <kbd>Enter</kbd> untuk mencari.</div>');
        });
        return;
      }
      var found = search(index, query);
      if (!found.words.length) {
        open('<div class="guide-results-status">Ketik minimal 2 huruf.</div>');
        status.textContent = '';
        return;
      }
      if (!found.results.length) {
        open('<div class="guide-results-empty"><strong>Tidak ada hasil untuk “' + escapeHtml(query) + '”</strong>' +
          'Coba kata lain yang lebih pendek atau periksa ejaannya.</div>');
        status.textContent = 'Tidak ada hasil.';
        return;
      }
      var html = '';
      found.results.slice(0, MAX_DROPDOWN).forEach(function (r, i) {
        var s = r.section;
        var path = '<i class="bx ' + escapeHtml(r.guide.icon) + '" aria-hidden="true"></i> ' + escapeHtml(r.guide.title);
        html += '<a class="guide-result" role="option" id="guide-result-' + i + '" href="' + escapeHtml(resultUrl(r.guide, s, query)) + '">' +
          '<span class="guide-result-path">' + path + '</span>' +
          '<span class="guide-result-title">' + highlight(s.id ? s.h : r.guide.title, found.words) + '</span>' +
          (s.t ? '<span class="guide-result-snippet">' + highlight(snippet(s.t, found.words), found.words) + '</span>' : '') +
          '</a>';
      });
      var total = found.results.length;
      html += '<div class="guide-results-footer"><span>' + total + ' hasil' +
        (total > MAX_DROPDOWN ? ', ' + MAX_DROPDOWN + ' teratas' : '') + '</span>' +
        '<a href="' + escapeHtml(form.dataset.searchUrl + '?q=' + encodeURIComponent(query)) + '">Lihat semua hasil →</a></div>';
      open(html);
      status.textContent = total + ' hasil. Gunakan panah atas dan bawah untuk memilih.';
    }

    input.addEventListener('focus', function () { load().catch(function () {}); if (input.value.trim()) render(); });
    input.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(render, 60);
    });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        if (panel.hidden) { render(); return; }
        if (!items.length) return;
        e.preventDefault();
        var step = e.key === 'ArrowDown' ? 1 : -1;
        setActive((active + step + items.length) % items.length, true);
      } else if (e.key === 'Enter') {
        if (!panel.hidden && active >= 0 && items[active]) {
          e.preventDefault();
          window.location.href = items[active].href;
        }
        // selain itu: formulir dikirim ke halaman hasil pencarian
      } else if (e.key === 'Escape') {
        if (!panel.hidden) { e.preventDefault(); close(); }
        else if (input.value) { e.preventDefault(); input.value = ''; }
        else input.blur();
      }
    });
    panel.addEventListener('mousemove', function (e) {
      var el = e.target.closest('.guide-result');
      if (el && items.indexOf(el) !== active) setActive(items.indexOf(el), false);
    });
    document.addEventListener('click', function (e) {
      if (!form.contains(e.target)) close();
    });

    var card = form.closest('.guide-search-card');
    if (card) {
      card.querySelectorAll('[data-guide-topic]').forEach(function (chip) {
        chip.addEventListener('click', function (e) {
          e.preventDefault();
          input.value = chip.dataset.guideTopic;
          input.focus();
          render();
        });
      });
    }

    return input;
  }

  // ── 2. Halaman panduan ────────────────────────────────────────────────
  function initArticle(article) {
    var body = article.querySelector('.guide-body');
    if (!body) return;

    // Bungkus tiap ## + isinya menjadi bagian yang bisa dilipat.
    var sections = [];
    var current = null;
    Array.prototype.slice.call(body.children).forEach(function (node) {
      if (node.tagName === 'H2') {
        var section = document.createElement('section');
        section.className = 'guide-section';
        var content = document.createElement('div');
        content.className = 'guide-section-body';
        content.id = 'isi-' + node.id;
        body.insertBefore(section, node);
        section.appendChild(node);
        section.appendChild(content);
        current = content;
        sections.push(section);

        var toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'guide-toggle';
        toggle.setAttribute('aria-expanded', 'true');
        toggle.setAttribute('aria-controls', content.id);
        toggle.setAttribute('aria-label', 'Lipat atau buka bagian: ' + node.textContent.trim());
        toggle.innerHTML = '<i class="bx bx-chevron-down" aria-hidden="true"></i>';
        toggle.addEventListener('click', function () { setOpen(section, toggle.getAttribute('aria-expanded') !== 'true'); });
        node.insertBefore(toggle, node.firstChild);
      } else if (current) {
        current.appendChild(node);
      }
    });

    function setOpen(section, open) {
      section.querySelector('.guide-toggle').setAttribute('aria-expanded', open ? 'true' : 'false');
      section.querySelector('.guide-section-body').hidden = !open;
      section.classList.toggle('is-collapsed', !open);
      syncFoldAll();
    }

    // Tombol salin tautan di setiap judul bagian.
    body.querySelectorAll('h2[id], h3[id]').forEach(function (heading) {
      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'guide-copy';
      button.title = 'Salin tautan bagian ini';
      button.setAttribute('aria-label', 'Salin tautan bagian: ' + heading.textContent.trim());
      button.innerHTML = '<i class="bx bx-link" aria-hidden="true"></i>';
      button.addEventListener('click', function () {
        var url = location.origin + location.pathname + '#' + heading.id;
        history.replaceState(null, '', '#' + heading.id);
        copyText(url).then(function () { toast('Tautan bagian disalin'); }, function () { toast('Tautan: ' + url); });
      });
      heading.appendChild(button);
    });

    // Lipat / buka semua.
    var foldAll = document.querySelector('[data-guide-fold-all]');
    function syncFoldAll() {
      if (!foldAll) return;
      var anyOpen = sections.some(function (s) { return !s.classList.contains('is-collapsed'); });
      foldAll.querySelector('span').textContent = anyOpen ? 'Lipat semua' : 'Buka semua';
      foldAll.querySelector('i').className = 'bx ' + (anyOpen ? 'bx-collapse-vertical' : 'bx-expand-vertical') + ' me-1';
      foldAll.setAttribute('aria-pressed', anyOpen ? 'false' : 'true');
    }
    if (foldAll && sections.length > 1) {
      foldAll.hidden = false;
      foldAll.addEventListener('click', function () {
        var anyOpen = sections.some(function (s) { return !s.classList.contains('is-collapsed'); });
        sections.forEach(function (s) { setOpen(s, !anyOpen); });
      });
    }

    // Buka bagian yang memuat sebuah elemen (tujuan anchor atau sorotan kata).
    function reveal(el) {
      var section = el && el.closest('.guide-section');
      if (section && section.classList.contains('is-collapsed')) setOpen(section, true);
    }
    function revealHash() {
      var id = decodeURIComponent(location.hash.slice(1));
      var target = id && document.getElementById(id);
      if (target && body.contains(target)) {
        reveal(target);
        return target;
      }
      return null;
    }
    document.addEventListener('click', function (e) {
      var link = e.target.closest('a[href*="#"]');
      if (!link || link.pathname !== location.pathname || link.origin !== location.origin) return;
      var target = document.getElementById(decodeURIComponent(link.hash.slice(1)));
      if (target) reveal(target);
    });
    window.addEventListener('hashchange', revealHash);
    var hashTarget = revealHash();
    if (hashTarget) requestAnimationFrame(function () { hashTarget.scrollIntoView(); });

    // Panel kiri terbuka di layar lebar, tertutup di HP.
    var wide = window.matchMedia('(min-width: 992px)');
    document.querySelectorAll('[data-guide-panel]').forEach(function (panel) { panel.open = wide.matches; });
    document.querySelectorAll('[data-toc-link]').forEach(function (link) {
      link.addEventListener('click', function () {
        if (!wide.matches) link.closest('[data-guide-panel]').open = false;
      });
    });

    // Daftar isi menyorot bagian yang sedang dibaca + bilah kemajuan + tombol ke atas.
    var tocLinks = {};
    document.querySelectorAll('[data-toc-link]').forEach(function (link) { tocLinks[link.dataset.tocLink] = link; });
    var headings = Array.prototype.slice.call(body.querySelectorAll('h2[id], h3[id]')).filter(function (h) { return tocLinks[h.id]; });
    var progress = document.querySelector('[data-guide-progress]');
    var topButton = document.querySelector('[data-guide-top]');
    var activeId = null;
    var ticking = false;
    function onScroll() {
      ticking = false;
      var currentId = null;
      for (var i = 0; i < headings.length; i++) {
        if (!headings[i].offsetParent) continue; // judul ### di bagian yang dilipat
        if (headings[i].getBoundingClientRect().top <= 120) currentId = headings[i].id;
        else break;
      }
      if (currentId !== activeId) {
        if (activeId && tocLinks[activeId]) { tocLinks[activeId].classList.remove('is-active'); tocLinks[activeId].removeAttribute('aria-current'); }
        if (currentId && tocLinks[currentId]) {
          tocLinks[currentId].classList.add('is-active');
          tocLinks[currentId].setAttribute('aria-current', 'location');
          if (wide.matches) tocLinks[currentId].scrollIntoView({ block: 'nearest' });
        }
        activeId = currentId;
      }
      var rect = article.getBoundingClientRect();
      var total = rect.height - window.innerHeight;
      var done = total > 0 ? Math.min(1, Math.max(0, -rect.top / total)) : 1;
      if (progress) progress.style.width = (done * 100) + '%';
      if (topButton) topButton.hidden = window.scrollY < 600;
    }
    window.addEventListener('scroll', function () {
      if (!ticking) { ticking = true; requestAnimationFrame(onScroll); }
    }, { passive: true });
    onScroll();
    if (topButton) {
      topButton.addEventListener('click', function () {
        window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
      });
    }

    initHits(body, reveal, hashTarget);
  }

  // Sorot kata dari hasil pencarian (?sorot=...) di isi panduan, dengan bilah ↑/↓/✕.
  function initHits(body, reveal, hashTarget) {
    var params = new URLSearchParams(location.search);
    var query = params.get('sorot') || '';
    var words = terms(query);
    if (!words.length) return;

    var walker = document.createTreeWalker(body, NodeFilter.SHOW_TEXT, {
      acceptNode: function (node) {
        return node.parentNode.closest('button, mark') ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT;
      }
    });
    var nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);
    var marks = [];
    nodes.forEach(function (node) {
      var found = ranges(node.nodeValue, words);
      if (!found.length) return;
      var text = node.nodeValue;
      var fragment = document.createDocumentFragment();
      var pos = 0;
      found.forEach(function (r) {
        fragment.appendChild(document.createTextNode(text.slice(pos, r[0])));
        var mark = document.createElement('mark');
        mark.className = 'guide-hit';
        mark.textContent = text.slice(r[0], r[1]);
        fragment.appendChild(mark);
        marks.push(mark);
        pos = r[1];
      });
      fragment.appendChild(document.createTextNode(text.slice(pos)));
      node.parentNode.replaceChild(fragment, node);
    });

    var bar = document.createElement('div');
    bar.className = 'guide-hitbar';
    bar.setAttribute('role', 'region');
    bar.setAttribute('aria-label', 'Sorotan hasil pencarian');
    bar.innerHTML = '<span class="guide-hitbar-text" aria-live="polite"></span>' +
      '<button type="button" data-hit="prev" aria-label="Sorotan sebelumnya"><i class="bx bx-chevron-up" aria-hidden="true"></i></button>' +
      '<button type="button" data-hit="next" aria-label="Sorotan berikutnya"><i class="bx bx-chevron-down" aria-hidden="true"></i></button>' +
      '<button type="button" data-hit="close" aria-label="Hapus sorotan"><i class="bx bx-x" aria-hidden="true"></i></button>';
    document.body.appendChild(bar);
    document.body.classList.add('guide-has-hitbar');
    var label = bar.querySelector('.guide-hitbar-text');
    var current = -1;

    function go(i, scroll) {
      if (!marks.length) return;
      if (current >= 0) marks[current].classList.remove('is-current');
      current = (i + marks.length) % marks.length;
      var mark = marks[current];
      mark.classList.add('is-current');
      label.textContent = '“' + query + '” · ' + (current + 1) + ' dari ' + marks.length;
      if (scroll) {
        reveal(mark);
        mark.scrollIntoView({ block: 'center' });
      }
    }
    function clear() {
      marks.forEach(function (mark) {
        var parent = mark.parentNode;
        if (!parent) return;
        parent.replaceChild(document.createTextNode(mark.textContent), mark);
        parent.normalize();
      });
      marks = [];
      bar.remove();
      document.body.classList.remove('guide-has-hitbar');
      params.delete('sorot');
      var search = params.toString();
      history.replaceState(null, '', location.pathname + (search ? '?' + search : '') + location.hash);
    }

    if (!marks.length) {
      label.textContent = '“' + query + '” tidak ditemukan di halaman ini';
      bar.querySelectorAll('[data-hit="prev"], [data-hit="next"]').forEach(function (b) { b.hidden = true; });
    } else {
      // Mulai dari sorotan pertama di bagian tujuan (anchor), atau sorotan pertama di halaman.
      var start = 0;
      if (hashTarget) {
        for (var i = 0; i < marks.length; i++) {
          if (hashTarget.compareDocumentPosition(marks[i]) & Node.DOCUMENT_POSITION_FOLLOWING) { start = i; break; }
        }
      }
      go(start, !hashTarget);
    }
    bar.addEventListener('click', function (e) {
      var button = e.target.closest('button');
      if (!button) return;
      if (button.dataset.hit === 'close') clear();
      else go(current + (button.dataset.hit === 'next' ? 1 : -1), true);
    });
    document.addEventListener('keydown', function (e) {
      if (!bar.isConnected || isTyping(e.target)) return;
      if (e.key === 'Escape') clear();
    });
  }

  function isTyping(el) {
    return el && (el.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName));
  }

  function init() {
    var inputs = [];
    document.querySelectorAll('[data-guide-search]').forEach(function (form) { inputs.push(initSearch(form)); });
    var article = document.querySelector('[data-guide-article]');
    if (article) initArticle(article);

    // "/" atau Ctrl/⌘+K: fokus ke kotak cari panduan.
    document.addEventListener('keydown', function (e) {
      if (!inputs.length) return;
      var slash = e.key === '/' && !e.ctrlKey && !e.metaKey && !e.altKey && !isTyping(e.target);
      var ctrlK = (e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K');
      if (!slash && !ctrlK) return;
      e.preventDefault();
      inputs[0].focus();
      inputs[0].select();
    });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
