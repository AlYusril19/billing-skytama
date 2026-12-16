/*
 * Cetak langsung tanpa tab baru: tautan bertanda [data-print-frame] memuat halamannya
 * di iframe tersembunyi lalu membuka dialog print browser. Halaman tujuan memakai
 * @media print layout (sidebar, navbar, tombol .no-print disembunyikan).
 * Ctrl/Cmd/Shift-klik atau klik tengah tetap membuka halaman seperti biasa.
 */
(function () {
  'use strict';

  var busy = false;

  function restore(link) {
    busy = false;
    link.classList.remove('disabled');
    link.removeAttribute('aria-busy');
  }

  function printInFrame(link) {
    if (busy) return;
    busy = true;
    link.classList.add('disabled');
    link.setAttribute('aria-busy', 'true');

    var old = document.getElementById('print-frame');
    if (old) old.remove();

    var frame = document.createElement('iframe');
    frame.id = 'print-frame';
    frame.title = 'Pratinjau cetak';
    frame.setAttribute('aria-hidden', 'true');
    frame.tabIndex = -1;
    frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden';

    var fallback = setTimeout(function () {
      // Halaman tidak termuat (jaringan lambat / error): buka biasa saja.
      restore(link);
      window.location.href = link.href;
    }, 20000);

    frame.onload = function () {
      clearTimeout(fallback);
      try {
        var win = frame.contentWindow;
        if (!win.document.body || !win.document.body.innerHTML.trim()) throw new Error('kosong');
        win.focus();
        win.print();
      } catch (e) {
        window.location.href = link.href;
      }
      restore(link);
    };

    frame.src = link.href;
    document.body.appendChild(frame);
  }

  document.addEventListener('click', function (event) {
    var link = event.target.closest('a[data-print-frame]');
    if (!link || event.defaultPrevented) return;
    if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    printInFrame(link);
  });
})();
