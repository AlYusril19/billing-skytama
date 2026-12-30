/*
 * Popup foto & bukti untuk semua tautan [data-proof-viewer] (lihat components/proof-viewer.blade.php).
 * Ctrl/Shift/klik tengah tetap membuka tab baru seperti tautan biasa.
 */
(function () {
  'use strict';

  var modalEl = document.getElementById('proofViewerModal');
  if (!modalEl || !window.bootstrap) return;

  var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
  var img = modalEl.querySelector('[data-proof-image]');
  var pdf = modalEl.querySelector('[data-proof-pdf]');
  var loading = modalEl.querySelector('[data-proof-loading]');
  var error = modalEl.querySelector('[data-proof-error]');
  var download = modalEl.querySelector('[data-proof-download]');
  var title = modalEl.querySelector('#proofViewerTitle');
  var asal = null; // popup lain tempat fotonya diklik, dibuka lagi setelah ditutup

  function zoom(besar) {
    img.style.maxWidth = besar ? 'none' : '100%';
    img.style.maxHeight = besar ? 'none' : 'calc(100vh - 260px)';
    img.style.cursor = besar ? 'zoom-out' : 'zoom-in';
  }

  function reset() {
    img.hidden = true; img.removeAttribute('src'); zoom(false);
    pdf.hidden = true; pdf.src = 'about:blank';
    error.hidden = true; loading.hidden = false;
  }

  img.addEventListener('load', function () { loading.hidden = true; img.hidden = false; });
  img.addEventListener('error', function () { loading.hidden = true; error.hidden = false; });
  img.addEventListener('click', function () { zoom(img.style.maxHeight !== 'none'); });
  pdf.addEventListener('load', function () { if (pdf.src !== 'about:blank') loading.hidden = true; });

  document.addEventListener('click', function (e) {
    var link = e.target.closest('[data-proof-viewer]');
    if (!link || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    reset();

    title.textContent = img.alt = link.dataset.proofTitle || 'Bukti pembayaran';
    download.href = link.href;
    // Foto profil ada di server Gudang: atribut download diabaikan browser, jadi jangan meninggalkan halaman ini.
    if (new URL(link.href).origin === location.origin) download.removeAttribute('target');
    else { download.target = '_blank'; download.rel = 'noopener'; }

    if (link.dataset.proofType === 'pdf') { pdf.hidden = false; pdf.src = link.href; } else img.src = link.href;

    asal = link.closest('.modal.show');
    if (asal) {
      asal.addEventListener('hidden.bs.modal', function () { modal.show(); }, { once: true });
      bootstrap.Modal.getInstance(asal).hide();
    } else modal.show(link);
  });

  modalEl.addEventListener('hidden.bs.modal', function () {
    reset();
    if (asal) { bootstrap.Modal.getOrCreateInstance(asal).show(); asal = null; }
  });
})();
