/* SKYTAMA landing page — interaksi ringan tanpa library (menu, slider, lightbox, filter galeri). */
(function () {
  'use strict';
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Logo gagal dimuat (URL salah / file hilang) → tampilkan nama brand.
  document.querySelectorAll('img[data-logo]').forEach(function (img) {
    var fallback = function () {
      var alt = img.nextElementSibling;
      img.hidden = true;
      img.style.display = 'none';
      if (alt && alt.classList.contains('brand-fallback')) alt.hidden = false;
    };
    if (img.complete && img.naturalWidth === 0) fallback(); else img.addEventListener('error', fallback);
  });

  // Animasi muncul saat di-scroll (tanpa JS / reduced-motion: langsung tampil).
  if (!reduceMotion && 'IntersectionObserver' in window) {
    var targets = document.querySelectorAll('.section-head, .about-text, .about-visual, .packages, .grid, .promo-card, .coverage > *, .contact > *, .gallery-grid');
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (en.isIntersecting) { en.target.classList.add('is-visible'); io.unobserve(en.target); }
      });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
    targets.forEach(function (el) {
      var r = el.getBoundingClientRect();
      if (r.top < window.innerHeight) return; // sudah terlihat saat dimuat: jangan disembunyikan
      el.setAttribute('data-reveal', '');
      io.observe(el);
    });
    document.documentElement.classList.add('js-reveal');
  }

  // Header: bayangan saat di-scroll.
  var header = document.querySelector('[data-header]');
  var onScroll = function () { if (header) header.classList.toggle('is-scrolled', window.scrollY > 8); };
  window.addEventListener('scroll', onScroll, { passive: true });
  onScroll();

  // Menu mobile.
  var toggle = document.querySelector('[data-nav-toggle]');
  var nav = document.querySelector('[data-nav]');
  if (toggle && nav) {
    var setOpen = function (open) {
      nav.classList.toggle('is-open', open);
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      toggle.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
    };
    toggle.addEventListener('click', function () { setOpen(!nav.classList.contains('is-open')); });
    nav.addEventListener('click', function (e) { if (e.target.closest('a')) setOpen(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });
  }

  // Slider hero.
  document.querySelectorAll('[data-slider]').forEach(function (slider) {
    var slides = Array.prototype.slice.call(slider.querySelectorAll('[data-slide]'));
    var dots = Array.prototype.slice.call(slider.querySelectorAll('[data-dot]'));
    if (slides.length < 2) return;
    var index = 0, timer = null;

    var show = function (i) {
      index = (i + slides.length) % slides.length;
      slides.forEach(function (s, n) {
        var active = n === index;
        s.classList.toggle('is-active', active);
        s.setAttribute('aria-hidden', active ? 'false' : 'true');
        s.querySelectorAll('a, button').forEach(function (el) { el.tabIndex = active ? 0 : -1; });
        var img = s.querySelector('img[data-src]');
        if (active && img) { img.src = img.getAttribute('data-src'); img.removeAttribute('data-src'); }
      });
      dots.forEach(function (d, n) { d.setAttribute('aria-current', n === index ? 'true' : 'false'); });
      // Muat gambar slide berikutnya lebih awal.
      var next = slides[(index + 1) % slides.length].querySelector('img[data-src]');
      if (next) { next.src = next.getAttribute('data-src'); next.removeAttribute('data-src'); }
    };
    var stop = function () { if (timer) clearInterval(timer); timer = null; };
    var start = function () { if (!reduceMotion) { stop(); timer = setInterval(function () { show(index + 1); }, 6500); } };

    dots.forEach(function (d, n) { d.addEventListener('click', function () { show(n); start(); }); });
    var prev = slider.querySelector('[data-prev]'), nextBtn = slider.querySelector('[data-next]');
    if (prev) prev.addEventListener('click', function () { show(index - 1); start(); });
    if (nextBtn) nextBtn.addEventListener('click', function () { show(index + 1); start(); });
    slider.addEventListener('mouseenter', stop);
    slider.addEventListener('mouseleave', start);
    slider.addEventListener('focusin', stop);
    document.addEventListener('visibilitychange', function () { document.hidden ? stop() : start(); });

    var x0 = null;
    slider.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
    slider.addEventListener('touchend', function (e) {
      if (x0 === null) return;
      var dx = e.changedTouches[0].clientX - x0;
      if (Math.abs(dx) > 40) { show(index + (dx < 0 ? 1 : -1)); start(); }
      x0 = null;
    });

    show(0);
    start();
  });

  // Lightbox galeri.
  var lightbox = document.querySelector('[data-lightbox]');
  if (lightbox && typeof lightbox.showModal === 'function') {
    var lbImg = lightbox.querySelector('img');
    var lbCap = lightbox.querySelector('figcaption');
    document.addEventListener('click', function (e) {
      var trigger = e.target.closest('[data-full]');
      if (!trigger) return;
      lbImg.src = trigger.getAttribute('data-full');
      lbImg.alt = trigger.getAttribute('data-caption') || '';
      lbCap.textContent = trigger.getAttribute('data-caption') || '';
      lightbox.showModal();
    });
    lightbox.addEventListener('click', function (e) { if (e.target === lightbox || e.target.closest('[data-close]')) lightbox.close(); });
  }

  // Filter kategori galeri.
  var filter = document.querySelector('[data-filter]');
  if (filter) {
    var items = document.querySelectorAll('[data-category]');
    filter.addEventListener('click', function (e) {
      var btn = e.target.closest('button[data-value]');
      if (!btn) return;
      var value = btn.getAttribute('data-value');
      filter.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'); });
      items.forEach(function (it) { it.hidden = value !== '' && it.getAttribute('data-category') !== value; });
    });
  }

  // Pratinjau admin: simulasi layar HP (iframe 390 px berisi halaman yang sama, media query ikut berlaku).
  var mobileBtn = document.querySelector('[data-preview-mobile]');
  if (mobileBtn && window.self === window.top) {
    var overlay = null;
    var snapshot = '<!DOCTYPE html>' + document.documentElement.outerHTML.replace('<html', '<html data-preview-frame');
    mobileBtn.addEventListener('click', function () {
      if (overlay) { overlay.remove(); overlay = null; mobileBtn.setAttribute('aria-pressed', 'false'); mobileBtn.textContent = 'Lihat di HP'; return; }
      overlay = document.createElement('div');
      overlay.className = 'preview-device';
      var frame = document.createElement('iframe');
      frame.title = 'Pratinjau tampilan HP';
      frame.srcdoc = snapshot;
      overlay.appendChild(frame);
      var closeBtn = document.createElement('button');
      closeBtn.type = 'button';
      closeBtn.className = 'preview-device-close';
      closeBtn.textContent = '× Tutup tampilan HP';
      closeBtn.addEventListener('click', function () { mobileBtn.click(); });
      overlay.appendChild(closeBtn);
      overlay.addEventListener('click', function (e) { if (e.target === overlay) mobileBtn.click(); });
      overlay.addEventListener('keydown', function (e) { if (e.key === 'Escape') mobileBtn.click(); });
      document.body.appendChild(overlay);
      closeBtn.focus();
      mobileBtn.setAttribute('aria-pressed', 'true');
      mobileBtn.textContent = 'Tampilan desktop';
    });
  }

  // Halaman terima kasih: buka chat WA otomatis (fallback gateway).
  var auto = document.querySelector('[data-auto-open]');
  if (auto) { setTimeout(function () { window.location.href = auto.getAttribute('href'); }, 1800); }
})();
