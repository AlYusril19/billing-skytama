/*
 * Form login: ambil token CSRF terbaru tepat sebelum dikirim.
 *
 * Token di halaman login bisa sudah tidak berlaku: halaman lama terbuka sampai sesinya habis, atau tab lain
 * login/logout sehingga sesinya berganti. Tanpa ini hasilnya "Page Expired" (419).
 * Pasang dengan atribut data-login-segar di <form>; alamat GET dan POST form harus sama.
 * Bila pengambilan gagal, form tetap dikirim apa adanya dan server yang mengalihkan (penanganan 419).
 */
(function () {
  'use strict';

  function tokenDari(html) {
    var d = new DOMParser().parseFromString(html, 'text/html');
    var i = d.querySelector('input[name="_token"]');
    if (i && i.value) return i.value;
    var m = d.querySelector('meta[name="csrf-token"]');
    return m ? m.getAttribute('content') : '';
  }

  document.querySelectorAll('form[data-login-segar]').forEach(function (f) {
    var mengirim = false;

    f.addEventListener('submit', function (e) {
      if (e.defaultPrevented || !window.fetch || !window.DOMParser) return;
      e.preventDefault();
      if (mengirim) return; // klik ganda
      mengirim = true;

      var batal = window.AbortController ? new AbortController() : null;
      var waktu = setTimeout(function () { if (batal) batal.abort(); }, 5000);

      fetch(f.action, {
        headers: { Accept: 'text/html' }, credentials: 'same-origin', cache: 'no-store',
        signal: batal ? batal.signal : undefined,
      })
        .then(function (r) { return r.ok ? r.text() : ''; })
        .then(function (html) {
          var t = html && tokenDari(html);
          var i = f.querySelector('input[name="_token"]');
          if (t && i) i.value = t;
        })
        .catch(function () {})
        .then(function () {
          clearTimeout(waktu);
          HTMLFormElement.prototype.submit.call(f);
        });
    });

    // Kembali lewat tombol Back: halaman dari cache browser harus bisa dikirim lagi.
    window.addEventListener('pageshow', function () { mengirim = false; });
  });
})();
